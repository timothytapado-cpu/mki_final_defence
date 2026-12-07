<?php
/**
 * Shared customer pages for the two sales channels. modules/b2c/* (Top Tokyo Grocers retail) and
 * modules/b2b/* (business partner workspace) are thin files that call these with their channel.
 * Every read is scoped to the signed-in customer's own records and to their own channel's catalog.
 */

const PAY_HINTS = [
    'GCASH' => 'Scan the QR code below with your phone camera and tap Pay on the GCash (simulation) screen. The GCash reference number then fills in below.',
    'MAYA' => 'Scan the QR code below with your phone camera and tap Pay on the Maya (simulation) screen. The Maya reference number then fills in below.',
    'BANK_TRANSFER' => 'Scan the QR code below with your phone camera and tap Pay on the bank (simulation) screen. The transfer reference number then fills in below.',
    'COD' => 'Pay the rider in cash when your order arrives.',
    'CASH_AFTER_DELIVERY' => 'Pay in cash within your payment terms after delivery.',
    'CHEQUE_AFTER_DELIVERY' => 'Issue a cheque within your payment terms after delivery.',
];

function portal_of(string $channel): string
{
    return $channel === 'B2B' ? 'b2b' : 'b2c';
}

function shop_url(string $channel, string $file, array $q = []): string
{
    return app_url('modules/' . portal_of($channel) . '/' . $file, $q);
}

/** Signed-in customer of this channel. A business account that is not approved yet is sent to its status page. */
function shop_user(string $channel): array
{
    if ($channel === 'B2B') {
        $user = require_role(ROLE_B2B);
        if ($user['status'] !== 'active') {
            redirect_to('modules/b2b/status.php');
        }
        require_permission('shop.b2b');
    } else {
        $user = require_role(ROLE_B2C);
        require_permission('shop.b2c');
    }
    return $user;
}

function shop_start(string $channel, string $title): void
{
    $channel === 'B2B' ? layout_workspace_start($title, 'b2b') : layout_retail_start($title);
}

function shop_end(string $channel): void
{
    $channel === 'B2B' ? layout_workspace_end() : layout_retail_end();
}

/** Add-to-cart form used on product cards and product pages. */
function add_to_cart_form(string $channel, array $p, bool $large = false): string
{
    if ((float) $p['available_units'] <= 0) {
        return '<button class="btn btn-default' . ($large ? '' : ' btn-sm') . '" disabled>' . btn_text('Out of stock') . '</button>';
    }
    $min = $channel === 'B2B' ? (float) $p['min_order_qty'] : 1;
    $anchor = 'add-' . (int) $p['offer_id'];
    $back = preg_replace('/#.*$/', '', (string) ($_SERVER['REQUEST_URI'] ?? '')) . '#' . $anchor;
    // With JavaScript the item is added in place (no reload); without it the page returns to this same product.
    return '<form method="post" action="' . e(shop_url($channel, 'cart.php')) . '" class="row" style="margin-top:8px;scroll-margin-top:120px" id="' . $anchor . '" data-ajax-cart>' . csrf_field()
        . '<input type="hidden" name="action" value="add"><input type="hidden" name="offer_id" value="' . (int) $p['offer_id'] . '">'
        . '<input type="hidden" name="back" value="' . e($back) . '">'
        . qty_stepper('quantity', qty($min), $min, '', 'Quantity', (float) $p['available_units'])
        . '<button class="btn btn-primary' . ($large ? '' : ' btn-sm') . '" type="submit"' . confirm_attr('Add to cart') . '>' . btn_text('Add to cart') . '</button></form>';
}

// ---------------------------------------------------------------------
// Catalog
// ---------------------------------------------------------------------
function shop_products_page(string $channel): void
{
    shop_user($channel);
    $f = ['search' => trim((string) ($_GET['search'] ?? '')), 'category' => (int) ($_GET['category'] ?? 0), 'sort' => (string) ($_GET['sort'] ?? 'featured'),
        'page' => (int) ($_GET['page'] ?? 1), 'pageSize' => 12];
    $catalog = catalog_browse($channel, $f);
    $title = $channel === 'B2B' ? 'Bulk Catalog' : 'Shop by category';
    shop_start($channel, $title);
    page_header($title, $channel === 'B2B' ? 'Wholesale prices before VAT. Minimum order quantities apply.' : (prices_include_vat('B2C') ? 'Prices include VAT.' : 'Prices are before VAT; ' . num(vat_rate() * 100) . '% VAT is added at checkout.'), [],
        $channel === 'B2B' ? button_link(shop_url($channel, 'quick-order.php'), 'Quick Order', 'primary') : '');
    echo '<form method="get" class="filter-bar card">' . field('search', 'Search', $f['search'], 'search', 'placeholder="Product name or SKU"')
        . '<input type="hidden" name="category" value="' . e($f['category'] ?: '') . '">'
        . select_field('sort', 'Sort by', ['featured' => 'Featured', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'name' => 'Name'], $f['sort'])
        . '<button class="btn btn-primary" type="submit"' . confirm_attr('Search') . '>' . btn_text('Search') . '</button></form>';
    echo '<div class="chips mt"><a class="chip ' . (!$f['category'] ? 'active' : '') . '" href="' . e(shop_url($channel, 'products.php', ['search' => $f['search'], 'sort' => $f['sort']])) . '">All</a>';
    foreach (catalog_categories($channel) as $c) {
        echo '<a class="chip ' . ($f['category'] === (int) $c['category_id'] ? 'active' : '') . '" href="'
            . e(shop_url($channel, 'products.php', ['category' => $c['category_id'], 'search' => $f['search'], 'sort' => $f['sort']])) . '">' . e($c['name']) . ' <span class="muted">' . (int) $c['product_count'] . '</span></a>';
    }
    echo '</div>';
    if (!$catalog['items']) {
        empty_state('No products found', 'Try another search or category.');
    } else {
        echo '<p class="small muted mb">' . num($catalog['total']) . ' products</p><div class="products">';
        foreach ($catalog['items'] as $p) {
            product_card($p, shop_url($channel, 'product-details.php', ['id' => $p['offer_id']]), $channel, add_to_cart_form($channel, $p));
        }
        echo '</div>';
        pagination($catalog['total'], $catalog['page'], $catalog['pageSize']);
    }
    shop_end($channel);
}

