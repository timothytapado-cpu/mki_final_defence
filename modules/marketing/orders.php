<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$f = marketing_start('Order Statistics', 'Order volume, outcomes and delivery speed.');
$s = order_stats($f);
$sum = $s['summary'];
grid_open(4);
metric('Orders', num($sum['total'] ?? 0), 'In range', 'brand');
metric('Completed', num($sum['completed'] ?? 0), num(($sum['total'] ?? 0) ? 100 * $sum['completed'] / $sum['total'] : 0, 1) . '%', 'ok');
metric('Cancelled', num($sum['cancelled'] ?? 0), num(($sum['total'] ?? 0) ? 100 * $sum['cancelled'] / $sum['total'] : 0, 1) . '%');
metric('Avg. hours to deliver', num($sum['avg_hours_to_deliver'] ?? 0, 1), 'From order to delivery');
grid_close();
echo '<div class="two-col-wide mt">';
card_open('Orders by status');
hbar_chart(array_map(fn ($r) => [order_status_label($r['status']), (int) $r['n']], $s['byStatus']), false, '#1e293b');
card_close();
card_open('By channel');
data_table($s['byChannel'], ['Channel' => fn ($r) => channel_badge($r['channel']), 'Orders' => fn ($r) => num($r['n']), 'Cancelled' => fn ($r) => num($r['cancelled']),
    'Cancel rate' => fn ($r) => num($r['n'] ? 100 * $r['cancelled'] / $r['n'] : 0, 1) . '%']);
echo '<p class="small muted mt">Average units per order: ' . num($sum['avg_units'] ?? 0, 1) . '</p>';
card_close();
echo '</div>';
layout_workspace_end();
