<?php
/** Public product page (retail offer). Adding to cart asks the visitor to sign in. */
require __DIR__ . '/includes/bootstrap.php';

$p = catalog_offer('B2C', (int) ($_GET['id'] ?? 0));
if (!$p) {
    http_response_code(404);
}
layout_public_start($p['name'] ?? 'Product not found');
echo '<div class="wrap" style="padding:32px 0">';
if (!$p) {
    empty_state('Product not found', 'This product is no longer available.', button_link(app_url(), 'Back to products', 'default'));
} else {
    $img = product_image($p['image_url']);
    $user = current_user();
    $shopHref = $user && $user['role'] === ROLE_B2C ? app_url('modules/b2c/product-details.php', ['id' => $p['offer_id']]) : app_url('login.php', ['next' => 'modules/b2c/product-details.php?id=' . $p['offer_id']]);
    echo '<p class="crumbs"><a href="' . e(app_url()) . '">Home</a> <span>/</span> ' . e($p['category']) . '</p><div class="detail mt">';
    echo $img ? '<img class="detail-img" src="' . e($img) . '" alt="' . e($p['name']) . '" onerror="this.style.visibility=\'hidden\'">' : '<div class="detail-img"><span class="product-placeholder">' . e(initials($p['name'])) . '</span></div>';
    echo '<div class="stack"><div><p class="eyebrow">' . e(strtoupper($p['category'])) . '</p><h1 style="font-size:30px;margin-top:6px">' . e($p['name']) . '</h1>'
        . '<p class="muted">' . e($p['unit_name']) . ' · SKU ' . e($p['sku']) . '</p></div>'
        . '<p style="font-size:28px;font-weight:700">' . money($p['unit_price']) . ' <span class="muted small">' . e(vat_note('B2C')) . '</span></p>'
        . '<p>' . description_html($p['description'], 'A Top Tokyo Grocers kitchen favorite.') . '</p>'
        . '<p class="small">' . expiry_badge($p['expiration_date'] ?? null) . '</p>'
        . '<p class="small ' . ((float) $p['available_units'] > 0 ? 'text-ok' : 'text-brand') . '">' . ((float) $p['available_units'] > 0 ? num($p['available_units']) . ' available' : 'Out of stock') . '</p>'
        . '<div class="row">' . button_link($shopHref, $user && $user['role'] === ROLE_B2C ? 'Buy now' : 'Log in to buy', 'primary')
        . button_link(app_url('register-retail.php'), 'Create a free account') . '</div>'
        . '<p class="small muted">Business buyer? ' . '<a class="link" href="' . e(app_url('register-business.php')) . '">Register your business</a> for wholesale prices.</p></div></div>';
    $related = catalog_related('B2C', $p['category_id'] ? (int) $p['category_id'] : null, (int) $p['offer_id']);
    if ($related) {
        echo '<div class="section-title"><h2>More in ' . e($p['category']) . '</h2></div><div class="products">';
        foreach ($related as $r) {
            product_card($r, app_url('product.php', ['id' => $r['offer_id']]), 'B2C');
        }
        echo '</div>';
    }
}
echo '</div>';
layout_public_end();
