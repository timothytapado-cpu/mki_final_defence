/**
 * Read-only aggregate queries for Marketing. There is no write path in this file, and no query
 * returns customer names, emails or addresses (Data Privacy Act, RA 10173).
 */
import { q, one } from "../data/db.js";

export interface Range { from: string; to: string; channel: "all" | "B2B" | "B2C" }

/** Sales = every order in range that was not cancelled. */
function salesWhere(f: Range, params: unknown[], alias = "o") {
  params.push(f.from, f.to);
  let w = `${alias}.status <> 'cancelled' AND ${alias}.submitted_at::date BETWEEN $${params.length - 1} AND $${params.length}`;
  if (f.channel !== "all") { params.push(f.channel); w += ` AND ${alias}.channel = $${params.length}`; }
  return w;
}
const ORDERS_T = `FROM sales_orders o JOIN order_totals t ON t.order_id = o.order_id`;

export function kpis(f: Range) {
  const p: unknown[] = [];
  return one(`SELECT COALESCE(SUM(t.total),0) AS revenue, COUNT(*)::int AS orders, COUNT(*) FILTER (WHERE o.status = 'completed')::int AS completed,
                     COALESCE(AVG(t.total),0) AS aov, COUNT(DISTINCT o.user_id)::int AS customers ${ORDERS_T} WHERE ${salesWhere(f, p)}`, p);
}

export function monthlyChannelTrend(f: Range) {
  const p: unknown[] = [];
  return q(`SELECT to_char(date_trunc('month', o.submitted_at),'Mon') AS label, date_trunc('month', o.submitted_at) AS m,
                   COALESCE(SUM(t.total) FILTER (WHERE o.channel='B2C'),0) AS b2c, COALESCE(SUM(t.total) FILTER (WHERE o.channel='B2B'),0) AS b2b
              ${ORDERS_T} WHERE ${salesWhere({ ...f, channel: "all" }, p)} GROUP BY 1,2 ORDER BY 2`, p);
}

export function topProducts(f: Range, limit: number) {
  const p: unknown[] = [];
  return q(`SELECT i.item_name_snapshot AS name, SUM(i.quantity*(i.unit_price-i.unit_discount)) AS revenue, COUNT(DISTINCT o.order_id)::int AS orders
              FROM sales_order_items i JOIN sales_orders o ON o.order_id=i.order_id WHERE ${salesWhere(f, p)} GROUP BY 1 ORDER BY 2 DESC LIMIT ${Number(limit)}`, p);
}

export function monthlySales(f: Range) {
  const p: unknown[] = [];
  return q(`SELECT to_char(date_trunc('month', o.submitted_at),'Mon YYYY') AS label, date_trunc('month', o.submitted_at) AS m,
                   COUNT(*)::int AS orders, SUM(t.total) AS revenue, AVG(t.total) AS aov,
                   SUM(t.total) FILTER (WHERE o.channel='B2C') AS b2c, SUM(t.total) FILTER (WHERE o.channel='B2B') AS b2b
              ${ORDERS_T} WHERE ${salesWhere(f, p)} GROUP BY 1,2 ORDER BY 2`, p);
}

export function salesByCategory(f: Range) {
  const p: unknown[] = [];
  return q(`SELECT COALESCE(c.name,'Uncategorized') AS category, SUM(soi.quantity*(soi.unit_price-soi.unit_discount)) AS revenue
              FROM sales_order_items soi JOIN sales_orders o ON o.order_id = soi.order_id
              JOIN catalog_offers co ON co.offer_id = soi.offer_id JOIN item_selling_units su ON su.selling_unit_id = co.selling_unit_id
              JOIN item_variants v ON v.variant_id = su.variant_id JOIN items it ON it.item_id = v.item_id LEFT JOIN item_categories c ON c.category_id = it.category_id
             WHERE ${salesWhere(f, p)} GROUP BY 1 ORDER BY 2 DESC`, p);
}

export function monthlyForChannel(f: Range) {
  const p: unknown[] = [];
  return q(`SELECT to_char(date_trunc('month', o.submitted_at),'Mon') AS label, date_trunc('month', o.submitted_at) AS m, COUNT(*)::int AS orders, SUM(t.total) AS revenue
              ${ORDERS_T} WHERE ${salesWhere(f, p)} GROUP BY 1,2 ORDER BY 2`, p);
}

export function productUnits(f: Range) {
  const p: unknown[] = [];
  return q(`SELECT i.item_name_snapshot AS name, SUM(i.quantity)::numeric AS units, i.unit_snapshot AS unit, SUM(i.quantity*(i.unit_price-i.unit_discount)) AS revenue
              FROM sales_order_items i JOIN sales_orders o ON o.order_id=i.order_id WHERE ${salesWhere(f, p)} GROUP BY 1,3 ORDER BY revenue DESC LIMIT 8`, p);
}

export function methodMix(f: Range) {
  const p: unknown[] = [];
  return q(`SELECT pm.name, COUNT(*)::int AS n FROM sales_orders o JOIN payments p ON p.order_id=o.order_id JOIN payment_methods pm ON pm.method_id=p.method_id
             WHERE ${salesWhere(f, p)} GROUP BY 1 ORDER BY 2 DESC`, p);
}

export function quarterlyChannels(f: Range) {
  const p: unknown[] = [];
  return q(`SELECT 'Q' || extract(quarter FROM o.submitted_at)::int AS label,
                   COALESCE(SUM(t.total) FILTER (WHERE o.channel='B2C'),0) AS b2c, COALESCE(SUM(t.total) FILTER (WHERE o.channel='B2B'),0) AS b2b
              ${ORDERS_T} WHERE ${salesWhere({ ...f, channel: "all" }, p)} GROUP BY 1 ORDER BY 1`, p);
}

