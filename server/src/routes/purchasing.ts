import { Router } from "express";
import { z } from "zod";
import { q, one, tx } from "../lib/db.js";
import { bad, notFound } from "../lib/http.js";
import { audit, notify } from "../lib/audit.js";
import { requirePerm } from "../middleware/auth.js";
import { PURCHASING_TRANSITIONS, restoreStock, setOrderStatus, maybeComplete } from "../lib/orders.js";
import { orderDetail } from "./shop.js";

/**
 * Purchasing Department: order processing, fulfillment, cancellations and inventory.
 * Payment information is read-only here; Purchasing can never verify payments.
 */
export const purchasingRouter = Router();
purchasingRouter.use(requirePerm("orders.view_all"));

const ORDERS = `
  SELECT o.order_id, o.order_number, o.channel, o.status, o.payment_policy, o.submitted_at, o.billing_name,
         t.total, p.status AS payment_status, pm.name AS payment_method,
         (SELECT COALESCE(SUM(i.quantity),0) FROM sales_order_items i WHERE i.order_id = o.order_id) AS units,
         (SELECT COUNT(*)::int FROM sales_order_items i WHERE i.order_id = o.order_id) AS line_count,
         f.delivery_address
    FROM sales_orders o JOIN order_totals t ON t.order_id = o.order_id
    LEFT JOIN order_fulfillments f ON f.order_id = o.order_id
    LEFT JOIN LATERAL (SELECT * FROM payments WHERE order_id = o.order_id ORDER BY payment_id DESC LIMIT 1) p ON true
    LEFT JOIN payment_methods pm ON pm.method_id = p.method_id`;

purchasingRouter.get("/dashboard", async (_req, res) => {
  const counts = await one(`
    SELECT COUNT(*) FILTER (WHERE status = 'pending')::int AS incoming,
           COUNT(*) FILTER (WHERE status = 'pending' AND channel = 'B2C')::int AS incoming_b2c,
           COUNT(*) FILTER (WHERE status = 'pending' AND channel = 'B2B')::int AS incoming_b2b,
           COUNT(*) FILTER (WHERE status = 'confirmed')::int AS confirmed,
           COUNT(*) FILTER (WHERE status = 'preparing')::int AS preparing,
           COUNT(*) FILTER (WHERE status = 'dispatched')::int AS dispatched,
           COUNT(*) FILTER (WHERE status = 'failed_delivery')::int AS failed
      FROM sales_orders`);
  const cancellations = await one(`SELECT COUNT(*)::int AS n FROM cancellation_requests WHERE status = 'pending'`);
  const low = await one(`
    SELECT (SELECT COUNT(*)::int FROM finished_product_inventory WHERE stock_quantity <= low_stock_threshold) AS finished,
           (SELECT COUNT(*)::int FROM raw_material_inventory WHERE stock_quantity <= low_stock_threshold) AS raw`);
  const recent = await q(`${ORDERS} WHERE o.status IN ('pending','confirmed','preparing') ORDER BY o.submitted_at DESC LIMIT 6`);
  res.json({ counts, cancellations: cancellations.n, low, recent });
});

purchasingRouter.get("/orders", async (req, res) => {
  const f = z.object({ channel: z.enum(["B2B", "B2C"]).optional(), status: z.string().optional(), search: z.string().optional() }).parse(req.query);
  const params: unknown[] = [];
  const conds: string[] = [];
  if (f.channel) { params.push(f.channel); conds.push(`o.channel = $${params.length}`); }
  if (f.status === "open") conds.push(`o.status NOT IN ('completed','cancelled')`);
  else if (f.status && f.status !== "all") { params.push(f.status); conds.push(`o.status = $${params.length}`); }
  if (f.search) { params.push(`%${f.search}%`); conds.push(`(o.order_number ILIKE $${params.length} OR o.billing_name ILIKE $${params.length})`); }
  res.json(await q(`${ORDERS} ${conds.length ? "WHERE " + conds.join(" AND ") : ""} ORDER BY o.submitted_at DESC LIMIT 300`, params));
});

