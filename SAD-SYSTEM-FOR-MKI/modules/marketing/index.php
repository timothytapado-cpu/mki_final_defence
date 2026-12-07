<?php
/** Marketing dashboard: aggregated sales by channel. No customer identities are shown. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$f = marketing_start('Marketing Dashboard', 'Aggregated sales across both channels.');
$k = report_kpis($f);
$prev = report_kpis(previous_year($f));
grid_open(4);
metric('Revenue', money_short($k['revenue']), trend_note((float) $k['revenue'], (float) $prev['revenue']), 'brand', null, spark_revenue(), 'Revenue per day, last 30 days');
metric('Orders', num($k['orders']), trend_note((float) $k['orders'], (float) $prev['orders']), 'default', null, spark_orders(null, 30), 'Orders per day, last 30 days');
metric('Average order value', money($k['aov']), trend_note((float) $k['aov'], (float) $prev['aov']));
metric('Buying customers', num($k['customers']), 'Distinct accounts (count only)');
grid_close();
echo '<div class="two-col mt">';
card_open('Monthly revenue by channel');
line_chart(monthly_channel_trend($f), ['B2C', 'B2B'], true, 260);
card_close();
card_open('Sales by category');
hbar_chart(array_map(fn ($r) => [$r['category'], (float) $r['revenue']], sales_by_category($f)));
card_close();
echo '</div><div class="two-col-wide mt">';
card_open('Top products', '', button_link(app_url('modules/marketing/products.php', $f), 'All products'));
data_table(top_products($f, 6), ['Product' => fn ($r) => e($r['name']), 'Orders' => fn ($r) => num($r['orders']), 'Revenue' => fn ($r) => money($r['revenue'])]);
card_close();
card_open('Payment method mix');
$mix = method_mix($f);
$colors = ['#c8102e', '#1e293b', '#94a3b8', '#f59e0b', '#0d9488', '#7c3aed'];
share_bar(array_map(fn ($r, $i) => [$r['name'], (int) $r['n'], $colors[$i % count($colors)]], $mix, array_keys($mix)));
card_close();
echo '</div>';
layout_workspace_end();
