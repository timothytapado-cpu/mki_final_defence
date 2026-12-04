import { Router, type Request } from "express";
import { z } from "zod";
import bcrypt from "bcryptjs";
import { q, one, tx } from "../lib/db.js";
import { bad, forbidden, notFound } from "../lib/http.js";
import { audit } from "../lib/audit.js";
import { requireAuth } from "../middleware/auth.js";
import { placeOrder, type Channel } from "../lib/orders.js";
import fs from "node:fs/promises";
import path from "node:path";
import crypto from "node:crypto";
import { UPLOAD_DIR } from "./auth.js";

/**
 * Customer-facing API for both channels. The channel always comes from the signed-in
 * account's role, never from the request, so B2C and B2B never see each other's pricing.
 */
export const shopRouter = Router();

function channelOf(req: Request): Channel {
  const u = req.user!;
  if (u.permissions.includes("shop.b2b") && u.role === "B2B_PARTNER") {
    if (u.status !== "active") throw forbidden("Your business account is not approved yet");
    return "B2B";
  }
  if (u.permissions.includes("shop.b2c") && u.role === "B2C_CUSTOMER") return "B2C";
  throw forbidden();
}

shopRouter.use(requireAuth);

// ---------- Account status (works for pending/rejected B2B accounts too) ----------
shopRouter.get("/account/business", async (req, res) => {
  if (req.user!.role !== "B2B_PARTNER") throw forbidden();
  const profile = await one(`SELECT * FROM business_profiles WHERE user_id = $1`, [req.user!.id]);
  const applications = await q(
    `SELECT a.*, 'BPA-' || to_char(a.submitted_at,'YYYY') || '-' || lpad(a.application_id::text,4,'0') AS reference,
            (SELECT json_agg(json_build_object('document_type', d.document_type, 'original_filename', d.original_filename))
               FROM business_documents d WHERE d.application_id = a.application_id) AS documents
       FROM business_applications a WHERE a.business_id = $1 ORDER BY a.application_no DESC`, [profile?.business_id]);
  const term = await one(`SELECT * FROM business_payment_terms WHERE business_id = $1 AND status = 'active' ORDER BY effective_at DESC LIMIT 1`, [profile?.business_id]);
  res.json({ status: req.user!.status, profile, applications, term });
});

