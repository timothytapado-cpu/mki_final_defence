import { Router } from "express";
import { z } from "zod";
import { q, one } from "../lib/db.js";
import { audit } from "../lib/audit.js";
import { requirePerm } from "../middleware/auth.js";

/**
 * Marketing: read-only, aggregated analytics. No customer names, emails or addresses
 * are ever returned from this router (Data Privacy Act, RA 10173).
 */
export const marketingRouter = Router();
marketingRouter.use(requirePerm("analytics.view"));

const rangeSchema = z.object({
  from: z.string().default(`${new Date().getFullYear()}-01-01`),
  to: z.string().default(new Date().toISOString().slice(0, 10)),
  channel: z.enum(["all", "B2B", "B2C"]).default("all"),
});

/** Sales = every order in range that was not cancelled. */
function salesWhere(f: z.infer<typeof rangeSchema>, params: unknown[], alias = "o") {
  params.push(f.from, f.to);
  let w = `${alias}.status <> 'cancelled' AND ${alias}.submitted_at::date BETWEEN $${params.length - 1} AND $${params.length}`;
  if (f.channel !== "all") { params.push(f.channel); w += ` AND ${alias}.channel = $${params.length}`; }
  return w;
}

function prevRange(f: z.infer<typeof rangeSchema>) {
  const from = new Date(f.from), to = new Date(f.to);
  const p = { ...f };
  from.setFullYear(from.getFullYear() - 1); to.setFullYear(to.getFullYear() - 1);
  p.from = from.toISOString().slice(0, 10); p.to = to.toISOString().slice(0, 10);
  return p;
}

async function kpis(f: z.infer<typeof rangeSchema>) {
  const params: unknown[] = [];
  return one(`SELECT COALESCE(SUM(t.total),0) AS revenue, COUNT(*)::int AS orders,
                     COUNT(*) FILTER (WHERE o.status = 'completed')::int AS completed,
                     COALESCE(AVG(t.total),0) AS aov, COUNT(DISTINCT o.user_id)::int AS customers
                FROM sales_orders o JOIN order_totals t ON t.order_id = o.order_id WHERE ${salesWhere(f, params)}`, params);
}

marketingRouter.get("/dashboard", async (req, res) => {
  const f = rangeSchema.parse(req.query);
  const [cur, prev] = await Promise.all([kpis(f), kpis(prevRange(f))]);
  const params: unknown[] = [];
  const trend = await q(`SELECT to_char(date_trunc('month', o.submitted_at),'Mon') AS label, date_trunc('month', o.submitted_at) AS m,
                                COALESCE(SUM(t.total) FILTER (WHERE o.channel='B2C'),0) AS b2c, COALESCE(SUM(t.total) FILTER (WHERE o.channel='B2B'),0) AS b2b
                           FROM sales_orders o JOIN order_totals t ON t.order_id = o.order_id WHERE ${salesWhere({ ...f, channel: "all" }, params)}
                          GROUP BY 1,2 ORDER BY 2`, params);
  const p2: unknown[] = [];
  const top = await one(`SELECT i.item_name_snapshot AS name, SUM(i.quantity*(i.unit_price-i.unit_discount)) AS revenue FROM sales_order_items i JOIN sales_orders o ON o.order_id=i.order_id
                          WHERE ${salesWhere(f, p2)} GROUP BY 1 ORDER BY 2 DESC LIMIT 1`, p2);
  const share = trend.reduce((a, r) => ({ b2c: a.b2c + r.b2c, b2b: a.b2b + r.b2b }), { b2c: 0, b2b: 0 });
  res.json({ current: cur, previous: prev, trend, top, share });
});

marketingRouter.get("/sales", async (req, res) => {
  const f = rangeSchema.parse(req.query);
  const params: unknown[] = [];
  const monthly = await q(`SELECT to_char(date_trunc('month', o.submitted_at),'Mon YYYY') AS label, date_trunc('month', o.submitted_at) AS m,
                                  COUNT(*)::int AS orders, SUM(t.total) AS revenue, AVG(t.total) AS aov,
                                  SUM(t.total) FILTER (WHERE o.channel='B2C') AS b2c, SUM(t.total) FILTER (WHERE o.channel='B2B') AS b2b
                             FROM sales_orders o JOIN order_totals t ON t.order_id=o.order_id WHERE ${salesWhere(f, params)} GROUP BY 1,2 ORDER BY 2`, params);
  const p2: unknown[] = [];
  const byCategory = await q(`SELECT COALESCE(c.name,'Uncategorized') AS category, SUM(soi.quantity*(soi.unit_price-soi.unit_discount)) AS revenue
                                FROM sales_order_items soi JOIN sales_orders o ON o.order_id = soi.order_id
                                JOIN catalog_offers co ON co.offer_id = soi.offer_id JOIN item_selling_units su ON su.selling_unit_id = co.selling_unit_id
                                JOIN item_variants v ON v.variant_id = su.variant_id JOIN items it ON it.item_id = v.item_id LEFT JOIN item_categories c ON c.category_id = it.category_id
                               WHERE ${salesWhere(f, p2)} GROUP BY 1 ORDER BY 2 DESC`, p2);
  res.json({ kpis: await kpis(f), monthly, byCategory });
});

