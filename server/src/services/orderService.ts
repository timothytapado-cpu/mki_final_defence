/**
 * Order lifecycle: checkout (price snapshots, stock deduction, payment record), status changes,
 * fulfillment, completion and cancellations. Purchasing processes orders; it never verifies payments.
 */
import type { Request } from "express";
import { tx, type Db } from "../data/db.js";
import * as orders from "../repositories/orderRepository.js";
import * as inventory from "../repositories/inventoryRepository.js";
import * as payments from "../repositories/paymentRepository.js";
import * as biz from "../repositories/businessRepository.js";
import { nextNumber } from "../repositories/documentNumbers.js";
import { audit, notify } from "./auditService.js";
import { vatRate, deliveryFee } from "./settingsService.js";
import { openGatewayTransaction } from "./gatewayService.js";
import { bad, forbidden, notFound } from "../lib/http.js";

export type Channel = orders.Channel;

export const ORDER_FLOW = ["pending", "confirmed", "preparing", "dispatched", "delivered", "completed"] as const;

/** Which status Purchasing may move an order to from its current status. */
export const PURCHASING_TRANSITIONS: Record<string, string[]> = {
  pending: ["confirmed"],
  confirmed: ["preparing"],
  preparing: ["dispatched"],
  dispatched: ["delivered", "failed_delivery"],
  failed_delivery: ["dispatched"],
};

export const STATUS_LABEL: Record<string, string> = {
  pending: "Pending", confirmed: "Confirmed", preparing: "Preparing", dispatched: "Out for delivery",
  delivered: "Delivered", completed: "Completed (Paid)", cancelled: "Cancelled", failed_delivery: "Failed delivery",
};

const CANCELLABLE = ["pending", "confirmed", "preparing"];

/** The channel always comes from the signed-in account's role, never from the request. */
export function channelOf(req: Request): Channel {
  const u = req.user!;
  if (u.permissions.includes("shop.b2b") && u.role === "B2B_PARTNER") {
    if (u.status !== "active") throw forbidden("Your business account is not approved yet");
    return "B2B";
  }
  if (u.permissions.includes("shop.b2c") && u.role === "B2C_CUSTOMER") return "B2C";
  throw forbidden();
}

export interface PlaceOrderInput {
  methodCode: string;
  externalReference?: string | null;
  proofObjectKey?: string | null;
  addressId?: number | null;
  recipientName?: string;
  recipientPhone?: string;
  deliveryAddress?: string;
  billingName: string;
  submittedAt?: Date; // seeding only
}

/** Turn the user's cart into a sales order. Runs inside the caller's transaction. */
export async function placeOrder(c: Db, req: Request | null, userId: number, channel: Channel, input: PlaceOrderInput) {
  const cart = await orders.findCart(c, userId);
  if (!cart) throw bad("Your cart is empty");
  const lines = await orders.checkoutLines(c, cart.cart_id);
  if (!lines.length) throw bad("Your cart is empty");

  for (const l of lines) {
    if (l.channel !== channel) throw bad("Cart contains items from another channel");
    if (!l.offer_active) throw bad(`${l.name} is no longer available`);
    if (l.item_type !== "finished_product") throw bad("Raw materials cannot be ordered");
    if (l.quantity < l.min_order_qty) throw bad(`${l.name}: minimum order is ${l.min_order_qty} ${l.unit_name}`);
  }

  const method = await payments.findActiveMethod(c, input.methodCode);
  if (!method || (method.channel !== "BOTH" && method.channel !== channel)) throw bad("Payment method not available for this channel");
  const policy = method.code === "COD" ? "cod" : ["CASH_AFTER_DELIVERY", "CHEQUE_AFTER_DELIVERY"].includes(method.code) ? "post_delivery" : "prepaid";
  if (policy === "prepaid" && !input.externalReference?.trim()) throw bad("Enter the reference number of your payment");

  const orderNumber = await nextNumber(c, "sales_orders", "order_number", channel === "B2B" ? "PO" : "RT");
  const submittedAt = input.submittedAt ?? new Date();

  let termId: number | null = null;
  let creditDue: string | null = null;
  if (channel === "B2B") {
    const term = await biz.activeTermForUser(c, userId);
    if (term) {
      termId = term.term_id;
      const d = new Date(submittedAt); d.setDate(d.getDate() + term.due_days);
      creditDue = d.toISOString().slice(0, 10);
    }
  }

  const order = await orders.insertOrder(c, {
    orderNumber, userId, channel, termId, policy, billingName: input.billingName, billingAddress: input.deliveryAddress ?? null,
    deliveryFee: await deliveryFee(channel, c), vatRate: await vatRate(c), submittedAt, creditDue,
  });

  for (const l of lines) {
    const orderItemId = await orders.insertOrderItem(c, order.order_id, l);
    const need = l.quantity * l.base_quantity;
    const inv = await inventory.lockStockByType(c, l.item_type, l.variant_id);
    if (!inv || inv.stock_quantity < need) throw bad(`Not enough stock for ${l.name}. Please lower the quantity.`);
    await inventory.changeStock(c, inventory.ledgerForItemType(l.item_type).table, l.variant_id, -need);
    await inventory.insertMovement(c, { variantId: l.variant_id, orderItemId, type: "order_deduction", delta: -need, reason: `Order ${orderNumber}`, by: userId, at: submittedAt });
  }

  await orders.insertFulfillment(c, order.order_id, {
    addressId: input.addressId ?? null, recipientName: input.recipientName ?? input.billingName,
    recipientPhone: input.recipientPhone ?? null, deliveryAddress: input.deliveryAddress ?? null,
  });

  const total = await orders.orderTotal(c, order.order_id);
  const paymentNumber = await nextNumber(c, "payments", "payment_number", "TXN");
  const pStatus = policy === "prepaid" ? "pending" : "awaiting";
  const paymentId = await payments.insertPayment(c, {
    orderId: order.order_id, methodId: method.method_id, number: paymentNumber, amount: total,
    reference: input.externalReference ?? null, proofKey: input.proofObjectKey ?? null, status: pStatus, by: userId, at: submittedAt,
  });
  await payments.insertPaymentHistory(c, { paymentId, from: null, to: pStatus, reason: policy === "prepaid" ? "Payment reference submitted by customer" : "Collect on/after delivery", by: userId, at: submittedAt });
  // E-wallet and e-bank payments are tracked against the provider for Finance to reconcile.
  if (policy === "prepaid") await openGatewayTransaction(c, { paymentId, methodCode: method.code, paymentNumber, reference: input.externalReference ?? null, at: submittedAt });
  await orders.insertStatusHistory(c, order.order_id, null, "pending", "Order submitted", userId, submittedAt);

  await orders.clearCart(c, cart.cart_id);
  if (req) await audit(req, "order.submitted", { name: "sales_orders", key: orderNumber }, { channel, total }, "success", c);
  await notify(c, userId, `Order ${orderNumber} received`, "We'll confirm it shortly. You can follow its status in My Orders.", `/orders/${order.order_id}`);
  return { orderId: order.order_id as number, orderNumber, total };
}

