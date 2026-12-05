<?php
/** Payment lists: verification queue, per channel, and full history. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_FINANCE);
require_permission('payments.view');
$mode = (string) ($_GET['mode'] ?? 'queue');
$modes = ['queue' => ['Payment Verification', 'Pending e-wallet / bank payments and delivered cash orders, oldest first.', ['queue' => true]],
    'B2C' => ['B2C Payments', 'Retail payments.', ['channel' => 'B2C']], 'B2B' => ['B2B Payments', 'Business partner payments.', ['channel' => 'B2B']],
    'history' => ['Payment History', 'All payments, newest first (latest 300).', []]];
[$title, $sub, $base] = $modes[$mode] ?? $modes['queue'];
$f = $base + ['status' => (string) ($_GET['status'] ?? 'all'), 'method' => (string) ($_GET['method'] ?? 'all'), 'search' => trim((string) ($_GET['search'] ?? ''))];
$rows = list_payments($f);
$methods = ['all' => 'All methods'];
foreach (list_payment_methods() as $m) {
    $methods[$m['code']] = $m['name'];
}
layout_workspace_start($title, 'finance');
page_header($title, $sub);
filter_bar(field('search', 'Payment, order, reference or customer', $f['search'], 'search')
    . ($mode === 'queue' ? '' : select_field('status', 'Status', ['all' => 'All statuses'] + PAYMENT_STATUS, $f['status'])) . select_field('method', 'Method', $methods, $f['method']));
card_open(null, 'mt');
data_table($rows, finance_payment_cols(), finance_href(), $mode === 'queue' ? 'The queue is empty.' : 'No payments found.');
card_close();
layout_workspace_end();
