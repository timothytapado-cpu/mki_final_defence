/** Stock handling for the two separate ledgers. Every change writes a stock_movements row. */
import type { Request } from "express";
import { tx } from "../data/db.js";
import * as inventory from "../repositories/inventoryRepository.js";
import * as catalog from "../repositories/catalogRepository.js";
import { audit } from "./auditService.js";
import { bad, notFound } from "../lib/http.js";

export function kindOf(value: string): inventory.InventoryKind {
  if (value === "finished" || value === "raw") return value;
  throw bad("Unknown inventory");
}

export async function stockDetail(kind: inventory.InventoryKind, variantId: number) {
  const item = await inventory.stockItem(kind, variantId);
  if (!item) throw notFound();
  const [movements, offers] = await Promise.all([inventory.movementsForVariant(variantId), catalog.offersForVariant(variantId)]);
  return { item, movements, offers };
}

export async function adjust(req: Request, kind: inventory.InventoryKind, variantId: number, b: { delta: number; movementType: string; reason: string; lowStockThreshold?: number }) {
  const { table } = inventory.LEDGER[kind];
  await tx(async (c) => {
    // lockStock joins on item_type, so a finished product can never be adjusted in the raw ledger or vice versa.
    const inv = await inventory.lockStock(c, kind, variantId);
    if (!inv) throw notFound();
    if (inv.stock_quantity + b.delta < 0) throw bad("Stock cannot go below zero");
    await inventory.changeStock(c, table, variantId, b.delta, b.lowStockThreshold ?? null);
    await inventory.insertMovement(c, { variantId, type: b.movementType, delta: b.delta, reason: b.reason, by: req.user!.id });
    await audit(req, "inventory.adjusted", { name: table, key: variantId }, { delta: b.delta, type: b.movementType, reason: b.reason }, "success", c);
  });
}

export const listStock = inventory.listStock;
export const lowStock = inventory.lowStock;
export const movements = inventory.listMovements;
