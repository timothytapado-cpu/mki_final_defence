/** Finance module: payment_methods, payments, payment_status_history, receipts, invoices, refunds. */
import { q, one, type Db } from "../data/db.js";

export const COLLECT_ON_DELIVERY = ["COD", "CASH_AFTER_DELIVERY", "CHEQUE_AFTER_DELIVERY"];

// ---------- Payment methods ----------
export function activeMethodsFor(channel: string) {
  return q(`SELECT method_id, code, name FROM payment_methods WHERE is_active AND channel IN ($1,'BOTH') ORDER BY method_id`, [channel]);
}
export function findActiveMethod(db: Db, code: string) {
  return one(`SELECT * FROM payment_methods WHERE code = $1 AND is_active`, [code], db);
}
export function listMethods() {
  return q(`SELECT pm.*, (SELECT COUNT(*)::int FROM payments p WHERE p.method_id = pm.method_id) AS payment_count FROM payment_methods pm ORDER BY method_id`);
}
export function getMethod(id: number) {
  return one(`SELECT * FROM payment_methods WHERE method_id = $1`, [id]);
}
export function updateMethod(id: number, name: string, isActive: boolean) {
  return q(`UPDATE payment_methods SET name = $2, is_active = $3 WHERE method_id = $1`, [id, name, isActive]);
}

// ---------- Payments ----------
export async function insertPayment(db: Db, p: { orderId: number; methodId: number; number: string; amount: number; reference?: string | null; proofKey?: string | null; status: string; by: number; at?: Date }) {
  const r = await one<{ payment_id: number }>(
    `INSERT INTO payments (order_id, method_id, payment_number, amount, external_reference, proof_object_key, status, recorded_by, created_at, updated_at)
     VALUES ($1,$2,$3,$4,$5,$6,$7,$8,COALESCE($9, now()),COALESCE($9, now())) RETURNING payment_id`,
    [p.orderId, p.methodId, p.number, p.amount, p.reference ?? null, p.proofKey ?? null, p.status, p.by, p.at ?? null], db);
  return r!.payment_id;
}
export function insertPaymentHistory(db: Db, h: { paymentId: number; from: string | null; to: string; reason: string; by: number | null; gatewayEventId?: number | null; at?: Date }) {
  return q(`INSERT INTO payment_status_history (payment_id, from_status, to_status, reason, changed_by, gateway_event_id, created_at)
            VALUES ($1,$2,$3,$4,$5,$6,COALESCE($7, now()))`,
    [h.paymentId, h.from, h.to, h.reason, h.by, h.gatewayEventId ?? null, h.at ?? null], db);
}
export function lockPayment(db: Db, paymentId: number) {
  return one(`SELECT p.*, pm.code AS method_code, o.order_number, o.user_id, o.status AS order_status FROM payments p
                JOIN payment_methods pm ON pm.method_id = p.method_id JOIN sales_orders o ON o.order_id = p.order_id
               WHERE payment_id = $1 FOR UPDATE OF p`, [paymentId], db);
}
export function setPaymentStatus(db: Db, paymentId: number, to: string, by: number | null) {
  return q(`UPDATE payments SET status = $2::text, updated_at = now(),
              confirmed_by = CASE WHEN $2::text = 'verified' THEN $3 ELSE confirmed_by END,
              confirmed_at = CASE WHEN $2::text = 'verified' THEN now() ELSE confirmed_at END,
              received_at = CASE WHEN $2::text = 'verified' THEN COALESCE(received_at, now()) ELSE received_at END
            WHERE payment_id = $1`, [paymentId, to, by], db);
}
export function setPaymentReference(db: Db, paymentId: number, reference: string) {
  return q(`UPDATE payments SET external_reference = $2 WHERE payment_id = $1`, [paymentId, reference], db);
}
export function latestPaymentForOrder(db: Db, orderId: number) {
  return one(`SELECT payment_id, status, amount FROM payments WHERE order_id = $1 ORDER BY payment_id DESC LIMIT 1`, [orderId], db);
}
export function hasVerifiedPayment(db: Db, orderId: number) {
  return one(`SELECT 1 FROM payments WHERE order_id = $1 AND status = 'verified'`, [orderId], db);
}
export function proofKey(paymentId: number) {
  return one<{ proof_object_key: string | null }>(`SELECT proof_object_key FROM payments WHERE payment_id = $1`, [paymentId]);
}

