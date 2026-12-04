/** Orders module: carts, sales_orders, items, status history, cancellations, fulfillments and attempts. */
import { q, one, pool, type Db } from "../data/db.js";

export type Channel = "B2B" | "B2C";

// ---------- Carts ----------
export async function cartIdFor(userId: number, db: Db = pool) {
  const existing = await one<{ cart_id: number }>(`SELECT cart_id FROM carts WHERE user_id = $1`, [userId], db);
  if (existing) return existing.cart_id;
  const created = await one<{ cart_id: number }>(`INSERT INTO carts (user_id) VALUES ($1) RETURNING cart_id`, [userId], db);
  return created!.cart_id;
}
export function findCart(db: Db, userId: number) {
  return one<{ cart_id: number }>(`SELECT cart_id FROM carts WHERE user_id = $1`, [userId], db);
}
export function cartLines(offerSelect: string, ch: Channel, cartId: number) {
  return q(`SELECT ci.cart_item_id, ci.quantity, x.* FROM cart_items ci JOIN (${offerSelect}) x ON x.offer_id = ci.offer_id
             WHERE ci.cart_id = $2 ORDER BY ci.cart_item_id`, [ch, cartId]);
}
/** Cart lines with everything checkout needs, read inside the checkout transaction. */
export function checkoutLines(db: Db, cartId: number) {
  return q(`SELECT ci.quantity, o.offer_id, o.channel, o.unit_price, o.unit_discount, o.min_order_qty, o.is_active AS offer_active,
                   su.base_quantity, uom.name AS unit_name, v.variant_id, v.sku, v.variant_key, i.name, i.item_type
              FROM cart_items ci
              JOIN catalog_offers o ON o.offer_id = ci.offer_id
              JOIN item_selling_units su ON su.selling_unit_id = o.selling_unit_id
              JOIN units_of_measure uom ON uom.unit_id = su.unit_id
              JOIN item_variants v ON v.variant_id = su.variant_id
              JOIN items i ON i.item_id = v.item_id
             WHERE ci.cart_id = $1 ORDER BY ci.cart_item_id`, [cartId], db);
}
export function addCartLine(cartId: number, offerId: number, quantity: number, mode: "add" | "set") {
  return q(`INSERT INTO cart_items (cart_id, offer_id, quantity) VALUES ($1,$2,$3)
            ON CONFLICT (cart_id, offer_id) DO UPDATE SET quantity = ${mode === "add" ? "cart_items.quantity + EXCLUDED.quantity" : "EXCLUDED.quantity"}, updated_at = now()`,
    [cartId, offerId, quantity]);
}
export function setCartLineQty(cartItemId: number, cartId: number, quantity: number) {
  return q(`UPDATE cart_items SET quantity = $3, updated_at = now() WHERE cart_item_id = $1 AND cart_id = $2`, [cartItemId, cartId, quantity]);
}
export function deleteCartLine(cartItemId: number, cartId: number) {
  return q(`DELETE FROM cart_items WHERE cart_item_id = $1 AND cart_id = $2`, [cartItemId, cartId]);
}
export function clearCart(db: Db, cartId: number) {
  return q(`DELETE FROM cart_items WHERE cart_id = $1`, [cartId], db);
}

