import type { PoolClient } from "pg";
import type { Request } from "express";
import { q, one, nextNumber } from "./db.js";
import { bad, notFound } from "./http.js";
import { audit, notify } from "./audit.js";

export type Channel = "B2B" | "B2C";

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
  pending: "Pending",
  confirmed: "Confirmed",
  preparing: "Preparing",
  dispatched: "Out for delivery",
  delivered: "Delivered",
  completed: "Completed (Paid)",
  cancelled: "Cancelled",
  failed_delivery: "Failed delivery",
};

export async function getVatRate(db: PoolClient): Promise<number> {
  const s = await one<{ setting_value: { rate: number } }>(
    `SELECT setting_value FROM system_settings WHERE setting_key = 'vat'`, [], db);
  return Number(s?.setting_value?.rate ?? 0.12);
}

export async function getDeliveryFee(db: PoolClient, channel: Channel): Promise<number> {
  const s = await one<{ setting_value: Record<string, number> }>(
    `SELECT setting_value FROM system_settings WHERE setting_key = 'delivery_fee'`, [], db);
  return Number(s?.setting_value?.[channel] ?? 0);
}

function inventoryTable(itemType: string) {
  return itemType === "raw_material" ? "raw_material_inventory" : "finished_product_inventory";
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

/**
 * Turn the user's cart into a sales order. Prices are snapshotted, stock is deducted
 * from finished-product inventory, and a payment record is opened for Finance.
 */
export async function placeOrder(c: PoolClient, req: Request | null, userId: number, channel: Channel, input: PlaceOrderInput) {
  const cart = await one(`SELECT cart_id FROM carts WHERE user_id = $1`, [userId], c);
  if (!cart) throw bad("Your cart is empty");
  const lines = await q(
    `SELECT ci.quantity, o.offer_id, o.channel, o.unit_price, o.unit_discount, o.min_order_qty, o.is_active AS offer_active,
            su.base_quantity, uom.name AS unit_name, v.variant_id, v.sku, v.variant_key, i.name, i.item_type
       FROM cart_items ci
       JOIN catalog_offers o ON o.offer_id = ci.offer_id
       JOIN item_selling_units su ON su.selling_unit_id = o.selling_unit_id
       JOIN units_of_measure uom ON uom.unit_id = su.unit_id
       JOIN item_variants v ON v.variant_id = su.variant_id
       JOIN items i ON i.item_id = v.item_id
      WHERE ci.cart_id = $1 ORDER BY ci.cart_item_id`, [cart.cart_id], c);
  if (!lines.length) throw bad("Your cart is empty");

  for (const l of lines) {
    if (l.channel !== channel) throw bad("Cart contains items from another channel");
    if (!l.offer_active) throw bad(`${l.name} is no longer available`);
    if (l.item_type !== "finished_product") throw bad("Raw materials cannot be ordered");
    if (l.quantity < l.min_order_qty) throw bad(`${l.name}: minimum order is ${l.min_order_qty} ${l.unit_name}`);
  }

  const method = await one(`SELECT * FROM payment_methods WHERE code = $1 AND is_active`, [input.methodCode], c);
  if (!method || (method.channel !== "BOTH" && method.channel !== channel)) throw bad("Payment method not available for this channel");
  const policy = method.code === "COD" ? "cod" : ["CASH_AFTER_DELIVERY", "CHEQUE_AFTER_DELIVERY"].includes(method.code) ? "post_delivery" : "prepaid";
  if (policy === "prepaid" && !input.externalReference?.trim()) throw bad("Enter the reference number of your payment");

  const vatRate = await getVatRate(c);
  const deliveryFee = await getDeliveryFee(c, channel);
  const orderNumber = await nextNumber(c, "sales_orders", "order_number", channel === "B2B" ? "PO" : "RT");
  const submittedAt = input.submittedAt ?? new Date();

  let termId: number | null = null;
  let creditDue: string | null = null;
  if (channel === "B2B") {
    const term = await one(
      `SELECT t.term_id, t.due_days FROM business_payment_terms t JOIN business_profiles b ON b.business_id = t.business_id
        WHERE b.user_id = $1 AND t.status = 'active' ORDER BY t.effective_at DESC NULLS LAST LIMIT 1`, [userId], c);
    if (term) {
      termId = term.term_id;
      const d = new Date(submittedAt); d.setDate(d.getDate() + term.due_days);
      creditDue = d.toISOString().slice(0, 10);
    }
  }

  const order = await one(
    `INSERT INTO sales_orders (order_number, user_id, channel, term_id, payment_policy, status, billing_name, billing_address,
                               delivery_fee, vat_rate, submitted_at, credit_due_on, updated_at)
     VALUES ($1,$2,$3,$4,$5,'pending',$6,$7,$8,$9,$10,$11,$10) RETURNING *`,
    [orderNumber, userId, channel, termId, policy, input.billingName, input.deliveryAddress ?? null,
     deliveryFee, vatRate, submittedAt, creditDue], c);

  for (const l of lines) {
    const item = await one(
      `INSERT INTO sales_order_items (order_id, offer_id, sku_snapshot, item_name_snapshot, variant_snapshot, unit_snapshot,
                                      quantity, base_quantity_per_unit, unit_price, unit_discount)
       VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9,$10) RETURNING order_item_id`,
      [order.order_id, l.offer_id, l.sku, l.name, l.variant_key, l.unit_name, l.quantity, l.base_quantity, l.unit_price, l.unit_discount], c);
    const need = l.quantity * l.base_quantity;
    const table = inventoryTable(l.item_type);
    const inv = await one(`SELECT stock_quantity FROM ${table} WHERE variant_id = $1 FOR UPDATE`, [l.variant_id], c);
    if (!inv || inv.stock_quantity < need) throw bad(`Not enough stock for ${l.name}. Please lower the quantity.`);
    await q(`UPDATE ${table} SET stock_quantity = stock_quantity - $2, updated_at = now() WHERE variant_id = $1`, [l.variant_id, need], c);
    await q(`INSERT INTO stock_movements (variant_id, order_item_id, movement_type, quantity_delta, reason, performed_by, created_at)
             VALUES ($1,$2,'order_deduction',$3,$4,$5,$6)`,
      [l.variant_id, item!.order_item_id, -need, `Order ${orderNumber}`, userId, submittedAt], c);
  }

  await q(`INSERT INTO order_fulfillments (order_id, method, source_address_id, recipient_name, recipient_phone, delivery_address, status)
           VALUES ($1,'delivery',$2,$3,$4,$5,'pending')`,
    [order.order_id, input.addressId ?? null, input.recipientName ?? input.billingName, input.recipientPhone ?? null, input.deliveryAddress ?? null], c);

  const totals = await one(`SELECT total FROM order_totals WHERE order_id = $1`, [order.order_id], c);
  const paymentNumber = await nextNumber(c, "payments", "payment_number", "TXN");
  const pStatus = policy === "prepaid" ? "pending" : "awaiting";
  const pay = await one(
    `INSERT INTO payments (order_id, method_id, payment_number, amount, external_reference, proof_object_key, status, recorded_by, created_at, updated_at)
     VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9,$9) RETURNING payment_id`,
    [order.order_id, method.method_id, paymentNumber, totals!.total, input.externalReference ?? null, input.proofObjectKey ?? null, pStatus, userId, submittedAt], c);
  await q(`INSERT INTO payment_status_history (payment_id, from_status, to_status, reason, changed_by, created_at) VALUES ($1,NULL,$2,$3,$4,$5)`,
    [pay!.payment_id, pStatus, policy === "prepaid" ? "Payment reference submitted by customer" : "Collect on/after delivery", userId, submittedAt], c);
  await q(`INSERT INTO order_status_history (order_id, from_status, to_status, reason, changed_by, created_at) VALUES ($1,NULL,'pending','Order submitted',$2,$3)`,
    [order.order_id, userId, submittedAt], c);

  await q(`DELETE FROM cart_items WHERE cart_id = $1`, [cart.cart_id], c);
  if (req) await audit(req, "order.submitted", { name: "sales_orders", key: orderNumber }, { channel, total: totals!.total }, "success", c);
  await notify(c, userId, `Order ${orderNumber} received`, "We'll confirm it shortly. You can follow its status in My Orders.", `/orders/${order.order_id}`);
  return { orderId: order.order_id as number, orderNumber, total: totals!.total as number };
}

/** Restore the stock an order deducted (cancellation or failed delivery). */
export async function restoreStock(c: PoolClient, orderId: number, type: "cancellation_restore" | "failed_delivery_restore", reason: string, by: number | null) {
  const items = await q(
    `SELECT soi.order_item_id, soi.quantity * soi.base_quantity_per_unit AS qty, v.variant_id, i.item_type
       FROM sales_order_items soi
       JOIN catalog_offers o ON o.offer_id = soi.offer_id
       JOIN item_selling_units su ON su.selling_unit_id = o.selling_unit_id
       JOIN item_variants v ON v.variant_id = su.variant_id
       JOIN items i ON i.item_id = v.item_id
      WHERE soi.order_id = $1`, [orderId], c);
  for (const it of items) {
    await q(`UPDATE ${inventoryTable(it.item_type)} SET stock_quantity = stock_quantity + $2, updated_at = now() WHERE variant_id = $1`, [it.variant_id, it.qty], c);
    await q(`INSERT INTO stock_movements (variant_id, order_item_id, movement_type, quantity_delta, reason, performed_by) VALUES ($1,$2,$3,$4,$5,$6)`,
      [it.variant_id, it.order_item_id, type, it.qty, reason, by], c);
  }
}

export async function setOrderStatus(c: PoolClient, req: Request | null, orderId: number, to: string, reason: string | null, at?: Date) {
  const o = await one(`SELECT * FROM sales_orders WHERE order_id = $1 FOR UPDATE`, [orderId], c);
  if (!o) throw notFound("Order not found");
  const when = at ?? new Date();
  await q(`UPDATE sales_orders SET status = $2::text, updated_at = $3, confirmed_at = CASE WHEN $2::text = 'confirmed' THEN $3 ELSE confirmed_at END WHERE order_id = $1`,
    [orderId, to, when], c);
  await q(`INSERT INTO order_status_history (order_id, from_status, to_status, reason, changed_by, created_at) VALUES ($1,$2,$3,$4,$5,$6)`,
    [orderId, o.status, to, reason, req?.user?.id ?? null, when], c);
  if (to === "delivered") {
    await q(`UPDATE order_fulfillments SET status = 'delivered', fulfilled_at = $2, updated_at = $2 WHERE order_id = $1`, [orderId, when], c);
  } else if (["dispatched", "failed_delivery", "preparing"].includes(to)) {
    await q(`UPDATE order_fulfillments SET status = $2, updated_at = $3 WHERE order_id = $1`, [orderId, to, when], c);
  }
  if (req) await audit(req, "order.status_changed", { name: "sales_orders", key: o.order_number }, { from: o.status, to, reason }, "success", c);
  await notify(c, o.user_id, `Order ${o.order_number}: ${STATUS_LABEL[to] ?? to}`, reason ?? `Your order is now ${STATUS_LABEL[to] ?? to}.`, `/orders/${orderId}`);
  return { from: o.status as string, order: o };
}

/** An order is completed (Paid / Order History) once it is delivered and its payment is verified. */
export async function maybeComplete(c: PoolClient, req: Request | null, orderId: number, at?: Date) {
  const o = await one(`SELECT status FROM sales_orders WHERE order_id = $1`, [orderId], c);
  const paid = await one(`SELECT 1 FROM payments WHERE order_id = $1 AND status = 'verified'`, [orderId], c);
  if (o?.status === "delivered" && paid) {
    await setOrderStatus(c, req, orderId, "completed", "Delivered and payment verified", at);
  }
}
