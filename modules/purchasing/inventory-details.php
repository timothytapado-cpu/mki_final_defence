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
        $now = stock_item($kind, $id);
        return $delta != 0 ? 'Stock ' . ($delta > 0 ? 'added' : 'removed') . ': ' . qty(abs($delta)) . ' ' . $now['base_unit'] . '. On hand is now ' . qty($now['stock_quantity']) . ' ' . $now['base_unit'] . '.' : 'Reorder level saved.';
    }
    if ($action === 'expiry') {
        require_permission('inventory.manage');
        $date = trim((string) input('expiration_date'));
        set_expiration_date($kind, $id, $date === '' ? null : $date);
        return $date === '' ? 'Expiration date cleared.' : 'Expiration date set to ' . fmt_date($date) . '.';
    }
    if ($action === 'offer') {
        require_permission('catalog.manage');
        $min = input('min_order_qty') === '' ? null : (float) input_float('min_order_qty');
        update_offer(input_int('offer_id'), (float) input_float('unit_price', 0), !empty($_POST['is_active']), $min);
        return 'Offer saved.';
    }
    if ($action === 'item') {
        require_permission('catalog.manage');
        $photo = save_product_photo($_FILES['photo'] ?? null);
        $cat = input_int('category_id');
        update_item(input_int('item_id'), require_text('name', 2, 'Name', 200), trim((string) input('description')) ?: null, !empty($_POST['is_active']),
            $photo ?? trim((string) input('image_url')), $cat > 0 ? $cat : null);
        return empty($_POST['is_active']) ? 'Product record saved. It is now hidden from the catalogs.' : 'Product record saved.';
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
    button_link(app_url('modules/purchasing/inventory.php', ['kind' => $kind]), 'Back to list', 'ghost')
    . ($canManage ? modal_button('adjust-modal', 'Adjust stock', 'primary') . modal_button('expiry-modal', 'Set expiration date', 'warning') : '')
    . ($canCatalog ? modal_button('item-modal', 'Edit product record', 'default') : ''));
if (!$item['item_active']) {
    notice(icon('ban', 16) . ' This product is <strong>inactive</strong>: shoppers and partners cannot see or order it. ' . ($canCatalog ? 'Use <em>Edit product record</em> and tick "Active" to show it again.' : ''), 'amber');
}
if ($expDays = days_to_expiry($item['expiration_date'])) {
    if ($expDays < 0) {
        notice(icon('alert', 16) . ' The stock on hand expired ' . abs($expDays) . ' days ago. Remove it with <em>Adjust stock</em> (Manual adjustment) and set the date of the new batch.', 'red');
    } elseif ($expDays <= 30) {
        notice(icon('alert', 16) . ' The stock on hand expires in ' . $expDays . ' days (' . e(fmt_date($item['expiration_date'])) . ').', 'amber');
    }
}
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
            . ($canCatalog ? '<div><button class="btn btn-primary btn-sm" type="submit">' . btn_text('Save offer') . '</button></div>' : '') . '</form>';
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
$cats = [];
foreach (product_categories() as $c) {
    $cats[$c['category_id']] = $c['name'];
}
$unit = e($item['base_unit']);
modal_open('adjust-modal', 'Adjust stock');
echo '<input type="hidden" name="action" value="adjust">'
    . '<div class="notice notice-blue" data-stock-preview data-on-hand="' . e((string) (float) $item['stock_quantity']) . '" data-unit="' . $unit . '">On hand now: ' . qty($item['stock_quantity']) . ' ' . $unit . '</div>'
    . segmented_field('direction', 'What are you doing?', ['in' => ['Add stock', 'plus'], 'out' => ['Remove stock', 'minus']], (string) old('direction', 'in'))
    . '<div class="form-grid">'
    . field('delta', 'Quantity (' . $unit . ')', old('delta'), 'number', 'step="' . ($kind === 'raw' ? '0.001' : '1') . '" min="0" placeholder="0"')
    . select_field('movement_type', 'Type', ['receiving' => 'Receiving / production', 'manual_adjustment' => 'Manual adjustment (count, spoilage, expired)'], old('movement_type', 'receiving'))
    . '<div class="full">' . textarea_field('reason', 'Reason', old('reason'), 'required minlength="3" placeholder="e.g. Delivery from supplier, DR #1234 / 6 pcs damaged in storage"') . '</div>'
    . '<div class="full">' . field_help('The reason is kept in the stock movements history and the audit trail. Stock cannot go below zero.') . '</div>'
    . field('threshold', 'New reorder level (optional)', old('threshold'), 'number', 'step="0.001" min="0" placeholder="Now ' . e(qty($item['low_stock_threshold'])) . '"')
    . '<div>' . field_help('Leave empty to keep it. A low-stock alert shows at or below this level.') . '</div></div>';
modal_close('Save adjustment');
modal_open('expiry-modal', 'Set expiration date');
echo '<input type="hidden" name="action" value="expiry">'
    . '<p class="small">Now: ' . expiry_badge($item['expiration_date']) . '</p>'
    . field('expiration_date', 'Best-before date of the stock on hand', old('expiration_date', $item['expiration_date'] ? substr($item['expiration_date'], 0, 10) : ''), 'date')
    . field_help('When a new batch arrives, use the date of the batch that expires first. Leave empty and save to clear the date for items that do not expire. Items expiring within 60 days appear on the dashboard.');
modal_close('Save date', 'warning');
modal_open('item-modal', 'Edit product record', '', false, 'data-confirm-uncheck="is_active" data-confirm-uncheck-message="Hide ' . e($item['name']) . ' from the B2C and B2B catalogs? Shoppers will no longer be able to order it."');
echo '<input type="hidden" name="action" value="item"><input type="hidden" name="item_id" value="' . (int) $item['item_id'] . '">'
    . field('name', 'Name', old('name', $item['name']), 'text', 'required minlength="2" maxlength="200"')
    . ($kind === 'finished' && $cats ? select_field('category_id', 'Category', $cats, old('category_id', (string) $item['category_id'])) : '')
    . textarea_field('description', 'Description', old('description', $item['description']))
    . ($photo ? '<img id="edit-photo-preview" class="photo-preview" src="' . e($photo) . '" alt="Current photo">' : '<img id="edit-photo-preview" class="photo-preview" alt="Photo preview" hidden>')
    . field('photo', 'Replace photo (JPG or PNG, up to 5 MB)', '', 'file', 'accept="image/png,image/jpeg" data-preview="edit-photo-preview"')
    . field('image_url', 'or photo address (URL)', old('image_url', $item['image_url'] ?? ''), 'text', 'placeholder="https://..."')
    . checkbox_field('is_active', 'Active (shown in catalogs)', (bool) $item['item_active'])
    . field_help('Prices and catalog availability per channel are in the Catalog offers card.');
modal_close('Save changes');
layout_workspace_end();
