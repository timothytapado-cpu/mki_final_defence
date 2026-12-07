<?php
/** Cart and price calculation. VAT is added on top of the prices unless the VAT setting says retail prices include it. */

function cart_id_for(int $userId): int
{
    $id = scalar('SELECT cart_id FROM carts WHERE user_id = ?', [$userId]);
    if ($id) {
        return (int) $id;
    }
    exec_sql('INSERT INTO carts (user_id) VALUES (?)', [$userId]);
    return last_id();
}

function cart_view(int $userId, string $channel): array
{
    $cartId = cart_id_for($userId);
    $items = q('SELECT ci.cart_item_id, ci.quantity, x.* FROM cart_items ci JOIN (' . OFFER_SELECT . ') x ON x.offer_id = ci.offer_id
                 WHERE ci.cart_id = ? AND ci.removed_at IS NULL ORDER BY ci.cart_item_id', [$channel, $cartId]);
    $subtotal = 0.0;
    foreach ($items as $i) {
        $subtotal += (float) $i['quantity'] * ((float) $i['unit_price'] - (float) $i['unit_discount']);
    }
    $rate = vat_rate();
    $fee = $items ? delivery_fee($channel, $subtotal) : 0.0;
    $inclusive = prices_include_vat($channel);
    $vat = $inclusive ? round($subtotal * $rate / (1 + $rate), 2) : round($subtotal * $rate, 2);
    $total = $subtotal + ($inclusive ? 0 : $vat) + $fee;
    return ['channel' => $channel, 'items' => $items, 'subtotal' => $subtotal, 'vat_rate' => $rate, 'vat' => $vat,
        'vat_inclusive' => $inclusive, 'delivery_fee' => $fee, 'total' => $total,
        'free_delivery_threshold' => $channel === 'B2C' ? (float) order_settings()['free_delivery_threshold'] : 0.0];
}

function cart_count(int $userId): int
{
    return (int) scalar('SELECT COUNT(*) FROM cart_items ci JOIN carts c ON c.cart_id = ci.cart_id WHERE c.user_id = ? AND ci.removed_at IS NULL', [$userId]);
}

function cart_add(int $userId, string $channel, int $offerId, float $quantity, string $mode = 'add'): void
{
    if ($quantity <= 0) {
        fail('Enter a quantity.');
    }
    $offer = catalog_offer($channel, $offerId);
    if (!$offer) {
        fail('Product not found in your catalog.');
    }
    $cartId = cart_id_for($userId);
    $line = one('SELECT cart_item_id, quantity FROM cart_items WHERE cart_id = ? AND offer_id = ? AND removed_at IS NULL FOR UPDATE', [$cartId, $offerId]);
    $inCart = $mode === 'add' && $line ? (float) $line['quantity'] : 0.0;
    stock_check($offer, $inCart + $quantity, $inCart);
    if ($line) {
        exec_sql('UPDATE cart_items SET quantity = ?, updated_at = NOW() WHERE cart_item_id = ?', [$inCart + $quantity, $line['cart_item_id']]);
    } else {
        exec_sql('INSERT INTO cart_items (cart_id, offer_id, quantity) VALUES (?, ?, ?)', [$cartId, $offerId, $quantity]);
    }
}

function cart_set_quantity(int $userId, int $cartItemId, float $quantity): void
{
    if ($quantity <= 0) {
        cart_remove($userId, $cartItemId);
        return;
    }
    $cartId = cart_id_for($userId);
    $offerId = scalar('SELECT offer_id FROM cart_items WHERE cart_item_id = ? AND cart_id = ? AND removed_at IS NULL', [$cartItemId, $cartId]);
    $channel = $offerId ? scalar('SELECT channel FROM catalog_offers WHERE offer_id = ?', [$offerId]) : null;
    if ($channel && ($offer = catalog_offer((string) $channel, (int) $offerId))) {
        stock_check($offer, $quantity);
    }
    exec_sql('UPDATE cart_items SET quantity = ?, updated_at = NOW() WHERE cart_item_id = ? AND cart_id = ? AND removed_at IS NULL', [$quantity, $cartItemId, $cartId]);
}

function cart_remove(int $userId, int $cartItemId): void
{
    // Soft delete: the line stays in the database (removed_at, removal_reason) but leaves the cart.
    exec_sql("UPDATE cart_items SET removed_at = NOW(), removal_reason = 'removed' WHERE cart_item_id = ? AND cart_id = ? AND removed_at IS NULL", [$cartItemId, cart_id_for($userId)]);
}

/** Refuses a cart quantity above the stock available now ($inCart: how many are already in the cart). */
function stock_check(array $offer, float $wanted, float $inCart = 0.0): void
{
    $available = max(0.0, (float) ($offer['available_units'] ?? 0));
    if ($wanted <= $available + 1e-9) {
        return;
    }
    if ($available <= 0) {
        fail("{$offer['name']} is out of stock.");
    }
    fail("Only " . qty($available) . " of {$offer['name']} available" . ($inCart > 0 ? ' (you already have ' . qty($inCart) . ' in your cart)' : '') . '. Please lower the quantity.');
}

/** Lines in a cart view whose quantity is above the stock available now. */
function cart_over_stock(array $cart): array
{
    return array_values(array_filter($cart['items'], fn ($i) => (float) $i['quantity'] > max(0.0, (float) $i['available_units']) + 1e-9));
}

/** One sentence naming the cart lines that are above the stock. */
function stock_problem_text(array $over): string
{
    $parts = array_map(fn ($i) => (float) $i['available_units'] > 0 ? "{$i['name']} (only " . qty($i['available_units']) . ' available)' : "{$i['name']} (out of stock)", $over);
    return 'Not enough stock for ' . implode(', ', $parts) . '. Lower the quantity in your cart to continue.';
}

/** Put a past order's items back in the cart; items no longer offered or out of stock are skipped, others are capped at the stock. */
function cart_reorder(int $userId, string $channel, array $items): array
{
    $skipped = [];
    foreach ($items as $it) {
        $offer = catalog_offer($channel, (int) $it['offer_id']);
        $inCart = (float) scalar('SELECT quantity FROM cart_items WHERE cart_id = ? AND offer_id = ? AND removed_at IS NULL', [cart_id_for($userId), (int) $it['offer_id']]);
        $room = $offer ? max(0.0, (float) $offer['available_units'] - $inCart) : 0.0;
        if ($room <= 0) {
            $skipped[] = $it['item_name_snapshot'];
            continue;
        }
        cart_add($userId, $channel, (int) $it['offer_id'], min((float) $it['quantity'], $room));
    }
    return $skipped;
}