// ---------- Sales orders ----------
export async function insertOrder(db: Db, o: {
  orderNumber: string; userId: number; channel: Channel; termId: number | null; policy: string; billingName: string;
  billingAddress: string | null; deliveryFee: number; vatRate: number; submittedAt: Date; creditDue: string | null;
}) {
  return (await one(
    `INSERT INTO sales_orders (order_number, user_id, channel, term_id, payment_policy, status, billing_name, billing_address,
                               delivery_fee, vat_rate, submitted_at, credit_due_on, updated_at)
     VALUES ($1,$2,$3,$4,$5,'pending',$6,$7,$8,$9,$10,$11,$10) RETURNING *`,
    [o.orderNumber, o.userId, o.channel, o.termId, o.policy, o.billingName, o.billingAddress, o.deliveryFee, o.vatRate, o.submittedAt, o.creditDue], db))!;
}
export async function insertOrderItem(db: Db, orderId: number, l: any) {
  const r = await one<{ order_item_id: number }>(
    `INSERT INTO sales_order_items (order_id, offer_id, sku_snapshot, item_name_snapshot, variant_snapshot, unit_snapshot,
                                    quantity, base_quantity_per_unit, unit_price, unit_discount)
     VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9,$10) RETURNING order_item_id`,
    [orderId, l.offer_id, l.sku, l.name, l.variant_key, l.unit_name, l.quantity, l.base_quantity, l.unit_price, l.unit_discount], db);
  return r!.order_item_id;
}
export async function orderTotal(db: Db, orderId: number) {
  return (await one<{ total: number }>(`SELECT total FROM order_totals WHERE order_id = $1`, [orderId], db))!.total;
}
export function lockOrder(db: Db, orderId: number) {
  return one(`SELECT o.*, p.status AS payment_status FROM sales_orders o
                LEFT JOIN LATERAL (SELECT status FROM payments WHERE order_id = o.order_id ORDER BY payment_id DESC LIMIT 1) p ON true
               WHERE o.order_id = $1 FOR UPDATE OF o`, [orderId], db);
}
export function orderStatus(db: Db, orderId: number) {
  return one<{ status: string }>(`SELECT status FROM sales_orders WHERE order_id = $1`, [orderId], db);
}
export function updateOrderStatus(db: Db, orderId: number, to: string, at: Date) {
  return q(`UPDATE sales_orders SET status = $2::text, updated_at = $3, confirmed_at = CASE WHEN $2::text = 'confirmed' THEN $3 ELSE confirmed_at END WHERE order_id = $1`,
    [orderId, to, at], db);
}
export function insertStatusHistory(db: Db, orderId: number, from: string | null, to: string, reason: string | null, by: number | null, at?: Date) {
  return q(`INSERT INTO order_status_history (order_id, from_status, to_status, reason, changed_by, created_at) VALUES ($1,$2,$3,$4,$5,COALESCE($6, now()))`,
    [orderId, from, to, reason, by, at ?? null], db);
}
export function stockLinesForOrder(db: Db, orderId: number) {
  return q(`SELECT soi.order_item_id, soi.quantity * soi.base_quantity_per_unit AS qty, v.variant_id, i.item_type
              FROM sales_order_items soi
              JOIN catalog_offers o ON o.offer_id = soi.offer_id
              JOIN item_selling_units su ON su.selling_unit_id = o.selling_unit_id
              JOIN item_variants v ON v.variant_id = su.variant_id
              JOIN items i ON i.item_id = v.item_id
             WHERE soi.order_id = $1`, [orderId], db);
}

const ORDER_LIST = `
  SELECT o.order_id, o.order_number, o.channel, o.status, o.payment_policy, o.submitted_at, o.credit_due_on,
         t.subtotal, t.vat_amount, t.total, p.status AS payment_status, pm.name AS payment_method,
         (SELECT COUNT(*)::int FROM sales_order_items i WHERE i.order_id = o.order_id) AS line_count,
         (SELECT string_agg(i.item_name_snapshot, ', ') FROM sales_order_items i WHERE i.order_id = o.order_id) AS item_names,
         (SELECT status FROM cancellation_requests cr WHERE cr.order_id = o.order_id ORDER BY requested_at DESC LIMIT 1) AS cancellation_status
    FROM sales_orders o JOIN order_totals t ON t.order_id = o.order_id
    LEFT JOIN LATERAL (SELECT * FROM payments WHERE order_id = o.order_id ORDER BY payment_id DESC LIMIT 1) p ON true
    LEFT JOIN payment_methods pm ON pm.method_id = p.method_id`;

