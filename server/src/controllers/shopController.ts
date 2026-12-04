/**
 * Controller for both customer portals (B2C and B2B). The channel always comes from the signed-in
 * role, never from the request, and every order/payment read is filtered to the user's own records.
 */
import { Router } from "express";
import { z } from "zod";
import { requireAuth } from "../middleware/auth.js";
import * as orderService from "../services/orderService.js";
import * as cart from "../services/cartService.js";
import * as catalog from "../services/catalogService.js";
import * as partner from "../services/partnerService.js";
import { changePassword, assertRole } from "../services/authService.js";
import { saveDataUrl } from "../services/storageService.js";
import * as account from "../services/accountService.js";
import { forbidden } from "../lib/http.js";

const { channelOf } = orderService;
export const shopController = Router();
// ---------- Public catalog (no sign-in) ----------
// Visitors can browse the retail (B2C) catalog from the landing page. Retail prices only:
// wholesale prices and everything else below stay behind sign-in.
const browseQuery = z.object({
  search: z.string().optional(), category: z.coerce.number().optional(),
  sort: z.enum(["featured", "price_asc", "price_desc", "name"]).default("featured"),
  page: z.coerce.number().min(1).default(1), pageSize: z.coerce.number().min(1).max(100).default(12),
});
shopController.get("/public/catalog/categories", async (_req, res) => res.json(await catalog.categories("B2C")));
shopController.get("/public/catalog", async (req, res) => res.json(await catalog.browse("B2C", browseQuery.parse(req.query))));
shopController.get("/public/catalog/:offerId", async (req, res) => res.json(await catalog.offerDetail("B2C", Number(req.params.offerId))));

shopController.use(requireAuth);

shopController.get("/account/business", async (req, res) => {
  assertRole(req, "B2B_PARTNER");
  res.json(await partner.ownBusinessAccount(req.user!.id, req.user!.status));
});

// ---------- Catalog ----------
shopController.get("/catalog/categories", async (req, res) => res.json(await catalog.categories(channelOf(req))));

shopController.get("/catalog", async (req, res) => {
  const ch = channelOf(req);
  res.json(await catalog.browse(ch, browseQuery.parse(req.query)));
});

shopController.get("/catalog/:offerId", async (req, res) => res.json(await catalog.offerDetail(channelOf(req), Number(req.params.offerId))));

// ---------- Cart ----------
shopController.get("/cart", async (req, res) => res.json(await cart.view(req.user!.id, channelOf(req))));
shopController.post("/cart", async (req, res) => {
  const b = z.object({ offerId: z.number().int(), quantity: z.number().positive() }).parse(req.body);
  res.json(await cart.add(req.user!.id, channelOf(req), b.offerId, b.quantity));
});
shopController.post("/cart/bulk", async (req, res) => {
  const b = z.object({ lines: z.array(z.object({ offerId: z.number().int(), quantity: z.number().min(0) })) }).parse(req.body);
  res.json(await cart.setMany(req.user!.id, channelOf(req), b.lines));
});
shopController.patch("/cart/:id", async (req, res) => {
  const { quantity } = z.object({ quantity: z.number().positive() }).parse(req.body);
  res.json(await cart.setQuantity(req.user!.id, channelOf(req), Number(req.params.id), quantity));
});
shopController.delete("/cart/:id", async (req, res) => res.json(await cart.remove(req.user!.id, channelOf(req), Number(req.params.id))));

shopController.get("/payment-methods", async (req, res) => res.json(await account.paymentMethods(channelOf(req))));

// ---------- Orders ----------
shopController.post("/orders/checkout", async (req, res) => {
  const ch = channelOf(req);
  const b = z.object({
    methodCode: z.string(), externalReference: z.string().max(200).optional().nullable(),
    addressId: z.number().int().optional().nullable(),
    recipientName: z.string().max(160).optional(), recipientPhone: z.string().max(32).optional(),
    deliveryAddress: z.string().min(5, "Enter a delivery address"),
    proofDataUrl: z.string().regex(/^data:image\/(png|jpeg);base64,/, "Proof must be a PNG or JPG image").optional().nullable(),
  }).parse(req.body);
  const proofObjectKey = b.proofDataUrl ? (await saveDataUrl(b.proofDataUrl, { "image/png": "png", "image/jpeg": "jpg" }, "proof-")).key : null;
  res.status(201).json(await orderService.checkout(req, ch, { ...b, proofObjectKey }));
});

shopController.get("/orders", async (req, res) => {
  channelOf(req);
  const f = z.object({ scope: z.enum(["all", "active", "history"]).default("all"), search: z.string().optional() }).parse(req.query);
  res.json(await account.ownOrders(req.user!.id, f.scope, f.search));
});
shopController.get("/orders/:id", async (req, res) => res.json(await orderService.getOwnOrder(req, Number(req.params.id))));
shopController.post("/orders/:id/cancel", async (req, res) => {
  const { reason } = z.object({ reason: z.string().trim().min(5, "Tell us why you want to cancel") }).parse(req.body);
  await orderService.requestCancellation(req, Number(req.params.id), reason);
  res.json({ ok: true });
});
shopController.post("/orders/:id/reorder", async (req, res) => {
  const o = await orderService.getOwnOrder(req, Number(req.params.id));
  res.json(await cart.reorder(req.user!.id, channelOf(req), o.items));
});

// ---------- B2B balances & payment history ----------
shopController.get("/balances", async (req, res) => {
  if (channelOf(req) !== "B2B") throw forbidden();
  res.json(await account.balances(req.user!.id));
});
shopController.get("/payments", async (req, res) => {
  channelOf(req);
  res.json(await account.ownPayments(req.user!.id));
});

// ---------- Profile, addresses, password, notifications ----------
shopController.get("/profile", async (req, res) => res.json(await account.profile(req)));

shopController.put("/profile", async (req, res) => {
  if (req.user!.role === "B2B_PARTNER") {
    const b = z.object({ contactName: z.string().min(2).max(160), phone: z.string().min(7).max(32), businessAddress: z.string().min(5) }).parse(req.body);
    await account.updateBusinessContact(req, b.contactName, b.phone, b.businessAddress);
  } else {
    const b = z.object({ fullName: z.string().min(2).max(160), phone: z.string().max(32).optional().nullable() }).parse(req.body);
    await account.updateRetailProfile(req, b.fullName, b.phone ?? null);
  }
  res.json({ ok: true });
});

const addressSchema = z.object({
  label: z.string().max(80).optional().nullable(), recipientName: z.string().min(2).max(160),
  phone: z.string().min(7).max(32), addressText: z.string().min(5),
});
shopController.post("/addresses", async (req, res) => res.status(201).json(await account.addAddress(req.user!.id, addressSchema.parse(req.body))));
shopController.put("/addresses/:id", async (req, res) => {
  await account.editAddress(Number(req.params.id), req.user!.id, addressSchema.parse(req.body));
  res.json({ ok: true });
});
shopController.delete("/addresses/:id", async (req, res) => {
  await account.removeAddress(Number(req.params.id), req.user!.id);
  res.json({ ok: true });
});

shopController.put("/password", async (req, res) => {
  const b = z.object({ current: z.string(), next: z.string().min(8, "Use at least 8 characters") }).parse(req.body);
  await changePassword(req, b.current, b.next);
  res.json({ ok: true });
});

shopController.get("/notifications", async (req, res) => res.json(await account.notifications(req.user!.id)));
shopController.post("/notifications/read-all", async (req, res) => {
  await account.markNotificationsRead(req.user!.id);
  res.json({ ok: true });
});
