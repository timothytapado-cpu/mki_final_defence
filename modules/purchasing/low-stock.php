<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_PURCHASING);
require_permission('inventory.view');
$rows = low_stock_items();
$expiring = expiring_items(60);
$isOut = fn ($r) => in_array(stock_status($r['stock_quantity'], $r['low_stock_threshold'], $r['b2b_case']), ['out', 'b2b_out'], true);
$out = array_values(array_filter($rows, $isOut));
$low = array_values(array_filter($rows, fn ($r) => !$isOut($r)));
$restock = can('inventory.manage') ? ['' => fn ($r) => restock_button((int) $r['variant_id'])] : [];
layout_workspace_start('Low Stock Alerts', 'purchasing');
page_header('Low Stock Alerts', num(count($out)) . ' out of stock · ' . num(count($low)) . ' low on stock · ' . num(count($expiring)) . ' expiring within 60 days.');
card_open('Out of stock');
data_table($out, [
    'Item' => fn ($r) => '<span class="strong">' . e($r['name']) . '</span><br><span class="small muted">' . e($r['sku']) . '</span>',
    'On hand' => fn ($r) => qty($r['stock_quantity']) . ' ' . e($r['base_unit']),
    'Status' => fn ($r) => stock_badge($r['stock_quantity'], $r['low_stock_threshold'], $r['b2b_case']),
    'Reorder at' => fn ($r) => qty($r['low_stock_threshold']),
    'Updated' => fn ($r) => e(fmt_short($r['updated_at'])),
] + $restock, fn ($r) => app_url('modules/purchasing/inventory-details.php', ['id' => $r['variant_id']]), 'No product is out of stock.');
card_close();
$rows = $low;
card_open('Low stock', 'mt');
data_table($rows, [
    'Item' => fn ($r) => '<span class="strong">' . e($r['name']) . '</span><br><span class="small muted">' . e($r['sku']) . '</span>',
    'On hand' => fn ($r) => '<span class="text-brand strong">' . qty($r['stock_quantity']) . '</span> ' . e($r['base_unit']),
    'Reorder at' => fn ($r) => qty($r['low_stock_threshold']),
    'Level' => fn ($r) => (float) $r['low_stock_threshold'] > 0 ? num(100 * (float) $r['stock_quantity'] / (float) $r['low_stock_threshold']) . '%' : '—',
    'Updated' => fn ($r) => e(fmt_short($r['updated_at'])),
] + $restock, fn ($r) => app_url('modules/purchasing/inventory-details.php', ['id' => $r['variant_id']]), 'All stock levels are healthy.');
card_close();
card_open('Expiring soon (next 60 days)', 'mt');
data_table($expiring, [
    'Item' => fn ($r) => '<span class="strong">' . e($r['name']) . '</span><br><span class="small muted">' . e($r['sku']) . '</span>',
    'On hand' => fn ($r) => qty($r['stock_quantity']) . ' ' . e($r['base_unit']),
    'Expiration' => fn ($r) => expiry_badge($r['expiration_date']),
], fn ($r) => app_url('modules/purchasing/inventory-details.php', ['id' => $r['variant_id']]), 'Nothing expires in the next 60 days.');
card_close();
layout_workspace_end();
