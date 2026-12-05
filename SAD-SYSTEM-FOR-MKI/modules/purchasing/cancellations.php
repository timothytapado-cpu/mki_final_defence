<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_PURCHASING);
require_permission('cancellations.review');
$status = in_array($_GET['status'] ?? '', ['pending', 'approved', 'rejected', 'all'], true) ? $_GET['status'] : 'pending';
$rows = list_cancellations($status);
layout_workspace_start('Cancellation Requests', 'purchasing');
page_header('Cancellation Requests', 'Approving restores the stock and voids or refunds the payment.');
tabs(array_map(fn ($s) => [ucfirst($s), app_url('modules/purchasing/cancellations.php', ['status' => $s]), $s === $status], ['pending', 'approved', 'rejected', 'all']));
card_open();
data_table($rows, [
    'Order' => fn ($c) => e($c['order_number']),
    'Channel' => fn ($c) => channel_badge($c['channel']),
    'Customer' => fn ($c) => e($c['billing_name']),
    'Reason' => fn ($c) => e(mb_strimwidth($c['reason'], 0, 60, '…')),
    'Order status' => fn ($c) => order_badge($c['order_status']),
    'Payment' => fn ($c) => payment_badge($c['payment_status']),
    'Requested' => fn ($c) => e(fmt_datetime($c['requested_at'])),
    'Decision' => fn ($c) => badge(ucfirst($c['status']), ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red'][$c['status']] ?? 'slate'),
], fn ($c) => app_url('modules/purchasing/cancellation-details.php', ['id' => $c['cancellation_id']]), 'No requests.');
card_close();
layout_workspace_end();
