<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_PURCHASING);
require_permission('cancellations.review');
$id = (int) ($_GET['id'] ?? 0);
handle_post(function () use ($id) {
    $decision = input('decision') === 'approved' ? 'approved' : 'rejected';
    review_cancellation($id, $decision, require_text('reason', 3, 'Reason', 500));
    return $decision === 'approved' ? 'Cancellation approved. Stock restored.' : 'Cancellation declined.';
});
$cr = one('SELECT order_id, status, reason, requested_at, review_reason, reviewed_at FROM cancellation_requests WHERE cancellation_id = ?', [$id]);
$o = $cr ? order_detail((int) $cr['order_id']) : null;
layout_workspace_start('Cancellation request', 'purchasing');
if (!$o) {
    empty_state('Request not found', '', button_link(app_url('modules/purchasing/cancellations.php'), 'Back', 'default'));
    layout_workspace_end();
    exit;
}
$actions = $cr['status'] === 'pending' ? modal_button('approve-modal', 'Approve cancellation', 'danger') . modal_button('reject-modal', 'Decline') : '';
page_header('Cancel ' . $o['order_number'] . '?', badge(ucfirst($cr['status']), ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red'][$cr['status']]), ['Cancellation Requests', $o['order_number']], $actions);
card_open('Request');
detail_list([['Customer reason', e($cr['reason'])], ['Requested', e(fmt_datetime($cr['requested_at']))], ['Order status', order_badge($o['status'])], ['Payment', payment_badge($o['payment_status'])],
    ['Decision note', e($cr['review_reason'])], ['Decided', e(fmt_datetime($cr['reviewed_at']))]]);
if ($cr['status'] === 'pending' && !in_array($o['status'], CANCELLABLE, true)) {
    notice('This order has already been dispatched, so it can no longer be cancelled. Decline the request.', 'amber');
}
if ($o['payment_status'] === 'verified') {
    notice('The payment was already verified. Approving creates a refund for Finance to complete.', 'blue');
}
card_close();
echo '<div class="mt"></div>';
staff_order_view($o, 'purchasing');
foreach (['approve' => ['approved', 'Approve cancellation', 'danger', 'Stock goes back to inventory and the customer is notified.'], 'reject' => ['rejected', 'Decline request', 'default', 'The customer is told why.']] as $k => [$dec, $label, $variant, $help]) {
    modal_open($k . '-modal', $label);
    echo '<input type="hidden" name="decision" value="' . $dec . '"><p class="small muted">' . e($help) . '</p>' . textarea_field('reason', 'Note to the customer', '', 'required minlength="3"');
    modal_close($label, $variant);
}
layout_workspace_end();
