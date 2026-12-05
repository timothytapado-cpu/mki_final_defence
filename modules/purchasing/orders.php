<?php
/** Order lists: incoming (pending), per channel, and fulfillment (confirmed to delivery). */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_PURCHASING);
require_permission('orders.view_all');
$mode = (string) ($_GET['mode'] ?? 'incoming');
$modes = ['incoming' => ['Incoming Orders', 'New orders waiting for confirmation.', ['status' => 'pending']],
    'B2C' => ['B2C Orders', 'Retail orders from Top Tokyo Grocers.', ['channel' => 'B2C']],
    'B2B' => ['B2B Orders', 'Purchase orders from business partners.', ['channel' => 'B2B']],
    'fulfillment' => ['Order Fulfillment', 'Confirmed orders being prepared, dispatched or retried.', ['status' => 'fulfillment']]];
[$title, $sub, $base] = $modes[$mode] ?? $modes['incoming'];
$status = (string) ($_GET['status'] ?? '');
$search = trim((string) ($_GET['search'] ?? ''));
$filters = $base + ['search' => $search];
if ($status !== '' && in_array($mode, ['B2C', 'B2B'], true)) {
    $filters['status'] = $status;
}
$orders = list_staff_orders($filters);
layout_workspace_start($title, 'purchasing');
page_header($title, $sub . ' ' . num(count($orders)) . ' shown.');
$fields = field('search', 'Order or customer', $search, 'search');
if (in_array($mode, ['B2C', 'B2B'], true)) {
    $fields .= select_field('status', 'Status', ['' => 'All statuses', 'open' => 'Open'] + ORDER_STATUS, $status);
}
filter_bar($fields);
card_open(null, 'mt');
data_table($orders, purchasing_order_cols(), fn ($o) => app_url('modules/purchasing/order-details.php', ['id' => $o['order_id']]), 'No orders here.');
card_close();
layout_workspace_end();