/** Own-record filter: customers and partners only ever list orders where user_id = their id. */
export function listOwnOrders(userId: number, scope: "all" | "active" | "history", search?: string) {
  const params: unknown[] = [userId];
  let where = " WHERE o.user_id = $1";
  if (scope === "active") where += ` AND o.status NOT IN ('completed','cancelled')`;
  if (scope === "history") where += ` AND o.status IN ('completed','cancelled')`;
  if (search) { params.push(`%${search}%`); where += ` AND o.order_number ILIKE $2`; }
  return q(`${ORDER_LIST} ${where} ORDER BY o.submitted_at DESC`, params);
}
export function ownOpenBalances(userId: number) {
  return q(`${ORDER_LIST} WHERE o.user_id = $1 AND o.status <> 'cancelled' AND p.status IN ('awaiting','pending','rejected') ORDER BY o.credit_due_on NULLS LAST, o.submitted_at`, [userId]);
}

export async function orderDetail(orderId: number) {
  const order = await one(`${ORDER_LIST} WHERE o.order_id = $1`, [orderId]);
  if (!order) return undefined;
  const [base, items, history, fulfillment, payments, cancellations, receipt, invoice] = await Promise.all([
    one(`SELECT o.user_id, o.billing_name, o.billing_address, o.delivery_fee, o.vat_rate, o.confirmed_at FROM sales_orders o WHERE order_id = $1`, [orderId]),
    q(`SELECT * FROM sales_order_items WHERE order_id = $1 ORDER BY order_item_id`, [orderId]),
    q(`SELECT h.*, r.name AS changed_by_role FROM order_status_history h LEFT JOIN users u ON u.user_id = h.changed_by LEFT JOIN roles r ON r.role_id = u.role_id
        WHERE order_id = $1 ORDER BY created_at, history_id`, [orderId]),
    one(`SELECT f.*, (SELECT json_agg(a ORDER BY a.attempt_no) FROM fulfillment_attempts a WHERE a.fulfillment_id = f.fulfillment_id) AS attempts
           FROM order_fulfillments f WHERE order_id = $1`, [orderId]),
    q(`SELECT p.*, pm.name AS method_name, pm.code AS method_code FROM payments p JOIN payment_methods pm ON pm.method_id = p.method_id WHERE order_id = $1 ORDER BY payment_id`, [orderId]),
    q(`SELECT * FROM cancellation_requests WHERE order_id = $1 ORDER BY requested_at DESC`, [orderId]),
    one(`SELECT r.* FROM receipts r JOIN payments p ON p.payment_id = r.payment_id WHERE p.order_id = $1 AND r.status = 'issued' ORDER BY r.issued_at DESC LIMIT 1`, [orderId]),
    one(`SELECT * FROM invoices WHERE order_id = $1`, [orderId]),
  ]);
  return { ...order, ...base, items, history, fulfillment, payments, cancellations, receipt, invoice };
}

// ---------- Purchasing views ----------
const STAFF_ORDERS = `
  SELECT o.order_id, o.order_number, o.channel, o.status, o.payment_policy, o.submitted_at, o.billing_name,
         t.total, p.status AS payment_status, pm.name AS payment_method,
         (SELECT COALESCE(SUM(i.quantity),0) FROM sales_order_items i WHERE i.order_id = o.order_id) AS units,
         (SELECT COUNT(*)::int FROM sales_order_items i WHERE i.order_id = o.order_id) AS line_count,
         f.delivery_address
    FROM sales_orders o JOIN order_totals t ON t.order_id = o.order_id
    LEFT JOIN order_fulfillments f ON f.order_id = o.order_id
    LEFT JOIN LATERAL (SELECT * FROM payments WHERE order_id = o.order_id ORDER BY payment_id DESC LIMIT 1) p ON true
    LEFT JOIN payment_methods pm ON pm.method_id = p.method_id`;

