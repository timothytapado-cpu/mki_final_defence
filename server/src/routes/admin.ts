import { Router } from "express";
import { z } from "zod";
import bcrypt from "bcryptjs";
import path from "node:path";
import { q, one, tx } from "../lib/db.js";
import { bad, forbidden, notFound } from "../lib/http.js";
import { audit, notify } from "../lib/audit.js";
import { requirePerm } from "../middleware/auth.js";
import { UPLOAD_DIR } from "./auth.js";

/**
 * Super Admin: accounts, roles, permissions, B2B approvals, audit trail and settings.
 * Super Admin does not process orders, verify payments or edit inventory.
 */
export const adminRouter = Router();
const STAFF_ROLES = ["SUPER_ADMIN", "PURCHASING", "FINANCE", "MARKETING"];

adminRouter.get("/dashboard", requirePerm("users.view"), async (_req, res) => {
  const k = await one(`
    SELECT (SELECT COUNT(*)::int FROM users) AS users,
           (SELECT COUNT(*)::int FROM users u JOIN roles r ON r.role_id=u.role_id WHERE r.code = ANY($1) AND u.status='active') AS admins,
           (SELECT COUNT(*)::int FROM business_applications WHERE status='pending') AS pending_applications,
           (SELECT COUNT(*)::int FROM audit_logs WHERE created_at > now() - interval '24 hours') AS events_24h,
           (SELECT COUNT(*)::int FROM audit_logs WHERE outcome <> 'success' AND created_at > now() - interval '7 days') AS denied_7d`, [STAFF_ROLES]);
  const byRole = await q(`SELECT r.name, r.code, COUNT(u.user_id)::int AS n FROM roles r LEFT JOIN users u ON u.role_id = r.role_id GROUP BY r.role_id ORDER BY r.role_id`);
  const recent = await q(`SELECT a.audit_id, a.action, a.entity_name, a.entity_key, a.outcome, a.created_at, u.email AS actor, r.name AS role
                            FROM audit_logs a LEFT JOIN users u ON u.user_id = a.actor_user_id LEFT JOIN roles r ON r.role_id = a.acting_role_id
                           ORDER BY a.created_at DESC LIMIT 8`);
  res.json({ kpis: k, byRole, recent });
});

// ---------- Users ----------
const USERS = `
  SELECT u.user_id, u.email, u.status, u.created_at, u.updated_at, r.code AS role, r.name AS role_name,
         COALESCE(cp.full_name, bp.contact_name, split_part(u.email,'@',1)) AS display_name, bp.business_name,
         (SELECT MAX(created_at) FROM audit_logs a WHERE a.actor_user_id = u.user_id AND a.action = 'auth.login') AS last_login
    FROM users u JOIN roles r ON r.role_id = u.role_id
    LEFT JOIN customer_profiles cp ON cp.user_id = u.user_id LEFT JOIN business_profiles bp ON bp.user_id = u.user_id`;

adminRouter.get("/users", requirePerm("users.view"), async (req, res) => {
  const f = z.object({ role: z.string().optional(), status: z.string().optional(), search: z.string().optional(), staff: z.coerce.boolean().optional() }).parse(req.query);
  const params: unknown[] = [];
  const conds: string[] = [];
  if (f.staff) { params.push(STAFF_ROLES); conds.push(`r.code = ANY($${params.length})`); }
  if (f.role && f.role !== "all") { params.push(f.role); conds.push(`r.code = $${params.length}`); }
  if (f.status && f.status !== "all") { params.push(f.status); conds.push(`u.status = $${params.length}`); }
  if (f.search) { params.push(`%${f.search}%`); conds.push(`(u.email ILIKE $${params.length} OR cp.full_name ILIKE $${params.length} OR bp.business_name ILIKE $${params.length})`); }
  res.json(await q(`${USERS} ${conds.length ? "WHERE " + conds.join(" AND ") : ""} ORDER BY u.created_at DESC`, params));
});

