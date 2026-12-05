<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_PURCHASING);
require_permission('inventory.view');
$type = (string) ($_GET['type'] ?? 'all');
$search = trim((string) ($_GET['search'] ?? ''));
$rows = list_movements($type, $search);
layout_workspace_start('Inventory History', 'purchasing');
page_header('Inventory History', 'Every stock change, newest first (latest 300).');
filter_bar(field('search', 'Item, SKU or reason', $search, 'search') . select_field('type', 'Type', ['all' => 'All types'] + MOVEMENT_LABEL, $type));
card_open(null, 'mt');
data_table($rows, [
    'When' => fn ($m) => e(fmt_datetime($m['created_at'])),
    'Item' => fn ($m) => e($m['name']) . '<br><span class="small muted">' . e($m['sku']) . '</span>',
    'Type' => fn ($m) => e(MOVEMENT_LABEL[$m['movement_type']] ?? $m['movement_type']),
    'Change' => fn ($m) => '<span class="' . ((float) $m['quantity_delta'] < 0 ? 'text-brand' : 'text-ok') . '">' . ((float) $m['quantity_delta'] > 0 ? '+' : '') . qty($m['quantity_delta']) . '</span> ' . e($m['base_unit']),
    'Reason' => fn ($m) => e($m['reason']),
    'By' => fn ($m) => e($m['performed_by_role'] ?: 'System'),
], fn ($m) => app_url('modules/purchasing/inventory-details.php', ['kind' => $m['item_type'] === 'raw_material' ? 'raw' : 'finished', 'id' => $m['variant_id']]), 'No movements.');
card_close();
layout_workspace_end();
