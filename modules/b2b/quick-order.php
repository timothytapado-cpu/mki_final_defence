<?php
/** Quick Order: enter quantities for many products on one screen, then add them all to the cart. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = shop_user('B2B');
handle_post(function () use ($user) {
    $added = 0;
    foreach ((array) ($_POST['qty'] ?? []) as $offerId => $q) {
        if ((float) $q > 0) {
            cart_add($user['id'], 'B2B', (int) $offerId, (float) $q);
            $added++;
        }
    }
    if (!$added) {
        fail('Enter a quantity for at least one product.');
    }
    return ['redirect' => 'modules/b2b/cart.php', 'message' => "{$added} product(s) added to your cart."];
});
$search = trim((string) ($_GET['search'] ?? ''));
$offers = array_values(array_filter(catalog_all_offers('B2B'), fn ($p) => $search === '' || stripos($p['name'] . ' ' . $p['sku'], $search) !== false));
layout_workspace_start('Quick Order', 'b2b');
page_header('Quick Order', 'Type quantities for everything you need and add them to the cart in one step.');
echo '<form method="get" class="filter-bar card">' . field('search', 'Filter products', $search, 'search', 'placeholder="Name or SKU"') . '<button class="btn btn-default" type="submit"' . confirm_attr('Filter') . '>' . btn_text('Filter') . '</button></form>';
echo '<form method="post" class="card mt">' . csrf_field();
data_table($offers, [
    'SKU' => fn ($p) => e($p['sku']),
    'Product' => fn ($p) => '<span class="strong">' . e($p['name']) . '</span><br><span class="small muted">' . e($p['category']) . '</span>',
    'Unit' => fn ($p) => e($p['unit_name']),
    'Price (ex-VAT)' => fn ($p) => money($p['unit_price']),
    'Min. order' => fn ($p) => qty($p['min_order_qty']),
    'Available' => fn ($p) => (float) $p['available_units'] > 0 ? num($p['available_units']) : '<span class="text-brand">Out of stock</span>',
    'Quantity' => fn ($p) => '<input class="qty-input" type="number" min="0" step="1" name="qty[' . (int) $p['offer_id'] . ']" value="' . e($_POST['qty'][$p['offer_id']] ?? '') . '"' . ((float) $p['available_units'] <= 0 ? ' disabled' : '') . '>',
], null, 'No products match.');
echo '<div class="form-actions"><button class="btn btn-primary" type="submit"' . confirm_attr('Add to cart') . '>' . btn_text('Add to cart') . '</button></div></form>';
layout_workspace_end();