export function listStaffOrders(f: { channel?: Channel; status?: string; search?: string }) {
  const params: unknown[] = [];
  const conds: string[] = [];
  if (f.channel) { params.push(f.channel); conds.push(`o.channel = $${params.length}`); }
  if (f.status === "open") conds.push(`o.status NOT IN ('completed','cancelled')`);
  else if (f.status === "needs_action") conds.push(`o.status IN ('pending','confirmed','preparing')`);
  else if (f.status && f.status !== "all") { params.push(f.status); conds.push(`o.status = $${params.length}`); }
  if (f.search) { params.push(`%${f.search}%`); conds.push(`(o.order_number ILIKE $${params.length} OR o.billing_name ILIKE $${params.length})`); }
  return q(`${STAFF_ORDERS} ${conds.length ? "WHERE " + conds.join(" AND ") : ""} ORDER BY o.submitted_at DESC LIMIT ${f.status === "needs_action" ? 6 : 300}`, params);
}
export function orderPipelineCounts() {
  return one(`
    SELECT COUNT(*) FILTER (WHERE status = 'pending')::int AS incoming,
           COUNT(*) FILTER (WHERE status = 'pending' AND channel = 'B2C')::int AS incoming_b2c,
           COUNT(*) FILTER (WHERE status = 'pending' AND channel = 'B2B')::int AS incoming_b2b,
           COUNT(*) FILTER (WHERE status = 'confirmed')::int AS confirmed,
           COUNT(*) FILTER (WHERE status = 'preparing')::int AS preparing,
           COUNT(*) FILTER (WHERE status = 'dispatched')::int AS dispatched,
           COUNT(*) FILTER (WHERE status = 'failed_delivery')::int AS failed
      FROM sales_orders`);
}
export function oversightCounts() {
  return one(`
    SELECT (SELECT COUNT(*)::int FROM sales_orders WHERE status NOT IN ('completed','cancelled')) AS open_orders,
           (SELECT COUNT(*)::int FROM payments WHERE status = 'pending') AS payments_pending,
           (SELECT COUNT(*)::int FROM finished_product_inventory WHERE stock_quantity <= low_stock_threshold) +
           (SELECT COUNT(*)::int FROM raw_material_inventory WHERE stock_quantity <= low_stock_threshold) AS low_stock,
           (SELECT COUNT(*)::int FROM cancellation_requests WHERE status = 'pending') AS cancellations_pending`);
}
export async function orderCountForUser(userId: number) {
  return (await one<{ n: number }>(`SELECT COUNT(*)::int AS n FROM sales_orders WHERE user_id = $1`, [userId]))!.n;
}
export function spendStats(userId: number) {
  return one(`SELECT COUNT(*)::int AS orders, COALESCE(SUM(t.total),0) AS spent FROM sales_orders o JOIN order_totals t ON t.order_id=o.order_id WHERE o.user_id=$1 AND o.status <> 'cancelled'`, [userId]);
}

