<?php
/** Finance dashboard: verification queue, collections and receivables. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_FINANCE);
require_permission('payments.view');
$k = finance_kpis();
$gw = gateway_sync_overview()['kpis'];
layout_workspace_start('Finance Dashboard', 'finance');
page_header('Finance Dashboard', 'Verify payments, reconcile collections and follow up on balances.', [], button_link(app_url('modules/finance/payments.php', ['mode' => 'queue']), 'Open verification queue', 'primary'));
grid_open(4);
metric('Waiting for verification', num($k['pending_verification'] ?? 0), num($gw['confirmed_awaiting_finance'] ?? 0) . ' already confirmed by provider', 'brand', app_url('modules/finance/payments.php', ['mode' => 'queue']), spark_payments_submitted(), 'Payment references submitted per day, last 14 days');
metric('Verified this month', money_short($k['verified_month'] ?? 0), 'Today ' . money($k['verified_today'] ?? 0), 'ok', null, spark_verified(), 'Amount verified per day, last 14 days');
metric('Outstanding receivables', money_short($k['outstanding'] ?? 0), num($k['overdue_b2b'] ?? 0) . ' overdue B2B order(s)', 'default', app_url('modules/finance/outstanding.php'));
metric('COD to reconcile', num($k['cod_to_reconcile'] ?? 0), 'Delivered, cash not yet verified', 'default', app_url('modules/finance/cod.php'));
grid_close();
echo '<div class="two-col mt">';
card_open('Verified collections (last 6 months)');
bar_chart(monthly_collections(6), ['B2C', 'B2B'], true, 240, true);
card_close();
card_open('This month by method');
hbar_chart(array_map(fn ($r) => [$r['name'], (float) $r['amount']], collected_this_month_by_method()));
card_close();
echo '</div>';
echo '<div class="two-col mt">';
card_open('Receivables aging (unpaid orders by days past due)', '', button_link(app_url('modules/finance/outstanding.php'), 'Outstanding'));
bar_chart(receivables_aging(), ['B2C', 'B2B'], true, 240, true);
echo '<p class="small muted">B2B orders are due on their payment-terms date; retail orders are due on the order date.</p>';
card_close();
card_open('Oldest in the queue');
data_table(verification_queue(8), finance_payment_cols(), finance_href(), 'Nothing to verify.');
card_close();
echo '</div>';
layout_workspace_end();