/** Restore the stock an order deducted (approved cancellation). */
export async function restoreStock(c: Db, orderId: number, type: "cancellation_restore" | "failed_delivery_restore", reason: string, by: number | null) {
  for (const it of await orders.stockLinesForOrder(c, orderId)) {
    await inventory.changeStock(c, inventory.ledgerForItemType(it.item_type).table, it.variant_id, it.qty);
    await inventory.insertMovement(c, { variantId: it.variant_id, orderItemId: it.order_item_id, type, delta: it.qty, reason, by });
  }
}

/** Status + history + fulfillment status, always together. */
export async function setOrderStatus(c: Db, req: Request | null, orderId: number, to: string, reason: string | null, at?: Date) {
  const o = await orders.lockOrder(c, orderId);
  if (!o) throw notFound("Order not found");
  const when = at ?? new Date();
  await orders.updateOrderStatus(c, orderId, to, when);
  await orders.insertStatusHistory(c, orderId, o.status, to, reason, req?.user?.id ?? null, when);
  if (["delivered", "dispatched", "failed_delivery", "preparing"].includes(to)) await orders.setFulfillmentStatus(c, orderId, to, when);
  if (req) await audit(req, "order.status_changed", { name: "sales_orders", key: o.order_number }, { from: o.status, to, reason }, "success", c);
  await notify(c, o.user_id, `Order ${o.order_number}: ${STATUS_LABEL[to] ?? to}`, reason ?? `Your order is now ${STATUS_LABEL[to] ?? to}.`, `/orders/${orderId}`);
  return { from: o.status as string, order: o };
}

/** An order is completed once it is delivered and its payment is verified. */
export async function maybeComplete(c: Db, req: Request | null, orderId: number, at?: Date) {
  const o = await orders.orderStatus(c, orderId);
  if (o?.status === "delivered" && (await payments.hasVerifiedPayment(c, orderId))) {
    await setOrderStatus(c, req, orderId, "completed", "Delivered and payment verified", at);
  }
}

/** Purchasing moves an order along the flow, with the prepaid dispatch gate and fulfillment attempts. */
export async function advanceOrder(req: Request, orderId: number, to: string, reason?: string) {
  await tx(async (c) => {
    const o = await orders.lockOrder(c, orderId);
    if (!o) throw notFound("Order not found");
    if (!(PURCHASING_TRANSITIONS[o.status] ?? []).includes(to)) throw bad(`An order that is ${o.status} cannot move to ${to}`);
    if (to === "dispatched" && o.payment_policy === "prepaid" && o.payment_status !== "verified") {
      throw bad("Prepaid order: wait for Finance to verify the payment before dispatch");
    }
    // Goods from a failed delivery stay reserved for this order until it is re-dispatched.
    if (to === "failed_delivery" && !reason) throw bad("Record why the delivery failed");
    if (to === "dispatched") await orders.startAttempt(c, orderId, req.user!.id);
    if (to === "delivered" || to === "failed_delivery") await orders.closeLatestAttempt(c, orderId, to === "delivered" ? "delivered" : "failed", reason ?? null);
    await setOrderStatus(c, req, orderId, to, reason ?? null);
    if (to === "delivered") {
      await payments.insertDeliveryInvoice(c, orderId, o.order_number);
      await maybeComplete(c, req, orderId);
    }
  });
}

