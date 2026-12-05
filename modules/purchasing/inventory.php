<?php
/** Finished products and raw materials are separate ledgers. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_PURCHASING);
require_permission('inventory.view');
$kind = ($_GET['kind'] ?? 'finished') === 'raw' ? 'raw' : 'finished';
$search = trim((string) ($_GET['search'] ?? ''));
$low = !empty($_GET['low']);
$rows = list_stock($kind, $search, $low);
$title = $kind === 'raw' ? 'Raw Materials Inventory' : 'Finished Products Inventory';
layout_workspace_start($title, 'purchasing');
page_header($title, $kind === 'raw' ? 'Ingredients and packaging. Not sold to customers.' : 'Products sold on the B2C and B2B catalogs.');
filter_bar(field('search', 'Name or SKU', $search, 'search') . checkbox_field('low', 'Low stock only', $low));
card_open(null, 'mt');
$cols = [
    'Item' => fn ($r) => '<span class="strong">' . e($r['name']) . '</span><br><span class="small muted">' . e($r['sku']) . '</span>',
    'Category' => fn ($r) => e($r['category'] ?: '—'),
    'On hand' => fn ($r) => qty($r['stock_quantity']) . ' ' . e($r['base_unit']),
    'Reorder at' => fn ($r) => qty($r['low_stock_threshold']),
    'Expiration' => fn ($r) => expiry_badge($r['expiration_date']),
    'Status' => fn ($r) => $r['is_low'] ? badge('Low stock', 'red') : badge('OK', 'green'),
];
if ($kind === 'finished') {
    $cols['B2C price'] = fn ($r) => implode('', array_map(fn ($o) => $o['channel'] === 'B2C' ? money($o['unit_price']) . (!$o['is_active'] ? ' <span class="muted small">(off)</span>' : '') : '', $r['offers'])) ?: '—';
    $cols['B2B price'] = fn ($r) => implode('', array_map(fn ($o) => $o['channel'] === 'B2B' ? money($o['unit_price']) . (!$o['is_active'] ? ' <span class="muted small">(off)</span>' : '') : '', $r['offers'])) ?: '—';
}
$cols['Updated'] = fn ($r) => e(fmt_short($r['updated_at']));
data_table($rows, $cols, fn ($r) => app_url('modules/purchasing/inventory-details.php', ['kind' => $kind, 'id' => $r['variant_id']]), 'No items found.');
card_close();
layout_workspace_end();
