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
                 WHERE ci.cart_id = ? ORDER BY ci.cart_item_id', [$channel, $cartId]);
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
    return (int) scalar('SELECT COUNT(*) FROM cart_items ci JOIN carts c ON c.cart_id = ci.cart_id WHERE c.user_id = ?', [$userId]);
}

function cart_add(int $userId, string $channel, int $offerId, float $quantity, string $mode = 'add'): void
{
    if ($quantity <= 0) {
        fail('Enter a quantity.');
    }
    if (!catalog_offer($channel, $offerId)) {
        fail('Product not found in your catalog.');
    }
    $cartId = cart_id_for($userId);
    $update = $mode === 'add' ? 'quantity = quantity + VALUES(quantity)' : 'quantity = VALUES(quantity)';
    exec_sql("INSERT INTO cart_items (cart_id, offer_id, quantity) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE {$update}, updated_at = NOW()",
        [$cartId, $offerId, $quantity]);
}

function cart_set_quantity(int $userId, int $cartItemId, float $quantity): void
{
    if ($quantity <= 0) {
        cart_remove($userId, $cartItemId);
        return;
    }
    exec_sql('UPDATE cart_items SET quantity = ?, updated_at = NOW() WHERE cart_item_id = ? AND cart_id = ?', [$quantity, $cartItemId, cart_id_for($userId)]);
}

function cart_remove(int $userId, int $cartItemId): void
{
    exec_sql('DELETE FROM cart_items WHERE cart_item_id = ? AND cart_id = ?', [$cartItemId, cart_id_for($userId)]);
}

/** Put a past order's items back in the cart; items no longer offered are skipped. */
function cart_reorder(int $userId, string $channel, array $items): array
{
    $skipped = [];
    foreach ($items as $it) {
        if (!catalog_offer($channel, (int) $it['offer_id'])) {
            $skipped[] = $it['item_name_snapshot'];
            continue;
        }
        cart_add($userId, $channel, (int) $it['offer_id'], (float) $it['quantity']);
    }
    return $skipped;
}