purchasingRouter.get("/orders/:id", async (req, res) => {
  const d = await orderDetail(Number(req.params.id));
  // Purchasing sees payment status read-only; strip anything Finance-only.
  res.json({ ...d, payments: d.payments.map((p: any) => ({ payment_number: p.payment_number, method_name: p.method_name, status: p.status, amount: p.amount })),
    allowedTransitions: PURCHASING_TRANSITIONS[d.status] ?? [] });
});

purchasingRouter.post("/orders/:id/status", requirePerm("orders.process"), async (req, res) => {
  const b = z.object({ to: z.string(), reason: z.string().max(500).optional() }).parse(req.body);
  const orderId = Number(req.params.id);
  await tx(async (c) => {
    const o = await one(`SELECT o.*, p.status AS payment_status FROM sales_orders o
                           LEFT JOIN LATERAL (SELECT status FROM payments WHERE order_id = o.order_id ORDER BY payment_id DESC LIMIT 1) p ON true
                          WHERE o.order_id = $1 FOR UPDATE OF o`, [orderId], c);
    if (!o) throw notFound("Order not found");
    if (!(PURCHASING_TRANSITIONS[o.status] ?? []).includes(b.to)) throw bad(`An order that is ${o.status} cannot move to ${b.to}`);
    // Prepaid (e-wallet / e-bank) orders are dispatched only after Finance verifies the payment.
    if (b.to === "dispatched" && o.payment_policy === "prepaid" && o.payment_status !== "verified") {
      throw bad("Prepaid order: wait for Finance to verify the payment before dispatch");
    }
    // Goods from a failed delivery come back to the warehouse but stay reserved for this order until it is re-dispatched.
    if (b.to === "failed_delivery" && !b.reason) throw bad("Record why the delivery failed");
    if (b.to === "dispatched") {
      const f = await one(`SELECT fulfillment_id FROM order_fulfillments WHERE order_id = $1`, [orderId], c);
      const n = await one(`SELECT COALESCE(MAX(attempt_no),0)+1 AS n FROM fulfillment_attempts WHERE fulfillment_id = $1`, [f.fulfillment_id], c);
      await q(`INSERT INTO fulfillment_attempts (fulfillment_id, attempt_no, started_at, outcome, recorded_by) VALUES ($1,$2,now(),'in_transit',$3)`,
        [f.fulfillment_id, n.n, req.user!.id], c);
    }
    if (b.to === "delivered" || b.to === "failed_delivery") {
      await q(`UPDATE fulfillment_attempts SET ended_at = now(), outcome = $2, failure_reason = $3
                WHERE attempt_id = (SELECT a.attempt_id FROM fulfillment_attempts a JOIN order_fulfillments f ON f.fulfillment_id = a.fulfillment_id
                                     WHERE f.order_id = $1 ORDER BY a.attempt_no DESC LIMIT 1)`,
        [orderId, b.to === "delivered" ? "delivered" : "failed", b.reason ?? null], c);
    }
    await setOrderStatus(c, req, orderId, b.to, b.reason ?? null);
    if (b.to === "delivered") {
      await q(`INSERT INTO invoices (order_id, invoice_number) VALUES ($1, 'DR-' || $2) ON CONFLICT (order_id) DO NOTHING`, [orderId, o.order_number], c);
      await maybeComplete(c, req, orderId);
    }
  });
  res.json(await orderDetail(orderId));
});

