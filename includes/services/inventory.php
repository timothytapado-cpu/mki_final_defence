<?php
/** Inventory: finished_product_inventory holds the stock of every product sold; stock_movements is the trail. */

const LEDGER = [
    'finished' => ['table' => 'finished_product_inventory', 'item_type' => 'finished_product'],
];

function ledger(string $kind): array
{
    if (!isset(LEDGER[$kind])) {
        fail('Unknown inventory.');
    }
    return LEDGER[$kind];
}

function change_stock(string $kind, int $variantId, float $delta, ?float $lowStockThreshold = null): void
{
    $table = ledger($kind)['table'];
    exec_sql("UPDATE {$table} SET stock_quantity = stock_quantity + ?, low_stock_threshold = COALESCE(?, low_stock_threshold), updated_at = NOW() WHERE variant_id = ?",
        [$delta, $lowStockThreshold, $variantId]);
}

function insert_movement(int $variantId, ?int $orderItemId, string $type, float $delta, string $reason, ?int $by): void
{
    exec_sql('INSERT INTO stock_movements (variant_id, order_item_id, movement_type, quantity_delta, reason, performed_by) VALUES (?, ?, ?, ?, ?, ?)',
        [$variantId, $orderItemId, $type, $delta, $reason, $by]);
}

/** Pieces in one B2B case of this product (largest active B2B selling unit), NULL when it has no B2B offer. */
const B2B_CASE_SQL = "(SELECT MAX(bsu.base_quantity) FROM catalog_offers bo JOIN item_selling_units bsu ON bsu.selling_unit_id = bo.selling_unit_id
                        WHERE bsu.variant_id = inv.variant_id AND bo.channel = 'B2B' AND bo.is_active = 1)";
/** Out of stock: nothing on hand, or fewer pieces than one B2B case (the B2B catalog then shows it as out of stock). */
const OUT_SQL = '(inv.stock_quantity <= 0 OR inv.stock_quantity < COALESCE(' . B2B_CASE_SQL . ', 0))';
const LOW_SQL = '(inv.stock_quantity <= inv.low_stock_threshold)';

/**
 * Stock status of one inventory row: out (nothing on hand), b2b_out (some pieces, but not enough for one B2B case, so
 * B2B shows it as out of stock), low (at or below the reorder level) or ok. $case = pieces per B2B case, if sold to B2B.
 */
function stock_status($onHand, $reorderAt, $case = null): string
{
    if ((float) $onHand <= 0) {
        return 'out';
    }
    if ($case !== null && (float) $case > 1 && (float) $onHand < (float) $case) {
        return 'b2b_out';
    }
    return (float) $onHand <= (float) $reorderAt ? 'low' : 'ok';
}

