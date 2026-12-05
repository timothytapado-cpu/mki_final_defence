<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_FINANCE);
require_permission('payments.view');
$d = reversals();
layout_workspace_start('Voided / Reversed', 'finance');
page_header('Voided / Reversed', 'Verified payments that were voided, and refunds owed after approved cancellations.');
card_open('Voided payments');
data_table($d['voided'], finance_payment_cols(), finance_href(), 'No voided payments.');
card_close();
card_open('Refunds', 'mt');
data_table($d['refunds'], [
    'Payment' => fn ($r) => e($r['payment_number']),
    'Order' => fn ($r) => e($r['order_number']),
    'Amount' => fn ($r) => money($r['amount']),
    'Reason' => fn ($r) => e($r['reason']),
    'Status' => fn ($r) => badge(ucfirst($r['status']), $r['status'] === 'completed' ? 'green' : 'amber'),
    'Created' => fn ($r) => e(fmt_datetime($r['created_at'])),
], fn ($r) => app_url('modules/finance/payment-details.php', ['id' => $r['payment_id']]), 'No refunds.');
card_close();
layout_workspace_end();