// ---------- Catalog ----------
const OFFER_SELECT = `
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

shopRouter.get("/catalog/categories", async (req, res) => {
  const ch = channelOf(req);
  res.json(await q(
    `SELECT c.category_id, c.name, COUNT(DISTINCT i.item_id)::int AS product_count
       FROM item_categories c
       JOIN items i ON i.category_id = c.category_id AND i.is_active AND i.item_type = 'finished_product'
       JOIN item_variants v ON v.item_id = i.item_id
       JOIN item_selling_units su ON su.variant_id = v.variant_id
       JOIN catalog_offers o ON o.selling_unit_id = su.selling_unit_id AND o.channel = $1 AND o.is_active
      WHERE c.is_active GROUP BY c.category_id ORDER BY c.name`, [ch]));
});

shopRouter.get("/catalog", async (req, res) => {
  const ch = channelOf(req);
  const f = z.object({
    search: z.string().optional(), category: z.coerce.number().optional(),
    sort: z.enum(["featured", "price_asc", "price_desc", "name"]).default("featured"),
    page: z.coerce.number().min(1).default(1), pageSize: z.coerce.number().min(1).max(100).default(12),
  }).parse(req.query);
  const params: unknown[] = [ch];
  let where = "";
  if (f.search) { params.push(`%${f.search}%`); where += ` AND (i.name ILIKE $${params.length} OR v.sku ILIKE $${params.length} OR c.name ILIKE $${params.length})`; }
  if (f.category) { params.push(f.category); where += ` AND c.category_id = $${params.length}`; }
  const order = { featured: "i.item_id", price_asc: "o.unit_price", price_desc: "o.unit_price DESC", name: "i.name" }[f.sort];
  const all = await q(`${OFFER_SELECT} ${where} ORDER BY ${order}`, params);
  const start = (f.page - 1) * f.pageSize;
  res.json({ items: all.slice(start, start + f.pageSize), total: all.length, page: f.page, pageSize: f.pageSize });
});

shopRouter.get("/catalog/:offerId", async (req, res) => {
  const ch = channelOf(req);
  const item = await one(`${OFFER_SELECT} AND o.offer_id = $2`, [ch, Number(req.params.offerId)]);
  if (!item) throw notFound("Product not found");
  const related = await q(`${OFFER_SELECT} AND c.category_id = $2 AND o.offer_id <> $3 ORDER BY i.name LIMIT 4`, [ch, item.category_id, item.offer_id]);
  res.json({ item, related });
});

// ---------- Cart ----------
async function cartFor(userId: number, c?: any) {
  const existing = await one(`SELECT cart_id FROM carts WHERE user_id = $1`, [userId], c);
  if (existing) return existing.cart_id as number;
  const created = await one(`INSERT INTO carts (user_id) VALUES ($1) RETURNING cart_id`, [userId], c);
  return created.cart_id as number;
}

async function cartView(userId: number, ch: Channel) {
  const cartId = await cartFor(userId);
  const items = await q(
    `SELECT ci.cart_item_id, ci.quantity, x.* FROM cart_items ci
       JOIN (${OFFER_SELECT}) x ON x.offer_id = ci.offer_id
      WHERE ci.cart_id = $2 ORDER BY ci.cart_item_id`, [ch, cartId]);
  const subtotal = items.reduce((s, i) => s + i.quantity * (i.unit_price - i.unit_discount), 0);
  const settings = Object.fromEntries((await q(`SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('vat','delivery_fee')`))
    .map((r) => [r.setting_key, r.setting_value]));
  const vatRate = Number(settings.vat?.rate ?? 0.12);
  const deliveryFee = items.length ? Number(settings.delivery_fee?.[ch] ?? 0) : 0;
  const vat = ch === "B2B" ? Math.round(subtotal * vatRate * 100) / 100 : Math.round((subtotal * vatRate / (1 + vatRate)) * 100) / 100;
  const total = subtotal + (ch === "B2B" ? vat : 0) + deliveryFee;
  return { channel: ch, items, subtotal, vatRate, vat, vatInclusive: ch === "B2C", deliveryFee, total };
}

shopRouter.get("/cart", async (req, res) => res.json(await cartView(req.user!.id, channelOf(req))));

shopRouter.post("/cart", async (req, res) => {
  const ch = channelOf(req);
  const body = z.object({ offerId: z.number().int(), quantity: z.number().positive() }).parse(req.body);
  const offer = await one(`${OFFER_SELECT} AND o.offer_id = $2`, [ch, body.offerId]);
  if (!offer) throw notFound("Product not found in your catalog");
  const cartId = await cartFor(req.user!.id);
  await q(`INSERT INTO cart_items (cart_id, offer_id, quantity) VALUES ($1,$2,$3)
           ON CONFLICT (cart_id, offer_id) DO UPDATE SET quantity = cart_items.quantity + EXCLUDED.quantity, updated_at = now()`,
    [cartId, body.offerId, body.quantity]);
  res.json(await cartView(req.user!.id, ch));
});

shopRouter.post("/cart/bulk", async (req, res) => {
  const ch = channelOf(req);
  const body = z.object({ lines: z.array(z.object({ offerId: z.number().int(), quantity: z.number().min(0) })) }).parse(req.body);
  const cartId = await cartFor(req.user!.id);
  for (const l of body.lines.filter((l) => l.quantity > 0)) {
    const offer = await one(`${OFFER_SELECT} AND o.offer_id = $2`, [ch, l.offerId]);
    if (!offer) throw notFound("Product not found in your catalog");
    await q(`INSERT INTO cart_items (cart_id, offer_id, quantity) VALUES ($1,$2,$3)
             ON CONFLICT (cart_id, offer_id) DO UPDATE SET quantity = EXCLUDED.quantity, updated_at = now()`, [cartId, l.offerId, l.quantity]);
  }
  res.json(await cartView(req.user!.id, ch));
});

shopRouter.patch("/cart/:id", async (req, res) => {
  const ch = channelOf(req);
  const { quantity } = z.object({ quantity: z.number().positive() }).parse(req.body);
  const cartId = await cartFor(req.user!.id);
  await q(`UPDATE cart_items SET quantity = $3, updated_at = now() WHERE cart_item_id = $1 AND cart_id = $2`, [Number(req.params.id), cartId, quantity]);
  res.json(await cartView(req.user!.id, ch));
});

shopRouter.delete("/cart/:id", async (req, res) => {
  const ch = channelOf(req);
  const cartId = await cartFor(req.user!.id);
  await q(`DELETE FROM cart_items WHERE cart_item_id = $1 AND cart_id = $2`, [Number(req.params.id), cartId]);
  res.json(await cartView(req.user!.id, ch));
});

shopRouter.get("/payment-methods", async (req, res) => {
  const ch = channelOf(req);
  res.json(await q(`SELECT method_id, code, name FROM payment_methods WHERE is_active AND channel IN ($1,'BOTH') ORDER BY method_id`, [ch]));
});

// ---------- Orders ----------
shopRouter.post("/orders/checkout", async (req, res) => {
  const ch = channelOf(req);
  const body = z.object({
    methodCode: z.string(), externalReference: z.string().max(200).optional().nullable(),
    addressId: z.number().int().optional().nullable(),
    recipientName: z.string().max(160).optional(), recipientPhone: z.string().max(32).optional(),
    deliveryAddress: z.string().min(5, "Enter a delivery address"),
    proofDataUrl: z.string().regex(/^data:image\/(png|jpeg);base64,/, "Proof must be a PNG or JPG image").optional().nullable(),
  }).parse(req.body);
  let proofObjectKey: string | null = null;
  if (body.proofDataUrl) {
    const [, ext, b64] = body.proofDataUrl.match(/^data:image\/(png|jpeg);base64,(.*)$/)!;
    const buf = Buffer.from(b64, "base64");
    if (buf.length > 5 * 1024 * 1024) throw bad("Proof image must be 5 MB or smaller");
    await fs.mkdir(UPLOAD_DIR, { recursive: true });
    proofObjectKey = `proof-${crypto.randomUUID()}.${ext === "jpeg" ? "jpg" : "png"}`;
    await fs.writeFile(path.join(UPLOAD_DIR, proofObjectKey), buf);
  }
  const result = await tx(async (c) => {
    let billingName = body.recipientName ?? "";
    if (ch === "B2B") {
      const b = await one(`SELECT business_name FROM business_profiles WHERE user_id = $1`, [req.user!.id], c);
      billingName = b.business_name;
    } else if (!billingName) {
      const p = await one(`SELECT full_name FROM customer_profiles WHERE user_id = $1`, [req.user!.id], c);
      billingName = p?.full_name ?? req.user!.email;
    }
    if (body.addressId) {
      const a = await one(`SELECT 1 FROM customer_addresses WHERE address_id = $1 AND user_id = $2`, [body.addressId, req.user!.id], c);
      if (!a) throw forbidden();
    }
    return placeOrder(c, req, req.user!.id, ch, { ...body, proofObjectKey, billingName });
  });
  res.status(201).json(result);
});

const ORDER_LIST = `
  SELECT o.order_id, o.order_number, o.channel, o.status, o.payment_policy, o.submitted_at, o.credit_due_on,
         t.subtotal, t.vat_amount, t.total, p.status AS payment_status, pm.name AS payment_method,
         (SELECT COUNT(*)::int FROM sales_order_items i WHERE i.order_id = o.order_id) AS line_count,
         (SELECT string_agg(i.item_name_snapshot, ', ') FROM sales_order_items i WHERE i.order_id = o.order_id) AS item_names,
         (SELECT status FROM cancellation_requests cr WHERE cr.order_id = o.order_id ORDER BY requested_at DESC LIMIT 1) AS cancellation_status
    FROM sales_orders o JOIN order_totals t ON t.order_id = o.order_id
    LEFT JOIN LATERAL (SELECT * FROM payments WHERE order_id = o.order_id ORDER BY payment_id DESC LIMIT 1) p ON true
    LEFT JOIN payment_methods pm ON pm.method_id = p.method_id`;

shopRouter.get("/orders", async (req, res) => {
  channelOf(req);
  const { scope, search } = z.object({ scope: z.enum(["all", "active", "history"]).default("all"), search: z.string().optional() }).parse(req.query);
  const params: unknown[] = [req.user!.id];
  let where = " WHERE o.user_id = $1";
  if (scope === "active") where += ` AND o.status NOT IN ('completed','cancelled')`;
  if (scope === "history") where += ` AND o.status IN ('completed','cancelled')`;
  if (search) { params.push(`%${search}%`); where += ` AND o.order_number ILIKE $2`; }
  res.json(await q(`${ORDER_LIST} ${where} ORDER BY o.submitted_at DESC`, params));
});

export async function orderDetail(orderId: number) {
  const order = await one(`${ORDER_LIST} WHERE o.order_id = $1`, [orderId]);
  if (!order) throw notFound("Order not found");
  const [base, items, history, fulfillment, payments, cancellations, receipt, invoice] = await Promise.all([
    one(`SELECT o.user_id, o.billing_name, o.billing_address, o.delivery_fee, o.vat_rate, o.confirmed_at FROM sales_orders o WHERE order_id = $1`, [orderId]),
    q(`SELECT * FROM sales_order_items WHERE order_id = $1 ORDER BY order_item_id`, [orderId]),
    q(`SELECT h.*, r.name AS changed_by_role FROM order_status_history h LEFT JOIN users u ON u.user_id = h.changed_by LEFT JOIN roles r ON r.role_id = u.role_id
        WHERE order_id = $1 ORDER BY created_at, history_id`, [orderId]),
    one(`SELECT f.*, (SELECT json_agg(a ORDER BY a.attempt_no) FROM fulfillment_attempts a WHERE a.fulfillment_id = f.fulfillment_id) AS attempts
           FROM order_fulfillments f WHERE order_id = $1`, [orderId]),
    q(`SELECT p.*, pm.name AS method_name, pm.code AS method_code FROM payments p JOIN payment_methods pm ON pm.method_id = p.method_id WHERE order_id = $1 ORDER BY payment_id`, [orderId]),
    q(`SELECT * FROM cancellation_requests WHERE order_id = $1 ORDER BY requested_at DESC`, [orderId]),
    one(`SELECT r.* FROM receipts r JOIN payments p ON p.payment_id = r.payment_id WHERE p.order_id = $1 AND r.status = 'issued' ORDER BY r.issued_at DESC LIMIT 1`, [orderId]),
    one(`SELECT * FROM invoices WHERE order_id = $1`, [orderId]),
  ]);
  return { ...order, ...base, items, history, fulfillment, payments, cancellations, receipt, invoice };
}

async function ownOrder(req: Request) {
  channelOf(req);
  const d = await orderDetail(Number(req.params.id));
  if (d.user_id !== req.user!.id) throw notFound("Order not found");
  return d;
}

shopRouter.get("/orders/:id", async (req, res) => res.json(await ownOrder(req)));

shopRouter.post("/orders/:id/cancel", async (req, res) => {
  const o = await ownOrder(req);
  const { reason } = z.object({ reason: z.string().trim().min(5, "Tell us why you want to cancel") }).parse(req.body);
  if (!["pending", "confirmed", "preparing"].includes(o.status)) throw bad("This order can no longer be cancelled because it has already been dispatched");
  if (o.cancellations.some((cr: any) => cr.status === "pending")) throw bad("A cancellation request is already under review");
  await tx(async (c) => {
    const cr = await one(`INSERT INTO cancellation_requests (order_id, requested_by, reason) VALUES ($1,$2,$3) RETURNING cancellation_id`, [o.order_id, req.user!.id, reason], c);
    await audit(req, "cancellation.requested", { name: "cancellation_requests", key: cr.cancellation_id }, { order: o.order_number, reason }, "success", c);
  });
  res.json({ ok: true });
});

shopRouter.post("/orders/:id/reorder", async (req, res) => {
  const o = await ownOrder(req);
  const ch = channelOf(req);
  const cartId = await cartFor(req.user!.id);
  const skipped: string[] = [];
  for (const it of o.items) {
    const offer = await one(`${OFFER_SELECT} AND o.offer_id = $2`, [ch, it.offer_id]);
    if (!offer) { skipped.push(it.item_name_snapshot); continue; }
    await q(`INSERT INTO cart_items (cart_id, offer_id, quantity) VALUES ($1,$2,$3)
             ON CONFLICT (cart_id, offer_id) DO UPDATE SET quantity = cart_items.quantity + EXCLUDED.quantity, updated_at = now()`,
      [cartId, it.offer_id, it.quantity]);
  }
  res.json({ cart: await cartView(req.user!.id, ch), skipped });
});

// ---------- B2B balances & payment history ----------
shopRouter.get("/balances", async (req, res) => {
  if (channelOf(req) !== "B2B") throw forbidden();
  const rows = await q(`${ORDER_LIST} WHERE o.user_id = $1 AND o.status <> 'cancelled' AND p.status IN ('awaiting','pending','rejected') ORDER BY o.credit_due_on NULLS LAST, o.submitted_at`, [req.user!.id]);
  res.json({ rows, outstanding: rows.reduce((s, r) => s + Number(r.total), 0), overdue: rows.filter((r) => r.credit_due_on && new Date(r.credit_due_on) < new Date()).length });
});

shopRouter.get("/payments", async (req, res) => {
  channelOf(req);
  res.json(await q(
    `SELECT p.payment_id, p.payment_number, p.amount, p.status, p.external_reference, p.confirmed_at, p.created_at,
            pm.name AS method_name, o.order_id, o.order_number, r.receipt_number
       FROM payments p JOIN sales_orders o ON o.order_id = p.order_id JOIN payment_methods pm ON pm.method_id = p.method_id
       LEFT JOIN receipts r ON r.payment_id = p.payment_id AND r.status = 'issued'
      WHERE o.user_id = $1 ORDER BY p.created_at DESC`, [req.user!.id]));
});

// ---------- Profile, addresses, password, notifications ----------
shopRouter.get("/profile", async (req, res) => {
  const u = req.user!;
  const profile = u.role === "B2B_PARTNER"
    ? await one(`SELECT * FROM business_profiles WHERE user_id = $1`, [u.id])
    : await one(`SELECT * FROM customer_profiles WHERE user_id = $1`, [u.id]);
  const addresses = await q(`SELECT * FROM customer_addresses WHERE user_id = $1 AND is_active ORDER BY address_id`, [u.id]);
  const stats = await one(`SELECT COUNT(*)::int AS orders, COALESCE(SUM(t.total),0) AS spent FROM sales_orders o JOIN order_totals t ON t.order_id=o.order_id WHERE o.user_id=$1 AND o.status <> 'cancelled'`, [u.id]);
  res.json({ email: u.email, role: u.role, profile, addresses, stats });
});

shopRouter.put("/profile", async (req, res) => {
  const u = req.user!;
  if (u.role === "B2B_PARTNER") {
    const b = z.object({ contactName: z.string().min(2).max(160), phone: z.string().min(7).max(32), businessAddress: z.string().min(5) }).parse(req.body);
    await q(`UPDATE business_profiles SET contact_name=$2, phone=$3, business_address=$4, updated_at=now() WHERE user_id=$1`, [u.id, b.contactName, b.phone, b.businessAddress]);
  } else if (u.role === "B2C_CUSTOMER") {
    const b = z.object({ fullName: z.string().min(2).max(160), phone: z.string().max(32).optional().nullable() }).parse(req.body);
    await q(`INSERT INTO customer_profiles (user_id, full_name, phone) VALUES ($1,$2,$3)
             ON CONFLICT (user_id) DO UPDATE SET full_name=$2, phone=$3, updated_at=now()`, [u.id, b.fullName, b.phone ?? null]);
  } else throw forbidden();
  await audit(req, "profile.updated", { name: "users", key: u.id });
  res.json({ ok: true });
});

const addressSchema = z.object({
  label: z.string().max(80).optional().nullable(), recipientName: z.string().min(2).max(160),
  phone: z.string().min(7).max(32), addressText: z.string().min(5),
});
shopRouter.post("/addresses", async (req, res) => {
  const a = addressSchema.parse(req.body);
  res.status(201).json(await one(`INSERT INTO customer_addresses (user_id, label, recipient_name, phone, address_text) VALUES ($1,$2,$3,$4,$5) RETURNING *`,
    [req.user!.id, a.label ?? null, a.recipientName, a.phone, a.addressText]));
});
shopRouter.put("/addresses/:id", async (req, res) => {
  const a = addressSchema.parse(req.body);
  await q(`UPDATE customer_addresses SET label=$3, recipient_name=$4, phone=$5, address_text=$6, updated_at=now() WHERE address_id=$1 AND user_id=$2`,
    [Number(req.params.id), req.user!.id, a.label ?? null, a.recipientName, a.phone, a.addressText]);
  res.json({ ok: true });
});
shopRouter.delete("/addresses/:id", async (req, res) => {
  await q(`UPDATE customer_addresses SET is_active=false, updated_at=now() WHERE address_id=$1 AND user_id=$2`, [Number(req.params.id), req.user!.id]);
  res.json({ ok: true });
});

shopRouter.put("/password", async (req, res) => {
  const b = z.object({ current: z.string(), next: z.string().min(8, "Use at least 8 characters") }).parse(req.body);
  const u = await one(`SELECT password_hash FROM users WHERE user_id = $1`, [req.user!.id]);
  if (!(await bcrypt.compare(b.current, u.password_hash))) throw bad("Your current password is incorrect");
  await q(`UPDATE users SET password_hash=$2, updated_at=now() WHERE user_id=$1`, [req.user!.id, await bcrypt.hash(b.next, 10)]);
  await audit(req, "auth.password_changed", { name: "users", key: req.user!.id });
  res.json({ ok: true });
});

shopRouter.get("/notifications", async (req, res) => {
  res.json(await q(`SELECT * FROM notifications WHERE user_id = $1 ORDER BY created_at DESC LIMIT 100`, [req.user!.id]));
});
shopRouter.post("/notifications/read-all", async (req, res) => {
  await q(`UPDATE notifications SET is_read = true WHERE user_id = $1`, [req.user!.id]);
  res.json({ ok: true });
});