adminRouter.get("/users/:id", requirePerm("users.view"), async (req, res) => {
  const u = await one(`${USERS} WHERE u.user_id = $1`, [Number(req.params.id)]);
  if (!u) throw notFound();
  const [overrides, activity, orders] = await Promise.all([
    q(`SELECT p.code, p.description, up.effect FROM user_permissions up JOIN permissions p ON p.permission_id = up.permission_id WHERE up.user_id = $1`, [u.user_id]),
    q(`SELECT audit_id, action, entity_name, entity_key, outcome, created_at FROM audit_logs WHERE actor_user_id = $1 ORDER BY created_at DESC LIMIT 15`, [u.user_id]),
    one(`SELECT COUNT(*)::int AS n FROM sales_orders WHERE user_id = $1`, [u.user_id]),
  ]);
  res.json({ user: u, overrides, activity, orderCount: orders.n });
});

adminRouter.post("/users/:id/status", requirePerm("admins.manage"), async (req, res) => {
  const { status, reason } = z.object({ status: z.enum(["active", "deactivated"]), reason: z.string().trim().min(3) }).parse(req.body);
  const id = Number(req.params.id);
  if (id === req.user!.id) throw bad("You cannot change your own account status");
  const before = await one(`SELECT u.status, r.code FROM users u JOIN roles r ON r.role_id=u.role_id WHERE user_id = $1`, [id]);
  if (!before) throw notFound();
  if (before.code === "B2B_PARTNER" && status === "active" && before.status !== "deactivated") throw bad("Use B2B Applications to approve business accounts");
  await q(`UPDATE users SET status = $2, updated_at = now() WHERE user_id = $1`, [id, status]);
  await audit(req, "user.status_changed", { name: "users", key: id }, { from: before.status, to: status, reason });
  res.json({ ok: true });
});

adminRouter.post("/admins", requirePerm("admins.manage"), async (req, res) => {
  const b = z.object({ email: z.string().email(), fullName: z.string().min(2), role: z.enum(STAFF_ROLES as [string, ...string[]]), password: z.string().min(8) }).parse(req.body);
  const u = await tx(async (c) => {
    if (await one(`SELECT 1 FROM users WHERE lower(email)=lower($1)`, [b.email], c)) throw bad("That email is already used");
    const u = await one(`INSERT INTO users (role_id, email, password_hash) VALUES ((SELECT role_id FROM roles WHERE code=$1),$2,$3) RETURNING user_id`,
      [b.role, b.email, await bcrypt.hash(b.password, 10)], c);
    await q(`INSERT INTO customer_profiles (user_id, full_name) VALUES ($1,$2)`, [u.user_id, b.fullName], c);
    await audit(req, "admin.created", { name: "users", key: u.user_id }, { email: b.email, role: b.role }, "success", c);
    return u;
  });
  res.status(201).json({ userId: u.user_id });
});

adminRouter.put("/admins/:id", requirePerm("admins.manage"), async (req, res) => {
  const b = z.object({ fullName: z.string().min(2), role: z.enum(STAFF_ROLES as [string, ...string[]]), resetPassword: z.string().min(8).optional() }).parse(req.body);
  const id = Number(req.params.id);
  const before = await one(`SELECT r.code FROM users u JOIN roles r ON r.role_id=u.role_id WHERE u.user_id=$1`, [id]);
  if (!before || !STAFF_ROLES.includes(before.code)) throw notFound("Admin account not found");
  if (id === req.user!.id && b.role !== before.code) throw bad("You cannot change your own role");
  await tx(async (c) => {
    await q(`UPDATE users SET role_id = (SELECT role_id FROM roles WHERE code=$2), updated_at=now() WHERE user_id=$1`, [id, b.role], c);
    await q(`INSERT INTO customer_profiles (user_id, full_name) VALUES ($1,$2) ON CONFLICT (user_id) DO UPDATE SET full_name=$2, updated_at=now()`, [id, b.fullName], c);
    if (b.resetPassword) await q(`UPDATE users SET password_hash=$2 WHERE user_id=$1`, [id, await bcrypt.hash(b.resetPassword, 10)], c);
    await audit(req, "admin.updated", { name: "users", key: id }, { fromRole: before.code, toRole: b.role, passwordReset: !!b.resetPassword }, "success", c);
  });
  res.json({ ok: true });
});

