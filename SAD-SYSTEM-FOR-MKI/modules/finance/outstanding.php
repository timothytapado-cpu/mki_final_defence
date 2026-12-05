<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_FINANCE);
require_permission('payments.view');
$d = outstanding_payments();
$today = date('Y-m-d');
layout_workspace_start('Outstanding Balances', 'finance');
page_header('Outstanding Balances', 'Unpaid, unverified and rejected payments on open orders.');
grid_open(3);
metric('Total outstanding', money(array_sum(array_column($d['rows'], 'amount'))), num(count($d['rows'])) . ' payment(s)', 'brand');
metric('Overdue (B2B terms)', num(count(array_filter($d['rows'], fn ($p) => $p['credit_due_on'] && $p['credit_due_on'] < $today))), 'Past the due date');
metric('Customers with balances', num(count($d['byPartner'])), 'Retail and business');
grid_close();
echo '<div class="two-col mt">';
card_open('Payments');
$cols = finance_payment_cols();
$cols['Due'] = fn ($p) => $p['credit_due_on'] ? e(fmt_date($p['credit_due_on'])) . ($p['credit_due_on'] < $today ? ' ' . badge('Overdue', 'red') : '') : '—';
data_table($d['rows'], $cols, finance_href(), 'Nothing outstanding.');
card_close();
card_open('By customer');
data_table(array_slice($d['byPartner'], 0, 15), [
    'Customer' => fn ($r) => e($r['billing_name']) . ' ' . channel_badge($r['channel']),
    'Orders' => fn ($r) => num($r['orders']),
    'Balance' => fn ($r) => money($r['balance']) . ($r['overdue'] ? '<br><span class="small text-brand">' . (int) $r['overdue'] . ' overdue</span>' : ''),
]);
card_close();
echo '</div>';
layout_workspace_end();
