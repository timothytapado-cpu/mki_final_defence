/** Controller: sign-in, sign-out, session and registration. Parses input, calls services, shapes responses. */
import { Router } from "express";
import { z } from "zod";
import * as auth from "../services/authService.js";
import { passwordMinLength } from "../services/settingsService.js";
import { audit } from "../services/auditService.js";
import { issueSession, loadUser, requireAuth } from "../middleware/auth.js";

export const authController = Router();

authController.post("/login", async (req, res) => {
  const b = z.object({
    email: z.string().email(), password: z.string().min(1),
    portal: z.enum(["retail", "business", "staff"]).optional(), remember: z.boolean().optional(),
  }).parse(req.body);
  const userId = await auth.authenticate(req, b.email, b.password, b.portal);
  issueSession(res, userId, b.remember);
  req.user = await loadUser(userId);
  await audit(req, "auth.login", { name: "users", key: userId }, { portal: b.portal ?? "single" });
  res.json({ user: req.user });
});

authController.post("/logout", async (req, res) => {
  if (req.user) await audit(req, "auth.logout", { name: "users", key: req.user.id });
  res.clearCookie("mki_session");
  res.json({ ok: true });
});

authController.get("/me", async (req, res) => {
  if (!req.user) return res.json({ user: null });
  const p = await auth.sessionProfile(req.user.id);
  res.json({ user: { ...req.user, displayName: p?.display_name, businessName: p?.business_name } });
});

authController.post("/register/retail", async (req, res) => {
  const min = await passwordMinLength();
  const b = z.object({
    fullName: z.string().trim().min(2).max(160), email: z.string().email().max(254),
    phone: z.string().trim().min(7).max(32), password: z.string().min(min, `Password must be at least ${min} characters`),
    agree: z.literal(true, { message: "Please agree to the terms and privacy policy" }),
  }).parse(req.body);
  const userId = await auth.registerRetail(b);
  issueSession(res, userId);
  req.user = await loadUser(userId);
  await audit(req, "account.registered", { name: "users", key: userId }, { channel: "B2C" });
  res.status(201).json({ user: req.user });
});

const docSchema = z.object({
  type: z.string().min(2).max(50), filename: z.string().min(1).max(255),
  dataUrl: z.string().regex(/^data:[\w/+.-]+;base64,/, "Invalid file"),
});
const businessFields = {
  businessName: z.string().trim().min(2).max(200), contactName: z.string().trim().min(2).max(160),
  phone: z.string().trim().min(7).max(32), businessAddress: z.string().trim().min(5),
  documents: z.array(docSchema).max(5).default([]),
};

authController.post("/register/business", async (req, res) => {
  const min = await passwordMinLength();
  const b = z.object({
    ...businessFields, email: z.string().email().max(254),
    password: z.string().min(min, `Password must be at least ${min} characters`),
    agree: z.literal(true, { message: "Please agree to the terms and privacy policy" }),
  }).parse(req.body);
  const r = await auth.registerBusiness(b);
  issueSession(res, r.userId);
  req.user = await loadUser(r.userId);
  await audit(req, "business.application_submitted", { name: "business_applications", key: r.applicationId });
  res.status(201).json({ user: req.user });
});

authController.post("/business/resubmit", requireAuth, async (req, res) => {
  await auth.resubmitBusiness(req, z.object(businessFields).parse(req.body));
  res.json({ ok: true });
});

/** Always answers the same way so the response never reveals whether an email is registered. */
authController.post("/forgot", async (req, res) => {
  const { email } = z.object({ email: z.string().email() }).parse(req.body);
  await audit(req, "auth.password_reset_requested", { name: "users", key: email });
  res.json({ ok: true, message: "If an account exists for this email, a reset link has been sent." });
});