// ---------- B2B applications (Super Admin approves) ----------
const APPS = `
  SELECT a.*, 'BPA-' || to_char(a.submitted_at,'YYYY') || '-' || lpad(a.application_id::text,4,'0') AS reference,
         b.user_id, u.status AS account_status, rv.email AS reviewed_by_email,
         (SELECT COUNT(*)::int FROM business_documents d WHERE d.application_id = a.application_id) AS document_count
    FROM business_applications a JOIN business_profiles b ON b.business_id = a.business_id JOIN users u ON u.user_id = b.user_id
    LEFT JOIN users rv ON rv.user_id = a.reviewed_by`;

adminRouter.get("/applications", requirePerm("b2b.approve"), async (req, res) => {
  const { status } = z.object({ status: z.string().default("pending") }).parse(req.query);
  res.json(await q(`${APPS} ${status === "all" ? "" : "WHERE a.status = $1"} ORDER BY a.submitted_at DESC`, status === "all" ? [] : [status]));
});

adminRouter.get("/applications/:id", requirePerm("b2b.approve"), async (req, res) => {
  const a = await one(`${APPS} WHERE a.application_id = $1`, [Number(req.params.id)]);
  if (!a) throw notFound();
  const documents = await q(`SELECT document_id, document_type, original_filename, mime_type, uploaded_at FROM business_documents WHERE application_id = $1`, [a.application_id]);
  const previous = await q(`SELECT application_id, application_no, status, review_reason, reviewed_at FROM business_applications WHERE business_id = $1 AND application_id <> $2 ORDER BY application_no`, [a.business_id, a.application_id]);
  res.json({ application: a, documents, previous });
});

adminRouter.get("/documents/:id", requirePerm("b2b.approve"), async (req, res) => {
  const d = await one(`SELECT * FROM business_documents WHERE document_id = $1`, [Number(req.params.id)]);
  if (!d) throw notFound();
  res.type(d.mime_type).sendFile(path.join(UPLOAD_DIR, path.basename(d.object_key)));
});

adminRouter.post("/applications/:id/review", requirePerm("b2b.approve"), async (req, res) => {
  const b = z.object({
    decision: z.enum(["approved", "rejected"]), reason: z.string().trim().min(3, "Add a reason"),
    dueDays: z.number().int().min(0).max(120).default(30),
  }).parse(req.body);
  await tx(async (c) => {
    const a = await one(`${APPS} WHERE a.application_id = $1`, [Number(req.params.id)], c);
    if (!a) throw notFound();
    if (a.status !== "pending") throw bad("This application was already reviewed");
    await q(`UPDATE business_applications SET status=$2, reviewed_by=$3, reviewed_at=now(), review_reason=$4 WHERE application_id=$1`,
      [a.application_id, b.decision, req.user!.id, b.reason], c);
    await q(`UPDATE users SET status=$2, updated_at=now() WHERE user_id=$1`, [a.user_id, b.decision === "approved" ? "active" : "rejected"], c);
    if (b.decision === "approved") {
      await q(`UPDATE business_payment_terms SET status='superseded' WHERE business_id=$1 AND status='active'`, [a.business_id], c);
      await q(`INSERT INTO business_payment_terms (business_id, due_days, status, proposed_by, reviewed_by, reviewed_at, effective_at)
               VALUES ($1,$2,'active',$3,$3,now(),now())`, [a.business_id, b.dueDays, req.user!.id], c);
      await notify(c, a.user_id, "Your business account is approved", `Welcome to the MKI partner network. Payment terms: ${b.dueDays} days after delivery.`, "/b2b");
    } else {
      await notify(c, a.user_id, "Your business application was not approved", b.reason, "/b2b/status");
    }
    await audit(req, `business.application_${b.decision}`, { name: "business_applications", key: a.reference }, { reason: b.reason, dueDays: b.dueDays }, "success", c);
  });
  res.json({ ok: true });
});

// ---------- Roles & permissions ----------
adminRouter.get("/roles", requirePerm("roles.manage"), async (_req, res) => {
  res.json(await q(`SELECT r.*, (SELECT COUNT(*)::int FROM users u WHERE u.role_id = r.role_id) AS user_count,
                           (SELECT COUNT(*)::int FROM role_permissions rp WHERE rp.role_id = r.role_id) AS permission_count
                      FROM roles r ORDER BY r.role_id`));
});

