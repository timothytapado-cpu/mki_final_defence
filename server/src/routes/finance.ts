import { Router } from "express";
import { z } from "zod";
import { q, one, tx, nextNumber } from "../lib/db.js";
import { bad, notFound } from "../lib/http.js";
import { audit, notify } from "../lib/audit.js";
import { requirePerm } from "../middleware/auth.js";
import { maybeComplete } from "../lib/orders.js";
import path from "node:path";
import { UPLOAD_DIR } from "./auth.js";

/**
 * Finance Department: payment verification, collections and financial records.
 * Order contents, quantities and inventory are read-only here.
 */
export const financeRouter = Router();
financeRouter.use(requirePerm("payments.view"));

const PAYMENTS = `
  SELECT p.payment_id, p.payment_number, p.amount, p.status, p.external_reference, (p.proof_object_key IS NOT NULL) AS has_proof, p.received_at, p.confirmed_at, p.created_at, p.updated_at,
         pm.code AS method_code, pm.name AS method_name, o.order_id, o.order_number, o.channel, o.status AS order_status,
         o.billing_name, o.payment_policy, o.credit_due_on, o.submitted_at, t.total AS order_total,
         r.receipt_number, r.status AS receipt_status
    FROM payments p JOIN payment_methods pm ON pm.method_id = p.method_id
    JOIN sales_orders o ON o.order_id = p.order_id JOIN order_totals t ON t.order_id = o.order_id
    LEFT JOIN receipts r ON r.payment_id = p.payment_id`;

financeRouter.get("/dashboard", async (_req, res) => {
  const k = await one(`
    SELECT COUNT(*) FILTER (WHERE p.status = 'pending')::int AS pending_verification,
           COALESCE(SUM(p.amount) FILTER (WHERE p.status = 'verified' AND p.confirmed_at::date = CURRENT_DATE),0) AS verified_today,
           COALESCE(SUM(p.amount) FILTER (WHERE p.status = 'verified' AND date_trunc('month',p.confirmed_at) = date_trunc('month',now())),0) AS verified_month,
           COALESCE(SUM(p.amount) FILTER (WHERE p.status IN ('awaiting','pending') AND o.status <> 'cancelled'),0) AS outstanding,
           COUNT(*) FILTER (WHERE pm.code = 'COD' AND p.status = 'awaiting' AND o.status = 'delivered')::int AS cod_to_reconcile,
           COUNT(*) FILTER (WHERE o.channel='B2B' AND p.status IN ('awaiting','pending') AND o.credit_due_on < CURRENT_DATE AND o.status <> 'cancelled')::int AS overdue_b2b
      FROM payments p JOIN sales_orders o ON o.order_id = p.order_id JOIN payment_methods pm ON pm.method_id = p.method_id`);
  const queue = await q(`${PAYMENTS} WHERE p.status = 'pending' OR (p.status='awaiting' AND o.status='delivered') ORDER BY p.created_at LIMIT 6`);
  const byMethod = await q(`SELECT pm.name, COALESCE(SUM(p.amount),0) AS amount, COUNT(*)::int AS n FROM payments p JOIN payment_methods pm ON pm.method_id = p.method_id
                             WHERE p.status = 'verified' AND date_trunc('month',p.confirmed_at) = date_trunc('month',now()) GROUP BY pm.name ORDER BY amount DESC`);
  res.json({ kpis: k, queue, byMethod });
});

financeRouter.get("/payments", async (req, res) => {
  const f = z.object({
    channel: z.enum(["B2B", "B2C"]).optional(), status: z.string().optional(), method: z.string().optional(),
    search: z.string().optional(), queue: z.coerce.boolean().optional(),
  }).parse(req.query);
  const params: unknown[] = [];
  const conds: string[] = [];
  if (f.queue) conds.push(`(p.status = 'pending' OR (p.status = 'awaiting' AND o.status IN ('delivered')))`);
  if (f.channel) { params.push(f.channel); conds.push(`o.channel = $${params.length}`); }
  if (f.status && f.status !== "all") { params.push(f.status); conds.push(`p.status = $${params.length}`); }
  if (f.method && f.method !== "all") { params.push(f.method); conds.push(`pm.code = $${params.length}`); }
  if (f.search) { params.push(`%${f.search}%`); conds.push(`(p.payment_number ILIKE $${params.length} OR o.order_number ILIKE $${params.length} OR p.external_reference ILIKE $${params.length} OR o.billing_name ILIKE $${params.length})`); }
  res.json(await q(`${PAYMENTS} ${conds.length ? "WHERE " + conds.join(" AND ") : ""} ORDER BY p.created_at DESC LIMIT 300`, params));
});

