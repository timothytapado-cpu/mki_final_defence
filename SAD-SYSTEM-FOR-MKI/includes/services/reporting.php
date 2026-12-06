<?php
/**
 * Read-only aggregate queries for Marketing (and the Finance report). There is no write path here,
 * and no Marketing query returns customer names, emails or addresses (Data Privacy Act, RA 10173).
 */

/** Date range + channel from the query string (defaults: this year to date, all channels). */
function report_range(): array
{
    $from = (string) input('from', date('Y') . '-01-01');
    $to = (string) input('to', date('Y-m-d'));
    $channel = (string) input('channel', 'all');
    if (!preg_match('/^\d{4}-\d\d-\d\d$/', $from)) {
        $from = date('Y') . '-01-01';
    }
    if (!preg_match('/^\d{4}-\d\d-\d\d$/', $to)) {
        $to = date('Y-m-d');
    }
    if (!in_array($channel, ['all', 'B2B', 'B2C'], true)) {
        $channel = 'all';
    }
    return ['from' => $from, 'to' => $to, 'channel' => $channel];
}

function previous_year(array $f): array
{
    return ['from' => date('Y-m-d', strtotime($f['from'] . ' -1 year')), 'to' => date('Y-m-d', strtotime($f['to'] . ' -1 year')), 'channel' => $f['channel']];
}

/** Sales = every order in range that was not cancelled. */
function sales_where(array $f, array &$params, string $alias = 'o'): string
{
    array_push($params, $f['from'], $f['to']);
    $w = "{$alias}.status <> 'cancelled' AND DATE({$alias}.submitted_at) BETWEEN ? AND ?";
    if (($f['channel'] ?? 'all') !== 'all') {
        $params[] = $f['channel'];
        $w .= " AND {$alias}.channel = ?";
    }
    return $w;
}

const ORDERS_T = 'FROM sales_orders o JOIN order_totals t ON t.order_id = o.order_id';