adminRouter.get("/roles/:id", requirePerm("roles.manage"), async (req, res) => {
  const role = await one(`SELECT * FROM roles WHERE role_id = $1`, [Number(req.params.id)]);
  if (!role) throw notFound();
  const permissions = await q(`SELECT p.*, (rp.role_id IS NOT NULL) AS granted FROM permissions p
                                 LEFT JOIN role_permissions rp ON rp.permission_id = p.permission_id AND rp.role_id = $1 ORDER BY p.code`, [role.role_id]);
  const users = await q(`${USERS} WHERE u.role_id = $1 ORDER BY u.email LIMIT 50`, [role.role_id]);
  res.json({ role, permissions, users });
});

adminRouter.get("/permissions/matrix", requirePerm("roles.manage"), async (_req, res) => {
  const roles = await q(`SELECT role_id, code, name FROM roles ORDER BY role_id`);
  const permissions = await q(`SELECT * FROM permissions ORDER BY code`);
  const grants = await q(`SELECT role_id, permission_id FROM role_permissions`);
  res.json({ roles, permissions, grants });
});

/** Separation-of-duty rules that the matrix editor may never break. */
const FORBIDDEN_GRANTS: Record<string, string[]> = {
  FINANCE: ["orders.process", "inventory.manage", "cancellations.review", "catalog.manage"],
  PURCHASING: ["payments.verify", "payments.void"],
  MARKETING: ["orders.process", "payments.verify", "payments.void", "inventory.manage", "catalog.manage", "admins.manage"],
  SUPER_ADMIN: ["orders.process", "payments.verify", "inventory.manage"],
  B2C_CUSTOMER: ["shop.b2b"],
  B2B_PARTNER: ["shop.b2c"],
};

adminRouter.put("/permissions/matrix", requirePerm("roles.manage"), async (req, res) => {
  const b = z.object({ roleId: z.number().int(), permissionId: z.number().int(), granted: z.boolean() }).parse(req.body);
  const role = await one(`SELECT code FROM roles WHERE role_id = $1`, [b.roleId]);
  const perm = await one(`SELECT code FROM permissions WHERE permission_id = $1`, [b.permissionId]);
  if (!role || !perm) throw notFound();
  if (b.granted && FORBIDDEN_GRANTS[role.code]?.includes(perm.code)) {
    await audit(req, "permission.grant_blocked", { name: "role_permissions", key: `${role.code}:${perm.code}` }, null, "denied");
    throw forbidden(`Separation of duties: ${role.code} cannot hold ${perm.code}`);
  }
  if (role.code === "SUPER_ADMIN" && !b.granted && ["roles.manage", "admins.manage"].includes(perm.code)) throw bad("Super Admin must keep account and role management");
  if (b.granted) await q(`INSERT INTO role_permissions (role_id, permission_id) VALUES ($1,$2) ON CONFLICT DO NOTHING`, [b.roleId, b.permissionId]);
  else await q(`DELETE FROM role_permissions WHERE role_id=$1 AND permission_id=$2`, [b.roleId, b.permissionId]);
  await audit(req, b.granted ? "permission.granted" : "permission.revoked", { name: "role_permissions", key: `${role.code}:${perm.code}` });
  res.json({ ok: true });
});

