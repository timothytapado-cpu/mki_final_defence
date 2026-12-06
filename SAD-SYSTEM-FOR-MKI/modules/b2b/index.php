<?php
/** Business partner home: the orders they placed before, newest first, with "Order again" to repeat one in a click. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = shop_user('B2B');
$search = trim((string) ($_GET['search'] ?? ''));
$orders = list_own_orders($user['id'], 'all', $search);
$bal = balances($user['id']);
layout_workspace_start('Previous Orders', 'b2b');
page_header('Previous Orders', 'Welcome, ' . e($user['business_name'] ?: $user['display_name']) . '. Every purchase order you placed, newest first. Open one for details or order the same items again.', [],
    button_link(app_url('modules/b2b/quick-order.php'), 'Quick Order', 'primary') . button_link(app_url('modules/b2b/products.php'), 'Bulk Catalog'));
if ($bal['overdue']) {
    notice(icon('alert', 16) . ' You have ' . num($bal['overdue']) . ' overdue order(s), ' . money($bal['outstanding']) . ' outstanding. New orders are blocked until they are paid. <a class="link" href="' . e(app_url('modules/b2b/balances.php')) . '">Pay now</a>', 'red');
}
filter_bar(field('search', 'PO number', $search, 'search', 'placeholder="PO-2026-…"'), 'Search');
card_open(num(count($orders)) . ' order(s)', 'mt');
data_table($orders, [
    'PO number' => fn ($o) => '<span class="strong">' . e($o['order_number']) . '</span>',
    'Placed' => fn ($o) => e(fmt_date($o['submitted_at'])),
    'Items' => fn ($o) => '<span title="' . e($o['item_names']) . '">' . e(mb_strimwidth((string) $o['item_names'], 0, 60, '…')) . '</span><br><span class="small muted">' . num($o['line_count']) . ' product(s)</span>',
    'Total' => fn ($o) => money($o['total']),
    'Payment' => fn ($o) => payment_badge($o['payment_status']),
    'Status' => fn ($o) => order_badge($o['status']),
    '' => fn ($o) => post_button('Order again', ['action' => 'reorder'], 'default', null, app_url('modules/b2b/order-details.php', ['id' => $o['order_id']])),
], fn ($o) => app_url('modules/b2b/order-details.php', ['id' => $o['order_id']]),
    $search !== '' ? 'No order matches that PO number.' : 'You have not placed an order yet. Use Quick Order or the Bulk Catalog to start.');
card_close();
layout_workspace_end();
