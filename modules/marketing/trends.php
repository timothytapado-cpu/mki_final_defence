<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$f = marketing_start('Sales Trends', 'Weekly momentum and the busiest days of the week.');
$weekly = weekly_trend($f);
$days = weekday_trend($f);
card_open('Weekly revenue');
line_chart(array_map(fn ($r) => ['label' => $r['label'], 'Revenue' => (float) $r['revenue']], $weekly), ['Revenue'], true, 260);
card_close();
echo '<div class="two-col-wide mt">';
card_open('Orders by day of week');
bar_chart(array_map(fn ($r) => ['label' => $r['label'], 'Orders' => (int) $r['orders']], $days), ['Orders'], false, 240);
card_close();
card_open('Weekly orders');
bar_chart(array_map(fn ($r) => ['label' => $r['label'], 'Orders' => (int) $r['orders']], $weekly), ['Orders'], false, 240);
card_close();
echo '</div>';
layout_workspace_end();