// ---------- Audit trail (read-only, append-only in the database) ----------
adminRouter.get("/audit", requirePerm("audit.view"), async (req, res) => {
  const f = z.object({ search: z.string().optional(), outcome: z.string().optional(), role: z.string().optional(), page: z.coerce.number().min(1).default(1) }).parse(req.query);
  const params: unknown[] = [];
  const conds: string[] = [];
  if (f.search) { params.push(`%${f.search}%`); conds.push(`(a.action ILIKE $${params.length} OR a.entity_key ILIKE $${params.length} OR u.email ILIKE $${params.length})`); }
  if (f.outcome && f.outcome !== "all") { params.push(f.outcome); conds.push(`a.outcome = $${params.length}`); }
  if (f.role && f.role !== "all") { params.push(f.role); conds.push(`r.code = $${params.length}`); }
  const where = conds.length ? "WHERE " + conds.join(" AND ") : "";
  const total = await one(`SELECT COUNT(*)::int AS n FROM audit_logs a LEFT JOIN users u ON u.user_id=a.actor_user_id LEFT JOIN roles r ON r.role_id=a.acting_role_id ${where}`, params);
  params.push((f.page - 1) * 50);
  const rows = await q(`SELECT a.*, u.email AS actor, r.name AS role FROM audit_logs a LEFT JOIN users u ON u.user_id=a.actor_user_id LEFT JOIN roles r ON r.role_id=a.acting_role_id
                         ${where} ORDER BY a.created_at DESC LIMIT 50 OFFSET $${params.length}`, params);
  res.json({ rows, total: total.n, page: f.page });
});

adminRouter.get("/audit/:id", requirePerm("audit.view"), async (req, res) => {
  const a = await one(`SELECT a.*, host(a.ip_address) AS ip, u.email AS actor, r.name AS role FROM audit_logs a LEFT JOIN users u ON u.user_id=a.actor_user_id
                        LEFT JOIN roles r ON r.role_id=a.acting_role_id WHERE audit_id=$1`, [Number(req.params.id)]);
  if (!a) throw notFound();
  res.json(a);
});

// ---------- System settings (general, VAT, security) ----------
adminRouter.get("/settings", requirePerm("settings.manage"), async (_req, res) => {
  const rows = await q(`SELECT s.*, u.email AS updated_by_email FROM system_settings s LEFT JOIN users u ON u.user_id = s.updated_by ORDER BY setting_key`);
  res.json(Object.fromEntries(rows.map((r) => [r.setting_key, { value: r.setting_value, updatedAt: r.updated_at, updatedBy: r.updated_by_email }])));
});

const SETTING_SCHEMAS: Record<string, z.ZodTypeAny> = {
  general: z.object({ company_name: z.string().min(2), support_email: z.string().email(), support_phone: z.string().min(5), maintenance_mode: z.boolean() }),
  vat: z.object({ rate: z.number().min(0).max(0.5), retail_prices_include_vat: z.boolean(), tin: z.string().min(5) }),
  delivery_fee: z.object({ B2C: z.number().min(0), B2B: z.number().min(0) }),
  security: z.object({ password_min_length: z.number().int().min(8).max(64), session_hours: z.number().int().min(1).max(72), max_login_attempts: z.number().int().min(3).max(20) }),
};

adminRouter.put("/settings/:key", requirePerm("settings.manage"), async (req, res) => {
  const key = req.params.key as string;
  const schema = SETTING_SCHEMAS[key];
  if (!schema) throw notFound("Unknown setting");
  const value = schema.parse(req.body);
  const before = await one(`SELECT setting_value FROM system_settings WHERE setting_key=$1`, [key]);
  await q(`INSERT INTO system_settings (setting_key, setting_value, updated_by) VALUES ($1,$2,$3)
           ON CONFLICT (setting_key) DO UPDATE SET setting_value=$2, updated_by=$3, updated_at=now()`, [key, JSON.stringify(value), req.user!.id]);
  await audit(req, "settings.updated", { name: "system_settings", key }, { before: before?.setting_value, after: value });
  res.json({ ok: true });
});

/** Read-only cross-portal oversight for Super Admin. */
adminRouter.get("/oversight", requirePerm("oversight.view"), async (_req, res) => {
  res.json(await one(`
    SELECT (SELECT COUNT(*)::int FROM sales_orders WHERE status NOT IN ('completed','cancelled')) AS open_orders,
           (SELECT COUNT(*)::int FROM payments WHERE status = 'pending') AS payments_pending,
           (SELECT COUNT(*)::int FROM finished_product_inventory WHERE stock_quantity <= low_stock_threshold) +
           (SELECT COUNT(*)::int FROM raw_material_inventory WHERE stock_quantity <= low_stock_threshold) AS low_stock,
           (SELECT COUNT(*)::int FROM cancellation_requests WHERE status = 'pending') AS cancellations_pending`));
});