marketingRouter.get("/channel/:channel", async (req, res) => {
  const channel = z.enum(["B2B", "B2C"]).parse(req.params.channel);
  const f = { ...rangeSchema.parse(req.query), channel } as z.infer<typeof rangeSchema>;
  const params: unknown[] = [];
  const monthly = await q(`SELECT to_char(date_trunc('month', o.submitted_at),'Mon') AS label, date_trunc('month', o.submitted_at) AS m, COUNT(*)::int AS orders, SUM(t.total) AS revenue
                             FROM sales_orders o JOIN order_totals t ON t.order_id=o.order_id WHERE ${salesWhere(f, params)} GROUP BY 1,2 ORDER BY 2`, params);
  const p2: unknown[] = [];
  const products = await q(`SELECT i.item_name_snapshot AS name, SUM(i.quantity)::numeric AS units, i.unit_snapshot AS unit, SUM(i.quantity*(i.unit_price-i.unit_discount)) AS revenue
                              FROM sales_order_items i JOIN sales_orders o ON o.order_id=i.order_id WHERE ${salesWhere(f, p2)} GROUP BY 1,3 ORDER BY revenue DESC LIMIT 8`, p2);
  const p3: unknown[] = [];
  const methods = await q(`SELECT pm.name, COUNT(*)::int AS n FROM sales_orders o JOIN payments p ON p.order_id=o.order_id JOIN payment_methods pm ON pm.method_id=p.method_id
                            WHERE ${salesWhere(f, p3)} GROUP BY 1 ORDER BY 2 DESC`, p3);
  res.json({ kpis: await kpis(f), previous: await kpis(prevRange(f)), monthly, products, methods });
});

marketingRouter.get("/comparison", async (req, res) => {
  const f = rangeSchema.parse(req.query);
  const [b2c, b2b] = await Promise.all([kpis({ ...f, channel: "B2C" }), kpis({ ...f, channel: "B2B" })]);
  const params: unknown[] = [];
  const quarterly = await q(`SELECT 'Q' || extract(quarter FROM o.submitted_at)::int AS label,
                                    COALESCE(SUM(t.total) FILTER (WHERE o.channel='B2C'),0) AS b2c, COALESCE(SUM(t.total) FILTER (WHERE o.channel='B2B'),0) AS b2b
                               FROM sales_orders o JOIN order_totals t ON t.order_id=o.order_id WHERE ${salesWhere({ ...f, channel: "all" }, params)} GROUP BY 1 ORDER BY 1`, params);
  res.json({ b2c, b2b, quarterly });
});

marketingRouter.get("/products", async (req, res) => {
  const f = rangeSchema.parse(req.query);
  const params: unknown[] = [];
  res.json(await q(`SELECT i.item_name_snapshot AS name, i.sku_snapshot AS sku,
                           SUM(i.quantity * i.base_quantity_per_unit) AS base_units,
                           SUM(i.quantity*(i.unit_price-i.unit_discount)) FILTER (WHERE o.channel='B2C') AS b2c_revenue,
                           SUM(i.quantity*(i.unit_price-i.unit_discount)) FILTER (WHERE o.channel='B2B') AS b2b_revenue,
                           SUM(i.quantity*(i.unit_price-i.unit_discount)) AS revenue, COUNT(DISTINCT o.order_id)::int AS orders
                      FROM sales_order_items i JOIN sales_orders o ON o.order_id=i.order_id WHERE ${salesWhere(f, params)}
                     GROUP BY 1,2 ORDER BY revenue DESC`, params));
});

marketingRouter.get("/trends", async (req, res) => {
  const f = rangeSchema.parse(req.query);
  const params: unknown[] = [];
  const weekly = await q(`SELECT to_char(date_trunc('week', o.submitted_at),'Mon DD') AS label, date_trunc('week', o.submitted_at) AS w, COUNT(*)::int AS orders, SUM(t.total) AS revenue
                            FROM sales_orders o JOIN order_totals t ON t.order_id=o.order_id WHERE ${salesWhere(f, params)} GROUP BY 1,2 ORDER BY 2`, params);
  const p2: unknown[] = [];
  const weekday = await q(`SELECT to_char(o.submitted_at,'Dy') AS label, extract(isodow FROM o.submitted_at)::int AS d, COUNT(*)::int AS orders, SUM(t.total) AS revenue
                             FROM sales_orders o JOIN order_totals t ON t.order_id=o.order_id WHERE ${salesWhere(f, p2)} GROUP BY 1,2 ORDER BY 2`, p2);
  res.json({ weekly, weekday });
});