function report_kpis(array $f): array
{
    $p = [];
    return one('SELECT COALESCE(SUM(t.total), 0) AS revenue, COUNT(*) AS orders, SUM(o.status = "completed") AS completed,
                       COALESCE(AVG(t.total), 0) AS aov, COUNT(DISTINCT o.user_id) AS customers ' . ORDERS_T . ' WHERE ' . sales_where($f, $p), $p) ?? [];
}

function monthly_channel_trend(array $f): array
{
    $p = [];
    $rows = q("SELECT DATE_FORMAT(o.submitted_at, '%Y-%m') AS m, SUM(CASE WHEN o.channel = 'B2C' THEN t.total ELSE 0 END) AS b2c,
                      SUM(CASE WHEN o.channel = 'B2B' THEN t.total ELSE 0 END) AS b2b " . ORDERS_T . ' WHERE ' . sales_where(['channel' => 'all'] + $f, $p) . ' GROUP BY m ORDER BY m', $p);
    return array_map(fn ($r) => ['label' => date('M Y', strtotime($r['m'] . '-01')), 'B2C' => (float) $r['b2c'], 'B2B' => (float) $r['b2b']], $rows);
}

function top_products(array $f, int $limit): array
{
    $p = [];
    return q('SELECT i.item_name_snapshot AS name, SUM(i.quantity * (i.unit_price - i.unit_discount)) AS revenue, COUNT(DISTINCT o.order_id) AS orders
                FROM sales_order_items i JOIN sales_orders o ON o.order_id = i.order_id WHERE ' . sales_where($f, $p) . " GROUP BY i.item_name_snapshot ORDER BY revenue DESC LIMIT {$limit}", $p);
}

function monthly_sales(array $f): array
{
    $p = [];
    return q("SELECT DATE_FORMAT(o.submitted_at, '%Y-%m') AS m, COUNT(*) AS orders, SUM(t.total) AS revenue, AVG(t.total) AS aov,
                     SUM(CASE WHEN o.channel = 'B2C' THEN t.total ELSE 0 END) AS b2c, SUM(CASE WHEN o.channel = 'B2B' THEN t.total ELSE 0 END) AS b2b
                " . ORDERS_T . ' WHERE ' . sales_where($f, $p) . ' GROUP BY m ORDER BY m', $p);
}

function sales_by_category(array $f): array
{
    $p = [];
    return q("SELECT COALESCE(c.name, 'Uncategorized') AS category, SUM(soi.quantity * (soi.unit_price - soi.unit_discount)) AS revenue
                FROM sales_order_items soi JOIN sales_orders o ON o.order_id = soi.order_id
                JOIN catalog_offers co ON co.offer_id = soi.offer_id JOIN item_selling_units su ON su.selling_unit_id = co.selling_unit_id
                JOIN item_variants v ON v.variant_id = su.variant_id JOIN items it ON it.item_id = v.item_id LEFT JOIN item_categories c ON c.category_id = it.category_id
               WHERE " . sales_where($f, $p) . ' GROUP BY category ORDER BY revenue DESC', $p);
}

function product_units(array $f): array
{
    $p = [];
    return q('SELECT i.item_name_snapshot AS name, SUM(i.quantity) AS units, i.unit_snapshot AS unit, SUM(i.quantity * (i.unit_price - i.unit_discount)) AS revenue
                FROM sales_order_items i JOIN sales_orders o ON o.order_id = i.order_id WHERE ' . sales_where($f, $p) . ' GROUP BY i.item_name_snapshot, i.unit_snapshot ORDER BY revenue DESC LIMIT 8', $p);
}

function method_mix(array $f): array
{
    $p = [];
    return q('SELECT pm.name, COUNT(*) AS n FROM sales_orders o JOIN payments p ON p.order_id = o.order_id JOIN payment_methods pm ON pm.method_id = p.method_id
               WHERE ' . sales_where($f, $p) . ' GROUP BY pm.name ORDER BY n DESC', $p);
}

function quarterly_channels(array $f): array
{
    $p = [];
    return q("SELECT CONCAT(YEAR(o.submitted_at), ' Q', QUARTER(o.submitted_at)) AS label,
                     SUM(CASE WHEN o.channel = 'B2C' THEN t.total ELSE 0 END) AS b2c, SUM(CASE WHEN o.channel = 'B2B' THEN t.total ELSE 0 END) AS b2b
                " . ORDERS_T . ' WHERE ' . sales_where(['channel' => 'all'] + $f, $p) . ' GROUP BY label ORDER BY label', $p);
}

function product_performance(array $f): array
{
    $p = [];
    return q("SELECT i.item_name_snapshot AS name, i.sku_snapshot AS sku, SUM(i.quantity * i.base_quantity_per_unit) AS base_units,
                     SUM(CASE WHEN o.channel = 'B2C' THEN i.quantity * (i.unit_price - i.unit_discount) ELSE 0 END) AS b2c_revenue,
                     SUM(CASE WHEN o.channel = 'B2B' THEN i.quantity * (i.unit_price - i.unit_discount) ELSE 0 END) AS b2b_revenue,
                     SUM(i.quantity * (i.unit_price - i.unit_discount)) AS revenue, COUNT(DISTINCT o.order_id) AS orders
                FROM sales_order_items i JOIN sales_orders o ON o.order_id = i.order_id WHERE " . sales_where($f, $p) . '
               GROUP BY i.item_name_snapshot, i.sku_snapshot ORDER BY revenue DESC', $p);
}

function weekly_trend(array $f): array
{
    $p = [];
    return q("SELECT DATE_FORMAT(DATE_SUB(DATE(o.submitted_at), INTERVAL WEEKDAY(o.submitted_at) DAY), '%b %d') AS label,
                     DATE_SUB(DATE(o.submitted_at), INTERVAL WEEKDAY(o.submitted_at) DAY) AS w, COUNT(*) AS orders, SUM(t.total) AS revenue
                " . ORDERS_T . ' WHERE ' . sales_where($f, $p) . ' GROUP BY w, label ORDER BY w', $p);
}

function weekday_trend(array $f): array
{
    $p = [];
    return q("SELECT DATE_FORMAT(o.submitted_at, '%a') AS label, WEEKDAY(o.submitted_at) AS d, COUNT(*) AS orders, SUM(t.total) AS revenue
                " . ORDERS_T . ' WHERE ' . sales_where($f, $p) . ' GROUP BY d, label ORDER BY d', $p);
}

/** Customer counts and segments only. Never identities. */
function customer_stats(array $f): array
{
    $p1 = [];
    $p2 = [];
    $signups = q("SELECT DATE_FORMAT(u.created_at, '%Y-%m') AS m, SUM(r.code = 'B2C_CUSTOMER') AS b2c, SUM(r.code = 'B2B_PARTNER') AS b2b
                    FROM users u JOIN roles r ON r.role_id = u.role_id
                   WHERE DATE(u.created_at) BETWEEN ? AND ? AND r.code IN ('B2C_CUSTOMER','B2B_PARTNER') GROUP BY m ORDER BY m", [$f['from'], $f['to']]);
    return [
        'totals' => one("SELECT SUM(r.code = 'B2C_CUSTOMER') AS b2c_accounts, SUM(r.code = 'B2B_PARTNER' AND u.status = 'active') AS b2b_partners
                           FROM users u JOIN roles r ON r.role_id = u.role_id") ?? [],
        'signups' => array_map(fn ($r) => ['label' => date('M Y', strtotime($r['m'] . '-01')), 'B2C' => (int) $r['b2c'], 'B2B' => (int) $r['b2b']], $signups),
        'frequency' => q("SELECT bucket, COUNT(*) AS customers FROM (
                            SELECT CASE WHEN COUNT(*) = 1 THEN '1 order' WHEN COUNT(*) <= 3 THEN '2-3 orders' WHEN COUNT(*) <= 6 THEN '4-6 orders' ELSE '7+ orders' END AS bucket
                              FROM sales_orders o WHERE " . sales_where($f, $p1) . ' GROUP BY o.user_id) s GROUP BY bucket ORDER BY bucket', $p1),
        'repeat' => one('SELECT SUM(n > 1) AS repeat_buyers, COUNT(*) AS active FROM (SELECT o.user_id, COUNT(*) AS n FROM sales_orders o WHERE ' . sales_where($f, $p2) . ' GROUP BY o.user_id) s', $p2) ?? [],
    ];
}

function order_stats(array $f): array
{
    $params = [$f['from'], $f['to']];
    $w = 'DATE(o.submitted_at) BETWEEN ? AND ?';
    if ($f['channel'] !== 'all') {
        $params[] = $f['channel'];
        $w .= ' AND o.channel = ?';
    }
    return [
        'byStatus' => q("SELECT o.status, COUNT(*) AS n FROM sales_orders o WHERE {$w} GROUP BY o.status ORDER BY n DESC", $params),
        'summary' => one("SELECT COUNT(*) AS total, SUM(o.status = 'cancelled') AS cancelled, SUM(o.status = 'completed') AS completed,
                                 AVG(TIMESTAMPDIFF(MINUTE, o.submitted_at, (SELECT MIN(h.created_at) FROM order_status_history h WHERE h.order_id = o.order_id AND h.to_status = 'delivered')) / 60) AS avg_hours_to_deliver,
                                 AVG((SELECT SUM(quantity) FROM sales_order_items i WHERE i.order_id = o.order_id)) AS avg_units
                            FROM sales_orders o WHERE {$w}", $params) ?? [],
        'byChannel' => q("SELECT o.channel, COUNT(*) AS n, SUM(o.status = 'cancelled') AS cancelled FROM sales_orders o WHERE {$w} GROUP BY o.channel ORDER BY o.channel", $params),
    ];
}

/** Finance: collections report for a date range. */
function financial_report(string $from, string $to): array
{
    $r = [$from, $to];
    $monthly = q("SELECT DATE_FORMAT(p.confirmed_at, '%Y-%m') AS m, SUM(CASE WHEN o.channel = 'B2C' THEN p.amount ELSE 0 END) AS b2c,
                         SUM(CASE WHEN o.channel = 'B2B' THEN p.amount ELSE 0 END) AS b2b
                    FROM payments p JOIN sales_orders o ON o.order_id = p.order_id
                   WHERE p.status = 'verified' AND DATE(p.confirmed_at) BETWEEN ? AND ? GROUP BY m ORDER BY m", $r);
    return [
        'summary' => one("SELECT COALESCE(SUM(CASE WHEN status = 'verified' THEN amount END), 0) AS collected, SUM(status = 'verified') AS verified_count,
                                 COALESCE(SUM(CASE WHEN status IN ('awaiting','pending') THEN amount END), 0) AS uncollected,
                                 COALESCE(SUM(CASE WHEN status = 'voided' THEN amount END), 0) AS voided, SUM(status = 'rejected') AS rejected_count
                            FROM payments WHERE DATE(created_at) BETWEEN ? AND ?", $r) ?? [],
        'byChannel' => q("SELECT o.channel, COALESCE(SUM(p.amount), 0) AS collected, COUNT(*) AS n FROM payments p JOIN sales_orders o ON o.order_id = p.order_id
                           WHERE p.status = 'verified' AND DATE(p.confirmed_at) BETWEEN ? AND ? GROUP BY o.channel ORDER BY o.channel", $r),
        'byMethod' => q("SELECT pm.name, COALESCE(SUM(p.amount), 0) AS collected, COUNT(*) AS n FROM payments p JOIN payment_methods pm ON pm.method_id = p.method_id
                          WHERE p.status = 'verified' AND DATE(p.confirmed_at) BETWEEN ? AND ? GROUP BY pm.name ORDER BY collected DESC", $r),
        'monthly' => array_map(fn ($x) => ['label' => date('M Y', strtotime($x['m'] . '-01')), 'B2C' => (float) $x['b2c'], 'B2B' => (float) $x['b2b']], $monthly),
    ];
}

// ---------- Operations charts (Finance, Purchasing, Admin dashboards) ----------

/** Unpaid balances by days past due. Due date = credit_due_on for B2B terms, otherwise the order date. */
function receivables_aging(): array
{
    $rows = q("SELECT o.channel, t.total, DATEDIFF(CURDATE(), COALESCE(o.credit_due_on, DATE(o.submitted_at))) AS days_late
                 FROM sales_orders o JOIN order_totals t ON t.order_id = o.order_id " . LATEST_PAYMENT_JOIN . "
                WHERE o.status <> 'cancelled' AND (p.status IS NULL OR p.status <> 'verified')");
    $buckets = ['Current' => [0, 0], '1–30 days' => [0, 0], '31–60 days' => [0, 0], '60+ days' => [0, 0]];
    foreach ($rows as $r) {
        $d = (int) $r['days_late'];
        $k = $d <= 0 ? 'Current' : ($d <= 30 ? '1–30 days' : ($d <= 60 ? '31–60 days' : '60+ days'));
        $buckets[$k][$r['channel'] === 'B2B' ? 1 : 0] += (float) $r['total'];
    }
    $out = [];
    foreach ($buckets as $label => [$b2c, $b2b]) {
        $out[] = ['label' => $label, 'B2C' => $b2c, 'B2B' => $b2b];
    }
    return $rows ? $out : [];
}

/** Delivery attempts that ended in the last $days days: delivered vs failed. */
function delivery_outcomes(int $days = 90): array
{
    $r = one("SELECT COALESCE(SUM(outcome = 'delivered'), 0) AS delivered, COALESCE(SUM(outcome = 'failed'), 0) AS failed
                FROM fulfillment_attempts WHERE outcome IN ('delivered','failed') AND ended_at >= NOW() - INTERVAL ? DAY", [$days]);
    $total = (int) $r['delivered'] + (int) $r['failed'];
    return ['delivered' => (int) $r['delivered'], 'failed' => (int) $r['failed'], 'total' => $total,
        'success_rate' => $total ? round(100 * (int) $r['delivered'] / $total, 1) : null];
}

/** Products in stock grouped by how soon they expire. */
function expiry_buckets(): array
{
    $r = one("SELECT COALESCE(SUM(expiration_date < CURDATE()), 0) AS expired,
                     COALESCE(SUM(expiration_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 30 DAY), 0) AS d30,
                     COALESCE(SUM(expiration_date BETWEEN CURDATE() + INTERVAL 31 DAY AND CURDATE() + INTERVAL 60 DAY), 0) AS d60,
                     COALESCE(SUM(expiration_date BETWEEN CURDATE() + INTERVAL 61 DAY AND CURDATE() + INTERVAL 90 DAY), 0) AS d90
                FROM finished_product_inventory WHERE expiration_date IS NOT NULL AND stock_quantity > 0");
    return [['label' => 'Expired', 'Products' => (int) $r['expired']], ['label' => 'Within 30 days', 'Products' => (int) $r['d30']],
        ['label' => '31–60 days', 'Products' => (int) $r['d60']], ['label' => '61–90 days', 'Products' => (int) $r['d90']]];
}

/** How many orders reached each stage (from the status history), plus cancellations. */
function order_status_funnel(int $days = 90): array
{
    $rows = q("SELECT h.to_status, COUNT(DISTINCT h.order_id) AS n FROM order_status_history h JOIN sales_orders o ON o.order_id = h.order_id
                WHERE o.submitted_at >= NOW() - INTERVAL ? DAY GROUP BY h.to_status", [$days]);
    $by = array_column($rows, 'n', 'to_status');
    $out = [];
    foreach (['pending' => 'Placed', 'confirmed' => 'Confirmed', 'preparing' => 'Preparing', 'dispatched' => 'Dispatched',
                 'delivered' => 'Delivered', 'completed' => 'Completed (paid)', 'cancelled' => 'Cancelled'] as $status => $label) {
        $out[] = [$label, (int) ($by[$status] ?? 0)];
    }
    return array_sum(array_column($out, 1)) ? $out : [];
}

/**
 * One value per day for the last $days days (missing days = 0), for the small charts on stat cards.
 * $sql must select `d` (a DATE) and `v`, and take the start date as its first parameter.
 */
function daily_series(string $sql, int $days = 14, array $params = []): array
{
    $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
    $by = array_column(q($sql, array_merge([$from], $params)), 'v', 'd');
    $out = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $out[] = (float) ($by[date('Y-m-d', strtotime("-{$i} days"))] ?? 0);
    }
    return $out;
}

function spark_orders(?string $channel = null, int $days = 14): array
{
    return daily_series('SELECT DATE(submitted_at) AS d, COUNT(*) AS v FROM sales_orders WHERE submitted_at >= ?' . ($channel ? ' AND channel = ?' : '') . ' GROUP BY d', $days, $channel ? [$channel] : []);
}

function spark_status(string $status, int $days = 14): array
{
    return daily_series('SELECT DATE(created_at) AS d, COUNT(*) AS v FROM order_status_history WHERE created_at >= ? AND to_status = ? GROUP BY d', $days, [$status]);
}

function spark_revenue(int $days = 30): array
{
    return daily_series("SELECT DATE(o.submitted_at) AS d, SUM(t.total) AS v FROM sales_orders o JOIN order_totals t ON t.order_id = o.order_id
                          WHERE o.submitted_at >= ? AND o.status <> 'cancelled' GROUP BY d", $days);
}

function spark_payments_submitted(int $days = 14): array
{
    return daily_series("SELECT DATE(created_at) AS d, COUNT(*) AS v FROM payments WHERE created_at >= ? AND external_reference IS NOT NULL GROUP BY d", $days);
}

function spark_verified(int $days = 14): array
{
    return daily_series("SELECT DATE(confirmed_at) AS d, SUM(amount) AS v FROM payments WHERE confirmed_at >= ? AND status = 'verified' GROUP BY d", $days);
}

function spark_audit(?string $outcome = null, int $days = 14): array
{
    return daily_series('SELECT DATE(created_at) AS d, COUNT(*) AS v FROM audit_logs WHERE created_at >= ?' . ($outcome ? " AND outcome <> 'success'" : '') . ' GROUP BY d', $days);
}

function spark_signups(int $days = 30): array
{
    return daily_series('SELECT DATE(created_at) AS d, COUNT(*) AS v FROM users WHERE created_at >= ? GROUP BY d', $days);
}
