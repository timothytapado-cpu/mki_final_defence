<?php
/** Outstanding balances on credit and unpaid orders. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = shop_user('B2B');
$bal = balances($user['id']);
$term = own_business_account($user)['term'];
layout_workspace_start('Outstanding Balances', 'b2b');
page_header('Outstanding Balances', 'Orders that still have to be paid or verified by Finance.');
$credit = b2b_credit_status($user['id']);
grid_open(4);
metric('Outstanding', money($bal['outstanding']), count($bal['rows']) . ' order(s)', $bal['outstanding'] > 0 ? 'brand' : 'default');
metric('Overdue orders', num($bal['overdue']), 'Past the due date', $bal['overdue'] ? 'brand' : 'ok');
metric('Available credit', $credit['limit'] === null ? 'No limit' : money(max(0, $credit['limit'] - $credit['outstanding'])), $credit['limit'] === null ? '' : 'Limit ' . money($credit['limit']), $credit['limit'] !== null && $credit['outstanding'] >= $credit['limit'] ? 'brand' : 'default');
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
], fn ($o) => app_url('modules/b2b/order-details.php', ['id' => $o['order_id']]), 'Nothing outstanding. Thank you!');
card_close();
layout_workspace_end();
