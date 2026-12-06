<?php
/** Printable analytical report (Print / Save as PDF from the browser). */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_permission('analytics.reports');
$f = marketing_start('Analytical Report', 'Summary for management.', true, '<button class="btn btn-info" data-print>' . btn_text('Print / Save as PDF') . '</button>');
$k = report_kpis($f);
$prev = report_kpis(previous_year($f));
echo '<article class="receipt" style="max-width:none"><div class="receipt-head"><div><img src="' . e(app_url('assets/images/logos/mkilogo.jpg')) . '" alt="" style="height:40px"><p class="strong mt">Metro Kitchen Innovations Inc.</p></div>'
    . '<div style="text-align:right"><p class="eyebrow">SALES &amp; MARKETING REPORT</p><p class="small muted">' . e(fmt_date($f['from'])) . ' to ' . e(fmt_date($f['to'])) . ' · ' . e($f['channel'] === 'all' ? 'All channels' : $f['channel']) . '</p></div></div>';
grid_open(4);
metric('Revenue', money_short($k['revenue']), trend_note((float) $k['revenue'], (float) $prev['revenue']));
metric('Orders', num($k['orders']), trend_note((float) $k['orders'], (float) $prev['orders']));
metric('Average order value', money($k['aov']));
metric('Buying accounts', num($k['customers']));
grid_close();
echo '<h3 class="mt">Monthly revenue</h3>';
line_chart(monthly_channel_trend($f), ['B2C', 'B2B'], true, 240);
echo '<div class="two-col-wide mt"><div><h3>Top products</h3>';
data_table(top_products($f, 8), ['Product' => fn ($r) => e($r['name']), 'Orders' => fn ($r) => num($r['orders']), 'Revenue' => fn ($r) => money($r['revenue'])]);
echo '</div><div><h3>Sales by category</h3>';
data_table(sales_by_category($f), ['Category' => fn ($r) => e($r['category']), 'Revenue' => fn ($r) => money($r['revenue'])]);
echo '</div></div><p class="small muted mt">Generated ' . e(fmt_datetime(date('Y-m-d H:i:s'))) . '. Aggregated data only.</p></article>';
layout_workspace_end();
