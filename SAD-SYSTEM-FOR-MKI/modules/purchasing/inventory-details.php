<?php
/** One stock item: adjust quantity / reorder level, edit the product record and its B2C / B2B offers. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_PURCHASING);
require_permission('inventory.view');
$kind = ($_GET['kind'] ?? 'finished') === 'raw' ? 'raw' : 'finished';
$id = (int) ($_GET['id'] ?? 0);
handle_post(function () use ($kind, $id) {
    $action = (string) input('action');
    if ($action === 'adjust') {
        require_permission('inventory.manage');
        $delta = (float) input_float('delta', 0);
        if (input('direction') === 'out') {
            $delta = -abs($delta);
        }
        $threshold = input('threshold') === '' ? null : (float) input_float('threshold');
        adjust_stock($kind, $id, $delta, (string) input('movement_type'), trim((string) input('reason')), $threshold);
        return 'Stock updated.';
    }
    if ($action === 'expiry') {
        require_permission('inventory.manage');
        $date = trim((string) input('expiration_date'));
        set_expiration_date($kind, $id, $date === '' ? null : $date);
        return 'Expiration date saved.';
    }
    if ($action === 'offer') {
        require_permission('catalog.manage');
        $min = input('min_order_qty') === '' ? null : (float) input_float('min_order_qty');
        update_offer(input_int('offer_id'), (float) input_float('unit_price', 0), !empty($_POST['is_active']), $min);
        return 'Offer saved.';
    }
    if ($action === 'item') {
        require_permission('catalog.manage');
        update_item(input_int('item_id'), require_text('name', 2, 'Name', 200), trim((string) input('description')) ?: null, !empty($_POST['is_active']), trim((string) input('image_url')));
        return 'Product record saved.';
    }
    return null;
});
$item = stock_item($kind, $id);
layout_workspace_start($item['name'] ?? 'Item not found', 'purchasing');
if (!$item) {
    empty_state('Item not found', '', button_link(app_url('modules/purchasing/inventory.php', ['kind' => $kind]), 'Back', 'default'));
    layout_workspace_end();
    exit;
}
$canManage = can('inventory.manage');
$canCatalog = can('catalog.manage');
$offers = $kind === 'finished' ? offers_for_variant($id) : [];
$isLow = (float) $item['stock_quantity'] <= (float) $item['low_stock_threshold'];
page_header($item['name'], e($item['sku']) . ' · ' . e($item['category'] ?: 'Uncategorized') . ' ' . ($isLow ? badge('Low stock', 'red') : badge('In stock', 'green')),
    [$kind === 'raw' ? 'Raw Materials' : 'Finished Products', $item['sku']],
    ($canManage ? modal_button('adjust-modal', 'Adjust stock', 'primary') . modal_button('expiry-modal', 'Set expiration date') : '') . ($canCatalog ? modal_button('item-modal', 'Edit product record') : ''));
$expDays = days_to_expiry($item['expiration_date']);
grid_open(4);
metric('On hand', qty($item['stock_quantity']) . ' ' . $item['base_unit'], 'Updated ' . fmt_short($item['stock_updated_at']), $isLow ? 'brand' : 'default');
metric('Reorder level', qty($item['low_stock_threshold']) . ' ' . $item['base_unit'], 'Alert when at or below');
metric('Expiration date', fmt_date($item['expiration_date']), $expDays === null ? 'Not set' : ($expDays < 0 ? 'Expired ' . abs($expDays) . ' days ago' : $expDays . ' days left'), $expDays !== null && $expDays <= 60 ? 'brand' : 'default');
metric('Product record', $item['item_active'] ? 'Active' : 'Inactive', $kind === 'raw' ? 'Raw material' : 'Finished product');
grid_close();
echo '<div class="two-col mt"><div class="stack">';
card_open('Stock movements');
data_table(movements_for_variant($id), [
    'When' => fn ($m) => e(fmt_datetime($m['created_at'])),
    'Type' => fn ($m) => e(MOVEMENT_LABEL[$m['movement_type']] ?? $m['movement_type']),
    'Change' => fn ($m) => '<span class="' . ((float) $m['quantity_delta'] < 0 ? 'text-brand' : 'text-ok') . '">' . ((float) $m['quantity_delta'] > 0 ? '+' : '') . qty($m['quantity_delta']) . '</span>',
    'Reason' => fn ($m) => e($m['reason']),
    'By' => fn ($m) => e($m['performed_by_role'] ?: 'System'),
], null, 'No movements yet.');
card_close();
echo '</div><div class="stack">';
if ($kind === 'finished') {
    card_open('Catalog offers');
    foreach ($offers as $o) {
        echo '<form method="post" class="stack" style="border-bottom:1px solid #f1f5f9;padding-bottom:12px;margin-bottom:12px">' . csrf_field()
            . '<input type="hidden" name="action" value="offer"><input type="hidden" name="offer_id" value="' . (int) $o['offer_id'] . '">'
            . '<p class="strong">' . channel_badge($o['channel']) . ' ' . e($o['unit_name']) . '</p><div class="form-grid">'
            . field('unit_price', 'Price (' . (prices_include_vat($o['channel']) ? 'VAT incl.' : 'before VAT') . ')', $o['unit_price'], 'number', 'step="0.01" min="0"' . ($canCatalog ? '' : ' disabled'))
            . field('min_order_qty', 'Minimum order', qty($o['min_order_qty']), 'number', 'step="1" min="1"' . ($canCatalog ? '' : ' disabled')) . '</div>'
            . checkbox_field('is_active', 'Offered on the ' . e($o['channel']) . ' catalog', (bool) $o['is_active'], $canCatalog ? '' : 'disabled')
            . ($canCatalog ? '<div><button class="btn btn-default btn-sm" type="submit">' . btn_text('Save offer') . '</button></div>' : '') . '</form>';
    }
    if (!$offers) {
        echo '<p class="empty">Not offered on any catalog.</p>';
    }
    card_close();
}
card_open('Product record');
$photo = product_image($item['image_url']);
if ($photo) {
    echo '<img src="' . e($photo) . '" alt="' . e($item['name']) . '" style="width:100%;max-height:220px;object-fit:contain;border-radius:10px;background:#f8fafc;margin-bottom:12px">';
}
detail_list([['Name', e($item['name'])], ['Description', description_html($item['description'])], ['Variant', e($item['variant_key'])], ['Base unit', e($item['base_unit'])], ['Expiration date', expiry_badge($item['expiration_date'])]]);
card_close();
echo '</div></div>';
modal_open('adjust-modal', 'Adjust stock');
echo '<input type="hidden" name="action" value="adjust"><div class="form-grid">'
    . select_field('direction', 'Direction', ['in' => 'Add stock (+)', 'out' => 'Remove stock (−)'])
    . field('delta', 'Quantity (' . e($item['base_unit']) . ')', '', 'number', 'step="0.001" min="0"')
    . select_field('movement_type', 'Type', ['receiving' => 'Receiving / production', 'manual_adjustment' => 'Manual adjustment (count, spoilage)'])
    . field('threshold', 'Reorder level (optional)', '', 'number', 'step="0.001" min="0" placeholder="' . e(qty($item['low_stock_threshold'])) . '"')
    . '<div class="full">' . textarea_field('reason', 'Reason', '', 'required minlength="3"') . '</div></div>';
modal_close('Save adjustment');
modal_open('expiry-modal', 'Set expiration date');
echo '<input type="hidden" name="action" value="expiry">'
    . field('expiration_date', 'Expiration date of the stock on hand', $item['expiration_date'] ? substr($item['expiration_date'], 0, 10) : '', 'date')
    . '<p class="small muted">Leave empty if this item does not expire.</p>';
modal_close('Save date');
modal_open('item-modal', 'Edit product record');
echo '<input type="hidden" name="action" value="item"><input type="hidden" name="item_id" value="' . (int) $item['item_id'] . '">'
    . field('name', 'Name', $item['name'], 'text', 'required') . textarea_field('description', 'Description', $item['description'])
    . field('image_url', 'Photo address (URL)', $item['image_url'] ?? '', 'url', 'placeholder="https://..."')
    . checkbox_field('is_active', 'Active (shown in catalogs)', (bool) $item['item_active']);
modal_close('Save');
layout_workspace_end();
