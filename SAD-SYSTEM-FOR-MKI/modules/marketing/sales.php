<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$f = marketing_start('Sales Overview', 'Revenue and orders per month.');
$rows = monthly_sales($f);
$k = report_kpis($f);
grid_open(3);
metric('Revenue', money($k['revenue']), num($k['orders']) . ' orders', 'brand');
metric('Completed orders', num($k['completed']), num($k['orders'] ? 100 * $k['completed'] / $k['orders'] : 0, 1) . '% of orders');
metric('Average order value', money($k['aov']));
grid_close();
card_open('Revenue per month', 'mt');
bar_chart(array_map(fn ($r) => ['label' => date('M Y', strtotime($r['m'] . '-01')), 'B2C' => (float) $r['b2c'], 'B2B' => (float) $r['b2b']], $rows), ['B2C', 'B2B'], true, 280, true);
card_close();
card_open('Monthly table', 'mt');
data_table($rows, [
    'Month' => fn ($r) => e(date('F Y', strtotime($r['m'] . '-01'))),
    'Orders' => fn ($r) => num($r['orders']),
    'B2C revenue' => fn ($r) => money($r['b2c']),
    'B2B revenue' => fn ($r) => money($r['b2b']),
    'Total revenue' => fn ($r) => '<span class="strong">' . money($r['revenue']) . '</span>',
    'Avg. order' => fn ($r) => money($r['aov']),
], null, 'No sales in this period.');
card_close();
layout_workspace_end();
