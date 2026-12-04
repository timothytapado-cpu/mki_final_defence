/** Catalog module: categories, items, variants, selling units and per-channel catalog_offers. */
import { q, one, pool, type Db } from "../data/db.js";
import type { Channel } from "./orderRepository.js";

/** A channel-scoped offer row. $1 is always the channel, so B2C never reads B2B offers and vice versa. */
export const OFFER_SELECT = `
  SELECT o.offer_id, o.unit_price, o.unit_discount, o.min_order_qty, o.channel,
         su.base_quantity, uom.name AS unit_name, uom.code AS unit_code,
         v.variant_id, v.sku, v.variant_key, i.item_id, i.name, i.description, i.image_url,
         c.category_id, c.name AS category,
         fpi.stock_quantity, fpi.low_stock_threshold,
         FLOOR(fpi.stock_quantity / su.base_quantity) AS available_units
    FROM catalog_offers o
    JOIN item_selling_units su ON su.selling_unit_id = o.selling_unit_id AND su.is_active
    JOIN units_of_measure uom ON uom.unit_id = su.unit_id
    JOIN item_variants v ON v.variant_id = su.variant_id AND v.is_active
    JOIN items i ON i.item_id = v.item_id AND i.is_active AND i.item_type = 'finished_product'
    LEFT JOIN item_categories c ON c.category_id = i.category_id
    LEFT JOIN finished_product_inventory fpi ON fpi.variant_id = v.variant_id
   WHERE o.is_active AND o.channel = $1`;

export function categoriesForChannel(ch: Channel) {
  return q(`SELECT c.category_id, c.name, COUNT(DISTINCT i.item_id)::int AS product_count
              FROM item_categories c
              JOIN items i ON i.category_id = c.category_id AND i.is_active AND i.item_type = 'finished_product'
              JOIN item_variants v ON v.item_id = i.item_id
              JOIN item_selling_units su ON su.variant_id = v.variant_id
              JOIN catalog_offers o ON o.selling_unit_id = su.selling_unit_id AND o.channel = $1 AND o.is_active
             WHERE c.is_active GROUP BY c.category_id ORDER BY c.name`, [ch]);
}

export function searchOffers(ch: Channel, f: { search?: string; category?: number; sort: "featured" | "price_asc" | "price_desc" | "name" }) {
  const params: unknown[] = [ch];
  let where = "";
  if (f.search) { params.push(`%${f.search}%`); where += ` AND (i.name ILIKE $${params.length} OR v.sku ILIKE $${params.length} OR c.name ILIKE $${params.length})`; }
  if (f.category) { params.push(f.category); where += ` AND c.category_id = $${params.length}`; }
  const order = { featured: "i.item_id", price_asc: "o.unit_price", price_desc: "o.unit_price DESC", name: "i.name" }[f.sort];
  return q(`${OFFER_SELECT} ${where} ORDER BY ${order}`, params);
}

export function findOffer(ch: Channel, offerId: number, db: Db = pool) {
  return one(`${OFFER_SELECT} AND o.offer_id = $2`, [ch, offerId], db);
}

export function relatedOffers(ch: Channel, categoryId: number, excludeOfferId: number) {
  return q(`${OFFER_SELECT} AND c.category_id = $2 AND o.offer_id <> $3 ORDER BY i.name LIMIT 4`, [ch, categoryId, excludeOfferId]);
}

// ---------- Offer and product-record maintenance (Purchasing) ----------
export function getOfferRaw(offerId: number) {
  return one(`SELECT unit_price, is_active, min_order_qty FROM catalog_offers WHERE offer_id = $1`, [offerId]);
}
export function updateOffer(offerId: number, unitPrice: number, isActive: boolean, minOrderQty: number | null, userId: number) {
  return q(`UPDATE catalog_offers SET unit_price=$2, is_active=$3, min_order_qty=COALESCE($4,min_order_qty), updated_by=$5, updated_at=now() WHERE offer_id=$1`,
    [offerId, unitPrice, isActive, minOrderQty, userId]);
}
export function offersForVariant(variantId: number) {
  return q(`SELECT o.*, su.base_quantity, u.name AS unit_name FROM catalog_offers o JOIN item_selling_units su ON su.selling_unit_id = o.selling_unit_id
              JOIN units_of_measure u ON u.unit_id = su.unit_id WHERE su.variant_id = $1 ORDER BY o.channel DESC`, [variantId]);
}
export function getItem(itemId: number) {
  return one(`SELECT item_id, name, description, is_active, item_type, category_id FROM items WHERE item_id = $1`, [itemId]);
}
export function updateItem(itemId: number, name: string, description: string | null, isActive: boolean) {
  return q(`UPDATE items SET name=$2, description=$3, is_active=$4, updated_at=now() WHERE item_id=$1`, [itemId, name, description, isActive]);
}
