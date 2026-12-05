<?php
/** Inventory: finished_product_inventory and raw_material_inventory are separate ledgers; stock_movements is the trail. */

const LEDGER = [
    'finished' => ['table' => 'finished_product_inventory', 'item_type' => 'finished_product'],
    'raw' => ['table' => 'raw_material_inventory', 'item_type' => 'raw_material'],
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

function list_stock(string $kind, string $search = '', bool $lowOnly = false): array
{
    $l = ledger($kind);
    $params = [$l['item_type']];
    $where = '';
    if ($search !== '') {
        $params[] = "%{$search}%";
        $params[] = "%{$search}%";
        $where .= ' AND (i.name LIKE ? OR v.sku LIKE ?)';
    }
    if ($lowOnly) {
        $where .= ' AND inv.stock_quantity <= inv.low_stock_threshold';
    }
    $rows = q("SELECT v.variant_id, v.sku, v.variant_key, i.item_id, i.name, i.image_url, c.name AS category, uom.code AS base_unit,
                      inv.stock_quantity, inv.low_stock_threshold, inv.expiration_date, inv.updated_at, (inv.stock_quantity <= inv.low_stock_threshold) AS is_low
                 FROM {$l['table']} inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id
                 JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id LEFT JOIN item_categories c ON c.category_id = i.category_id
                WHERE i.item_type = ? {$where} ORDER BY i.name", $params);
    foreach ($rows as &$r) {
        $r['offers'] = $kind === 'finished' ? offers_for_variant((int) $r['variant_id']) : [];
    }
    return $rows;
}

function stock_item(string $kind, int $variantId): ?array
{
    $l = ledger($kind);
    return one("SELECT v.*, i.name, i.description, i.image_url, i.item_type, i.is_active AS item_active, c.name AS category, uom.code AS base_unit,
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
function adjust_stock(string $kind, int $variantId, float $delta, string $type, string $reason, ?float $threshold): void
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
    $cur = one("SELECT inv.stock_quantity FROM {$l['table']} inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id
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
    audit('inventory.adjusted', $l['table'], $variantId, ['delta' => $delta, 'type' => $type, 'reason' => $reason, 'threshold' => $threshold]);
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
    return q("SELECT * FROM (
                SELECT 'finished' AS kind, v.variant_id, v.sku, i.name, uom.code AS base_unit, inv.stock_quantity, inv.expiration_date
                  FROM finished_product_inventory inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id
                 WHERE inv.expiration_date IS NOT NULL AND inv.expiration_date <= CURDATE() + INTERVAL ? DAY
                UNION ALL
                SELECT 'raw', v.variant_id, v.sku, i.name, uom.code, inv.stock_quantity, inv.expiration_date
                  FROM raw_material_inventory inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id
                 WHERE inv.expiration_date IS NOT NULL AND inv.expiration_date <= CURDATE() + INTERVAL ? DAY) x
              ORDER BY expiration_date", [$days, $days]);
}

function low_stock_items(): array
{
    return q("SELECT * FROM (
                SELECT 'finished' AS kind, v.variant_id, v.sku, i.name, uom.code AS base_unit, inv.stock_quantity, inv.low_stock_threshold, inv.updated_at
                  FROM finished_product_inventory inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id
                 WHERE inv.stock_quantity <= inv.low_stock_threshold
                UNION ALL
                SELECT 'raw', v.variant_id, v.sku, i.name, uom.code, inv.stock_quantity, inv.low_stock_threshold, inv.updated_at
                  FROM raw_material_inventory inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id
                 WHERE inv.stock_quantity <= inv.low_stock_threshold) x
              ORDER BY (stock_quantity / NULLIF(low_stock_threshold, 0))");
}

function low_stock_counts(): array
{
    return one('SELECT (SELECT COUNT(*) FROM finished_product_inventory WHERE stock_quantity <= low_stock_threshold) AS finished,
                       (SELECT COUNT(*) FROM raw_material_inventory WHERE stock_quantity <= low_stock_threshold) AS raw') ?? ['finished' => 0, 'raw' => 0];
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