/** Finance list view. Order data is joined read-only for context. */
const PAYMENTS = `
  SELECT p.payment_id, p.payment_number, p.amount, p.status, p.external_reference, (p.proof_object_key IS NOT NULL) AS has_proof, p.received_at, p.confirmed_at, p.created_at, p.updated_at,
         pm.code AS method_code, pm.name AS method_name, o.order_id, o.order_number, o.channel, o.status AS order_status,
         o.billing_name, o.payment_policy, o.credit_due_on, o.submitted_at, t.total AS order_total,
         r.receipt_number, r.status AS receipt_status, gt.provider_status AS gateway_status
    FROM payments p JOIN payment_methods pm ON pm.method_id = p.method_id
    JOIN sales_orders o ON o.order_id = p.order_id JOIN order_totals t ON t.order_id = o.order_id
    LEFT JOIN receipts r ON r.payment_id = p.payment_id
    LEFT JOIN gateway_transactions gt ON gt.payment_id = p.payment_id`;

export function listPayments(f: { channel?: string; status?: string; method?: string; search?: string; queue?: boolean }) {
  const params: unknown[] = [];
  const conds: string[] = [];
  if (f.queue) conds.push(`(p.status = 'pending' OR (p.status = 'awaiting' AND o.status IN ('delivered')))`);
  if (f.channel) { params.push(f.channel); conds.push(`o.channel = $${params.length}`); }
  if (f.status && f.status !== "all") { params.push(f.status); conds.push(`p.status = $${params.length}`); }
  if (f.method && f.method !== "all") { params.push(f.method); conds.push(`pm.code = $${params.length}`); }
  if (f.search) { params.push(`%${f.search}%`); conds.push(`(p.payment_number ILIKE $${params.length} OR o.order_number ILIKE $${params.length} OR p.external_reference ILIKE $${params.length} OR o.billing_name ILIKE $${params.length})`); }
  return q(`${PAYMENTS} ${conds.length ? "WHERE " + conds.join(" AND ") : ""} ORDER BY p.created_at DESC LIMIT 300`, params);
}
export function verificationQueue(limit: number) {
  return q(`${PAYMENTS} WHERE p.status = 'pending' OR (p.status='awaiting' AND o.status='delivered') ORDER BY p.created_at LIMIT $1`, [limit]);
}
export function getPayment(id: number) {
  return one(`${PAYMENTS} WHERE p.payment_id = $1`, [id]);
}
export function paymentHistory(paymentId: number) {
  return q(`SELECT h.*, r.name AS changed_by_role FROM payment_status_history h LEFT JOIN users u ON u.user_id = h.changed_by LEFT JOIN roles r ON r.role_id = u.role_id
             WHERE payment_id = $1 ORDER BY created_at, history_id`, [paymentId]);
}
export function orderLinesReadOnly(orderId: number) {
  return q(`SELECT item_name_snapshot, sku_snapshot, unit_snapshot, quantity, unit_price, unit_discount FROM sales_order_items WHERE order_id = $1`, [orderId]);
}
export function collectOnDeliveryPayments() {
  return q(`${PAYMENTS} WHERE pm.code = ANY($1) ORDER BY (p.status = 'awaiting' AND o.status = 'delivered') DESC, p.created_at DESC LIMIT 300`, [COLLECT_ON_DELIVERY]);
}
export function outstanding() {
  const latest = `NOT EXISTS (SELECT 1 FROM payments p2 WHERE p2.order_id = p.order_id AND p2.payment_id > p.payment_id)`;
  return Promise.all([
    q(`${PAYMENTS} WHERE p.status IN ('awaiting','pending','rejected') AND o.status NOT IN ('cancelled') AND ${latest} ORDER BY o.credit_due_on NULLS LAST, o.submitted_at`),
    q(`SELECT o.billing_name, o.channel, COUNT(*)::int AS orders, SUM(p.amount) AS balance, COUNT(*) FILTER (WHERE o.credit_due_on < CURRENT_DATE)::int AS overdue
         FROM payments p JOIN sales_orders o ON o.order_id = p.order_id
        WHERE p.status IN ('awaiting','pending','rejected') AND o.status <> 'cancelled' AND ${latest}
        GROUP BY o.billing_name, o.channel ORDER BY balance DESC`),
  ]).then(([rows, byPartner]) => ({ rows, byPartner }));
}
export function voidedAfterVerification() {
  return q(`${PAYMENTS} WHERE p.status = 'voided' AND EXISTS (SELECT 1 FROM payment_status_history h WHERE h.payment_id = p.payment_id AND h.from_status = 'verified') ORDER BY p.updated_at DESC`);
}
export function ownPayments(userId: number) {
  return q(`SELECT p.payment_id, p.payment_number, p.amount, p.status, p.external_reference, p.confirmed_at, p.created_at,
                   pm.name AS method_name, o.order_id, o.order_number, r.receipt_number
              FROM payments p JOIN sales_orders o ON o.order_id = p.order_id JOIN payment_methods pm ON pm.method_id = p.method_id
              LEFT JOIN receipts r ON r.payment_id = p.payment_id AND r.status = 'issued'
             WHERE o.user_id = $1 ORDER BY p.created_at DESC`, [userId]);
}

