<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$f = marketing_start('Product Performance', 'Revenue and volume per product.');
$rows = product_performance($f);
card_open('Revenue by product');
hbar_chart(array_map(fn ($r) => [$r['name'], (float) $r['revenue']], array_slice($rows, 0, 10)));
card_close();
card_open('All products', 'mt');
$total = array_sum(array_column($rows, 'revenue'));
data_table($rows, [
    'Product' => fn ($r) => '<span class="strong">' . e($r['name']) . '</span><br><span class="small muted">' . e($r['sku']) . '</span>',
    'Orders' => fn ($r) => num($r['orders']),
    'Base units' => fn ($r) => qty($r['base_units']),
    'B2C revenue' => fn ($r) => money($r['b2c_revenue']),
    'B2B revenue' => fn ($r) => money($r['b2b_revenue']),
    'Total' => fn ($r) => '<span class="strong">' . money($r['revenue']) . '</span>',
    'Share' => fn ($r) => num($total ? 100 * $r['revenue'] / $total : 0, 1) . '%',
], null, 'No sales in this period.');
card_close();
layout_workspace_end();