// ---------- Cancellations (Purchasing approves; payment status is noted for Finance) ----------
purchasingRouter.get("/cancellations", async (req, res) => {
  const { status } = z.object({ status: z.enum(["pending", "approved", "rejected", "all"]).default("pending") }).parse(req.query);
  res.json(await q(
    `SELECT cr.*, o.order_number, o.channel, o.status AS order_status, o.billing_name, t.total, p.status AS payment_status
       FROM cancellation_requests cr JOIN sales_orders o ON o.order_id = cr.order_id JOIN order_totals t ON t.order_id = o.order_id
       LEFT JOIN LATERAL (SELECT status FROM payments WHERE order_id = o.order_id ORDER BY payment_id DESC LIMIT 1) p ON true
      ${status === "all" ? "" : "WHERE cr.status = $1"} ORDER BY cr.requested_at DESC`, status === "all" ? [] : [status]));
});

purchasingRouter.get("/cancellations/:id", async (req, res) => {
  const cr = await one(`SELECT * FROM cancellation_requests WHERE cancellation_id = $1`, [Number(req.params.id)]);
  if (!cr) throw notFound();
  res.json({ request: cr, order: await orderDetail(cr.order_id) });
});

purchasingRouter.post("/cancellations/:id/review", requirePerm("cancellations.review"), async (req, res) => {
  const b = z.object({ decision: z.enum(["approved", "rejected"]), reason: z.string().trim().min(3, "Add a short reason") }).parse(req.body);
  await tx(async (c) => {
    const cr = await one(`SELECT cr.*, o.status AS order_status, o.order_number, o.user_id FROM cancellation_requests cr JOIN sales_orders o ON o.order_id = cr.order_id
                           WHERE cancellation_id = $1 FOR UPDATE OF cr`, [Number(req.params.id)], c);
    if (!cr) throw notFound();
    if (cr.status !== "pending") throw bad("This request was already reviewed");
    await q(`UPDATE cancellation_requests SET status=$2, reviewed_by=$3, reviewed_at=now(), review_reason=$4 WHERE cancellation_id=$1`,
      [cr.cancellation_id, b.decision, req.user!.id, b.reason], c);
    if (b.decision === "approved") {
      if (!["pending", "confirmed", "preparing"].includes(cr.order_status)) throw bad("Order already dispatched; it can no longer be cancelled");
      await setOrderStatus(c, req, cr.order_id, "cancelled", `Cancellation approved: ${b.reason}`);
      await restoreStock(c, cr.order_id, "cancellation_restore", `Cancelled ${cr.order_number}`, req.user!.id);
      // Uncollected payments are closed. A verified payment stays for Finance to refund.
      const pay = await one(`SELECT payment_id, status, amount FROM payments WHERE order_id = $1 ORDER BY payment_id DESC LIMIT 1`, [cr.order_id], c);
      if (pay && ["awaiting", "pending"].includes(pay.status)) {
        await q(`UPDATE payments SET status='voided', updated_at=now() WHERE payment_id=$1`, [pay.payment_id], c);
        await q(`INSERT INTO payment_status_history (payment_id, from_status, to_status, reason, changed_by) VALUES ($1,$2,'voided','Order cancelled before payment',$3)`,
          [pay.payment_id, pay.status, req.user!.id], c);
      } else if (pay?.status === "verified") {
        await q(`INSERT INTO refunds (payment_id, cancellation_id, amount, status, reason, recorded_by) VALUES ($1,$2,$3,'pending','Order cancelled after payment',$4)`,
          [pay.payment_id, cr.cancellation_id, pay.amount, req.user!.id], c);
      }
    } else {
      await notify(c, cr.user_id, `Cancellation for ${cr.order_number} declined`, b.reason, `/orders/${cr.order_id}`);
    }
    await audit(req, `cancellation.${b.decision}`, { name: "cancellation_requests", key: cr.cancellation_id }, { order: cr.order_number, reason: b.reason }, "success", c);
  });
  res.json({ ok: true });
});

// ---------- Inventory (finished products and raw materials are separate ledgers) ----------
function invTable(kind: string) {
  if (kind === "finished") return { table: "finished_product_inventory", type: "finished_product" };
  if (kind === "raw") return { table: "raw_material_inventory", type: "raw_material" };
  throw bad("Unknown inventory");
}