// ---------- Fulfillment ----------
export function insertFulfillment(db: Db, orderId: number, f: { addressId: number | null; recipientName: string; recipientPhone: string | null; deliveryAddress: string | null }) {
  return q(`INSERT INTO order_fulfillments (order_id, method, source_address_id, recipient_name, recipient_phone, delivery_address, status)
            VALUES ($1,'delivery',$2,$3,$4,$5,'pending')`, [orderId, f.addressId, f.recipientName, f.recipientPhone, f.deliveryAddress], db);
}
export function setFulfillmentStatus(db: Db, orderId: number, status: string, at: Date) {
  return status === "delivered"
    ? q(`UPDATE order_fulfillments SET status = 'delivered', fulfilled_at = $2, updated_at = $2 WHERE order_id = $1`, [orderId, at], db)
    : q(`UPDATE order_fulfillments SET status = $2, updated_at = $3 WHERE order_id = $1`, [orderId, status, at], db);
}
export async function startAttempt(db: Db, orderId: number, by: number) {
  const f = await one<{ fulfillment_id: number }>(`SELECT fulfillment_id FROM order_fulfillments WHERE order_id = $1`, [orderId], db);
  const n = await one<{ n: number }>(`SELECT COALESCE(MAX(attempt_no),0)+1 AS n FROM fulfillment_attempts WHERE fulfillment_id = $1`, [f!.fulfillment_id], db);
  await q(`INSERT INTO fulfillment_attempts (fulfillment_id, attempt_no, started_at, outcome, recorded_by) VALUES ($1,$2,now(),'in_transit',$3)`, [f!.fulfillment_id, n!.n, by], db);
}
export function closeLatestAttempt(db: Db, orderId: number, outcome: "delivered" | "failed", reason: string | null) {
  return q(`UPDATE fulfillment_attempts SET ended_at = now(), outcome = $2, failure_reason = $3
             WHERE attempt_id = (SELECT a.attempt_id FROM fulfillment_attempts a JOIN order_fulfillments f ON f.fulfillment_id = a.fulfillment_id
                                  WHERE f.order_id = $1 ORDER BY a.attempt_no DESC LIMIT 1)`, [orderId, outcome, reason], db);
}

// ---------- Cancellations ----------
export function insertCancellation(db: Db, orderId: number, userId: number, reason: string) {
  return one<{ cancellation_id: number }>(`INSERT INTO cancellation_requests (order_id, requested_by, reason) VALUES ($1,$2,$3) RETURNING cancellation_id`, [orderId, userId, reason], db);
}
export function listCancellations(status: string) {
  const sql = `SELECT cr.*, o.order_number, o.channel, o.status AS order_status, o.billing_name, t.total, p.status AS payment_status
                 FROM cancellation_requests cr JOIN sales_orders o ON o.order_id = cr.order_id JOIN order_totals t ON t.order_id = o.order_id
                 LEFT JOIN LATERAL (SELECT status FROM payments WHERE order_id = o.order_id ORDER BY payment_id DESC LIMIT 1) p ON true`;
  return status === "all" ? q(`${sql} ORDER BY cr.requested_at DESC`) : q(`${sql} WHERE cr.status = $1 ORDER BY cr.requested_at DESC`, [status]);
}
export function getCancellation(id: number) {
  return one(`SELECT * FROM cancellation_requests WHERE cancellation_id = $1`, [id]);
}
export function lockCancellation(db: Db, id: number) {
  return one(`SELECT cr.*, o.status AS order_status, o.order_number, o.user_id FROM cancellation_requests cr JOIN sales_orders o ON o.order_id = cr.order_id
               WHERE cancellation_id = $1 FOR UPDATE OF cr`, [id], db);
}
export function reviewCancellation(db: Db, id: number, decision: string, by: number, reason: string) {
  return q(`UPDATE cancellation_requests SET status=$2, reviewed_by=$3, reviewed_at=now(), review_reason=$4 WHERE cancellation_id=$1`, [id, decision, by, reason], db);
}
export async function pendingCancellationCount() {
  return (await one<{ n: number }>(`SELECT COUNT(*)::int AS n FROM cancellation_requests WHERE status = 'pending'`))!.n;
}

/** Orders received per day for the last `days` days, split by channel (Purchasing dashboard chart). */
export function dailyOrdersByChannel(days: number) {
  return q(`WITH d AS (SELECT generate_series(CURRENT_DATE - ($1::int - 1), CURRENT_DATE, interval '1 day')::date AS day)
            SELECT to_char(d.day, 'Mon DD') AS label,
                   COUNT(o.order_id) FILTER (WHERE o.channel = 'B2C')::int AS b2c,
                   COUNT(o.order_id) FILTER (WHERE o.channel = 'B2B')::int AS b2b
              FROM d LEFT JOIN sales_orders o ON o.submitted_at::date = d.day
             GROUP BY d.day ORDER BY d.day`, [days]);
}