financeRouter.get("/payments/:id", async (req, res) => {
  const p = await one(`${PAYMENTS} WHERE p.payment_id = $1`, [Number(req.params.id)]);
  if (!p) throw notFound();
  const [history, items, refunds] = await Promise.all([
    q(`SELECT h.*, r.name AS changed_by_role FROM payment_status_history h LEFT JOIN users u ON u.user_id = h.changed_by LEFT JOIN roles r ON r.role_id = u.role_id
        WHERE payment_id = $1 ORDER BY created_at, history_id`, [p.payment_id]),
    q(`SELECT item_name_snapshot, sku_snapshot, unit_snapshot, quantity, unit_price, unit_discount FROM sales_order_items WHERE order_id = $1`, [p.order_id]),
    q(`SELECT * FROM refunds WHERE payment_id = $1 ORDER BY created_at`, [p.payment_id]),
  ]);
  res.json({ payment: p, history, items, refunds });
});

financeRouter.get("/payments/:id/proof", async (req, res) => {
  const p = await one(`SELECT proof_object_key FROM payments WHERE payment_id = $1`, [Number(req.params.id)]);
  if (!p?.proof_object_key) throw notFound("No proof uploaded");
  res.sendFile(path.join(UPLOAD_DIR, path.basename(p.proof_object_key)));
});

async function changePayment(c: any, req: any, paymentId: number, to: string, reason: string) {
  const p = await one(`SELECT p.*, o.order_number, o.user_id, o.status AS order_status FROM payments p JOIN sales_orders o ON o.order_id = p.order_id
                        WHERE payment_id = $1 FOR UPDATE OF p`, [paymentId], c);
  if (!p) throw notFound();
  await q(`UPDATE payments SET status = $2::text, updated_at = now(),
             confirmed_by = CASE WHEN $2::text = 'verified' THEN $3 ELSE confirmed_by END,
             confirmed_at = CASE WHEN $2::text = 'verified' THEN now() ELSE confirmed_at END,
             received_at = CASE WHEN $2::text = 'verified' THEN COALESCE(received_at, now()) ELSE received_at END
           WHERE payment_id = $1`, [paymentId, to, req.user.id], c);
  await q(`INSERT INTO payment_status_history (payment_id, from_status, to_status, reason, changed_by) VALUES ($1,$2,$3,$4,$5)`,
    [paymentId, p.status, to, reason, req.user.id], c);
  await audit(req, `payment.${to}`, { name: "payments", key: p.payment_number }, { from: p.status, to, reason, order: p.order_number }, "success", c);
  return p;
}

financeRouter.post("/payments/:id/verify", requirePerm("payments.verify"), async (req, res) => {
  const b = z.object({ amountReceived: z.number().positive(), reference: z.string().max(200).optional(), note: z.string().max(500).optional() }).parse(req.body);
  const id = Number(req.params.id);
  const receipt = await tx(async (c) => {
    const cur = await one(`SELECT p.status, p.amount, pm.code, o.status AS order_status FROM payments p JOIN payment_methods pm ON pm.method_id = p.method_id
                            JOIN sales_orders o ON o.order_id = p.order_id WHERE payment_id = $1`, [id], c);
    if (!cur) throw notFound();
    if (!["pending", "awaiting"].includes(cur.status)) throw bad(`A ${cur.status} payment cannot be verified`);
    if (cur.order_status === "cancelled") throw bad("This order was cancelled");
    if (["COD", "CASH_AFTER_DELIVERY", "CHEQUE_AFTER_DELIVERY"].includes(cur.code) && !["delivered", "completed"].includes(cur.order_status)) {
      throw bad("Collect-on-delivery payments are verified after the order is delivered");
    }
    if (Math.abs(b.amountReceived - cur.amount) > 0.009) throw bad(`Amount received must match the amount due (₱${cur.amount.toFixed(2)})`);
    if (b.reference) await q(`UPDATE payments SET external_reference = $2 WHERE payment_id = $1`, [id, b.reference], c);
    const p = await changePayment(c, req, id, "verified", b.note || "Payment verified by Finance");
    const receiptNumber = await nextNumber(c, "receipts", "receipt_number", "OR");
    await q(`INSERT INTO receipts (payment_id, receipt_number) VALUES ($1,$2)`, [id, receiptNumber], c);
    await maybeComplete(c, req, p.order_id);
    await notify(c, p.user_id, `Payment for ${p.order_number} verified`, `Official receipt ${receiptNumber} is ready to download.`, `/orders/${p.order_id}`);
    return receiptNumber;
  });
  res.json({ ok: true, receiptNumber: receipt });
});

financeRouter.post("/payments/:id/reject", requirePerm("payments.verify"), async (req, res) => {
  const { reason } = z.object({ reason: z.string().trim().min(5, "Give the customer a clear reason") }).parse(req.body);
  await tx(async (c) => {
    const cur = await one(`SELECT status FROM payments WHERE payment_id = $1`, [Number(req.params.id)], c);
    if (!cur) throw notFound();
    if (cur.status !== "pending") throw bad("Only payments pending verification can be rejected");
    const p = await changePayment(c, req, Number(req.params.id), "rejected", reason);
    await notify(c, p.user_id, `Payment for ${p.order_number} could not be verified`, reason, `/orders/${p.order_id}`);
  });
  res.json({ ok: true });
});