purchasingRouter.get("/inventory/:kind", requirePerm("inventory.view"), async (req, res) => {
  const { table, type } = invTable(req.params.kind as string);
  const { search, low } = z.object({ search: z.string().optional(), low: z.coerce.boolean().optional() }).parse(req.query);
  const params: unknown[] = [type];
  let where = "";
  if (search) { params.push(`%${search}%`); where += ` AND (i.name ILIKE $2 OR v.sku ILIKE $2)`; }
  if (low) where += ` AND inv.stock_quantity <= inv.low_stock_threshold`;
  res.json(await q(
    `SELECT v.variant_id, v.sku, v.variant_key, i.item_id, i.name, i.image_url, c.name AS category, uom.code AS base_unit,
            inv.stock_quantity, inv.low_stock_threshold, inv.updated_at,
            (inv.stock_quantity <= inv.low_stock_threshold) AS is_low,
            (SELECT json_agg(json_build_object('channel', o.channel, 'unit', u2.name, 'price', o.unit_price, 'base_quantity', su.base_quantity, 'offer_id', o.offer_id, 'is_active', o.is_active) ORDER BY o.channel DESC)
               FROM item_selling_units su JOIN catalog_offers o ON o.selling_unit_id = su.selling_unit_id JOIN units_of_measure u2 ON u2.unit_id = su.unit_id
              WHERE su.variant_id = v.variant_id) AS offers
       FROM ${table} inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id
       JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id LEFT JOIN item_categories c ON c.category_id = i.category_id
      WHERE i.item_type = $1 ${where} ORDER BY i.name`, params));
});

purchasingRouter.get("/inventory/:kind/:variantId", requirePerm("inventory.view"), async (req, res) => {
  const { table, type } = invTable(req.params.kind as string);
  const item = await one(
    `SELECT v.*, i.name, i.description, i.image_url, i.item_type, c.name AS category, uom.code AS base_unit, inv.stock_quantity, inv.low_stock_threshold, inv.updated_at AS stock_updated_at
       FROM ${table} inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id
       JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id LEFT JOIN item_categories c ON c.category_id = i.category_id
      WHERE v.variant_id = $1 AND i.item_type = $2`, [Number(req.params.variantId), type]);
  if (!item) throw notFound();
  const movements = await q(
    `SELECT m.*, r.name AS performed_by_role FROM stock_movements m LEFT JOIN users u ON u.user_id = m.performed_by LEFT JOIN roles r ON r.role_id = u.role_id
      WHERE m.variant_id = $1 ORDER BY m.created_at DESC LIMIT 50`, [item.variant_id]);
  const offers = await q(
    `SELECT o.*, su.base_quantity, u.name AS unit_name FROM catalog_offers o JOIN item_selling_units su ON su.selling_unit_id = o.selling_unit_id
       JOIN units_of_measure u ON u.unit_id = su.unit_id WHERE su.variant_id = $1 ORDER BY o.channel DESC`, [item.variant_id]);
  res.json({ item, movements, offers });
});

