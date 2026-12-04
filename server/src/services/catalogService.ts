/** Catalog & offers: channel-scoped browsing for customers, offer and product-record upkeep for Purchasing. */
import type { Request } from "express";
import * as catalog from "../repositories/catalogRepository.js";
import { audit } from "./auditService.js";
import { notFound } from "../lib/http.js";
import type { Channel } from "../repositories/orderRepository.js";

export async function browse(ch: Channel, f: { search?: string; category?: number; sort: "featured" | "price_asc" | "price_desc" | "name"; page: number; pageSize: number }) {
  const all = await catalog.searchOffers(ch, f);
  const start = (f.page - 1) * f.pageSize;
  return { items: all.slice(start, start + f.pageSize), total: all.length, page: f.page, pageSize: f.pageSize };
}

export async function offerDetail(ch: Channel, offerId: number) {
  const item = await catalog.findOffer(ch, offerId);
  if (!item) throw notFound("Product not found");
  return { item, related: await catalog.relatedOffers(ch, item.category_id, item.offer_id) };
}

export const categories = catalog.categoriesForChannel;

export async function updateOffer(req: Request, offerId: number, b: { unitPrice: number; isActive: boolean; minOrderQty?: number }) {
  const before = await catalog.getOfferRaw(offerId);
  if (!before) throw notFound();
  await catalog.updateOffer(offerId, b.unitPrice, b.isActive, b.minOrderQty ?? null, req.user!.id);
  await audit(req, "catalog.offer_updated", { name: "catalog_offers", key: offerId }, { before, after: b });
}

/** Product record (items) upkeep by Purchasing: name, description and availability. */
export async function updateItem(req: Request, itemId: number, b: { name: string; description: string | null; isActive: boolean }) {
  const before = await catalog.getItem(itemId);
  if (!before) throw notFound();
  await catalog.updateItem(itemId, b.name, b.description, b.isActive);
  await audit(req, "catalog.item_updated", { name: "items", key: itemId }, { before: { name: before.name, description: before.description, isActive: before.is_active }, after: b });
}
