/**
 * Controller for the Super Admin portal: accounts, roles, permissions, B2B approvals, audit trail and settings.
 * Super Admin does not process orders, verify payments or edit inventory (see accessService.SEPARATION_RULES).
 */
import { Router } from "express";
import { z } from "zod";
import { requirePerm } from "../middleware/auth.js";
import * as admin from "../services/adminService.js";
import * as accessService from "../services/accessService.js";
import * as partner from "../services/partnerService.js";
import * as settings from "../services/settingsService.js";
import { oversight } from "../services/orderService.js";
import { objectPath } from "../services/storageService.js";
import { STAFF_ROLES } from "../services/authService.js";

export const adminController = Router();
const staffRole = z.enum(STAFF_ROLES as [string, ...string[]]);

adminController.get("/dashboard", requirePerm("users.view"), async (_req, res) => res.json(await admin.dashboard()));

// ---------- Users and admin accounts ----------
adminController.get("/users", requirePerm("users.view"), async (req, res) => {
  res.json(await admin.listUsers(z.object({ role: z.string().optional(), status: z.string().optional(), search: z.string().optional(), staff: z.coerce.boolean().optional() }).parse(req.query)));
});
adminController.get("/users/:id", requirePerm("users.view"), async (req, res) => res.json(await admin.userDetail(Number(req.params.id))));
adminController.post("/users/:id/status", requirePerm("admins.manage"), async (req, res) => {
  const b = z.object({ status: z.enum(["active", "deactivated"]), reason: z.string().trim().min(3) }).parse(req.body);
  await admin.setAccountStatus(req, Number(req.params.id), b.status, b.reason);
  res.json({ ok: true });
});
/** Per-user allow/deny override; blocked when it would break role separation. */
adminController.put("/users/:id/permissions", requirePerm("roles.manage"), async (req, res) => {
  const b = z.object({ permissionId: z.number().int(), effect: z.enum(["allow", "deny", "none"]), reason: z.string().trim().min(5, "Give a reason for the override") }).parse(req.body);
  await accessService.setUserOverride(req, Number(req.params.id), b.permissionId, b.effect, b.reason);
  res.json({ ok: true });
});
adminController.post("/admins", requirePerm("admins.manage"), async (req, res) => {
  const b = z.object({ email: z.string().email(), fullName: z.string().min(2), role: staffRole, password: z.string().min(8) }).parse(req.body);
  res.status(201).json({ userId: await admin.createAdmin(req, b) });
});
adminController.put("/admins/:id", requirePerm("admins.manage"), async (req, res) => {
  const b = z.object({ fullName: z.string().min(2), role: staffRole, resetPassword: z.string().min(8).optional() }).parse(req.body);
  await admin.updateAdmin(req, Number(req.params.id), b);
  res.json({ ok: true });
});

// ---------- B2B applications ----------
adminController.get("/applications", requirePerm("b2b.approve"), async (req, res) => {
  res.json(await admin.listApplications(z.object({ status: z.string().default("pending") }).parse(req.query).status));
});
adminController.get("/applications/:id", requirePerm("b2b.approve"), async (req, res) => res.json(await partner.applicationDetail(Number(req.params.id))));
adminController.get("/documents/:id", requirePerm("b2b.approve"), async (req, res) => {
  const d = await admin.documentFile(Number(req.params.id));
  res.type(d.mime_type).sendFile(objectPath(d.object_key));
});
adminController.post("/applications/:id/review", requirePerm("b2b.approve"), async (req, res) => {
  const b = z.object({
    decision: z.enum(["approved", "rejected"]), reason: z.string().trim().min(3, "Add a reason"),
    dueDays: z.number().int().min(0).max(120).default(30),
  }).parse(req.body);
  await partner.reviewApplication(req, Number(req.params.id), b.decision, b.reason, b.dueDays);
  res.json({ ok: true });
});

// ---------- Roles and permissions ----------
adminController.get("/roles", requirePerm("roles.manage"), async (_req, res) => res.json(await admin.listRoles()));
adminController.get("/roles/:id", requirePerm("roles.manage"), async (req, res) => res.json(await admin.roleDetail(Number(req.params.id))));
adminController.get("/permissions/matrix", requirePerm("roles.manage"), async (_req, res) => {
  res.json({ ...(await admin.permissionMatrix()), separationRules: accessService.SEPARATION_RULES });
});
adminController.put("/permissions/matrix", requirePerm("roles.manage"), async (req, res) => {
  const b = z.object({ roleId: z.number().int(), permissionId: z.number().int(), granted: z.boolean() }).parse(req.body);
  await accessService.setRolePermission(req, b.roleId, b.permissionId, b.granted);
  res.json({ ok: true });
});

// ---------- Audit trail (read-only; the database blocks UPDATE and DELETE) ----------
adminController.get("/audit", requirePerm("audit.view"), async (req, res) => {
  res.json(await admin.listAudit(z.object({ search: z.string().optional(), outcome: z.string().optional(), role: z.string().optional(), page: z.coerce.number().min(1).default(1) }).parse(req.query)));
});
adminController.get("/audit/:id", requirePerm("audit.view"), async (req, res) => res.json(await admin.auditEntry(Number(req.params.id))));

// ---------- System settings ----------
adminController.get("/settings", requirePerm("settings.manage"), async (_req, res) => res.json(await settings.allSettings()));
adminController.put("/settings/:key", requirePerm("settings.manage"), async (req, res) => {
  await settings.updateSetting(req, req.params.key as string, req.body);
  res.json({ ok: true });
});

/** Read-only cross-portal oversight. */
adminController.get("/oversight", requirePerm("oversight.view"), async (_req, res) => res.json(await oversight()));
