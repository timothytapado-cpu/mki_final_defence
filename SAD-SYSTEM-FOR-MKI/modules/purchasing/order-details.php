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
    $now = (string) scalar('SELECT status FROM sales_orders WHERE order_id = ?', [$id]);
    if ($to === 'failed_delivery' && $now === 'cancelled') {
        return 'Delivery failed again: the attempt limit was reached, so the order was cancelled and its stock restored.';
    }
    return $to === 'cancelled' ? 'Order cancelled. Stock was restored and the payment voided (or a refund recorded for Finance).' : 'Order moved to ' . order_status_label($to) . '.';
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
    if ($to === 'cancelled') {
        $actions .= modal_button('cancel-order-modal', $o['status'] === 'pending' ? 'Reject order' : 'Cancel order', 'danger');
        continue;
    }
    $blocked = $to === 'dispatched' && $o['payment_policy'] === 'prepaid' && $o['payment_status'] !== 'verified';
    $label = ['confirmed' => 'Confirm order', 'preparing' => 'Start preparing', 'dispatched' => $o['status'] === 'failed_delivery' ? 'Retry delivery' : 'Dispatch', 'delivered' => 'Mark delivered'][$to] ?? order_status_label($to);
    $actions .= $blocked ? '<button class="btn btn-default" disabled title="Waiting for Finance">' . btn_text($label) . '</button>' : post_button($label, ['to' => $to], 'success');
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
$maxAttempts = (int) order_settings()['max_delivery_attempts'];
$failedAttempts = count(array_filter($o['attempts'], fn ($a) => $a['outcome'] === 'failed'));
if (in_array($o['status'], ['dispatched', 'failed_delivery'], true) && $failedAttempts > 0) {
    notice("Failed delivery attempts: {$failedAttempts} of {$maxAttempts}. The order is cancelled automatically and its stock restored after attempt {$maxAttempts} fails.", 'amber');
}
staff_order_view($o, 'purchasing');
modal_open('cancel-order-modal', $o['status'] === 'pending' ? 'Reject this order' : 'Cancel this order');
echo '<input type="hidden" name="to" value="cancelled"><p class="small muted">Stock goes back to inventory. An unpaid payment is voided; a verified payment gets a refund for Finance to complete. The customer is notified.</p>'
    . textarea_field('reason', 'Reason (shown to the customer)', '', 'required minlength="5" placeholder="e.g. Out of stock at the warehouse, customer unreachable"');
modal_close($o['status'] === 'pending' ? 'Reject order' : 'Cancel order', 'danger');
modal_open('failed-modal', 'Record a failed delivery');
echo '<input type="hidden" name="to" value="failed_delivery">' . textarea_field('reason', 'What happened?', '', 'required minlength="3" placeholder="e.g. Customer not home, wrong address"');
modal_close('Record failed delivery', 'warning');
layout_workspace_end();
