<?php
/** Catalog & offers: channel-scoped browsing for customers, offer and product-record upkeep for Purchasing. */

/** A channel-scoped offer row. The first parameter is always the channel, so B2C never reads B2B offers and vice versa. */
const OFFER_SELECT = "
  SELECT o.offer_id, o.unit_price, o.unit_discount, o.min_order_qty, o.channel,
         su.base_quantity, uom.name AS unit_name, uom.code AS unit_code,
         v.variant_id, v.sku, v.variant_key, i.item_id, i.name, i.description, i.image_url,
         c.category_id, c.name AS category,
         fpi.stock_quantity, fpi.low_stock_threshold, fpi.expiration_date,
         FLOOR(fpi.stock_quantity / su.base_quantity) AS available_units
    FROM catalog_offers o
    JOIN item_selling_units su ON su.selling_unit_id = o.selling_unit_id AND su.is_active = 1
    JOIN units_of_measure uom ON uom.unit_id = su.unit_id
    JOIN item_variants v ON v.variant_id = su.variant_id AND v.is_active = 1
    JOIN items i ON i.item_id = v.item_id AND i.is_active = 1 AND i.item_type = 'finished_product'
    LEFT JOIN item_categories c ON c.category_id = i.category_id
    LEFT JOIN finished_product_inventory fpi ON fpi.variant_id = v.variant_id
   WHERE o.is_active = 1 AND o.channel = ?";

/** Expired stock is never sold: the shop hides it and place_order() refuses it. */
const NOT_EXPIRED = ' AND (fpi.expiration_date IS NULL OR fpi.expiration_date >= CURDATE())';