export function financeKpis() {
  return one(`
    SELECT COUNT(*) FILTER (WHERE p.status = 'pending')::int AS pending_verification,
           COALESCE(SUM(p.amount) FILTER (WHERE p.status = 'verified' AND p.confirmed_at::date = CURRENT_DATE),0) AS verified_today,
           COALESCE(SUM(p.amount) FILTER (WHERE p.status = 'verified' AND date_trunc('month',p.confirmed_at) = date_trunc('month',now())),0) AS verified_month,
           COALESCE(SUM(p.amount) FILTER (WHERE p.status IN ('awaiting','pending') AND o.status <> 'cancelled'),0) AS outstanding,
           COUNT(*) FILTER (WHERE pm.code = 'COD' AND p.status = 'awaiting' AND o.status = 'delivered')::int AS cod_to_reconcile,
           COUNT(*) FILTER (WHERE o.channel='B2B' AND p.status IN ('awaiting','pending') AND o.credit_due_on < CURRENT_DATE AND o.status <> 'cancelled')::int AS overdue_b2b
      FROM payments p JOIN sales_orders o ON o.order_id = p.order_id JOIN payment_methods pm ON pm.method_id = p.method_id`);
}
export function collectedThisMonthByMethod() {
  return q(`SELECT pm.name, COALESCE(SUM(p.amount),0) AS amount, COUNT(*)::int AS n FROM payments p JOIN payment_methods pm ON pm.method_id = p.method_id
             WHERE p.status = 'verified' AND date_trunc('month',p.confirmed_at) = date_trunc('month',now()) GROUP BY pm.name ORDER BY amount DESC`);
}
export function financialReport(from: string, to: string) {
  const range = [from, to];
  return Promise.all([
    one(`SELECT COALESCE(SUM(amount) FILTER (WHERE status='verified'),0) AS collected, COUNT(*) FILTER (WHERE status='verified')::int AS verified_count,
                COALESCE(SUM(amount) FILTER (WHERE status IN ('awaiting','pending')),0) AS uncollected,
                COALESCE(SUM(amount) FILTER (WHERE status='voided'),0) AS voided, COUNT(*) FILTER (WHERE status='rejected')::int AS rejected_count
           FROM payments WHERE created_at::date BETWEEN $1 AND $2`, range),
    q(`SELECT o.channel, COALESCE(SUM(p.amount),0) AS collected, COUNT(*)::int AS n FROM payments p JOIN sales_orders o ON o.order_id = p.order_id
        WHERE p.status='verified' AND p.confirmed_at::date BETWEEN $1 AND $2 GROUP BY o.channel ORDER BY o.channel`, range),
    q(`SELECT pm.name, COALESCE(SUM(p.amount),0) AS collected, COUNT(*)::int AS n FROM payments p JOIN payment_methods pm ON pm.method_id = p.method_id
        WHERE p.status='verified' AND p.confirmed_at::date BETWEEN $1 AND $2 GROUP BY pm.name ORDER BY collected DESC`, range),
    q(`SELECT to_char(date_trunc('month', p.confirmed_at),'Mon YYYY') AS month, date_trunc('month', p.confirmed_at) AS m,
              SUM(p.amount) FILTER (WHERE o.channel='B2C') AS b2c, SUM(p.amount) FILTER (WHERE o.channel='B2B') AS b2b
         FROM payments p JOIN sales_orders o ON o.order_id = p.order_id
        WHERE p.status='verified' AND p.confirmed_at::date BETWEEN $1 AND $2 GROUP BY 1,2 ORDER BY 2`, range),
  ]).then(([summary, byChannel, byMethod, monthly]) => ({ summary, byChannel, byMethod, monthly }));
}

