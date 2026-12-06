<?php
/** Finished products and raw materials are separate ledgers. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_PURCHASING);
require_permission('inventory.view');
$kind = ($_GET['kind'] ?? 'finished') === 'raw' ? 'raw' : 'finished';
$search = trim((string) ($_GET['search'] ?? ''));
$low = !empty($_GET['low']);
handle_post(function () {
    if (input('action') !== 'create_product') {
        return null;
    }
    require_permission('inventory.manage');
    require_permission('catalog.manage');
    $photo = save_product_photo($_FILES['photo'] ?? null);
    $variantId = create_product([
        'name' => input('name'), 'description' => input('description'), 'category_id' => input_int('category_id'),
        'retail_unit' => input('retail_unit'), 'b2c_price' => input_float('b2c_price', 0),
        'b2b_enabled' => !empty($_POST['b2b_enabled']), 'case_size' => input_int('case_size', 6), 'b2b_price' => input_float('b2b_price', 0), 'b2b_min_qty' => input_float('b2b_min_qty', 1),
        'opening_stock' => input_float('opening_stock', 0), 'reorder_level' => input_float('reorder_level', 0), 'expiration_date' => input('expiration_date'),
        'image_url' => $photo ?? trim((string) input('image_url')), 'is_active' => !empty($_POST['is_active']),
    ]);
    return ['redirect' => 'modules/purchasing/inventory-details.php', 'query' => ['kind' => 'finished', 'id' => $variantId],
        'message' => 'Product created with SKU ' . scalar('SELECT sku FROM item_variants WHERE variant_id = ?', [$variantId]) . '. It is now on the catalogs you chose.'];
});
$rows = list_stock($kind, $search, $low);
$title = $kind === 'raw' ? 'Raw Materials Inventory' : 'Finished Products Inventory';
layout_workspace_start($title, 'purchasing');
$canCreate = $kind === 'finished' && can('inventory.manage') && can('catalog.manage');
page_header($title, $kind === 'raw' ? 'Ingredients and packaging. Not sold to customers.' : 'Products sold on the B2C and B2B catalogs. Click a row to adjust its stock, expiration date or record.',
    [], $canCreate ? modal_button('create-product', 'Create product', 'success') : '');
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
if ($canCreate) {
    $cats = ['' => 'Choose a category'];
    foreach (product_categories() as $c) {
        $cats[$c['category_id']] = $c['name'];
    }
    $req = ' <span class="req" aria-hidden="true">*</span>';
    $posted = is_post() && ($_POST['_modal'] ?? '') === 'create-product';
    modal_open('create-product', 'Create product', '', true);
    echo '<input type="hidden" name="action" value="create_product">'
        . '<p class="small muted">Fields marked <span class="req">*</span> are required. The SKU (next: <strong>' . e(next_product_sku()) . '</strong>) is assigned automatically.</p>'
        . '<h4 class="modal-section">' . icon('box', 16) . ' Product details</h4><div class="form-grid">'
        . '<div class="full">' . field('name', 'Product name *', old('name'), 'text', 'required minlength="2" maxlength="200" placeholder="e.g. Yuzu ponzu 500ml" autofocus') . '</div>'
        . select_field('category_id', 'Category *', $cats, old('category_id'), 'required')
        . select_field('retail_unit', 'Sold to shoppers per *', RETAIL_UNITS, old('retail_unit', 'pack'), 'required')
        . '<div class="full">' . textarea_field('description', 'Description', old('description'), 'maxlength="2000" placeholder="What it is, size, how to use it. Shoppers see this on the product page."') . '</div></div>'
        . '<h4 class="modal-section">' . icon('image', 16) . ' Photo</h4><div class="form-grid">'
        . '<div>' . field('photo', 'Upload a photo (JPG or PNG, up to 5 MB)', '', 'file', 'accept="image/png,image/jpeg" data-preview="new-photo-preview"') . '</div>'
        . '<div>' . field('image_url', 'or paste a photo address (URL)', old('image_url'), 'url', 'placeholder="https://..."') . '</div>'
        . '<div class="full"><img id="new-photo-preview" class="photo-preview" alt="Photo preview" hidden></div></div>'
        . '<h4 class="modal-section">' . icon('tag', 16) . ' Pricing</h4><div class="form-grid">'
        . field('b2c_price', 'B2C retail price, before VAT (PHP) *', old('b2c_price'), 'number', 'required step="0.01" min="0.01" placeholder="0.00"')
        . '<div>' . checkbox_field('b2b_enabled', 'Sell to B2B partners by the case', !$posted || !empty($_POST['b2b_enabled']), 'data-toggle-target="b2b-fields"') . '</div>'
        . '<div class="full form-grid" id="b2b-fields" style="grid-template-columns:repeat(3,minmax(0,1fr))">'
        . field('case_size', 'Pieces per case *', old('case_size', '6'), 'number', 'required step="1" min="1" max="500"')
        . field('b2b_price', 'B2B price per case (PHP) *', old('b2b_price'), 'number', 'required step="0.01" min="0.01" placeholder="0.00"')
        . field('b2b_min_qty', 'Minimum order (cases)', old('b2b_min_qty', '1'), 'number', 'step="1" min="1"') . '</div></div>'
        . '<h4 class="modal-section">' . icon('calendar', 16) . ' Opening stock</h4><div class="form-grid" style="grid-template-columns:repeat(3,minmax(0,1fr))">'
        . field('opening_stock', 'Pieces on hand now', old('opening_stock', '0'), 'number', 'step="1" min="0"')
        . field('reorder_level', 'Reorder level (pieces)', old('reorder_level', '24'), 'number', 'step="1" min="0"')
        . field('expiration_date', 'Expiration date', old('expiration_date'), 'date', 'min="' . date('Y-m-d') . '"')
        . '<div class="full">' . field_help('Stock is counted in pieces. Opening stock is saved as a "Receiving" movement. You get a low-stock alert at or below the reorder level. Leave the date empty if it does not expire.') . '</div></div>'
        . checkbox_field('is_active', 'Show on the catalogs right away (untick to prepare it first)', !$posted || !empty($_POST['is_active']));
    modal_close('Create product', 'success');
}
layout_workspace_end();
