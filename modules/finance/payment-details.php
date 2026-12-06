<?php
/** One payment: verify (issues the official receipt), reject, void with a logged reason, refunds and gateway sync. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_FINANCE);
require_permission('payments.view');
$id = (int) ($_GET['id'] ?? 0);
handle_post(function () use ($id) {
    $action = (string) input('action');
    if ($action === 'verify') {
        require_permission('payments.verify');
        $or = verify_payment($id, (float) input_float('amount_received', 0), trim((string) input('reference')), trim((string) input('note')));
        return "Payment verified. Official receipt {$or} issued.";
    }
    if ($action === 'reject') {
        require_permission('payments.verify');
        reject_payment($id, require_text('reason', 5, 'Reason', 500));
        return 'Payment rejected. The customer has been notified.';
    }
    if ($action === 'void') {
        require_permission('payments.void');
        void_payment($id, trim((string) input('reason')));
        return 'Payment voided and receipt cancelled. A new payment record was opened for the balance.';
    }
    if ($action === 'refund') {
        require_permission('payments.verify');
        complete_refund(input_int('refund_id'));
        return 'Refund marked as completed.';
    }
    if ($action === 'simulate') {
        require_permission('payments.verify');
        gateway_simulate_confirmation($id);
        return 'Simulated provider confirmation received. You still need to verify the payment.';
    }
    return null;
});
$d = payment_detail($id);
layout_workspace_start($d ? 'Payment ' . $d['payment']['payment_number'] : 'Payment not found', 'finance');
if (!$d) {
    empty_state('Payment not found', '', button_link(app_url('modules/finance/payments.php'), 'Back', 'default'));
    layout_workspace_end();
    exit;
}
$p = $d['payment'];
$cod = in_array($p['method_code'], COLLECT_ON_DELIVERY, true);
$canVerify = can('payments.verify') && in_array($p['status'], ['pending', 'awaiting'], true) && $p['order_status'] !== 'cancelled'
    && (!$cod || in_array($p['order_status'], ['delivered', 'completed'], true));
$actions = ($canVerify ? modal_button('verify-modal', 'Verify payment', 'success') : '')
    . ($p['status'] === 'pending' && can('payments.verify') ? modal_button('reject-modal', 'Reject', 'danger') : '')
    . ($p['status'] === 'verified' && can('payments.void') ? modal_button('void-modal', 'Void payment', 'danger') : '')
    . ($p['receipt_number'] ? button_link(app_url('modules/finance/receipt.php', ['id' => $p['order_id']]), 'Receipt') : '');
page_header('Payment ' . $p['payment_number'], payment_badge($p['status']) . ' ' . channel_badge($p['channel']) . ' <span class="muted">' . e($p['method_name']) . '</span>', ['Payments', $p['payment_number']], button_link(app_url('modules/finance/order-receipts.php', ['id' => $p['order_id']]), 'Print order receipt', 'info') . $actions);
if ($cod && $p['status'] === 'awaiting' && !in_array($p['order_status'], ['delivered', 'completed'], true)) {
    notice('Collect-on-delivery: verify this payment after the order is delivered (order is ' . e(strtolower(order_status_label($p['order_status']))) . ').', 'blue');
}
$gt = $d['gateway']['transaction'];
if ($gt && $gt['provider_status'] === 'succeeded' && $p['status'] === 'pending') {
    notice(e(PROVIDER_LABEL[$gt['provider']] ?? $gt['provider']) . ' confirmed this payment. Check the amount and reference, then verify it.', 'ok');
}
echo '<div class="two-col"><div class="stack">';
card_open('Payment');
detail_list([['Amount due', '<span class="strong">' . money($p['amount']) . '</span>'], ['Order', '<a class="link" href="' . e(app_url('modules/finance/order-details.php', ['id' => $p['order_id']])) . '">' . e($p['order_number']) . '</a> ' . order_badge($p['order_status'])],
    ['Customer', e($p['billing_name'])], ['Method', e($p['method_name'])], ['Reference', e($p['external_reference'])], ['Policy', e(label_for($p['payment_policy']))],
    ['Due on', e(fmt_date($p['credit_due_on']))], ['Submitted', e(fmt_datetime($p['created_at']))], ['Verified', e(fmt_datetime($p['confirmed_at']))],
    ['Receipt', $p['receipt_number'] ? e($p['receipt_number']) . ' ' . badge(ucfirst((string) $p['receipt_status']), $p['receipt_status'] === 'issued' ? 'green' : 'slate') : null],
    ['Proof of payment', $p['has_proof'] ? '<a class="link" target="_blank" href="' . e(app_url('modules/finance/proof.php', ['id' => $p['payment_id']])) . '">Open proof</a>' : '<span class="muted">None uploaded</span>']]);
card_close();
card_open('Order items');
data_table($d['items'], [
    'Item' => fn ($i) => e($i['item_name_snapshot']),
    'Qty' => fn ($i) => qty($i['quantity']) . ' ' . e($i['unit_snapshot']),
    'Price' => fn ($i) => money($i['unit_price']),
]);
card_close();
if ($d['refunds']) {
    card_open('Refunds');
    data_table($d['refunds'], [
        'Created' => fn ($r) => e(fmt_datetime($r['created_at'])),
        'Amount' => fn ($r) => money($r['amount']),
        'Reason' => fn ($r) => e($r['reason']),
        'Status' => fn ($r) => badge(ucfirst($r['status']), $r['status'] === 'completed' ? 'green' : 'amber'),
        '' => fn ($r) => $r['status'] === 'pending' ? post_button('Mark refunded', ['action' => 'refund', 'refund_id' => $r['refund_id']], 'success', 'Confirm that the money was returned to the customer?') : '',
    ]);
    card_close();
}
echo '</div><div class="stack">';
card_open('Gateway sync (simulated)');
if (!$gt) {
    echo '<p class="small muted">No provider transaction. Cash, cheque and COD payments are verified manually.</p>';
} else {
    detail_list([['Provider', e(PROVIDER_LABEL[$gt['provider']] ?? $gt['provider'])], ['Provider status', gateway_badge($gt['provider_status'])], ['Reference', e($gt['external_reference'])], ['Updated', e(fmt_datetime($gt['updated_at']))]]);
    foreach ($d['gateway']['events'] as $ev) {
        echo '<p class="small muted">' . e(fmt_datetime($ev['received_at'])) . ' · ' . e($ev['event_type']) . ' · ' . e($ev['processing_status']) . ($ev['error_note'] ? ' · ' . e($ev['error_note']) : '') . '</p>';
    }
    if ($gt['provider_status'] !== 'succeeded' && $p['status'] === 'pending' && can('payments.verify')) {
        echo '<div class="mt">' . post_button('Simulate provider confirmation', ['action' => 'simulate'], 'info') . '</div><p class="small muted mt">For the demo: acts as if ' . e(PROVIDER_LABEL[$gt['provider']] ?? '') . ' sent its signed webhook.</p>';
    }
}
card_close();
card_open('Status history');
status_timeline($d['history'], PAYMENT_STATUS);
card_close();
echo '</div></div>';
modal_open('verify-modal', 'Verify payment');
echo '<input type="hidden" name="action" value="verify"><p class="small muted">Confirm the money was received. This issues the official receipt' . ($p['payment_policy'] === 'prepaid' ? ' and allows Purchasing to dispatch the order' : '') . '.</p>'
    . '<div class="form-grid">' . field('amount_received', 'Amount received', number_format((float) $p['amount'], 2, '.', ''), 'number', 'step="0.01" required')
    . field('reference', 'Reference / OR of deposit', $p['external_reference'] ?? '') . '<div class="full">' . textarea_field('note', 'Note (optional)') . '</div></div>';
modal_close('Verify and issue receipt', 'success');
modal_open('reject-modal', 'Reject payment');
echo '<input type="hidden" name="action" value="reject">' . textarea_field('reason', 'Why could it not be verified?', '', 'required minlength="5" placeholder="e.g. Reference number not found in GCash statement"');
modal_close('Reject payment', 'danger');
modal_open('void-modal', 'Void verified payment');
echo '<input type="hidden" name="action" value="void"><p class="small muted">Voiding cancels the official receipt and reopens the balance. The reason is kept in the audit trail.</p>'
    . textarea_field('reason', 'Reason for the reversal (at least 10 characters)', '', 'required minlength="10"');
modal_close('Void payment', 'danger');
layout_workspace_end();