function shop_product_page(string $channel): void
{
    shop_user($channel);
    $p = catalog_offer($channel, (int) ($_GET['id'] ?? 0));
    shop_start($channel, $p['name'] ?? 'Product not found');
    if (!$p) {
        empty_state('Product not found', 'This product is not in your catalog.', button_link(shop_url($channel, 'products.php'), 'Back to catalog', 'default'));
        shop_end($channel);
        return;
    }
    $img = product_image($p['image_url']);
    echo '<p class="crumbs"><a href="' . e(shop_url($channel, 'products.php')) . '">Catalog</a> <span>/</span> ' . e($p['category']) . '</p>';
    flash_messages();
    echo '<div class="detail mt">' . ($img ? '<img class="detail-img" src="' . e($img) . '" alt="' . e($p['name']) . '" onerror="this.style.visibility=\'hidden\'">' : '<div class="detail-img"><span class="product-placeholder">' . e(initials($p['name'])) . '</span></div>')
        . '<div class="stack"><div><p class="eyebrow">' . e(strtoupper((string) $p['category'])) . '</p><h1 style="font-size:28px;margin-top:6px">' . e($p['name']) . '</h1>'
        . '<p class="muted">' . e($p['unit_name']) . ' · SKU ' . e($p['sku']) . '</p></div>'
        . '<p style="font-size:26px;font-weight:700">' . money($p['unit_price']) . ' <span class="muted small">' . e($channel === 'B2B' ? 'per unit, before VAT' : vat_note('B2C')) . '</span></p>'
        . '<p>' . description_html($p['description'], 'A Top Tokyo Grocers kitchen favorite.') . '</p>';
    detail_list(array_filter([
        ['Availability', (float) $p['available_units'] > 0 ? '<span class="text-ok">' . e(availability_text($p)) . '</span>' : '<span class="text-brand">Out of stock' . ((float) ($p['stock_quantity'] ?? 0) > 0 && (float) ($p['base_quantity'] ?? 1) > 1 ? ': ' . e(lcfirst(availability_text($p))) : '') . '</span>'],
        $channel === 'B2B' ? ['Minimum order', qty($p['min_order_qty']) . ' × ' . e($p['unit_name'])] : null,
        ['Selling unit', e($p['unit_name'])],
        ['Expiration date', expiry_badge($p['expiration_date'] ?? null)],
    ]));
    echo add_to_cart_form($channel, $p, true) . '</div></div>';
    $related = catalog_related($channel, $p['category_id'] ? (int) $p['category_id'] : null, (int) $p['offer_id']);
    if ($related) {
        echo '<div class="section-title"><h2>You may also like</h2></div><div class="products">';
        foreach ($related as $r) {
            product_card($r, shop_url($channel, 'product-details.php', ['id' => $r['offer_id']]), $channel, add_to_cart_form($channel, $r));
        }
        echo '</div>';
    }
    shop_end($channel);
}

// ---------------------------------------------------------------------
// Cart and checkout
// ---------------------------------------------------------------------
function cart_totals_html(array $cart): string
{
    $html = '<div class="totals"><div><span>Subtotal' . ($cart['vat_inclusive'] ? ' (VAT included)' : '') . '</span><span>' . money($cart['subtotal']) . '</span></div>';
    $html .= '<div class="muted"><span>VAT ' . num($cart['vat_rate'] * 100) . '%' . ($cart['vat_inclusive'] ? ' (included)' : '') . '</span><span>' . money($cart['vat']) . '</span></div>';
    $html .= '<div><span>Delivery fee</span><span>' . ((float) $cart['delivery_fee'] > 0 ? money($cart['delivery_fee']) : 'Free') . '</span></div>';
    $html .= '<div class="grand"><span>Total</span><span>' . money($cart['total']) . '</span></div></div>';
    $free = (float) ($cart['free_delivery_threshold'] ?? 0);
    if ($free > 0) {
        $html .= (float) $cart['subtotal'] >= $free
            ? '<p class="small text-ok mt">You qualify for free delivery (orders of ' . money($free) . ' or more).</p>'
            : '<p class="small muted mt">Add ' . money($free - (float) $cart['subtotal']) . ' more for free delivery (orders of ' . money($free) . ' or more).</p>';
    }
    return $html;
}