// ---------- Receipts, invoices, refunds ----------
export function insertReceipt(db: Db, paymentId: number, number: string) {
  return q(`INSERT INTO receipts (payment_id, receipt_number) VALUES ($1,$2)`, [paymentId, number], db);
}
export function voidReceipt(db: Db, paymentId: number, reason: string) {
  return q(`UPDATE receipts SET status = 'voided', voided_at = now(), void_reason = $2 WHERE payment_id = $1`, [paymentId, reason], db);
}
export function insertDeliveryInvoice(db: Db, orderId: number, orderNumber: string) {
  return q(`INSERT INTO invoices (order_id, invoice_number) VALUES ($1, 'DR-' || $2) ON CONFLICT (order_id) DO NOTHING`, [orderId, orderNumber], db);
}
export function insertRefund(db: Db, r: { paymentId: number; cancellationId: number | null; amount: number; reason: string; by: number }) {
  return q(`INSERT INTO refunds (payment_id, cancellation_id, amount, status, reason, recorded_by) VALUES ($1,$2,$3,'pending',$4,$5)`,
    [r.paymentId, r.cancellationId, r.amount, r.reason, r.by], db);
}
export function completeRefund(id: number) {
  return one(`UPDATE refunds SET status = 'completed', updated_at = now() WHERE refund_id = $1 AND status = 'pending' RETURNING *`, [id]);
}
export function refundsForPayment(paymentId: number) {
  return q(`SELECT * FROM refunds WHERE payment_id = $1 ORDER BY created_at`, [paymentId]);
}
export function listRefunds() {
  return q(`SELECT rf.*, p.payment_number, o.order_number, o.channel FROM refunds rf JOIN payments p ON p.payment_id = rf.payment_id JOIN sales_orders o ON o.order_id = p.order_id ORDER BY rf.created_at DESC`);
}

/** Verified collections per month for the last `months` months, split by channel (Finance dashboard chart). */
export function monthlyCollections(months: number) {
  return q(`WITH m AS (SELECT generate_series(date_trunc('month', now()) - make_interval(months => $1::int - 1), date_trunc('month', now()), interval '1 month') AS month)
            SELECT to_char(m.month, 'Mon YYYY') AS label,
                   COALESCE(SUM(p.amount) FILTER (WHERE o.channel = 'B2C'), 0)::float AS b2c,
                   COALESCE(SUM(p.amount) FILTER (WHERE o.channel = 'B2B'), 0)::float AS b2b
              FROM m
              LEFT JOIN payments p ON p.status = 'verified' AND date_trunc('month', p.confirmed_at) = m.month
              LEFT JOIN sales_orders o ON o.order_id = p.order_id
             GROUP BY m.month ORDER BY m.month`, [months]);
}