export function productPerformance(f: Range) {
  const p: unknown[] = [];
  return q(`SELECT i.item_name_snapshot AS name, i.sku_snapshot AS sku, SUM(i.quantity * i.base_quantity_per_unit) AS base_units,
                   SUM(i.quantity*(i.unit_price-i.unit_discount)) FILTER (WHERE o.channel='B2C') AS b2c_revenue,
                   SUM(i.quantity*(i.unit_price-i.unit_discount)) FILTER (WHERE o.channel='B2B') AS b2b_revenue,
                   SUM(i.quantity*(i.unit_price-i.unit_discount)) AS revenue, COUNT(DISTINCT o.order_id)::int AS orders
              FROM sales_order_items i JOIN sales_orders o ON o.order_id=i.order_id WHERE ${salesWhere(f, p)}
             GROUP BY 1,2 ORDER BY revenue DESC`, p);
}

export function weeklyTrend(f: Range) {
  const p: unknown[] = [];
  return q(`SELECT to_char(date_trunc('week', o.submitted_at),'Mon DD') AS label, date_trunc('week', o.submitted_at) AS w, COUNT(*)::int AS orders, SUM(t.total) AS revenue
              ${ORDERS_T} WHERE ${salesWhere(f, p)} GROUP BY 1,2 ORDER BY 2`, p);
}

export function weekdayTrend(f: Range) {
  const p: unknown[] = [];
  return q(`SELECT to_char(o.submitted_at,'Dy') AS label, extract(isodow FROM o.submitted_at)::int AS d, COUNT(*)::int AS orders, SUM(t.total) AS revenue
              ${ORDERS_T} WHERE ${salesWhere(f, p)} GROUP BY 1,2 ORDER BY 2`, p);
}

/** Customer counts and segments only. Never identities. */
export async function customerStats(f: Range) {
  const p1: unknown[] = [];
  const p2: unknown[] = [];
  const [totals, signups, frequency, repeat] = await Promise.all([
    one(`SELECT COUNT(*) FILTER (WHERE r.code='B2C_CUSTOMER')::int AS b2c_accounts, COUNT(*) FILTER (WHERE r.code='B2B_PARTNER' AND u.status='active')::int AS b2b_partners
           FROM users u JOIN roles r ON r.role_id=u.role_id`),
    q(`SELECT to_char(date_trunc('month', u.created_at),'Mon') AS label, date_trunc('month', u.created_at) AS m,
              COUNT(*) FILTER (WHERE r.code='B2C_CUSTOMER')::int AS b2c, COUNT(*) FILTER (WHERE r.code='B2B_PARTNER')::int AS b2b
         FROM users u JOIN roles r ON r.role_id=u.role_id WHERE u.created_at::date BETWEEN $1 AND $2 AND r.code IN ('B2C_CUSTOMER','B2B_PARTNER') GROUP BY 1,2 ORDER BY 2`, [f.from, f.to]),
    q(`SELECT bucket, COUNT(*)::int AS customers FROM (
         SELECT CASE WHEN COUNT(*) = 1 THEN '1 order' WHEN COUNT(*) <= 3 THEN '2–3 orders' WHEN COUNT(*) <= 6 THEN '4–6 orders' ELSE '7+ orders' END AS bucket
           FROM sales_orders o WHERE ${salesWhere(f, p1)} GROUP BY o.user_id) s GROUP BY bucket ORDER BY bucket`, p1),
    one(`SELECT COUNT(*) FILTER (WHERE n > 1)::int AS repeat, COUNT(*)::int AS active FROM (SELECT o.user_id, COUNT(*) AS n FROM sales_orders o WHERE ${salesWhere(f, p2)} GROUP BY o.user_id) s`, p2),
  ]);
  return { totals, signups, frequency, repeat };
}

export async function orderStats(f: Range) {
  const params: unknown[] = [f.from, f.to];
  let w = `o.submitted_at::date BETWEEN $1 AND $2`;
  if (f.channel !== "all") { params.push(f.channel); w += ` AND o.channel = $3`; }
  const [byStatus, summary, byChannel] = await Promise.all([
    q(`SELECT o.status, COUNT(*)::int AS n FROM sales_orders o WHERE ${w} GROUP BY 1 ORDER BY 2 DESC`, params),
    one(`SELECT COUNT(*)::int AS total, COUNT(*) FILTER (WHERE o.status='cancelled')::int AS cancelled, COUNT(*) FILTER (WHERE o.status='completed')::int AS completed,
                AVG(EXTRACT(EPOCH FROM (h.created_at - o.submitted_at))/3600) FILTER (WHERE h.created_at IS NOT NULL) AS avg_hours_to_deliver,
                AVG((SELECT SUM(quantity) FROM sales_order_items i WHERE i.order_id=o.order_id)) AS avg_units
           FROM sales_orders o LEFT JOIN LATERAL (SELECT created_at FROM order_status_history WHERE order_id=o.order_id AND to_status='delivered' LIMIT 1) h ON true
          WHERE ${w}`, params),
    q(`SELECT o.channel, COUNT(*)::int AS n, COUNT(*) FILTER (WHERE o.status='cancelled')::int AS cancelled FROM sales_orders o WHERE ${w} GROUP BY 1`, params),
  ]);
  return { byStatus, summary, byChannel };
}
