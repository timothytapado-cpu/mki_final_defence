import { Router } from "express";
import bcrypt from "bcryptjs";
import { z } from "zod";
import fs from "node:fs/promises";
import path from "node:path";
import crypto from "node:crypto";
import { q, one, tx } from "../lib/db.js";
import { bad, HttpError } from "../lib/http.js";
import { audit } from "../lib/audit.js";
import { issueSession, loadUser, requireAuth } from "../middleware/auth.js";

export const authRouter = Router();
export const UPLOAD_DIR = path.resolve(process.env.UPLOAD_DIR ?? "uploads");

const PORTAL_ROLES: Record<string, string[]> = {
  retail: ["B2C_CUSTOMER"],
  business: ["B2B_PARTNER"],
  staff: ["SUPER_ADMIN", "PURCHASING", "FINANCE", "MARKETING"],
};

async function passwordPolicy() {
  const s = await one(`SELECT setting_value FROM system_settings WHERE setting_key = 'security'`);
  return Number(s?.setting_value?.password_min_length ?? 8);
}

authRouter.post("/login", async (req, res) => {
  const body = z.object({
    email: z.string().email(), password: z.string().min(1),
    portal: z.enum(["retail", "business", "staff"]), remember: z.boolean().optional(),
  }).parse(req.body);
  const u = await one(`SELECT u.*, r.code AS role FROM users u JOIN roles r ON r.role_id = u.role_id WHERE lower(u.email) = lower($1)`, [body.email]);
  const ok = u && (await bcrypt.compare(body.password, u.password_hash));
  if (!ok || !PORTAL_ROLES[body.portal].includes(u.role)) {
    await audit(req, "auth.login_failed", { name: "users", key: body.email }, { portal: body.portal }, "failure");
    throw new HttpError(401, "Incorrect email or password for this portal");
  }
  if (u.status === "deactivated") throw new HttpError(403, "This account has been deactivated. Contact the system administrator.");
  issueSession(res, u.user_id, body.remember);
  req.user = await loadUser(u.user_id);
  await audit(req, "auth.login", { name: "users", key: u.user_id }, { portal: body.portal });
  res.json({ user: req.user });
});

authRouter.post("/logout", async (req, res) => {
  if (req.user) await audit(req, "auth.logout", { name: "users", key: req.user.id });
  res.clearCookie("mki_session");
  res.json({ ok: true });
});

authRouter.get("/me", async (req, res) => {
  if (!req.user) return res.json({ user: null });
  const profile = await one(
    `SELECT COALESCE(cp.full_name, bp.contact_name, split_part(u.email,'@',1)) AS display_name, bp.business_name
       FROM users u LEFT JOIN customer_profiles cp ON cp.user_id = u.user_id LEFT JOIN business_profiles bp ON bp.user_id = u.user_id
      WHERE u.user_id = $1`, [req.user.id]);
  res.json({ user: { ...req.user, displayName: profile?.display_name, businessName: profile?.business_name } });
});

authRouter.post("/register/retail", async (req, res) => {
  const min = await passwordPolicy();
  const body = z.object({
    fullName: z.string().trim().min(2).max(160), email: z.string().email().max(254),
    phone: z.string().trim().min(7).max(32), password: z.string().min(min, `Password must be at least ${min} characters`),
    agree: z.literal(true, { message: "Please agree to the terms and privacy policy" }),
  }).parse(req.body);
  const userId = await tx(async (c) => {
    if (await one(`SELECT 1 FROM users WHERE lower(email) = lower($1)`, [body.email], c)) throw bad("An account with this email already exists");
    const u = await one(`INSERT INTO users (role_id, email, password_hash, status)
                          VALUES ((SELECT role_id FROM roles WHERE code='B2C_CUSTOMER'), $1, $2, 'active') RETURNING user_id`,
      [body.email, await bcrypt.hash(body.password, 10)], c);
    await q(`INSERT INTO customer_profiles (user_id, full_name, phone) VALUES ($1,$2,$3)`, [u.user_id, body.fullName, body.phone], c);
    return u.user_id as number;
  });
  issueSession(res, userId);
  req.user = await loadUser(userId);
  await audit(req, "account.registered", { name: "users", key: userId }, { channel: "B2C" });
  res.status(201).json({ user: req.user });
});

const docSchema = z.object({
  type: z.string().min(2).max(50), filename: z.string().min(1).max(255),
  dataUrl: z.string().regex(/^data:[\w/+.-]+;base64,/, "Invalid file"),
});