function shop_cart_page(string $channel): void
{
    $user = shop_user($channel);
    // Add to cart from a product card without reloading the page (assets/js/main.js sends this).
    if (is_post() && input('action') === 'add' && (input('ajax') === '1' || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch')) {
        header('Content-Type: application/json');
        try {
            verify_csrf();
            tx(fn () => cart_add($user['id'], $channel, input_int('offer_id'), (float) input_float('quantity', 1)));
            $name = (string) scalar('SELECT i.name FROM catalog_offers o JOIN item_selling_units su ON su.selling_unit_id = o.selling_unit_id
                                       JOIN item_variants v ON v.variant_id = su.variant_id JOIN items i ON i.item_id = v.item_id WHERE o.offer_id = ?', [input_int('offer_id')]);
            echo json_encode(['ok' => true, 'message' => ($name ?: 'Item') . ' added to your cart.', 'count' => cart_count($user['id']),
                'cart_url' => shop_url($channel, 'cart.php')]);
        } catch (AppError $e) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    handle_post(function () use ($user, $channel) {
        $action = (string) input('action');
        if ($action === 'add') {
            cart_add($user['id'], $channel, input_int('offer_id'), (float) input_float('quantity', 1));
            $back = (string) input('back');
            if ($back !== '' && str_starts_with($back, '/') && !str_contains($back, '//')) {
                // Redirect after the transaction commits (handle_post does it), never exit here.
                return ['location' => $back, 'message' => 'Added to your cart.'];
            }
            return 'Added to your cart.';
        }
        if ($action === 'update') {
            foreach ((array) ($_POST['qty'] ?? []) as $itemId => $q) {
                cart_set_quantity($user['id'], (int) $itemId, (float) $q);
            }
            return 'Cart updated.';
        }
        if ($action === 'remove') {
            cart_remove($user['id'], input_int('cart_item_id'));
            return 'Item removed.';
        }
        return null;
    });
    $cart = cart_view($user['id'], $channel);
    shop_start($channel, 'Cart');
    page_header($channel === 'B2B' ? 'Cart' : 'Your cart', null, [], button_link(shop_url($channel, 'products.php'), 'Continue shopping'));
    if (!$cart['items']) {
        empty_state('Your cart is empty', 'Browse the catalog and add products to your cart.', button_link(shop_url($channel, 'products.php'), 'Browse products', 'primary'));
        shop_end($channel);
        return;
    }
    echo '<div class="two-col"><section class="card"><form method="post" id="cart-form">' . csrf_field() . '<input type="hidden" name="action" value="update"></form>';
    data_table($cart['items'], [
        'Product' => fn ($i) => '<span class="strong">' . e($i['name']) . '</span><br><span class="small muted">' . e($i['sku']) . ' · ' . e($i['unit_name']) . '</span>'
            . ($channel === 'B2B' && (float) $i['quantity'] < (float) $i['min_order_qty'] ? '<br><span class="small text-brand">Minimum ' . qty($i['min_order_qty']) . '</span>' : '')
            . (!empty($i['expiration_date']) && $i['expiration_date'] < date('Y-m-d') ? '<br>' . badge('Expired: remove before checkout', 'red') : '')
            . ((float) $i['quantity'] > max(0, (float) $i['available_units']) ? '<br>' . badge((float) $i['available_units'] > 0 ? 'Only ' . qty($i['available_units']) . ' available' : 'Out of stock', 'red') : ''),
        'Price' => fn ($i) => money($i['unit_price']),
        'Quantity' => fn ($i) => qty_stepper('qty[' . (int) $i['cart_item_id'] . ']', qty($i['quantity']), 0, 'form="cart-form"', 'Quantity', (float) $i['available_units']),
        'Line total' => fn ($i) => money((float) $i['quantity'] * ((float) $i['unit_price'] - (float) $i['unit_discount'])),
        '' => fn ($i) => post_button('Remove', ['action' => 'remove', 'cart_item_id' => $i['cart_item_id']], 'ghost-danger'),
    ], shop_product_href($channel), 'Nothing to show yet.', 0);
    echo '<div class="form-actions"><button class="btn btn-default" form="cart-form" type="submit"' . confirm_attr('Update quantities') . '>' . btn_text('Update quantities') . '</button></div></section>';
    echo '<section class="card"><h2 style="font-size:16px">Order summary</h2>' . cart_totals_html($cart)
        . (($over = cart_over_stock($cart)) ? '<p class="notice notice-red mt">' . e(stock_problem_text($over)) . '</p><div class="mt"><button class="btn btn-primary" style="width:100%" type="button" disabled>' . btn_text('Proceed to checkout') . '</button></div>'
            : '<div class="mt">' . button_link(shop_url($channel, 'checkout.php'), 'Proceed to checkout', 'primary', 'style="width:100%"') . '</div>')
        . '<p class="small muted mt">' . ($channel === 'B2B' ? 'VAT is added to wholesale prices.' : (prices_include_vat('B2C') ? 'All prices include VAT.' : 'VAT is added to the prices at checkout.')) . '</p></section></div>';
    shop_end($channel);
}

function shop_product_href(string $channel): callable
{
    return fn ($i) => shop_url($channel, 'product-details.php', ['id' => $i['offer_id']]);
}

function shop_checkout_page(string $channel): void
{
    $user = shop_user($channel);
    handle_post(function () use ($user, $channel) {
        $method = (string) input('method_code');
        $proof = in_array($method, PREPAID_METHODS, true) ? save_upload($_FILES['proof'] ?? null, UPLOAD_TYPES_DOCS, 'uploads', 'proof-') : null;
        $res = checkout($user, $channel, [
            'method_code' => $method, 'external_reference' => trim((string) input('external_reference')), 'proof_object_key' => $proof[0] ?? null,
            'address_id' => input_int('address_id') ?: null, 'recipient_name' => trim((string) input('recipient_name')),
            'recipient_phone' => trim((string) input('recipient_phone')), 'delivery_address' => trim((string) input('delivery_address')),
        ]);
        return ['redirect' => 'modules/' . portal_of($channel) . '/order-details.php', 'query' => ['id' => $res['order_id']],
            'message' => "Order {$res['order_number']} placed. Total " . money($res['total']) . '.'];
    });
    $cart = cart_view($user['id'], $channel);
    $methods = payment_methods_for($channel);
    $addresses = list_addresses($user['id']);
    $profile = $channel === 'B2B' ? one('SELECT * FROM business_profiles WHERE user_id = ?', [$user['id']])
        : one('SELECT * FROM customer_profiles WHERE user_id = ?', [$user['id']]);
    $term = $channel === 'B2B' ? own_business_account($user)['term'] : null;
    shop_start($channel, 'Checkout');
    page_header('Checkout', null, [], button_link(shop_url($channel, 'cart.php'), 'Back to cart'));
    if (!$cart['items']) {
        empty_state('Your cart is empty', 'Add products before checking out.', button_link(shop_url($channel, 'products.php'), 'Browse products', 'primary'));
        shop_end($channel);
        return;
    }
    $first = $addresses[0] ?? null;
    $defName = old('recipient_name', $first['recipient_name'] ?? ($channel === 'B2B' ? $profile['contact_name'] ?? '' : $profile['full_name'] ?? ''));
    $defPhone = old('recipient_phone', $first['phone'] ?? ($profile['phone'] ?? ''));
    $defAddr = old('delivery_address', $first['address_text'] ?? ($channel === 'B2B' ? $profile['business_address'] ?? '' : ''));
    $chosen = old('method_code', $methods[0]['code'] ?? '');
    echo '<form method="post" enctype="multipart/form-data" class="two-col">' . csrf_field() . '<div class="stack">';
    card_open('1. Delivery details');
    if ($addresses) {
        echo '<label class="field"><span>Saved address</span><select name="address_id"><option value="">Enter a new address</option>';
        foreach ($addresses as $a) {
            echo '<option value="' . (int) $a['address_id'] . '" data-address="' . e($a['address_text']) . '" data-name="' . e($a['recipient_name']) . '" data-phone="' . e($a['phone']) . '"'
                . ((string) old('address_id', $first['address_id']) === (string) $a['address_id'] ? ' selected' : '') . '>' . e(($a['label'] ? $a['label'] . ' · ' : '') . $a['address_text']) . '</option>';
        }
        echo '</select></label>';
    }
    echo '<div class="form-grid mt">' . field('recipient_name', 'Recipient name', $defName, 'text', 'required') . field('recipient_phone', 'Recipient phone', $defPhone, 'tel', 'required')
        . '<div class="full">' . textarea_field('delivery_address', 'Delivery address', $defAddr, 'required') . '</div></div>';
    card_close();
    card_open('2. Payment method');
    // B2B: pay-after-delivery orders are credit and must fit in the available credit; bank transfer (pay now) always can.
    $credit = $channel === 'B2B' ? b2b_credit_status($user['id']) : null;
    $overCredit = $credit && $credit['limit'] !== null && (float) $cart['total'] > $credit['available'] + 0.005;
    if ($credit && $credit['limit'] !== null) {
        echo '<p class="notice ' . ($overCredit ? 'notice-amber' : 'notice-blue') . '">Available credit: <b>' . money($credit['available']) . '</b> (limit ' . money($credit['limit']) . ', used ' . money($credit['credit_used']) . ').'
            . ($overCredit ? ' This order (' . money($cart['total']) . ') is more than your available credit, so pay-after-delivery is not available. Pay now by <b>GCash, Maya or Bank transfer</b>, lower the order, or <a class="link" href="' . e(app_url('modules/b2b/balances.php')) . '">pay an outstanding balance</a> first.'
                : ' Orders paid after delivery use this credit; paying now (GCash, Maya, Bank transfer) does not.') . '</p>';
    }
    if ($overCredit && !in_array($chosen, PREPAID_METHODS, true)) {
        $chosen = current(array_filter(array_column($methods, 'code'), fn ($c) => in_array($c, PREPAID_METHODS, true))) ?: $chosen;
    }
    echo '<div class="radio-list">';
    foreach ($methods as $m) {
        $prepaid = in_array($m['code'], PREPAID_METHODS, true);
        $blocked = $overCredit && !$prepaid;
        echo '<label class="radio-card' . ($blocked ? ' is-disabled' : '') . '"><input type="radio" name="method_code" value="' . e($m['code']) . '" data-prepaid="' . ($prepaid ? 1 : 0) . '" data-hint="' . e(PAY_HINTS[$m['code']] ?? '') . '"'
            . ($chosen === $m['code'] && !$blocked ? ' checked' : '') . ($blocked ? ' disabled' : ' required') . '><span><span class="strong">' . e($m['name']) . '</span><br><span class="small muted">'
            . e($blocked ? 'Not available: order is above your available credit' : ($prepaid ? 'Pay now, then Finance verifies your payment' : ($m['code'] === 'COD' ? 'Pay when your order arrives' : 'Pay after delivery within your terms'))) . '</span></span></label>';
    }
    echo '</div><p class="notice notice-blue mt" data-pay-hint>' . e(PAY_HINTS[$chosen] ?? '') . '</p>'
        . '<div data-prepaid-fields class="form-grid"><div class="full">' . implode('', array_map(
            fn ($m) => qr_payment_panel($m['code'], (float) $cart['total'], checkout_bill((int) $user['id']), 'data-qr-method="' . e($m['code']) . '"' . ($chosen === $m['code'] ? '' : ' hidden')),
            array_filter($methods, fn ($m) => in_array($m['code'], QR_METHODS, true)))) . '</div>'
        . field('external_reference', 'Payment reference number', old('external_reference'), 'text', 'data-required-if-prepaid placeholder="e.g. 1234 567 890" maxlength="100"')
        . '<label class="field"><span>Screenshot of your receipt (optional, JPG, PNG or PDF)</span><input type="file" name="proof" accept=".png,.jpg,.jpeg,.pdf"></label>'
        . '<p class="small muted full">Type the reference number exactly as shown in your GCash, Maya or bank app. The screenshot is optional and helps Finance check it faster.</p></div>';
    if ($channel === 'B2B') {
        echo '<p class="small muted mt">' . ($term ? 'Your payment terms: ' . (int) $term['due_days'] . ' days after delivery.' : 'No payment terms on file. Prepaid methods recommended.') . '</p>';
    }
    card_close();
    echo '</div><section class="card"><h2 style="font-size:16px">Order summary</h2><ul class="list-plain mt">';
    foreach ($cart['items'] as $i) {
        echo '<li><span>' . e($i['name']) . ' <span class="muted">× ' . qty($i['quantity']) . '</span></span><span>' . money((float) $i['quantity'] * ((float) $i['unit_price'] - (float) $i['unit_discount'])) . '</span></li>';
    }
    $over = cart_over_stock($cart);
    echo '</ul>' . cart_totals_html($cart) . ($over ? '<p class="notice notice-red mt">' . e(stock_problem_text($over)) . ' <a class="link" href="' . e(shop_url($channel, 'cart.php')) . '">Go to cart</a></p>' : '')
        . '<button class="btn btn-success mt" style="width:100%" type="submit"' . ($over ? ' disabled' : confirm_attr('Place order')) . '>' . btn_text('Place order') . '</button>'
        . '<p class="small muted mt">By placing this order you agree to our <a class="link" href="' . e(app_url('pages/terms-and-conditions.php')) . '">terms</a>.</p></section></form>';
    shop_end($channel);
}

// ---------------------------------------------------------------------
// Orders
// ---------------------------------------------------------------------
function shop_orders_page(string $channel): void
{
    $user = shop_user($channel);
    $scope = ($_GET['scope'] ?? '') === 'history' ? 'history' : 'active';
    $search = trim((string) ($_GET['search'] ?? ''));
    $orders = list_own_orders($user['id'], $scope, $search);
    $title = $channel === 'B2B' ? ($scope === 'history' ? 'Order History' : 'Purchase Orders') : ($scope === 'history' ? 'Order history' : 'My orders');
    shop_start($channel, $title);
    page_header($title, $scope === 'history' ? 'Completed and cancelled orders.' : 'Orders that are still being processed.', [],
        button_link(shop_url($channel, 'orders.php', $scope === 'history' ? [] : ['scope' => 'history']), $scope === 'history' ? 'Active orders' : 'Order history'));
    echo '<form method="get" class="filter-bar card">' . ($scope === 'history' ? '<input type="hidden" name="scope" value="history">' : '')
        . field('search', 'Order number', $search, 'search', 'placeholder="' . ($channel === 'B2B' ? 'PO-2026-…' : 'RT-2026-…') . '"') . '<button class="btn btn-primary" type="submit"' . confirm_attr('Search') . '>' . btn_text('Search') . '</button></form>';
    card_open();
    data_table($orders, [
        'Order' => fn ($o) => e($o['order_number']),
        'Placed' => fn ($o) => e(fmt_date($o['submitted_at'])),
        'Items' => fn ($o) => '<span class="small">' . e(mb_strimwidth((string) $o['item_names'], 0, 60, '…')) . '</span>',
        'Total' => fn ($o) => money($o['total']),
        'Payment' => fn ($o) => e($o['payment_method']) . '<br>' . payment_badge($o['payment_status']),
        'Status' => fn ($o) => order_badge($o['status']) . ($o['cancellation_status'] === 'pending' ? '<br><span class="small text-brand">Cancellation requested</span>' : ''),
    ], fn ($o) => shop_url($channel, 'order-details.php', ['id' => $o['order_id']]), $scope === 'history' ? 'No past orders yet.' : 'You have no active orders.');
    card_close();
    shop_end($channel);
}

function shop_order_page(string $channel): void
{
    $user = shop_user($channel);
    $id = (int) ($_GET['id'] ?? 0);
    handle_post(function () use ($user, $channel, $id) {
        $action = (string) input('action');
        if ($action === 'cancel') {
            request_cancellation($user, $id, require_text('reason', 5, 'Reason', 500));
            return 'Cancellation requested. Purchasing will review it.';
        }
        if ($action === 'resubmit_payment') {
            $proof = save_upload($_FILES['proof'] ?? null, UPLOAD_TYPES_DOCS, 'uploads', 'proof-');
            resubmit_payment($user, $id, trim((string) input('external_reference')), $proof[0] ?? null);
            return 'New payment reference sent. Finance will verify it shortly.';
        }
        if ($action === 'reorder') {
            $o = own_order($user, $id);
            $skipped = cart_reorder($user['id'], $channel, $o['items']);
            return ['redirect' => 'modules/' . portal_of($channel) . '/cart.php',
                'message' => 'Items added to your cart.' . ($skipped ? ' Out of stock or not available anymore: ' . implode(', ', $skipped) . '.' : '')];
        }
        return null;
    });
    try {
        $o = own_order($user, $id);
    } catch (AppError $e) {
        $o = null;
    }
    shop_start($channel, $o ? 'Order ' . $o['order_number'] : 'Order not found');
    if (!$o) {
        empty_state('Order not found', 'This order does not exist or is not yours.', button_link(shop_url($channel, 'orders.php'), 'My orders', 'primary'));
        shop_end($channel);
        return;
    }
    $pendingCancel = array_filter($o['cancellations'], fn ($c) => $c['status'] === 'pending');
    $actions = post_button('Order again', ['action' => 'reorder']);
    if ($o['receipt'] || $o['invoice'] || in_array($o['status'], ['delivered', 'completed'], true)) {
        $actions .= button_link(shop_url($channel, 'receipt.php', ['id' => $o['order_id']]), $o['receipt'] ? 'View receipt' : 'Delivery receipt');
    }
    if (in_array($o['status'], CANCELLABLE, true) && !$pendingCancel) {
        $actions .= modal_button('cancel-modal', 'Request cancellation', 'danger');
    }
    page_header('Order ' . $o['order_number'], order_badge($o['status']) . ' <span class="muted">Placed ' . e(fmt_datetime($o['submitted_at'])) . '</span>',
        [$channel === 'B2B' ? 'Purchase Orders' : 'My orders', $o['order_number']], $actions);
    if ($pendingCancel) {
        notice('Your cancellation request is being reviewed by Purchasing.', 'amber');
    }
    foreach ($o['cancellations'] as $c) {
        if ($c['status'] === 'rejected') {
            notice('Cancellation request declined: ' . e($c['review_reason'] ?: 'No reason given.'), 'red');
            break;
        }
    }
    echo '<div class="two-col"><div class="stack">';
    card_open('Items');
    data_table($o['items'], [
        'Product' => fn ($i) => '<span class="strong">' . e($i['item_name_snapshot']) . '</span><br><span class="small muted">' . e($i['sku_snapshot']) . ' · ' . e($i['unit_snapshot']) . '</span>',
        'Price' => fn ($i) => money($i['unit_price']),
        'Qty' => fn ($i) => qty($i['quantity']),
        'Line total' => fn ($i) => money((float) $i['quantity'] * ((float) $i['unit_price'] - (float) $i['unit_discount'])),
    ], null, 'Nothing to show yet.', 0);
    echo order_totals_html($o);
    card_close();
    card_open('Delivery');
    $f = $o['fulfillment'];
    detail_list([['Recipient', e($f['recipient_name'] ?? '')], ['Phone', e($f['recipient_phone'] ?? '')], ['Address', e($f['delivery_address'] ?? '')],
        ['Delivery status', e(label_for((string) ($f['status'] ?? 'pending')))], ['Attempts', (string) count($o['attempts'])]]);
    card_close();
    echo '</div><div class="stack">';
    card_open('Payment');
    foreach ($o['payments'] as $pi => $p) {
        echo $pi ? '<hr class="divider">' : '';
        detail_list([['Payment', e($p['payment_number'])], ['Method', e($p['method_name'])], ['Amount', money($p['amount'])], ['Status', payment_badge($p['status'])],
            ['Reference', reference_html($p['external_reference'])], ['Confirmed', e(fmt_datetime($p['confirmed_at']))]]);
    }
    if ($o['credit_due_on']) {
        echo '<p class="small mt">Payment due on <span class="strong">' . e(fmt_date($o['credit_due_on'])) . '</span></p>';
    }
    if ($channel === 'B2B' && in_array($o['payment_status'], ['rejected', 'awaiting'], true) && $o['payment_policy'] !== 'prepaid' && $o['status'] !== 'cancelled') {
        echo '<div class="mt">' . button_link(app_url('modules/b2b/balances.php'), 'Pay this balance', 'success') . '</div>';
    }
    if (in_array($o['payment_status'], ['rejected', 'awaiting'], true) && $o['payment_policy'] === 'prepaid' && $o['status'] !== 'cancelled') {
        $last = end($o['payments']);
        $why = $o['payment_status'] === 'rejected' ? scalar("SELECT reason FROM payment_status_history WHERE payment_id = ? AND to_status = 'rejected' ORDER BY history_id DESC LIMIT 1", [$last['payment_id']]) : null;
        $hours = (int) order_settings()['payment_window_hours'];
        $deadline = date('M j, Y g:i A', strtotime((string) $last['updated_at']) + $hours * 3600);
        notice(($o['payment_status'] === 'rejected' ? 'Finance could not verify this payment' . ($why ? ': ' . e($why) : '') . '. ' : 'This order has no payment yet. ')
            . 'Send a corrected reference and proof of payment by <b>' . e($deadline) . '</b>, or the order is cancelled automatically.', 'red');
        echo '<form method="post" enctype="multipart/form-data" class="stack mt">' . csrf_field() . '<input type="hidden" name="action" value="resubmit_payment">'
            . (in_array($last['method_code'] ?? '', QR_METHODS, true) ? qr_payment_panel($last['method_code'], (float) $last['amount'], $o['order_number']) : '')
            . field('external_reference', 'New reference number', '', 'text', 'required maxlength="100"')
            . '<label class="field"><span>Screenshot of your receipt (optional, JPG, PNG or PDF)</span><input type="file" name="proof" accept=".jpg,.jpeg,.png,.pdf"></label>'
            . '<p class="small muted full">Type the reference number exactly as shown in your GCash, Maya or bank app. The screenshot is optional and helps Finance check it faster.</p>'
            . '<button class="btn btn-primary" type="submit"' . confirm_attr('Resubmit payment') . '>' . btn_text('Resubmit payment') . '</button></form>';
    }
    card_close();
    card_open('Status history');
    status_timeline($o['history'], ORDER_STATUS);
    card_close();
    echo '</div></div>';
    modal_open('cancel-modal', 'Request cancellation');
    echo '<input type="hidden" name="action" value="cancel"><p class="muted small">Purchasing reviews every request. Paid orders are refunded once approved.</p>'
        . textarea_field('reason', 'Why do you want to cancel?', '', 'required minlength="5"');
    modal_close('Send request', 'danger');
    shop_end($channel);
}

function order_totals_html(array $o): string
{
    $inclusive = !empty($o['prices_include_vat']);
    return '<div class="totals"><div><span>Subtotal' . ($inclusive ? ' (VAT included)' : '') . '</span><span>' . money($o['subtotal']) . '</span></div>'
        . '<div class="muted"><span>VAT ' . num((float) $o['vat_rate'] * 100) . '%' . ($inclusive ? ' (included)' : '') . '</span><span>' . money($o['vat_amount']) . '</span></div>'
        . '<div><span>Delivery fee</span><span>' . ((float) $o['delivery_fee'] > 0 ? money($o['delivery_fee']) : 'Free') . '</span></div>'
        . '<div class="grand"><span>Total</span><span>' . money($o['total']) . '</span></div></div>';
}

/** Receipt line items under product-category headings, each with its subtotal (screen and print). */
function receipt_items_table(array $items): void
{
    $groups = [];
    foreach ($items as $i) {
        $groups[$i['category_name'] ?? 'Other items'][] = $i;
    }
    $line = fn ($i) => (float) $i['quantity'] * ((float) $i['unit_price'] - (float) $i['unit_discount']);
    echo '<div class="table-wrap"><table class="table receipt-items"><thead><tr><th>Item</th><th>Unit</th><th>Qty</th><th>Price</th><th>Amount</th></tr></thead><tbody>';
    foreach ($groups as $cat => $rows) {
        echo '<tr class="cat-row"><td colspan="4">' . e($cat) . ' <span class="muted">· ' . count($rows) . ' item(s)</span></td><td>' . money(array_sum(array_map($line, $rows))) . '</td></tr>';
        foreach ($rows as $i) {
            echo '<tr><td>' . e($i['item_name_snapshot']) . ' <span class="muted small">' . e($i['sku_snapshot']) . '</span></td><td>' . e($i['unit_snapshot']) . '</td><td>' . qty($i['quantity'])
                . '</td><td>' . money($i['unit_price']) . '</td><td>' . money($line($i)) . '</td></tr>';
        }
    }
    echo '</tbody></table></div>';
}

/** Official receipt (verified payment) or delivery receipt, printable. Shared with staff pages. */
function render_receipt(array $o): void
{
    $vat = get_setting('vat');
    $general = get_setting('general');
    $verified = array_values(array_filter($o['payments'], fn ($p) => $p['status'] === 'verified'));
    $title = $o['receipt'] ? 'Official Receipt' : 'Delivery Receipt';
    echo '<div class="row between mb no-print">' . '<button class="btn btn-info" data-print>' . btn_text('Print') . '</button></div><article class="receipt"><div class="receipt-head"><div>'
        . '<img src="' . e(app_url('assets/images/logos/mkilogo.jpg')) . '" alt="" style="height:44px"><p class="strong mt">' . e($general['company_name'] ?? 'Metro Kitchen Innovations Inc.') . '</p>'
        . '<p class="small muted">VAT Reg. TIN ' . e($vat['tin'] ?? '') . '</p><p class="small muted">' . e($general['support_email'] ?? '') . ' · ' . e($general['support_phone'] ?? '') . '</p></div>'
        . '<div style="text-align:right"><p class="eyebrow">' . e(strtoupper($title)) . '</p><p class="strong" style="font-size:18px">' . e($o['receipt']['receipt_number'] ?? ($o['invoice']['invoice_number'] ?? 'DR-' . $o['order_number'])) . '</p>'
        . '<p class="small muted">' . e(fmt_datetime($o['receipt']['issued_at'] ?? ($o['invoice']['issued_at'] ?? $o['submitted_at']))) . '</p></div></div>';
    detail_list([['Billed to', e($o['billing_name'])], ['Order', e($o['order_number']) . ' · ' . e($o['channel'])], ['Deliver to', e($o['fulfillment']['delivery_address'] ?? '')],
        ['Payment', $verified ? e($verified[0]['method_name']) . ' · ' . e($verified[0]['payment_number']) : e($o['payment_method']) . ' (' . e(PAYMENT_STATUS[$o['payment_status']] ?? '') . ')']]);
    receipt_items_table($o['items']);
    echo order_totals_html($o) . '<p class="small muted mt">' . ($o['receipt'] ? 'Payment verified by Finance. This serves as your official receipt.' : 'Proof of delivery. An official receipt is issued once Finance verifies the payment.') . '</p></article>';
}

function shop_receipt_page(string $channel): void
{
    $user = shop_user($channel);
    try {
        $o = own_order($user, (int) ($_GET['id'] ?? 0));
    } catch (AppError $e) {
        $o = null;
    }
    shop_start($channel, 'Receipt');
    if (!$o) {
        empty_state('Receipt not found', 'This order does not exist or is not yours.');
    } elseif (!$o['receipt'] && !in_array($o['status'], ['delivered', 'completed'], true)) {
        empty_state('No receipt yet', 'A receipt is available once your payment is verified or your order is delivered.', button_link(shop_url($channel, 'order-details.php', ['id' => $o['order_id']]), 'Back to order', 'default'));
    } else {
        echo '<p class="crumbs no-print"><a href="' . e(shop_url($channel, 'order-details.php', ['id' => $o['order_id']])) . '">← Back to order ' . e($o['order_number']) . '</a></p>';
        render_receipt($o);
    }
    shop_end($channel);
}

// ---------------------------------------------------------------------
// Account
// ---------------------------------------------------------------------
function shop_payments_page(string $channel): void
{
    $user = shop_user($channel);
    $rows = own_payments($user['id']);
    shop_start($channel, 'Payment history');
    page_header($channel === 'B2B' ? 'Payment History' : 'Payment history', 'Every payment on your orders and its verification status.');
    card_open();
    data_table($rows, [
        'Payment' => fn ($p) => e($p['payment_number']),
        'Order' => fn ($p) => e($p['order_number']),
        'Method' => fn ($p) => e($p['method_name']),
        'Reference' => fn ($p) => reference_html($p['external_reference']),
        'Amount' => fn ($p) => money($p['amount']),
        'Status' => fn ($p) => payment_badge($p['status']),
        'Receipt' => fn ($p) => $p['receipt_number'] ? '<a class="link" href="' . e(shop_url($channel, 'receipt.php', ['id' => $p['order_id']])) . '">' . e($p['receipt_number']) . '</a>' : '<span class="muted">—</span>',
    ], fn ($p) => shop_url($channel, 'order-details.php', ['id' => $p['order_id']]), 'No payments yet.');
    card_close();
    shop_end($channel);
}

function shop_notifications_page(string $channel): void
{
    $user = shop_user($channel);
    handle_post(function () use ($user) {
        $action = (string) input('action');
        if ($action === 'delete') {
            return delete_notification($user['id'], input_int('notification_id')) ? 'Notification deleted.' : 'That notification was already deleted.';
        }
        if ($action === 'delete_read' || $action === 'delete_all') {
            $n = delete_notifications($user['id'], $action === 'delete_read' ? 'read' : 'all');
            return $n ? num($n) . ' notification(s) deleted.' : 'Nothing to delete.';
        }
        mark_notifications_read($user['id']);
        return 'All notifications marked as read.';
    });
    $rows = list_notifications($user['id']);
    $readCount = count(array_filter($rows, fn ($n) => (int) $n['is_read'] === 1));
    shop_start($channel, 'Notifications');
    page_header('Notifications', $rows ? num(count($rows)) . ' notification(s) · ' . num(count($rows) - $readCount) . ' unread' : null, [],
        ($rows && $readCount < count($rows) ? post_button('Mark all as read', ['action' => 'read']) : '')
        . ($readCount ? post_button('Delete read', ['action' => 'delete_read'], 'ghost-danger', 'Delete the ' . $readCount . ' notification(s) you have already read? This cannot be undone.') : '')
        . ($rows ? post_button('Delete all', ['action' => 'delete_all'], 'danger', 'Delete all ' . count($rows) . ' notification(s)? This cannot be undone.') : ''));
    card_open();
    if (!$rows) {
        echo '<p class="empty">No notifications yet.</p>';
    }
    echo '<ul class="list-plain">';
    foreach ($rows as $n) {
        $url = notification_url($n['link'], portal_of($channel));
        echo '<li><span>' . (!$n['is_read'] ? '<span class="badge badge-brand">New</span> ' : '') . '<span class="strong">' . e($n['title']) . '</span><br><span class="muted">' . e($n['body']) . '</span>'
            . ($url ? '<br><a class="link small" href="' . e($url) . '">Open</a>' : '') . '</span><span class="notif-side"><span class="muted small">' . e(fmt_datetime($n['created_at'])) . '</span>'
            . post_button('Delete', ['action' => 'delete', 'notification_id' => $n['notification_id']], 'ghost-danger', 'Delete "' . $n['title'] . '"? This cannot be undone.') . '</span></li>';
    }
    echo '</ul>';
    card_close();
    shop_end($channel);
}

function password_card(): void
{
    card_open('Change password');
    echo '<form method="post" class="form-grid">' . csrf_field() . '<input type="hidden" name="action" value="password">'
        . field('current_password', 'Current password', '', 'password', 'required autocomplete="current-password"')
        . field('new_password', 'New password', '', 'password', 'required autocomplete="new-password" minlength="' . password_min_length() . '"')
        . field('confirm_password', 'Confirm new password', '', 'password', 'required autocomplete="new-password" data-match="f_new_password" minlength="' . password_min_length() . '"')
        . '<div class="full form-actions"><button class="btn btn-primary" type="submit"' . confirm_attr('Update password') . '>' . btn_text('Update password') . '</button></div></form>';
    card_close();
}

function handle_password_post(): ?string
{
    if (input('action') !== 'password') {
        return null;
    }
    change_password((string) ($_POST['current_password'] ?? ''), (string) ($_POST['new_password'] ?? ''), (string) ($_POST['confirm_password'] ?? ''));
    return 'Password updated.';
}
