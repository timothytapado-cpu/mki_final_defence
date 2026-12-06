<?php
/** Purchasing processes one order: confirm, prepare, dispatch, deliver or record a failed delivery. Payment is read-only. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_PURCHASING);
require_permission('orders.view_all');
$id = (int) ($_GET['id'] ?? 0);
handle_post(function () use ($id) {
    require_permission('orders.process');
    $to = (string) input('to');
    advance_order($id, $to, trim((string) input('reason')));
    return 'Order moved to ' . order_status_label($to) . '.';
});
$o = order_detail($id);
layout_workspace_start($o ? 'Order ' . $o['order_number'] : 'Order not found', 'purchasing');
if (!$o) {
    empty_state('Order not found', 'It may have been removed.', button_link(app_url('modules/purchasing/orders.php'), 'Back to orders', 'default'));
    layout_workspace_end();
    exit;
}
$next = PURCHASING_TRANSITIONS[$o['status']] ?? [];
$actions = '';
foreach ($next as $to) {
    if ($to === 'failed_delivery') {
        $actions .= modal_button('failed-modal', 'Delivery failed', 'warning');
        continue;
    }
    $blocked = $to === 'dispatched' && $o['payment_policy'] === 'prepaid' && $o['payment_status'] !== 'verified';
    $label = ['confirmed' => 'Confirm order', 'preparing' => 'Start preparing', 'dispatched' => $o['status'] === 'failed_delivery' ? 'Retry delivery' : 'Dispatch', 'delivered' => 'Mark delivered'][$to] ?? order_status_label($to);
    $actions .= $blocked ? '<button class="btn btn-default" disabled title="Waiting for Finance">' . e($label) . '</button>' : post_button($label, ['to' => $to], 'success');
}
page_header('Order ' . $o['order_number'], channel_badge($o['channel']) . ' ' . order_badge($o['status']) . ' <span class="muted">' . e(fmt_datetime($o['submitted_at'])) . '</span>',
    ['Orders', $o['order_number']], button_link(app_url('modules/purchasing/order-receipts.php', ['id' => $o['order_id']]), 'Print receipt', 'info') . $actions);
if ($o['payment_policy'] === 'prepaid' && $o['payment_status'] !== 'verified' && in_array('dispatched', $next, true)) {
    notice('Prepaid order: it can be dispatched once Finance verifies the payment.', 'amber');
}
$pending = array_filter($o['cancellations'], fn ($c) => $c['status'] === 'pending');
if ($pending) {
    $c = array_values($pending)[0];
    notice('The customer asked to cancel this order. <a class="link" href="' . e(app_url('modules/purchasing/cancellation-details.php', ['id' => $c['cancellation_id']])) . '">Review the request</a>.', 'amber');
}
staff_order_view($o, 'purchasing');
modal_open('failed-modal', 'Record a failed delivery');
echo '<input type="hidden" name="to" value="failed_delivery">' . textarea_field('reason', 'What happened?', '', 'required minlength="3" placeholder="e.g. Customer not home, wrong address"');
modal_close('Record failed delivery', 'warning');
layout_workspace_end();
