<?php
/** Gateway sync: provider confirmations (simulated GCash / Maya / InstaPay) and payment method settings. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_FINANCE);
require_permission('payments.view');
handle_post(function () {
    require_permission('payments.verify');
    update_payment_method(input_int('method_id'), require_text('name', 2, 'Name', 80), !empty($_POST['is_active']));
    return 'Payment method saved.';
});
$g = gateway_sync_overview();
$k = $g['kpis'];
layout_workspace_start('Gateway Sync', 'finance');
page_header('Gateway Sync', 'Providers confirm payments through a signed webhook. Finance still verifies every payment.');
notice('Simulation: no real GCash, Maya or bank connection is made. Use “Simulate provider confirmation” on a pending payment, or POST a signed event to <code>api/gateway-webhook.php</code>.', 'blue');
grid_open(4);
metric('Confirmed, waiting for Finance', num($k['confirmed_awaiting_finance'] ?? 0), 'Ready to verify', 'brand');
metric('Waiting for provider', num($k['awaiting_provider'] ?? 0), 'No confirmation yet');
metric('Failed / mismatched', num($k['failed'] ?? 0), 'Check before verifying');
metric('Unmatched events', num($k['unmatched_events'] ?? 0), 'Unknown reference');
grid_close();
card_open('Transactions', 'mt');
data_table($g['transactions'], [
    'Payment' => fn ($t) => e($t['payment_number']),
    'Order' => fn ($t) => e($t['order_number']),
    'Provider' => fn ($t) => e(PROVIDER_LABEL[$t['provider']] ?? $t['provider']),
    'Reference' => fn ($t) => e($t['external_reference'] ?: '—'),
    'Amount' => fn ($t) => money($t['amount']),
    'Provider status' => fn ($t) => gateway_badge($t['provider_status']),
    'Payment' . '#2' => fn ($t) => payment_badge($t['payment_status']),
    'Updated' => fn ($t) => e(fmt_short($t['updated_at'])),
], fn ($t) => app_url('modules/finance/payment-details.php', ['id' => $t['payment_id']]), 'No gateway transactions.');
card_close();
echo '<div class="two-col-wide mt">';
card_open('Latest provider events');
data_table($g['events'], [
    'Received' => fn ($e) => e(fmt_datetime($e['received_at'])),
    'Provider' => fn ($e) => e($e['provider']),
    'Event' => fn ($e) => e($e['event_type']),
    'Payment' => fn ($e) => e($e['payment_number'] ?: '—'),
    'Result' => fn ($e) => badge($e['processing_status'], $e['processing_status'] === 'processed' ? 'green' : 'red') . ($e['error_note'] ? '<br><span class="small muted">' . e($e['error_note']) . '</span>' : ''),
], null, 'No events yet.');
card_close();
card_open('Payment methods');
foreach (list_payment_methods() as $m) {
    echo '<form method="post" class="row" style="border-bottom:1px solid #f1f5f9;padding:8px 0">' . csrf_field() . '<input type="hidden" name="method_id" value="' . (int) $m['method_id'] . '">'
        . '<input class="qty-input" style="width:200px" name="name" value="' . e($m['name']) . '" aria-label="Name"> ' . badge($m['channel'], 'slate')
        . checkbox_field('is_active', 'Active', (bool) $m['is_active']) . '<span class="small muted">' . num($m['payment_count']) . ' used</span>'
        . (can('payments.verify') ? '<button class="btn btn-default btn-sm" type="submit"' . confirm_attr('Save') . '>' . btn_text('Save') . '</button>' : '') . '</form>';
}
card_close();
echo '</div>';
layout_workspace_end();
