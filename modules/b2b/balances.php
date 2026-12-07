<?php
/** Outstanding balances on credit and unpaid orders. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = shop_user('B2B');
handle_post(function () use ($user) {
    $proof = save_upload($_FILES['proof'] ?? null, UPLOAD_TYPES_DOCS, 'uploads', 'proof-');
    $n = pay_balance($user, input_int('order_id'), (string) input('method_code'), trim((string) input('external_reference')), $proof[0] ?? null);
    return "Payment {$n} sent to Finance. The balance clears once Finance verifies it (usually within one business day).";
});
$bal = balances($user['id']);
$term = own_business_account($user)['term'];
layout_workspace_start('Outstanding Balances', 'b2b');
page_header('Outstanding Balances', 'Orders that still have to be paid or verified by Finance.');
notice('<b>How to pay:</b> click <b>Pay</b> on the order and choose GCash, Maya, bank transfer or cheque. For GCash, Maya and bank transfer, scan the QR code and pay; for a cheque, make it payable to Metro Kitchen Innovations Inc. and type the cheque number. Finance verifies it and the balance clears.', 'blue');
$credit = b2b_credit_status($user['id']);
echo '<details class="card help-card mt"><summary class="strong">Why do I have an outstanding balance?</summary><p class="small mt">As a business partner you can order now and pay <b>after delivery</b> (cash or cheque) within your payment terms. That is buying on credit. This page lists every order you still have to pay, or that Finance still has to verify, with its due date.</p>'
    . '<p class="small">Your <b>credit limit</b> caps how much you can owe at once on pay-after-delivery orders' . ($credit['limit'] !== null ? ' (' . money($credit['limit']) . ')' : '') . '. When it is used up, pay a balance here to free it, or pay new orders now by <b>GCash, Maya or Bank transfer</b>: those never use credit. An order past its due date blocks new orders until it is paid.</p></details>';
grid_open(4);
metric('Outstanding', money($bal['outstanding']), count($bal['rows']) . ' order(s)', $bal['outstanding'] > 0 ? 'brand' : 'default');
metric('Overdue orders', num($bal['overdue']), 'Past the due date', $bal['overdue'] ? 'brand' : 'ok');
metric('Available credit', $credit['limit'] === null ? 'No limit' : money($credit['available']),
    $credit['limit'] === null ? 'Pay-later orders' : 'Used ' . money($credit['credit_used']) . ' of ' . money($credit['limit']), $credit['limit'] !== null && $credit['available'] <= 0 ? 'brand' : 'default');
metric('Payment terms', $term ? (int) $term['due_days'] . ' days' : 'None', $term ? 'Since ' . fmt_date($term['effective_at']) : 'Ask MKI to set terms');
grid_close();
card_open(null, 'mt');
$today = date('Y-m-d');
data_table($bal['rows'], [
    'PO number' => fn ($o) => e($o['order_number']),
    'Placed' => fn ($o) => e(fmt_date($o['submitted_at'])),
    'Due on' => fn ($o) => $o['credit_due_on'] ? e(fmt_date($o['credit_due_on'])) . ($o['credit_due_on'] < $today ? ' ' . badge('Overdue', 'red') : '') : '<span class="muted">Set on delivery</span>',
    'Method' => fn ($o) => e($o['payment_method']),
    'Amount' => fn ($o) => money($o['total']),
    'Payment' => fn ($o) => payment_badge($o['payment_status']),
    'Order' => fn ($o) => order_badge($o['status']),
    '' => fn ($o) => in_array($o['payment_status'], ['awaiting', 'rejected'], true)
        ? modal_button('pay-' . (int) $o['order_id'], 'Pay', 'success')
        : '<span class="small muted">Waiting for Finance</span>',
], fn ($o) => app_url('modules/b2b/order-details.php', ['id' => $o['order_id']]), 'Nothing outstanding. Thank you!');
card_close();
foreach ($bal['rows'] as $o) {
    if (!in_array($o['payment_status'], ['awaiting', 'rejected'], true)) {
        continue;
    }
    modal_open('pay-' . (int) $o['order_id'], 'Pay ' . $o['order_number'] . ' · ' . money($o['total']));
    echo '<input type="hidden" name="order_id" value="' . (int) $o['order_id'] . '">'
        . ($o['payment_status'] === 'rejected' ? '<p class="small text-brand">Your last payment for this order was rejected by Finance. Send the correct details.</p>' : '')
        . select_field('method_code', 'Payment method', B2B_BALANCE_METHODS, 'BANK_TRANSFER', 'required data-qr-select')
        . implode('', array_map(fn ($m) => qr_payment_panel($m, (float) $o['total'], $o['order_number'], 'data-qr-method="' . $m . '"' . ($m === 'BANK_TRANSFER' ? '' : ' hidden')), QR_METHODS))
        . field('external_reference', 'Reference number or cheque number', '', 'text', 'required minlength="3" maxlength="100"')
        . '<label class="field"><span>Proof of payment: receipt screenshot, deposit slip or cheque photo (JPG, PNG or PDF)</span><input type="file" name="proof" accept=".jpg,.jpeg,.png,.pdf"></label>'
        . '<p class="small muted full">GCash, Maya or bank transfer: scan the QR code and pay; the reference number fills in by itself, or type it from your app. Cheque: type the cheque number. The screenshot or photo is optional and helps Finance check it faster.</p>'
        . '<p class="small muted">Amount due: <b>' . money($o['total']) . '</b>. Finance checks the amount against the bank or the cheque before the balance clears.</p>';
    modal_close('Send payment', 'success');
}
layout_workspace_end();