async function saveDocuments(c: any, applicationId: number, docs: z.infer<typeof docSchema>[]) {
  await fs.mkdir(UPLOAD_DIR, { recursive: true });
  for (const d of docs) {
    const [, mime, b64] = d.dataUrl.match(/^data:([\w/+.-]+);base64,(.*)$/)!;
    if (!["application/pdf", "image/png", "image/jpeg"].includes(mime)) throw bad("Documents must be PDF, PNG or JPG");
    const buf = Buffer.from(b64, "base64");
    if (buf.length > 5 * 1024 * 1024) throw bad("Each document must be 5 MB or smaller");
    const key = `${crypto.randomUUID()}${path.extname(d.filename).toLowerCase()}`;
    await fs.writeFile(path.join(UPLOAD_DIR, key), buf);
    await q(`INSERT INTO business_documents (application_id, document_type, object_key, original_filename, mime_type) VALUES ($1,$2,$3,$4,$5)`,
      [applicationId, d.type, key, d.filename, mime], c);
  }
}

authRouter.post("/register/business", async (req, res) => {
  const min = await passwordPolicy();
  const body = z.object({
    businessName: z.string().trim().min(2).max(200), contactName: z.string().trim().min(2).max(160),
    email: z.string().email().max(254), phone: z.string().trim().min(7).max(32),
    businessAddress: z.string().trim().min(5), password: z.string().min(min, `Password must be at least ${min} characters`),
    documents: z.array(docSchema).max(5).default([]),
    agree: z.literal(true, { message: "Please agree to the terms and privacy policy" }),
  }).parse(req.body);
  const result = await tx(async (c) => {
    if (await one(`SELECT 1 FROM users WHERE lower(email) = lower($1)`, [body.email], c)) throw bad("An account with this email already exists");
    const u = await one(`INSERT INTO users (role_id, email, password_hash, status)
                          VALUES ((SELECT role_id FROM roles WHERE code='B2B_PARTNER'), $1, $2, 'pending') RETURNING user_id`,
      [body.email, await bcrypt.hash(body.password, 10)], c);
    const b = await one(`INSERT INTO business_profiles (user_id, business_name, contact_name, phone, business_address) VALUES ($1,$2,$3,$4,$5) RETURNING business_id`,
      [u.user_id, body.businessName, body.contactName, body.phone, body.businessAddress], c);
    const a = await one(`INSERT INTO business_applications (business_id, application_no, business_name, contact_name, contact_email, phone, business_address)
                          VALUES ($1,1,$2,$3,$4,$5,$6) RETURNING application_id`,
      [b.business_id, body.businessName, body.contactName, body.email, body.phone, body.businessAddress], c);
    await saveDocuments(c, a.application_id, body.documents);
    return { userId: u.user_id as number, applicationId: a.application_id as number };
  });
  issueSession(res, result.userId);
  req.user = await loadUser(result.userId);
  await audit(req, "business.application_submitted", { name: "business_applications", key: result.applicationId });
  res.status(201).json({ user: req.user });
});

/** A rejected partner submits a new application (application_no increments). */
authRouter.post("/business/resubmit", requireAuth, async (req, res) => {
  const body = z.object({
    businessName: z.string().trim().min(2).max(200), contactName: z.string().trim().min(2).max(160),
    phone: z.string().trim().min(7).max(32), businessAddress: z.string().trim().min(5),
    documents: z.array(docSchema).max(5).default([]),
  }).parse(req.body);
  if (req.user!.role !== "B2B_PARTNER" || req.user!.status !== "rejected") throw bad("Only rejected business applications can be resubmitted");
  await tx(async (c) => {
    const b = await one(`SELECT business_id FROM business_profiles WHERE user_id = $1`, [req.user!.id], c);
    const n = await one(`SELECT COALESCE(MAX(application_no),0)+1 AS n FROM business_applications WHERE business_id = $1`, [b.business_id], c);
    await q(`UPDATE business_profiles SET business_name=$2, contact_name=$3, phone=$4, business_address=$5, updated_at=now() WHERE business_id=$1`,
      [b.business_id, body.businessName, body.contactName, body.phone, body.businessAddress], c);
    const a = await one(`INSERT INTO business_applications (business_id, application_no, business_name, contact_name, contact_email, phone, business_address)
                          VALUES ($1,$2,$3,$4,$5,$6,$7) RETURNING application_id`,
      [b.business_id, n.n, body.businessName, body.contactName, req.user!.email, body.phone, body.businessAddress], c);
    await saveDocuments(c, a.application_id, body.documents);
    await q(`UPDATE users SET status='pending', updated_at=now() WHERE user_id=$1`, [req.user!.id], c);
    await audit(req, "business.application_resubmitted", { name: "business_applications", key: a.application_id }, null, "success", c);
  });
  res.json({ ok: true });
});

/** Always answers the same way so the response never reveals whether an email is registered. */
authRouter.post("/forgot", async (req, res) => {
  const { email } = z.object({ email: z.string().email() }).parse(req.body);
  await audit(req, "auth.password_reset_requested", { name: "users", key: email });
  res.json({ ok: true, message: "If an account exists for this email, a reset link has been sent." });
});