purchasingRouter.post("/inventory/:kind/:variantId/adjust", requirePerm("inventory.manage"), async (req, res) => {
  const { table, type } = invTable(req.params.kind as string);
  const b = z.object({
    delta: z.number().refine((n) => n !== 0, "Enter a quantity"),
    movementType: z.enum(["manual_adjustment", "receiving", "cancellation_restore", "failed_delivery_restore"]).default("manual_adjustment"),
    reason: z.string().trim().min(3, "A reason is required"),
    lowStockThreshold: z.number().min(0).optional(),
  }).parse(req.body);
  const variantId = Number(req.params.variantId);
  await tx(async (c) => {
    const inv = await one(`SELECT inv.stock_quantity FROM ${table} inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id
                            WHERE inv.variant_id = $1 AND i.item_type = $2 FOR UPDATE OF inv`, [variantId, type], c);
    if (!inv) throw notFound();
    if (inv.stock_quantity + b.delta < 0) throw bad("Stock cannot go below zero");
    await q(`UPDATE ${table} SET stock_quantity = stock_quantity + $2, low_stock_threshold = COALESCE($3, low_stock_threshold), updated_at = now() WHERE variant_id = $1`,
      [variantId, b.delta, b.lowStockThreshold ?? null], c);
    await q(`INSERT INTO stock_movements (variant_id, movement_type, quantity_delta, reason, performed_by) VALUES ($1,$2,$3,$4,$5)`,
      [variantId, b.movementType, b.delta, b.reason, req.user!.id], c);
    await audit(req, "inventory.adjusted", { name: table, key: variantId }, { delta: b.delta, type: b.movementType, reason: b.reason }, "success", c);
  });
  res.json({ ok: true });
});

purchasingRouter.put("/offers/:offerId", requirePerm("catalog.manage"), async (req, res) => {
  const b = z.object({ unitPrice: z.number().min(0), isActive: z.boolean(), minOrderQty: z.number().positive().optional() }).parse(req.body);
  const before = await one(`SELECT unit_price, is_active, min_order_qty FROM catalog_offers WHERE offer_id = $1`, [Number(req.params.offerId)]);
  if (!before) throw notFound();
  await q(`UPDATE catalog_offers SET unit_price=$2, is_active=$3, min_order_qty=COALESCE($4,min_order_qty), updated_by=$5, updated_at=now() WHERE offer_id=$1`,
    [Number(req.params.offerId), b.unitPrice, b.isActive, b.minOrderQty ?? null, req.user!.id]);
  await audit(req, "catalog.offer_updated", { name: "catalog_offers", key: req.params.offerId as string }, { before, after: b });
  res.json({ ok: true });
});

purchasingRouter.get("/low-stock", requirePerm("inventory.view"), async (_req, res) => {
  res.json(await q(
    `SELECT * FROM (
       SELECT 'finished' AS kind, v.variant_id, v.sku, i.name, uom.code AS base_unit, inv.stock_quantity, inv.low_stock_threshold, inv.updated_at
         FROM finished_product_inventory inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id
        WHERE inv.stock_quantity <= inv.low_stock_threshold
       UNION ALL
       SELECT 'raw', v.variant_id, v.sku, i.name, uom.code, inv.stock_quantity, inv.low_stock_threshold, inv.updated_at
         FROM raw_material_inventory inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id
        WHERE inv.stock_quantity <= inv.low_stock_threshold) x
     ORDER BY (stock_quantity / NULLIF(low_stock_threshold,0)) NULLS FIRST`));
});

purchasingRouter.get("/movements", requirePerm("inventory.view"), async (req, res) => {
  const { type, search } = z.object({ type: z.string().optional(), search: z.string().optional() }).parse(req.query);
  const params: unknown[] = [];
  const conds: string[] = [];
  if (type && type !== "all") { params.push(type); conds.push(`m.movement_type = $${params.length}`); }
  if (search) { params.push(`%${search}%`); conds.push(`(i.name ILIKE $${params.length} OR v.sku ILIKE $${params.length} OR m.reason ILIKE $${params.length})`); }
  res.json(await q(
    `SELECT m.*, v.sku, i.name, i.item_type, uom.code AS base_unit, r.name AS performed_by_role
       FROM stock_movements m JOIN item_variants v ON v.variant_id = m.variant_id JOIN items i ON i.item_id = v.item_id
       JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id
       LEFT JOIN users u ON u.user_id = m.performed_by LEFT JOIN roles r ON r.role_id = u.role_id
      ${conds.length ? "WHERE " + conds.join(" AND ") : ""} ORDER BY m.created_at DESC LIMIT 300`, params));
});