/** $status: '' = all, 'out' = out of stock, 'low' = low but not out, 'restock' = both. (true = 'restock', for old links.) */
function list_stock(string $kind, string $search = '', $status = ''): array
{
    $status = $status === true ? 'restock' : (string) $status;
    $l = ledger($kind);
    $params = [$l['item_type']];
    $where = '';
    if ($search !== '') {
        $params[] = "%{$search}%";
        $params[] = "%{$search}%";
        $where .= ' AND (i.name LIKE ? OR v.sku LIKE ?)';
    }
    if ($status === 'out') {
        $where .= ' AND ' . OUT_SQL;
    } elseif ($status === 'low') {
        $where .= ' AND NOT ' . OUT_SQL . ' AND ' . LOW_SQL;
    } elseif ($status === 'restock') {
        $where .= ' AND (' . OUT_SQL . ' OR ' . LOW_SQL . ')';
    }
    $rows = q("SELECT v.variant_id, v.sku, v.variant_key, i.item_id, i.name, i.image_url, c.name AS category, uom.code AS base_unit,
                      inv.stock_quantity, inv.low_stock_threshold, inv.expiration_date, inv.updated_at, (inv.stock_quantity <= inv.low_stock_threshold) AS is_low,
                      " . B2B_CASE_SQL . " AS b2b_case
                 FROM {$l['table']} inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id
                 JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id LEFT JOIN item_categories c ON c.category_id = i.category_id
                WHERE i.item_type = ? {$where} ORDER BY " . OUT_SQL . " DESC, i.name", $params);
    foreach ($rows as &$r) {
        $r['offers'] = $kind === 'finished' ? offers_for_variant((int) $r['variant_id']) : [];
    }
    return $rows;
}

function stock_item(string $kind, int $variantId): ?array
{
    $l = ledger($kind);
    return one("SELECT v.*, i.name, i.category_id, i.description, i.image_url, i.item_type, i.is_active AS item_active, c.name AS category, uom.code AS base_unit,
                       inv.stock_quantity, inv.low_stock_threshold, inv.expiration_date, inv.updated_at AS stock_updated_at
                  FROM {$l['table']} inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id
                  JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id LEFT JOIN item_categories c ON c.category_id = i.category_id
                 WHERE v.variant_id = ? AND i.item_type = ?", [$variantId, $l['item_type']]);
}

function movements_for_variant(int $variantId): array
{
    return q('SELECT m.*, r.name AS performed_by_role FROM stock_movements m LEFT JOIN users u ON u.user_id = m.performed_by LEFT JOIN roles r ON r.role_id = u.role_id
               WHERE m.variant_id = ? ORDER BY m.created_at DESC, m.movement_id DESC LIMIT 50', [$variantId]);
}

/** Manual stock change by Purchasing. The ledger is chosen by item type, so a product can't be adjusted in the wrong ledger. */
/** Adjust stock dialog choices. Adding: where the stock came from (=> label, movement type). Removing: why it leaves (always a manual adjustment). */
const ADD_SOURCES = [
    'supplier' => ['Delivery from supplier', 'receiving'],
    'production' => ['Production / repacking', 'receiving'],
    'count' => ['Stock count found more', 'manual_adjustment'],
    'return' => ['Returned to the shelf (good condition)', 'manual_adjustment'],
];
const REMOVE_REASONS = [
    'damaged' => 'Damaged or spoiled',
    'expired' => 'Expired',
    'count' => 'Stock count found less',
    'internal' => 'Sample or internal use',
    'other' => 'Other',
];

/**
 * $expiry: false = leave the expiration date alone; null = the batch received does not expire; 'Y-m-d' = best-before date of the batch.
 * Receiving keeps the EARLIEST date of the stock on hand (first to expire, first out); when the shelf was empty the new date replaces the old one.
 */
function adjust_stock(string $kind, int $variantId, float $delta, string $type, string $reason, ?float $threshold, $expiry = false): void
{
    $l = ledger($kind);
    if (!in_array($type, ['manual_adjustment', 'receiving', 'cancellation_restore', 'failed_delivery_restore'], true)) {
        fail('Choose a movement type.');
    }
    if ($delta == 0 && $threshold === null) {
        fail('Enter a quantity.');
    }
    if (mb_strlen($reason) < 3) {
        fail('A reason is required.');
    }
    if ($type === 'receiving' && $delta < 0) {
        fail('Receiving can only add stock. To take stock out, choose Manual adjustment.');
    }
    if ($expiry !== false && $expiry !== null) {
        $d = DateTime::createFromFormat('Y-m-d', (string) $expiry);
        if (!$d || $d->format('Y-m-d') !== $expiry) {
            fail('Enter a valid expiration date.');
        }
        if ($delta > 0 && $expiry < date('Y-m-d')) {
            fail('That expiration date has already passed. Expired stock cannot be received.');
        }
    }
    $cur = one("SELECT inv.stock_quantity, inv.expiration_date FROM {$l['table']} inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id
                 WHERE inv.variant_id = ? AND i.item_type = ? FOR UPDATE", [$variantId, $l['item_type']]);
    if (!$cur) {
        fail('Item not found in this ledger.');
    }
    if ((float) $cur['stock_quantity'] + $delta < 0) {
        fail('Stock cannot go below zero.');
    }
    change_stock($kind, $variantId, $delta, $threshold);
    if ($delta != 0) {
        insert_movement($variantId, null, $type, $delta, $reason, current_user()['id']);
    }
    $newExpiry = null;
    if ($delta > 0 && $expiry !== false) {
        $was = $cur['expiration_date'] ? substr((string) $cur['expiration_date'], 0, 10) : null;
        if ((float) $cur['stock_quantity'] <= 0 || $was === null) {
            $newExpiry = $expiry; // empty shelf (or old stock had no date): the new batch decides
        } else {
            $newExpiry = $expiry === null ? $was : min($was, $expiry); // first to expire, first out
        }
        if ($newExpiry !== $was) {
            exec_sql("UPDATE {$l['table']} SET expiration_date = ?, updated_at = NOW() WHERE variant_id = ?", [$newExpiry, $variantId]);
        }
    }
    audit('inventory.adjusted', $l['table'], $variantId, ['delta' => $delta, 'type' => $type, 'reason' => $reason, 'threshold' => $threshold]
        + ($expiry !== false && $delta > 0 ? ['batch_expiry' => $expiry, 'expiration_date' => $newExpiry] : []));
}

/** Purchasing sets the expiration (best-before) date of the batch on hand. Empty clears it. */
function set_expiration_date(string $kind, int $variantId, ?string $date): void
{
    $l = ledger($kind);
    if ($date !== null) {
        $d = DateTime::createFromFormat('Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) {
            fail('Enter a valid expiration date.');
        }
    }
    $before = one("SELECT inv.expiration_date FROM {$l['table']} inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id
                    WHERE inv.variant_id = ? AND i.item_type = ?", [$variantId, $l['item_type']]);
    if (!$before) {
        fail('Item not found in this ledger.');
    }
    exec_sql("UPDATE {$l['table']} SET expiration_date = ?, updated_at = NOW() WHERE variant_id = ?", [$date, $variantId]);
    audit('inventory.expiration_set', $l['table'], $variantId, ['before' => $before['expiration_date'], 'after' => $date]);
}

/** Stock that expires within $days days (or has expired), soonest first. */
function expiring_items(int $days = 60): array
{
    return q("SELECT 'finished' AS kind, v.variant_id, v.sku, i.name, uom.code AS base_unit, inv.stock_quantity, inv.expiration_date
                FROM finished_product_inventory inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id
               WHERE inv.expiration_date IS NOT NULL AND inv.expiration_date <= CURDATE() + INTERVAL ? DAY
               ORDER BY inv.expiration_date", [$days]);
}

function low_stock_items(): array
{
    return q("SELECT 'finished' AS kind, v.variant_id, v.sku, i.name, uom.code AS base_unit, inv.stock_quantity, inv.low_stock_threshold, inv.updated_at,
                     " . B2B_CASE_SQL . " AS b2b_case
                FROM finished_product_inventory inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id
               WHERE " . OUT_SQL . ' OR ' . LOW_SQL . '
               ORDER BY ' . OUT_SQL . " DESC, (inv.stock_quantity / NULLIF(inv.low_stock_threshold, 0)), i.name");
}

function out_of_stock_count(): int
{
    return (int) scalar('SELECT COUNT(*) FROM finished_product_inventory inv WHERE ' . OUT_SQL);
}

function low_stock_count(): int
{
    return (int) scalar('SELECT COUNT(*) FROM finished_product_inventory inv WHERE ' . OUT_SQL . ' OR ' . LOW_SQL);
}

function list_movements(string $type = 'all', string $search = ''): array
{
    $params = [];
    $conds = [];
    if ($type !== 'all' && $type !== '') {
        $params[] = $type;
        $conds[] = 'm.movement_type = ?';
    }
    if ($search !== '') {
        $like = "%{$search}%";
        array_push($params, $like, $like, $like);
        $conds[] = '(i.name LIKE ? OR v.sku LIKE ? OR m.reason LIKE ?)';
    }
    return q('SELECT m.*, v.sku, i.name, i.item_type, uom.code AS base_unit, r.name AS performed_by_role
                FROM stock_movements m JOIN item_variants v ON v.variant_id = m.variant_id JOIN items i ON i.item_id = v.item_id
                JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id
                LEFT JOIN users u ON u.user_id = m.performed_by LEFT JOIN roles r ON r.role_id = u.role_id '
        . ($conds ? 'WHERE ' . implode(' AND ', $conds) : '') . ' ORDER BY m.created_at DESC, m.movement_id DESC LIMIT 300', $params);
}

/** Packaging units a new finished product can be sold in on the B2C catalog (unit code => label). */
const RETAIL_UNITS = ['pc' => 'Piece', 'pack' => 'Pack', 'bottle' => 'Bottle', 'jar' => 'Jar', 'can' => 'Can', 'tub' => 'Tub', 'box' => 'Box', 'tube' => 'Tube'];

function product_categories(): array
{
    return q('SELECT category_id, name FROM item_categories WHERE is_active = 1 ORDER BY name');
}

/** Next free finished-product SKU (FG-001, FG-002, ...). */
function next_product_sku(): string
{
    $n = (int) scalar("SELECT COALESCE(MAX(CAST(SUBSTRING(sku, 4) AS UNSIGNED)), 0) FROM item_variants WHERE sku REGEXP '^FG-[0-9]+$'");
    return sprintf('FG-%03d', $n + 1);
}

/** Save an uploaded product photo next to the downloaded catalog photos (assets/images/products), which product_image() serves. */
function save_product_photo(?array $file): ?string
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) {
        fail('The photo could not be uploaded. Use a JPG or PNG up to 5 MB.');
    }
    $mime = detect_mime($file['tmp_name'], (string) ($file['name'] ?? ''));
    if (!isset(UPLOAD_TYPES_IMAGES[$mime])) {
        fail('The photo must be a JPG or PNG image.');
    }
    $dir = APP_ROOT . '/assets/images/products';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $name = 'product-' . bin2hex(random_bytes(8)) . '.' . UPLOAD_TYPES_IMAGES[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        fail('The photo could not be saved.');
    }
    return 'assets/images/products/' . $name;
}

/**
 * Purchasing creates a finished product in one step: item + variant (next FG SKU) + selling units + B2C / B2B offers
 * + its row in finished_product_inventory + the opening 'receiving' movement. Returns the new variant_id.
 * $d keys: name, description, category_id, retail_unit, b2c_price, b2b_enabled, case_size, b2b_price, b2b_min_qty,
 *          opening_stock, reorder_level, expiration_date, image_url, is_active.
 */
function create_product(array $d): int
{
    $name = trim((string) ($d['name'] ?? ''));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 200) {
        fail('Enter a product name of 2 to 200 characters.');
    }
    if (scalar("SELECT COUNT(*) FROM items WHERE item_type = 'finished_product' AND LOWER(name) = LOWER(?)", [$name])) {
        fail('A product named "' . $name . '" already exists. Open it from the list to change its stock instead.');
    }
    $categoryId = (int) ($d['category_id'] ?? 0);
    if (!scalar('SELECT COUNT(*) FROM item_categories WHERE category_id = ? AND is_active = 1', [$categoryId])) {
        fail('Choose a category.');
    }
    $retail = (string) ($d['retail_unit'] ?? '');
    if (!isset(RETAIL_UNITS[$retail])) {
        fail('Choose how one retail unit is packed.');
    }
    $b2cPrice = (float) ($d['b2c_price'] ?? 0);
    if ($b2cPrice <= 0) {
        fail('Enter a B2C retail price above zero.');
    }
    $b2b = !empty($d['b2b_enabled']);
    $caseSize = (int) ($d['case_size'] ?? 6);
    $b2bPrice = (float) ($d['b2b_price'] ?? 0);
    $b2bMin = (float) ($d['b2b_min_qty'] ?? 1);
    if ($b2b) {
        if ($caseSize < 1 || $caseSize > 500) {
            fail('Pieces per B2B case must be between 1 and 500.');
        }
        if ($b2bPrice <= 0) {
            fail('Enter a B2B price per case above zero, or untick "Sell to B2B partners".');
        }
        if ($b2bMin < 1) {
            fail('The B2B minimum order must be at least 1 case.');
        }
    }
    $stock = (float) ($d['opening_stock'] ?? 0);
    $reorder = (float) ($d['reorder_level'] ?? 0);
    if ($stock < 0 || $reorder < 0) {
        fail('Opening stock and reorder level cannot be negative.');
    }
    $expiry = trim((string) ($d['expiration_date'] ?? '')) ?: null;
    if ($expiry !== null) {
        $dt = DateTime::createFromFormat('Y-m-d', $expiry);
        if (!$dt || $dt->format('Y-m-d') !== $expiry) {
            fail('Enter a valid expiration date.');
        }
        if ($expiry < date('Y-m-d')) {
            fail('The expiration date is already past. New stock must not be expired.');
        }
    }
    $image = trim((string) ($d['image_url'] ?? ''));
    if ($image !== '' && !preg_match('#^(https?://\S+|assets/images/products/[\w.-]+)$#i', $image)) {
        fail('The photo must be a web address that starts with http:// or https://');
    }
    $description = trim((string) ($d['description'] ?? '')) ?: null;
    $active = !empty($d['is_active']);
    $unitId = fn (string $code) => (int) scalar('SELECT unit_id FROM units_of_measure WHERE code = ?', [$code]);
    $pc = $unitId('pc');
    $retailUnit = $unitId($retail);
    $caseUnit = $unitId($caseSize === 6 ? 'case_of_6' : 'case');
    if (!$pc || !$retailUnit || ($b2b && !$caseUnit)) {
        fail('Units of measure are missing. Re-import the database.');
    }
    $by = current_user()['id'];

    exec_sql("INSERT INTO items (category_id, item_type, name, base_unit_id, description, is_fractional, is_active, image_url) VALUES (?, 'finished_product', ?, ?, ?, 0, ?, ?)",
        [$categoryId, $name, $pc, $description, $active ? 1 : 0, $image !== '' ? mb_substr($image, 0, 255) : null]);
    $itemId = last_id();
    $sku = next_product_sku();
    exec_sql("INSERT INTO item_variants (item_id, sku, variant_key, is_active) VALUES (?, ?, 'Standard', 1)", [$itemId, $sku]);
    $variantId = last_id();
    exec_sql('INSERT INTO item_selling_units (variant_id, unit_id, base_quantity, allows_fraction, is_active) VALUES (?, ?, 1, 0, 1)', [$variantId, $retailUnit]);
    exec_sql("INSERT INTO catalog_offers (selling_unit_id, channel, unit_price, min_order_qty, is_active, updated_by) VALUES (?, 'B2C', ?, 1, 1, ?)", [last_id(), $b2cPrice, $by]);
    if ($b2b) {
        exec_sql('INSERT INTO item_selling_units (variant_id, unit_id, base_quantity, allows_fraction, is_active) VALUES (?, ?, ?, 0, 1)', [$variantId, $caseUnit, $caseSize]);
        exec_sql("INSERT INTO catalog_offers (selling_unit_id, channel, unit_price, min_order_qty, is_active, updated_by) VALUES (?, 'B2B', ?, ?, 1, ?)", [last_id(), $b2bPrice, $b2bMin, $by]);
    }
    exec_sql('INSERT INTO finished_product_inventory (variant_id, stock_quantity, low_stock_threshold, expiration_date) VALUES (?, ?, ?, ?)', [$variantId, $stock, $reorder, $expiry]);
    if ($stock > 0) {
        insert_movement($variantId, null, 'receiving', $stock, 'Opening stock for new product', $by);
    }
    audit('catalog.item_created', 'items', $itemId, ['sku' => $sku, 'name' => $name, 'category_id' => $categoryId, 'b2c_price' => $b2cPrice,
        'b2b' => $b2b ? ['case_size' => $caseSize, 'price' => $b2bPrice, 'min_qty' => $b2bMin] : null, 'opening_stock' => $stock, 'reorder_level' => $reorder, 'expiration_date' => $expiry]);
    return $variantId;
}