/** Checkout: billing name from the account, own-address check, then placeOrder in one transaction. */
export async function checkout(req: Request, ch: Channel, b: Omit<PlaceOrderInput, "billingName">) {
  const userId = req.user!.id;
  return tx(async (c) => {
    let billingName = b.recipientName ?? "";
    if (ch === "B2B") billingName = (await biz.getBusinessProfile(userId, c)).business_name;
    else if (!billingName) billingName = (await biz.getCustomerProfile(userId, c))?.full_name ?? req.user!.email;
    if (b.addressId && !(await biz.ownsAddress(b.addressId, userId, c))) throw forbidden();
    return placeOrder(c, req, userId, ch, { ...b, billingName });
  });
}

export async function getOrder(orderId: number) {
  const d = await orders.orderDetail(orderId);
  if (!d) throw notFound("Order not found");
  return d;
}

/** Own-record access: a customer or partner can only open their own orders. */
export async function getOwnOrder(req: Request, orderId: number) {
  channelOf(req);
  const d = await orders.orderDetail(orderId);
  if (!d || d.user_id !== req.user!.id) throw notFound("Order not found");
  return d;
}

/** Purchasing sees payment status read-only; anything Finance-only is removed. */
export async function getOrderForPurchasing(orderId: number) {
  const d = await getOrder(orderId);
  return {
    ...d,
    payments: d.payments.map((p: any) => ({ payment_number: p.payment_number, method_name: p.method_name, status: p.status, amount: p.amount })),
    allowedTransitions: PURCHASING_TRANSITIONS[d.status] ?? [],
  };
}

export async function requestCancellation(req: Request, orderId: number, reason: string) {
  const o = await getOwnOrder(req, orderId);
  if (!CANCELLABLE.includes(o.status)) throw bad("This order can no longer be cancelled because it has already been dispatched");
  if (o.cancellations.some((cr: any) => cr.status === "pending")) throw bad("A cancellation request is already under review");
  await tx(async (c) => {
    const cr = await orders.insertCancellation(c, o.order_id, req.user!.id, reason);
    await audit(req, "cancellation.requested", { name: "cancellation_requests", key: cr!.cancellation_id }, { order: o.order_number, reason }, "success", c);
  });
}

/** Purchasing approves or rejects. Approval restores stock and closes or refunds the payment. */
export async function reviewCancellation(req: Request, id: number, decision: "approved" | "rejected", reason: string) {
  await tx(async (c) => {
    const cr = await orders.lockCancellation(c, id);
    if (!cr) throw notFound();
    if (cr.status !== "pending") throw bad("This request was already reviewed");
    await orders.reviewCancellation(c, cr.cancellation_id, decision, req.user!.id, reason);
    if (decision === "approved") {
      if (!CANCELLABLE.includes(cr.order_status)) throw bad("Order already dispatched; it can no longer be cancelled");
      await setOrderStatus(c, req, cr.order_id, "cancelled", `Cancellation approved: ${reason}`);
      await restoreStock(c, cr.order_id, "cancellation_restore", `Cancelled ${cr.order_number}`, req.user!.id);
      const pay = await payments.latestPaymentForOrder(c, cr.order_id);
      if (pay && ["awaiting", "pending"].includes(pay.status)) {
        await payments.setPaymentStatus(c, pay.payment_id, "voided", null);
        await payments.insertPaymentHistory(c, { paymentId: pay.payment_id, from: pay.status, to: "voided", reason: "Order cancelled before payment", by: req.user!.id });
      } else if (pay?.status === "verified") {
        // Finance completes the refund; Purchasing only records that one is owed.
        await payments.insertRefund(c, { paymentId: pay.payment_id, cancellationId: cr.cancellation_id, amount: pay.amount, reason: "Order cancelled after payment", by: req.user!.id });
      }
    } else {
      await notify(c, cr.user_id, `Cancellation for ${cr.order_number} declined`, reason, `/orders/${cr.order_id}`);
    }
    await audit(req, `cancellation.${decision}`, { name: "cancellation_requests", key: cr.cancellation_id }, { order: cr.order_number, reason }, "success", c);
  });
}

export async function cancellationDetail(id: number) {
  const cr = await orders.getCancellation(id);
  if (!cr) throw notFound();
  return { request: cr, order: await getOrder(cr.order_id) };
}

export async function purchasingDashboard() {
  const [counts, cancellations, low, recent, daily] = await Promise.all([
    orders.orderPipelineCounts(), orders.pendingCancellationCount(), inventory.lowStockCounts(), orders.listStaffOrders({ status: "needs_action" }),
    orders.dailyOrdersByChannel(14),
  ]);
  return { counts, cancellations, low, recent, daily };
}

export const listStaffOrders = orders.listStaffOrders;
export const listCancellations = orders.listCancellations;
export const oversight = orders.oversightCounts;
