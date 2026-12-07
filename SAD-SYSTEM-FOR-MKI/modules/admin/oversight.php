<?php
/** Read-only overview of every department. The Super Admin cannot process orders, payments or stock. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_SUPER_ADMIN);
require_permission('oversight.view');
$c = oversight_counts();
$p = order_pipeline_counts();
layout_workspace_start('Portal Oversight', 'admin');
page_header('Portal Oversight', 'A read-only view of the department queues. Processing stays with Purchasing and Finance.');
grid_open(4);
metric('Open orders', num($c['open_orders'] ?? 0), num($p['incoming'] ?? 0) . ' waiting for Purchasing');
metric('Payments to verify', num($c['payments_pending'] ?? 0), 'Finance queue');
metric('Low stock items', num($c['low_stock'] ?? 0), 'Purchasing inventory');
metric('Cancellation requests', num($c['cancellations_pending'] ?? 0), 'Pending Purchasing review');
grid_close();
echo '<div class="two-col mt">';
card_open('Orders per day (last 14 days)');
bar_chart(daily_orders_by_channel(14), ['B2C', 'B2B'], false, 240, true);
card_close();
card_open('Order pipeline');
hbar_chart([['Incoming', (int) ($p['incoming'] ?? 0)], ['Confirmed', (int) ($p['confirmed'] ?? 0)], ['Preparing', (int) ($p['preparing'] ?? 0)], ['Out for delivery', (int) ($p['dispatched'] ?? 0)], ['Failed delivery', (int) ($p['failed'] ?? 0)]], false, '#1e293b');
card_close();
echo '</div>';
card_open('Latest orders (read-only)', 'mt');
data_table(list_staff_orders(['status' => 'open', 'limit' => 12]), purchasing_order_cols(), null, 'No open orders.');
card_close();
layout_workspace_end();
