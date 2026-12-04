/** Inventory module: finished_product_inventory and raw_material_inventory are separate ledgers; stock_movements is the trail. */
import { q, one, pool, type Db } from "../data/db.js";

export type InventoryKind = "finished" | "raw";
export const LEDGER: Record<InventoryKind, { table: string; itemType: string }> = {
  finished: { table: "finished_product_inventory", itemType: "finished_product" },
  raw: { table: "raw_material_inventory", itemType: "raw_material" },
};
export const ledgerForItemType = (t: string) => (t === "raw_material" ? LEDGER.raw : LEDGER.finished);

export function listStock(kind: InventoryKind, f: { search?: string; low?: boolean }) {
  const { table, itemType } = LEDGER[kind];
  const params: unknown[] = [itemType];
  let where = "";
  if (f.search) { params.push(`%${f.search}%`); where += ` AND (i.name ILIKE $2 OR v.sku ILIKE $2)`; }
  if (f.low) where += ` AND inv.stock_quantity <= inv.low_stock_threshold`;
  return q(
    `SELECT v.variant_id, v.sku, v.variant_key, i.item_id, i.name, i.image_url, c.name AS category, uom.code AS base_unit,
            inv.stock_quantity, inv.low_stock_threshold, inv.updated_at,
            (inv.stock_quantity <= inv.low_stock_threshold) AS is_low,
            (SELECT json_agg(json_build_object('channel', o.channel, 'unit', u2.name, 'price', o.unit_price, 'base_quantity', su.base_quantity, 'offer_id', o.offer_id, 'is_active', o.is_active) ORDER BY o.channel DESC)
               FROM item_selling_units su JOIN catalog_offers o ON o.selling_unit_id = su.selling_unit_id JOIN units_of_measure u2 ON u2.unit_id = su.unit_id
              WHERE su.variant_id = v.variant_id) AS offers
       FROM ${table} inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id
       JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id LEFT JOIN item_categories c ON c.category_id = i.category_id
      WHERE i.item_type = $1 ${where} ORDER BY i.name`, params);
}

export function stockItem(kind: InventoryKind, variantId: number) {
  const { table, itemType } = LEDGER[kind];
  return one(
    `SELECT v.*, i.name, i.description, i.image_url, i.item_type, i.is_active AS item_active, c.name AS category, uom.code AS base_unit,
            inv.stock_quantity, inv.low_stock_threshold, inv.updated_at AS stock_updated_at
       FROM ${table} inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id
       JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id LEFT JOIN item_categories c ON c.category_id = i.category_id
      WHERE v.variant_id = $1 AND i.item_type = $2`, [variantId, itemType]);
}

export function lockStock(db: Db, kind: InventoryKind, variantId: number) {
  const { table, itemType } = LEDGER[kind];
  return one<{ stock_quantity: number }>(
    `SELECT inv.stock_quantity FROM ${table} inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id
      WHERE inv.variant_id = $1 AND i.item_type = $2 FOR UPDATE OF inv`, [variantId, itemType], db);
}

export function lockStockByType(db: Db, itemType: string, variantId: number) {
  return one<{ stock_quantity: number }>(`SELECT stock_quantity FROM ${ledgerForItemType(itemType).table} WHERE variant_id = $1 FOR UPDATE`, [variantId], db);
}

export function changeStock(db: Db, table: string, variantId: number, delta: number, lowStockThreshold: number | null = null) {
  return q(`UPDATE ${table} SET stock_quantity = stock_quantity + $2, low_stock_threshold = COALESCE($3, low_stock_threshold), updated_at = now() WHERE variant_id = $1`,
    [variantId, delta, lowStockThreshold], db);
}

export function insertMovement(db: Db, m: { variantId: number; orderItemId?: number | null; type: string; delta: number; reason: string; by: number | null; at?: Date }) {
  return q(`INSERT INTO stock_movements (variant_id, order_item_id, movement_type, quantity_delta, reason, performed_by, created_at)
            VALUES ($1,$2,$3,$4,$5,$6,COALESCE($7, now()))`,
    [m.variantId, m.orderItemId ?? null, m.type, m.delta, m.reason, m.by, m.at ?? null], db);
}

export function movementsForVariant(variantId: number) {
  return q(`SELECT m.*, r.name AS performed_by_role FROM stock_movements m LEFT JOIN users u ON u.user_id = m.performed_by LEFT JOIN roles r ON r.role_id = u.role_id
             WHERE m.variant_id = $1 ORDER BY m.created_at DESC LIMIT 50`, [variantId]);
}

export function listMovements(f: { type?: string; search?: string }) {
  const params: unknown[] = [];
  const conds: string[] = [];
  if (f.type && f.type !== "all") { params.push(f.type); conds.push(`m.movement_type = $${params.length}`); }
  if (f.search) { params.push(`%${f.search}%`); conds.push(`(i.name ILIKE $${params.length} OR v.sku ILIKE $${params.length} OR m.reason ILIKE $${params.length})`); }
  return q(`SELECT m.*, v.sku, i.name, i.item_type, uom.code AS base_unit, r.name AS performed_by_role
              FROM stock_movements m JOIN item_variants v ON v.variant_id = m.variant_id JOIN items i ON i.item_id = v.item_id
              JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id
              LEFT JOIN users u ON u.user_id = m.performed_by LEFT JOIN roles r ON r.role_id = u.role_id
             ${conds.length ? "WHERE " + conds.join(" AND ") : ""} ORDER BY m.created_at DESC LIMIT 300`, params);
}

export function lowStock() {
  return q(`SELECT * FROM (
              SELECT 'finished' AS kind, v.variant_id, v.sku, i.name, uom.code AS base_unit, inv.stock_quantity, inv.low_stock_threshold, inv.updated_at
                FROM finished_product_inventory inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id
               WHERE inv.stock_quantity <= inv.low_stock_threshold
              UNION ALL
              SELECT 'raw', v.variant_id, v.sku, i.name, uom.code, inv.stock_quantity, inv.low_stock_threshold, inv.updated_at
                FROM raw_material_inventory inv JOIN item_variants v ON v.variant_id = inv.variant_id JOIN items i ON i.item_id = v.item_id JOIN units_of_measure uom ON uom.unit_id = i.base_unit_id
               WHERE inv.stock_quantity <= inv.low_stock_threshold) x
            ORDER BY (stock_quantity / NULLIF(low_stock_threshold,0)) NULLS FIRST`);
}

export function lowStockCounts(db: Db = pool) {
  return one<{ finished: number; raw: number }>(`
    SELECT (SELECT COUNT(*)::int FROM finished_product_inventory WHERE stock_quantity <= low_stock_threshold) AS finished,
           (SELECT COUNT(*)::int FROM raw_material_inventory WHERE stock_quantity <= low_stock_threshold) AS raw`, [], db);
}
