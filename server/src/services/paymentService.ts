/**
 * Payment validation and receipts. Only Finance reaches these functions (payments.verify / payments.void).
 * Order contents and inventory are never changed here, except that an order returns from
 * "completed" to "delivered" when its payment is voided.
 */
import type { Request } from "express";
import { tx, type Db } from "../data/db.js";
import * as payments from "../repositories/paymentRepository.js";
import * as orders from "../repositories/orderRepository.js";
import { nextNumber } from "../repositories/documentNumbers.js";
import { audit, notify } from "./auditService.js";
import { maybeComplete } from "./orderService.js";
import { gatewayForPayment } from "./gatewayService.js";
import { bad, notFound } from "../lib/http.js";

async function changePayment(c: Db, req: Request, paymentId: number, to: string, reason: string) {
  const p = await payments.lockPayment(c, paymentId);
  if (!p) throw notFound();
  await payments.setPaymentStatus(c, paymentId, to, req.user!.id);
  await payments.insertPaymentHistory(c, { paymentId, from: p.status, to, reason, by: req.user!.id });
  await audit(req, `payment.${to}`, { name: "payments", key: p.payment_number }, { from: p.status, to, reason, order: p.order_number }, "success", c);
  return p;
}

export async function verify(req: Request, id: number, b: { amountReceived: number; reference?: string; note?: string }) {
  return tx(async (c) => {
    const cur = await payments.lockPayment(c, id);
    if (!cur) throw notFound();
    if (!["pending", "awaiting"].includes(cur.status)) throw bad(`A ${cur.status} payment cannot be verified`);
    if (cur.order_status === "cancelled") throw bad("This order was cancelled");
    if (payments.COLLECT_ON_DELIVERY.includes(cur.method_code) && !["delivered", "completed"].includes(cur.order_status)) {
      throw bad("Collect-on-delivery payments are verified after the order is delivered");
    }
    if (Math.abs(b.amountReceived - cur.amount) > 0.009) throw bad(`Amount received must match the amount due (₱${cur.amount.toFixed(2)})`);
    if (b.reference) await payments.setPaymentReference(c, id, b.reference);
    const p = await changePayment(c, req, id, "verified", b.note || "Payment verified by Finance");
    const receiptNumber = await nextNumber(c, "receipts", "receipt_number", "OR");
    await payments.insertReceipt(c, id, receiptNumber);
    await maybeComplete(c, req, p.order_id);
    await notify(c, p.user_id, `Payment for ${p.order_number} verified`, `Official receipt ${receiptNumber} is ready to download.`, `/orders/${p.order_id}`);
    return receiptNumber;
  });
}

export async function reject(req: Request, id: number, reason: string) {
  await tx(async (c) => {
    const cur = await payments.lockPayment(c, id);
    if (!cur) throw notFound();
    if (cur.status !== "pending") throw bad("Only payments pending verification can be rejected");
    const p = await changePayment(c, req, id, "rejected", reason);
    await notify(c, p.user_id, `Payment for ${p.order_number} could not be verified`, reason, `/orders/${p.order_id}`);
  });
}

/** Void / reverse a verified payment. Always requires a reason, which is kept in the audit log. */
export async function voidPayment(req: Request, id: number, reason: string) {
  await tx(async (c) => {
    const cur = await payments.lockPayment(c, id);
    if (!cur) throw notFound();
    if (cur.status !== "verified") throw bad("Only verified payments can be voided");
    const p = await changePayment(c, req, id, "voided", reason);
    await payments.voidReceipt(c, p.payment_id, reason);
    if (cur.order_status === "completed") {
      await orders.updateOrderStatus(c, p.order_id, "delivered", new Date());
      await orders.insertStatusHistory(c, p.order_id, "completed", "delivered", `Payment voided: ${reason}`, req.user!.id);
    }
    // Open a fresh payment record so the balance can be collected again.
    if (cur.order_status !== "cancelled") {
      const n = await nextNumber(c, "payments", "payment_number", "TXN");
      await payments.insertPayment(c, { orderId: p.order_id, methodId: p.method_id, number: n, amount: p.amount, status: "awaiting", by: req.user!.id });
    }
  });
}

export async function completeRefund(req: Request, id: number) {
  const r = await payments.completeRefund(id);
  if (!r) throw bad("Refund not found or already completed");
  await audit(req, "refund.completed", { name: "refunds", key: r.refund_id }, { amount: r.amount });
}

export async function paymentDetail(id: number) {
  const payment = await payments.getPayment(id);
  if (!payment) throw notFound();
  const [history, items, refunds, gateway] = await Promise.all([
    payments.paymentHistory(id), payments.orderLinesReadOnly(payment.order_id), payments.refundsForPayment(id), gatewayForPayment(id),
  ]);
  return { payment, history, items, refunds, gateway };
}

export async function financeDashboard() {
  const [kpis, queue, byMethod, collections] = await Promise.all([
    payments.financeKpis(), payments.verificationQueue(6), payments.collectedThisMonthByMethod(), payments.monthlyCollections(6),
  ]);
  return { kpis, queue, byMethod, collections };
}

/** Payment methods are Finance-owned: Finance can rename or switch a method on or off. */
export async function updateMethod(req: Request, id: number, name: string, isActive: boolean) {
  const before = await payments.getMethod(id);
  if (!before) throw notFound();
  await payments.updateMethod(id, name, isActive);
  await audit(req, "payment_method.updated", { name: "payment_methods", key: before.code }, { before: { name: before.name, isActive: before.is_active }, after: { name, isActive } });
}

export const listPayments = payments.listPayments;
export const collectOnDelivery = payments.collectOnDeliveryPayments;
export const outstanding = payments.outstanding;
export const listMethods = payments.listMethods;
export async function reversals() {
  const [voided, refunds] = await Promise.all([payments.voidedAfterVerification(), payments.listRefunds()]);
  return { voided, refunds };
}
export async function proofFile(paymentId: number) {
  const p = await payments.proofKey(paymentId);
  if (!p?.proof_object_key) throw notFound("No proof uploaded");
  return p.proof_object_key;
}
