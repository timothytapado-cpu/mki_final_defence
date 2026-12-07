<?php
/** Purchasing dashboard: what needs action now, order flow and stock alerts. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_PURCHASING);
require_permission('orders.view_all');
$c = order_pipeline_counts();
$low = low_stock_count();
$out = out_of_stock_count();
$cancels = list_cancellations('pending');
$needs = list_staff_orders(['status' => 'needs_action', 'limit' => 8]);
layout_workspace_start('Purchasing Dashboard', 'purchasing');
page_header('Purchasing Dashboard', 'Orders to confirm, prepare and deliver, plus stock that needs attention.');
grid_open(4);
metric('Incoming orders', num($c['incoming'] ?? 0), num($c['incoming_b2c'] ?? 0) . ' B2C · ' . num($c['incoming_b2b'] ?? 0) . ' B2B', 'brand', app_url('modules/purchasing/orders.php', ['mode' => 'incoming']), spark_orders(), 'Orders received per day, last 14 days');
metric('In preparation', num(($c['confirmed'] ?? 0) + ($c['preparing'] ?? 0)), num($c['confirmed'] ?? 0) . ' confirmed · ' . num($c['preparing'] ?? 0) . ' preparing', 'default', app_url('modules/purchasing/orders.php', ['mode' => 'fulfillment']), spark_status('confirmed'), 'Orders confirmed per day, last 14 days');
metric('Out for delivery', num($c['dispatched'] ?? 0), num($c['failed'] ?? 0) . ' failed deliveries', ($c['failed'] ?? 0) ? 'brand' : 'default', app_url('modules/purchasing/orders.php', ['mode' => 'fulfillment']), spark_status('dispatched'), 'Dispatches per day, last 14 days');
metric('Needs restocking', num($low), $low ? num($out) . ' out of stock · ' . num($low - $out) . ' low' : 'All stock levels are healthy', $low ? 'brand' : 'ok', app_url('modules/purchasing/low-stock.php'));
grid_close();
echo '<div class="two-col mt">';
card_open('Orders received (last 14 days)');
bar_chart(daily_orders_by_channel(14), ['B2C', 'B2B'], false, 240, true);
card_close();
card_open('Cancellation requests', '', button_link(app_url('modules/purchasing/cancellations.php'), 'Review'));
if (!$cancels) {
    echo '<p class="empty">No pending requests.</p>';
}
echo '<ul class="list-plain">';
foreach (array_slice($cancels, 0, 6) as $cr) {
    echo '<li><span><a class="link" href="' . e(app_url('modules/purchasing/cancellation-details.php', ['id' => $cr['cancellation_id']])) . '">' . e($cr['order_number']) . '</a><br><span class="small muted">' . e(mb_strimwidth($cr['reason'], 0, 50, '…')) . '</span></span><span class="small muted">' . e(fmt_short($cr['requested_at'])) . '</span></li>';
}
echo '</ul>';
card_close();
echo '</div>';
echo '<div class="grid grid-3 mt">';
$del = delivery_outcomes(90);
card_open('Delivery success rate (last 90 days)');
if ($del['total']) {
    echo '<p class="metric-value">' . e(num($del['success_rate'])) . '%</p><p class="small muted">' . num($del['delivered']) . ' delivered · ' . num($del['failed']) . ' failed of ' . num($del['total']) . ' attempts</p>';
    share_bar([['Delivered', $del['delivered'], '#15803d'], ['Failed', $del['failed'], '#c8102e']]);
} else {
    echo '<p class="empty">No completed delivery attempts yet.</p>';
}
card_close();
card_open('Items expiring soon', '', button_link(app_url('modules/purchasing/low-stock.php'), 'View'));
$exp = expiry_buckets();
array_sum(array_column($exp, 'Products')) ? hbar_chart(array_map(fn ($r) => [$r['label'], $r['Products']], $exp), false, '#d97706') : print('<p class="empty">No stock expires in the next 90 days.</p>');
echo '<p class="small muted mt">Products in stock, by days until their expiration date. Expired items are hidden from the shop.</p>';
card_close();
card_open('Order status funnel (last 90 days)');
hbar_chart(order_status_funnel(90), false, '#1d4ed8');
card_close();
echo '</div>';
card_open('Needs action', 'mt', button_link(app_url('modules/purchasing/orders.php', ['mode' => 'incoming']), 'All incoming'));
data_table($needs, purchasing_order_cols(), fn ($o) => app_url('modules/purchasing/order-details.php', ['id' => $o['order_id']]), 'Nothing waiting. Nice work!');
card_close();
layout_workspace_end();
