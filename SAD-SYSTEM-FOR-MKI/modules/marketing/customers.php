<?php
/** Customer statistics: counts and segments only (Data Privacy Act). */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$f = marketing_start('Customer Statistics', 'Counts and segments only. Names and contact details are never shown to Marketing.');
$s = customer_stats($f);
$repeat = $s['repeat'];
grid_open(4);
metric('Retail accounts', num($s['totals']['b2c_accounts'] ?? 0), 'All time', 'brand');
metric('Active business partners', num($s['totals']['b2b_partners'] ?? 0), 'Approved accounts');
metric('Buying accounts', num($repeat['active'] ?? 0), 'Placed an order in range');
metric('Repeat buyers', num($repeat['repeat_buyers'] ?? 0), num(($repeat['active'] ?? 0) ? 100 * $repeat['repeat_buyers'] / $repeat['active'] : 0, 1) . '% ordered more than once', 'ok');
grid_close();
echo '<div class="two-col-wide mt">';
card_open('New accounts per month');
bar_chart($s['signups'], ['B2C', 'B2B'], false, 240);
card_close();
card_open('Order frequency');
hbar_chart(array_map(fn ($r) => [$r['bucket'], (int) $r['customers']], $s['frequency']), false, '#1e293b');
card_close();
echo '</div>';
notice('Marketing sees aggregated figures only. Individual customer records stay with the departments that process them.', 'blue');
layout_workspace_end();
