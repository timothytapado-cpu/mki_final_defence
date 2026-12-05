<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$f = marketing_start('Revenue Comparison', 'B2C versus B2B, by month and by quarter.', false);
$b2c = report_kpis(['channel' => 'B2C'] + $f);
$b2b = report_kpis(['channel' => 'B2B'] + $f);
$total = (float) $b2c['revenue'] + (float) $b2b['revenue'];
grid_open(3);
metric('B2C revenue', money_short($b2c['revenue']), num($total ? 100 * $b2c['revenue'] / $total : 0, 1) . '% of revenue', 'brand');
metric('B2B revenue', money_short($b2b['revenue']), num($total ? 100 * $b2b['revenue'] / $total : 0, 1) . '% of revenue');
metric('Average order: B2C vs B2B', money0($b2c['aov']) . ' / ' . money0($b2b['aov']), 'B2B orders are larger and fewer');
grid_close();
card_open('Channel share', 'mt');
share_bar([['B2C', (float) $b2c['revenue'], '#c8102e'], ['B2B', (float) $b2b['revenue'], '#1e293b']]);
card_close();
echo '<div class="two-col-wide mt">';
card_open('Monthly revenue');
line_chart(monthly_channel_trend($f), ['B2C', 'B2B'], true, 260);
card_close();
card_open('Quarterly revenue');
bar_chart(array_map(fn ($r) => ['label' => $r['label'], 'B2C' => (float) $r['b2c'], 'B2B' => (float) $r['b2b']], quarterly_channels($f)), ['B2C', 'B2B'], true, 260);
card_close();
echo '</div>';
card_open('Side by side', 'mt');
data_table([['Revenue', $b2c['revenue'], $b2b['revenue'], true], ['Orders', $b2c['orders'], $b2b['orders'], false], ['Average order value', $b2c['aov'], $b2b['aov'], true], ['Buying accounts', $b2c['customers'], $b2b['customers'], false]], [
    'Measure' => fn ($r) => e($r[0]), 'B2C' => fn ($r) => $r[3] ? money($r[1]) : num($r[1]), 'B2B' => fn ($r) => $r[3] ? money($r[2]) : num($r[2]),
]);
card_close();
layout_workspace_end();
