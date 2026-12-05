<?php
/** B2C or B2B analytics. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$ch = ($_GET['channel'] ?? 'B2C') === 'B2B' ? 'B2B' : 'B2C';
$_GET['channel'] = $ch;
$f = marketing_start($ch . ' Analytics', $ch === 'B2B' ? 'Business partner purchase orders.' : 'Top Tokyo Grocers retail orders.', false);
$k = report_kpis($f);
$prev = report_kpis(previous_year($f));
grid_open(4);
metric('Revenue', money_short($k['revenue']), trend_note((float) $k['revenue'], (float) $prev['revenue']), 'brand');
metric('Orders', num($k['orders']), trend_note((float) $k['orders'], (float) $prev['orders']));
metric('Average order value', money($k['aov']));
metric($ch === 'B2B' ? 'Ordering partners' : 'Buying customers', num($k['customers']), 'Count only');
grid_close();
$monthly = array_map(fn ($r) => ['label' => date('M Y', strtotime($r['m'] . '-01')), 'Revenue' => (float) $r['revenue']], monthly_sales($f));
echo '<div class="two-col mt">';
card_open('Revenue per month');
bar_chart($monthly, ['Revenue'], true, 260);
card_close();
card_open('Top products');
hbar_chart(array_map(fn ($r) => [$r['name'], (float) $r['revenue']], top_products($f, 8)), true, $ch === 'B2B' ? '#1e293b' : '#c8102e');
card_close();
echo '</div><div class="two-col-wide mt">';
card_open('Units sold');
data_table(product_units($f), ['Product' => fn ($r) => e($r['name']), 'Units' => fn ($r) => qty($r['units']) . ' ' . e($r['unit']), 'Revenue' => fn ($r) => money($r['revenue'])]);
card_close();
card_open('Payment methods');
data_table(method_mix($f), ['Method' => fn ($r) => e($r['name']), 'Orders' => fn ($r) => num($r['n'])]);
card_close();
echo '</div>';
layout_workspace_end();