/** Void / reverse a verified payment. Always requires a reason, which is kept in the audit log. */
financeRouter.post("/payments/:id/void", requirePerm("payments.void"), async (req, res) => {
  const { reason } = z.object({ reason: z.string().trim().min(10, "Explain the reversal (at least 10 characters)") }).parse(req.body);
  await tx(async (c) => {
    const cur = await one(`SELECT p.status, o.status AS order_status FROM payments p JOIN sales_orders o ON o.order_id = p.order_id WHERE payment_id = $1`, [Number(req.params.id)], c);
    if (!cur) throw notFound();
    if (cur.status !== "verified") throw bad("Only verified payments can be voided");
    const p = await changePayment(c, req, Number(req.params.id), "voided", reason);
    await q(`UPDATE receipts SET status = 'voided', voided_at = now(), void_reason = $2 WHERE payment_id = $1`, [p.payment_id, reason], c);
    if (cur.order_status === "completed") {
      await q(`UPDATE sales_orders SET status = 'delivered', updated_at = now() WHERE order_id = $1`, [p.order_id], c);
      await q(`INSERT INTO order_status_history (order_id, from_status, to_status, reason, changed_by) VALUES ($1,'completed','delivered',$2,$3)`,
        [p.order_id, `Payment voided: ${reason}`, req.user!.id], c);
    }
    // Open a fresh payment record so the balance can be collected again.
    if (cur.order_status !== "cancelled") {
      const n = await nextNumber(c, "payments", "payment_number", "TXN");
      await q(`INSERT INTO payments (order_id, method_id, payment_number, amount, status, recorded_by) VALUES ($1,$2,$3,$4,'awaiting',$5)`,
        [p.order_id, p.method_id, n, p.amount, req.user!.id], c);
    }
  });
  res.json({ ok: true });
});

financeRouter.post("/refunds/:id/complete", requirePerm("payments.void"), async (req, res) => {
  const r = await one(`UPDATE refunds SET status = 'completed', updated_at = now() WHERE refund_id = $1 AND status = 'pending' RETURNING *`, [Number(req.params.id)]);
  if (!r) throw bad("Refund not found or already completed");
  await audit(req, "refund.completed", { name: "refunds", key: r.refund_id }, { amount: r.amount });
  res.json({ ok: true });
});

financeRouter.get("/cod", async (_req, res) => {
  res.json(await q(`${PAYMENTS} WHERE pm.code IN ('COD','CASH_AFTER_DELIVERY','CHEQUE_AFTER_DELIVERY') ORDER BY (p.status = 'awaiting' AND o.status = 'delivered') DESC, p.created_at DESC LIMIT 300`));
});

financeRouter.get("/outstanding", async (_req, res) => {
  const rows = await q(`${PAYMENTS} WHERE p.status IN ('awaiting','pending','rejected') AND o.status NOT IN ('cancelled')
                          AND NOT EXISTS (SELECT 1 FROM payments p2 WHERE p2.order_id = p.order_id AND p2.payment_id > p.payment_id)
                        ORDER BY o.credit_due_on NULLS LAST, o.submitted_at`);
  const byPartner = await q(`
    SELECT o.billing_name, o.channel, COUNT(*)::int AS orders, SUM(p.amount) AS balance,
           COUNT(*) FILTER (WHERE o.credit_due_on < CURRENT_DATE)::int AS overdue
      FROM payments p JOIN sales_orders o ON o.order_id = p.order_id
     WHERE p.status IN ('awaiting','pending','rejected') AND o.status <> 'cancelled'
       AND NOT EXISTS (SELECT 1 FROM payments p2 WHERE p2.order_id = p.order_id AND p2.payment_id > p.payment_id)
     GROUP BY o.billing_name, o.channel ORDER BY balance DESC`);
  res.json({ rows, byPartner });
});

financeRouter.get("/reversals", async (_req, res) => {
  res.json({
    voided: await q(`${PAYMENTS} WHERE p.status = 'voided' AND EXISTS (SELECT 1 FROM payment_status_history h WHERE h.payment_id = p.payment_id AND h.from_status = 'verified') ORDER BY p.updated_at DESC`),
    refunds: await q(`SELECT rf.*, p.payment_number, o.order_number, o.channel FROM refunds rf JOIN payments p ON p.payment_id = rf.payment_id JOIN sales_orders o ON o.order_id = p.order_id ORDER BY rf.created_at DESC`),
  });
});

financeRouter.get("/reports", requirePerm("finance.reports"), async (req, res) => {
  const f = z.object({ from: z.string().default(`${new Date().getFullYear()}-01-01`), to: z.string().default(new Date().toISOString().slice(0, 10)) }).parse(req.query);
  const range = [f.from, f.to];
  const [summary, byChannel, byMethod, monthly] = await Promise.all([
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
  ]);
  await audit(req, "report.generated", { name: "finance_report" }, f);
  res.json({ range: f, summary, byChannel, byMethod, monthly });
});