function catalog_categories(string $channel): array
{
    return q("SELECT c.category_id, c.name, COUNT(DISTINCT i.item_id) AS product_count,
                     (SELECT i2.image_url FROM items i2 WHERE i2.category_id = c.category_id AND i2.is_active = 1 AND i2.image_url IS NOT NULL
                       ORDER BY i2.item_id LIMIT 1) AS image_url
                FROM item_categories c
                JOIN items i ON i.category_id = c.category_id AND i.is_active = 1 AND i.item_type = 'finished_product'
                JOIN item_variants v ON v.item_id = i.item_id
                JOIN item_selling_units su ON su.variant_id = v.variant_id
                JOIN catalog_offers o ON o.selling_unit_id = su.selling_unit_id AND o.channel = ? AND o.is_active = 1
               WHERE c.is_active = 1 GROUP BY c.category_id, c.name ORDER BY c.name", [$channel]);
}

/** Search, filter, sort and paginate the catalog of one channel. */
function catalog_browse(string $channel, array $f): array
{
    $params = [$channel];
    $where = '';
    if (!empty($f['search'])) {
        $like = '%' . $f['search'] . '%';
        array_push($params, $like, $like, $like);
        $where .= ' AND (i.name LIKE ? OR v.sku LIKE ? OR c.name LIKE ?)';
    }
    if (!empty($f['category'])) {
        $params[] = (int) $f['category'];
        $where .= ' AND c.category_id = ?';
    }
    $orders = ['featured' => 'i.item_id', 'price_asc' => 'o.unit_price', 'price_desc' => 'o.unit_price DESC', 'name' => 'i.name'];
    $order = $orders[$f['sort'] ?? 'featured'] ?? 'i.item_id';
    $all = q(OFFER_SELECT . NOT_EXPIRED . " {$where} ORDER BY {$order}", $params);
    $pageSize = (int) ($f['pageSize'] ?? 12);
    $page = max(1, (int) ($f['page'] ?? 1));
    return ['items' => array_slice($all, ($page - 1) * $pageSize, $pageSize), 'total' => count($all), 'page' => $page, 'pageSize' => $pageSize];
}

function catalog_offer(string $channel, int $offerId): ?array
{
    return one(OFFER_SELECT . NOT_EXPIRED . ' AND o.offer_id = ?', [$channel, $offerId]);
}

function catalog_related(string $channel, ?int $categoryId, int $excludeOfferId): array
{
    return q(OFFER_SELECT . NOT_EXPIRED . ' AND c.category_id = ? AND o.offer_id <> ? ORDER BY i.name LIMIT 4', [$channel, $categoryId, $excludeOfferId]);
}

function catalog_all_offers(string $channel): array
{
    return q(OFFER_SELECT . NOT_EXPIRED . ' ORDER BY c.name, i.name', [$channel]);
}

// ---------- Offer and product-record maintenance (Purchasing) ----------
function offers_for_variant(int $variantId): array
{
    return q('SELECT o.*, su.base_quantity, u.name AS unit_name FROM catalog_offers o JOIN item_selling_units su ON su.selling_unit_id = o.selling_unit_id
               JOIN units_of_measure u ON u.unit_id = su.unit_id WHERE su.variant_id = ? ORDER BY o.channel DESC', [$variantId]);
}

function update_offer(int $offerId, float $unitPrice, bool $isActive, ?float $minOrderQty): void
{
    $before = one('SELECT unit_price, is_active, min_order_qty FROM catalog_offers WHERE offer_id = ?', [$offerId]);
    if (!$before) {
        fail('Offer not found.');
    }
    if ($unitPrice < 0) {
        fail('Price cannot be negative.');
    }
    if ($minOrderQty !== null && $minOrderQty <= 0) {
        fail('Minimum order quantity must be more than zero.');
    }
    exec_sql('UPDATE catalog_offers SET unit_price = ?, is_active = ?, min_order_qty = COALESCE(?, min_order_qty), updated_by = ?, updated_at = NOW() WHERE offer_id = ?',
        [$unitPrice, $isActive ? 1 : 0, $minOrderQty, current_user()['id'], $offerId]);
    audit('catalog.offer_updated', 'catalog_offers', $offerId, ['before' => $before, 'after' => ['unitPrice' => $unitPrice, 'isActive' => $isActive, 'minOrderQty' => $minOrderQty]]);
}

function update_item(int $itemId, string $name, ?string $description, bool $isActive, ?string $imageUrl = null, ?int $categoryId = null): void
{
    $before = one('SELECT name, description, is_active, image_url, category_id, item_type FROM items WHERE item_id = ?', [$itemId]);
    if (!$before) {
        fail('Product not found.');
    }
    if (scalar('SELECT COUNT(*) FROM items WHERE item_type = ? AND LOWER(name) = LOWER(?) AND item_id <> ?', [$before['item_type'], $name, $itemId])) {
        fail('Another product is already named "' . $name . '".');
    }
    if ($imageUrl !== null && $imageUrl !== '' && !preg_match('#^(https?://\S+|assets/images/products/[\w.-]+)$#i', $imageUrl)) {
        fail('The photo must be a web address that starts with http:// or https://');
    }
    if ($categoryId !== null && !scalar('SELECT COUNT(*) FROM item_categories WHERE category_id = ?', [$categoryId])) {
        fail('Choose a category.');
    }
    $categoryId = $categoryId ?? ($before['category_id'] !== null ? (int) $before['category_id'] : null);
    $imageUrl = $imageUrl === null ? $before['image_url'] : ($imageUrl === '' ? null : mb_substr($imageUrl, 0, 255));
    unset($before['item_type']);
    exec_sql('UPDATE items SET name = ?, description = ?, is_active = ?, image_url = ?, category_id = ?, updated_at = NOW() WHERE item_id = ?', [$name, $description, $isActive ? 1 : 0, $imageUrl, $categoryId, $itemId]);
    audit('catalog.item_updated', 'items', $itemId, ['before' => $before, 'after' => ['name' => $name, 'description' => $description, 'isActive' => $isActive, 'image_url' => $imageUrl, 'category_id' => $categoryId]]);
}
