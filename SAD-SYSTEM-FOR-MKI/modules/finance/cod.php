<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_FINANCE);
require_permission('payments.view');
$rows = collect_on_delivery_payments();
$toReconcile = array_filter($rows, fn ($p) => $p['status'] === 'awaiting' && $p['order_status'] === 'delivered');
layout_workspace_start('COD Collections', 'finance');
page_header('COD Collections', 'Cash on delivery and pay-after-delivery orders. Verify the cash once the rider remits it.');
grid_open(3);
metric('Delivered, to reconcile', num(count($toReconcile)), money(array_sum(array_column($toReconcile, 'amount'))), count($toReconcile) ? 'brand' : 'ok');
metric('Still out for delivery', num(count(array_filter($rows, fn ($p) => $p['status'] === 'awaiting' && $p['order_status'] !== 'delivered' && $p['order_status'] !== 'cancelled'))), 'Not collected yet');
metric('Verified', num(count(array_filter($rows, fn ($p) => $p['status'] === 'verified'))), 'In the latest 300');
grid_close();
card_open(null, 'mt');
data_table($rows, finance_payment_cols(), finance_href(), 'No collect-on-delivery payments.');
card_close();
layout_workspace_end();