/** Aggregated customer statistics only: counts and segments, never identities. */
marketingRouter.get("/customers", async (req, res) => {
  const f = rangeSchema.parse(req.query);
  const totals = await one(`SELECT COUNT(*) FILTER (WHERE r.code='B2C_CUSTOMER')::int AS b2c_accounts, COUNT(*) FILTER (WHERE r.code='B2B_PARTNER' AND u.status='active')::int AS b2b_partners
                              FROM users u JOIN roles r ON r.role_id=u.role_id`);
  const signups = await q(`SELECT to_char(date_trunc('month', u.created_at),'Mon') AS label, date_trunc('month', u.created_at) AS m,
                                  COUNT(*) FILTER (WHERE r.code='B2C_CUSTOMER')::int AS b2c, COUNT(*) FILTER (WHERE r.code='B2B_PARTNER')::int AS b2b
                             FROM users u JOIN roles r ON r.role_id=u.role_id WHERE u.created_at::date BETWEEN $1 AND $2 AND r.code IN ('B2C_CUSTOMER','B2B_PARTNER') GROUP BY 1,2 ORDER BY 2`, [f.from, f.to]);
  const params: unknown[] = [];
  const freq = await q(`SELECT bucket, COUNT(*)::int AS customers FROM (
                           SELECT CASE WHEN COUNT(*) = 1 THEN '1 order' WHEN COUNT(*) <= 3 THEN '2–3 orders' WHEN COUNT(*) <= 6 THEN '4–6 orders' ELSE '7+ orders' END AS bucket
                             FROM sales_orders o WHERE ${salesWhere(f, params)} GROUP BY o.user_id) s GROUP BY bucket ORDER BY bucket`, params);
  const p2: unknown[] = [];
  const repeat = await one(`SELECT COUNT(*) FILTER (WHERE n > 1)::int AS repeat, COUNT(*)::int AS active FROM (SELECT o.user_id, COUNT(*) AS n FROM sales_orders o WHERE ${salesWhere(f, p2)} GROUP BY o.user_id) s`, p2);
  res.json({ totals, signups, frequency: freq, repeat });
});

marketingRouter.get("/orders", async (req, res) => {
  const f = rangeSchema.parse(req.query);
  const params: unknown[] = [f.from, f.to];
  let w = `o.submitted_at::date BETWEEN $1 AND $2`;
  if (f.channel !== "all") { params.push(f.channel); w += ` AND o.channel = $3`; }
  const byStatus = await q(`SELECT o.status, COUNT(*)::int AS n FROM sales_orders o WHERE ${w} GROUP BY 1 ORDER BY 2 DESC`, params);
  const summary = await one(`SELECT COUNT(*)::int AS total, COUNT(*) FILTER (WHERE o.status='cancelled')::int AS cancelled,
                                    COUNT(*) FILTER (WHERE o.status='completed')::int AS completed,
                                    AVG(EXTRACT(EPOCH FROM (h.created_at - o.submitted_at))/3600) FILTER (WHERE h.created_at IS NOT NULL) AS avg_hours_to_deliver,
                                    AVG((SELECT SUM(quantity) FROM sales_order_items i WHERE i.order_id=o.order_id)) AS avg_units
                               FROM sales_orders o LEFT JOIN LATERAL (SELECT created_at FROM order_status_history WHERE order_id=o.order_id AND to_status='delivered' LIMIT 1) h ON true
                              WHERE ${w}`, params);
  const byChannel = await q(`SELECT o.channel, COUNT(*)::int AS n, COUNT(*) FILTER (WHERE o.status='cancelled')::int AS cancelled FROM sales_orders o WHERE ${w} GROUP BY 1`, params);
  res.json({ byStatus, summary, byChannel });
});

marketingRouter.get("/report", requirePerm("analytics.reports"), async (req, res) => {
  const f = rangeSchema.parse(req.query);
  const [cur, prev, b2c, b2b] = await Promise.all([kpis(f), kpis(prevRange(f)), kpis({ ...f, channel: "B2C" }), kpis({ ...f, channel: "B2B" })]);
  const params: unknown[] = [];
  const products = await q(`SELECT i.item_name_snapshot AS name, SUM(i.quantity*(i.unit_price-i.unit_discount)) AS revenue, COUNT(DISTINCT o.order_id)::int AS orders
                              FROM sales_order_items i JOIN sales_orders o ON o.order_id=i.order_id WHERE ${salesWhere(f, params)} GROUP BY 1 ORDER BY 2 DESC LIMIT 10`, params);
  await audit(req, "report.generated", { name: "marketing_report" }, f);
  res.json({ range: f, current: cur, previous: prev, b2c, b2b, products, generatedAt: new Date().toISOString() });
});
