<?php
/** Business partner dashboard: open orders, balances, payment terms and monthly spend. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = shop_user('B2B');
$active = list_own_orders($user['id'], 'active');
$bal = balances($user['id']);
$account = own_business_account($user);
$stats = spend_stats($user['id']);
$spend = monthly_spend($user['id'], 6);
$frequent = frequent_offers($user['id'], 'B2B', 4);
layout_workspace_start('Dashboard', 'b2b');
page_header('Welcome, ' . ($user['business_name'] ?: $user['display_name']), 'Your wholesale account at a glance.', [],
    button_link(app_url('modules/b2b/quick-order.php'), 'Quick Order', 'primary') . button_link(app_url('modules/b2b/products.php'), 'Bulk Catalog'));
grid_open(4);
metric('Open purchase orders', num(count($active)), 'Not yet completed', 'default', app_url('modules/b2b/orders.php'));
metric('Outstanding balance', money($bal['outstanding']), count($bal['rows']) . ' unpaid order(s)', $bal['outstanding'] > 0 ? 'brand' : 'default', app_url('modules/b2b/balances.php'));
metric('Overdue', num($bal['overdue']), 'Past the due date', $bal['overdue'] ? 'brand' : 'ok', app_url('modules/b2b/balances.php'));
metric('Payment terms', $account['term'] ? (int) $account['term']['due_days'] . ' days' : 'None', 'Lifetime spend ' . money_short($stats['spent']));
grid_close();
echo '<div class="two-col mt">';
card_open('Monthly spend (last 6 months)');
bar_chart($spend, ['Spend'], true, 240);
card_close();
card_open('Reorder favorites');
if (!$frequent) {
    echo '<p class="empty">Your most ordered products will appear here.</p>';
}
echo '<ul class="list-plain">';
foreach ($frequent as $p) {
    echo '<li><span><a class="link" href="' . e(app_url('modules/b2b/product-details.php', ['id' => $p['offer_id']])) . '">' . e($p['name']) . '</a><br><span class="small muted">' . money($p['unit_price']) . ' · min ' . qty($p['min_order_qty']) . '</span></span>'
        . add_to_cart_form('B2B', $p) . '</li>';
}
echo '</ul>';
card_close();
echo '</div>';
card_open('Active purchase orders', 'mt', button_link(app_url('modules/b2b/orders.php'), 'View all'));
data_table(array_slice($active, 0, 8), [
    'PO number' => fn ($o) => e($o['order_number']),
    'Placed' => fn ($o) => e(fmt_date($o['submitted_at'])),
    'Total' => fn ($o) => money($o['total']),
    'Payment' => fn ($o) => payment_badge($o['payment_status']),
    'Due' => fn ($o) => e($o['credit_due_on'] ? fmt_date($o['credit_due_on']) : '—'),
    'Status' => fn ($o) => order_badge($o['status']),
], fn ($o) => app_url('modules/b2b/order-details.php', ['id' => $o['order_id']]), 'No active purchase orders.');
card_close();
layout_workspace_end();
