/**
 * Controller for the Purchasing portal: order processing, fulfillment, cancellations, inventory and product records.
 * Payment information is read-only here; Purchasing can never verify payments.
 */
import { Router } from "express";
import { z } from "zod";
import { requirePerm } from "../middleware/auth.js";
import * as orderService from "../services/orderService.js";
import * as inventory from "../services/inventoryService.js";
import * as catalog from "../services/catalogService.js";

export const purchasingController = Router();
purchasingController.use(requirePerm("orders.view_all"));

purchasingController.get("/dashboard", async (_req, res) => res.json(await orderService.purchasingDashboard()));

purchasingController.get("/orders", async (req, res) => {
  res.json(await orderService.listStaffOrders(z.object({ channel: z.enum(["B2B", "B2C"]).optional(), status: z.string().optional(), search: z.string().optional() }).parse(req.query)));
});
purchasingController.get("/orders/:id", async (req, res) => res.json(await orderService.getOrderForPurchasing(Number(req.params.id))));
purchasingController.post("/orders/:id/status", requirePerm("orders.process"), async (req, res) => {
  const b = z.object({ to: z.string(), reason: z.string().max(500).optional() }).parse(req.body);
  await orderService.advanceOrder(req, Number(req.params.id), b.to, b.reason);
  res.json(await orderService.getOrder(Number(req.params.id)));
});

// ---------- Cancellations ----------
purchasingController.get("/cancellations", async (req, res) => {
  const { status } = z.object({ status: z.enum(["pending", "approved", "rejected", "all"]).default("pending") }).parse(req.query);
  res.json(await orderService.listCancellations(status));
});
purchasingController.get("/cancellations/:id", async (req, res) => res.json(await orderService.cancellationDetail(Number(req.params.id))));
purchasingController.post("/cancellations/:id/review", requirePerm("cancellations.review"), async (req, res) => {
  const b = z.object({ decision: z.enum(["approved", "rejected"]), reason: z.string().trim().min(3, "Add a short reason") }).parse(req.body);
  await orderService.reviewCancellation(req, Number(req.params.id), b.decision, b.reason);
  res.json({ ok: true });
});

// ---------- Inventory (two separate ledgers) ----------
purchasingController.get("/inventory/:kind", requirePerm("inventory.view"), async (req, res) => {
  const f = z.object({ search: z.string().optional(), low: z.coerce.boolean().optional() }).parse(req.query);
  res.json(await inventory.listStock(inventory.kindOf(req.params.kind as string), f));
});
purchasingController.get("/inventory/:kind/:variantId", requirePerm("inventory.view"), async (req, res) => {
  res.json(await inventory.stockDetail(inventory.kindOf(req.params.kind as string), Number(req.params.variantId)));
});
purchasingController.post("/inventory/:kind/:variantId/adjust", requirePerm("inventory.manage"), async (req, res) => {
  const b = z.object({
    delta: z.number().refine((n) => n !== 0, "Enter a quantity"),
    movementType: z.enum(["manual_adjustment", "receiving", "cancellation_restore", "failed_delivery_restore"]).default("manual_adjustment"),
    reason: z.string().trim().min(3, "A reason is required"),
    lowStockThreshold: z.number().min(0).optional(),
  }).parse(req.body);
  await inventory.adjust(req, inventory.kindOf(req.params.kind as string), Number(req.params.variantId), b);
  res.json({ ok: true });
});
purchasingController.get("/low-stock", requirePerm("inventory.view"), async (_req, res) => res.json(await inventory.lowStock()));
purchasingController.get("/movements", requirePerm("inventory.view"), async (req, res) => {
  res.json(await inventory.movements(z.object({ type: z.string().optional(), search: z.string().optional() }).parse(req.query)));
});

// ---------- Catalog offers and product records ----------
purchasingController.put("/offers/:offerId", requirePerm("catalog.manage"), async (req, res) => {
  const b = z.object({ unitPrice: z.number().min(0), isActive: z.boolean(), minOrderQty: z.number().positive().optional() }).parse(req.body);
  await catalog.updateOffer(req, Number(req.params.offerId), b);
  res.json({ ok: true });
});
purchasingController.put("/items/:itemId", requirePerm("catalog.manage"), async (req, res) => {
  const b = z.object({ name: z.string().trim().min(2).max(200), description: z.string().max(2000).nullable(), isActive: z.boolean() }).parse(req.body);
  await catalog.updateItem(req, Number(req.params.itemId), b);
  res.json({ ok: true });
});
