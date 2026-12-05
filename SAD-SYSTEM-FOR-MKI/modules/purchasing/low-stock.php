<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_PURCHASING);
require_permission('inventory.view');
$rows = low_stock_items();
layout_workspace_start('Low Stock Alerts', 'purchasing');
page_header('Low Stock Alerts', num(count($rows)) . ' item(s) at or below their reorder level.');
card_open();
data_table($rows, [
    'Item' => fn ($r) => '<span class="strong">' . e($r['name']) . '</span><br><span class="small muted">' . e($r['sku']) . '</span>',
    'Ledger' => fn ($r) => badge($r['kind'] === 'raw' ? 'Raw material' : 'Finished product', $r['kind'] === 'raw' ? 'slate' : 'blue'),
    'On hand' => fn ($r) => '<span class="text-brand strong">' . qty($r['stock_quantity']) . '</span> ' . e($r['base_unit']),
    'Reorder at' => fn ($r) => qty($r['low_stock_threshold']),
    'Level' => fn ($r) => (float) $r['low_stock_threshold'] > 0 ? num(100 * (float) $r['stock_quantity'] / (float) $r['low_stock_threshold']) . '%' : '—',
    'Updated' => fn ($r) => e(fmt_short($r['updated_at'])),
], fn ($r) => app_url('modules/purchasing/inventory-details.php', ['kind' => $r['kind'], 'id' => $r['variant_id']]), 'All stock levels are healthy.');
card_close();
layout_workspace_end();
