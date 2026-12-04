/**
 * Role & permission validation. Implements the Final Role Separation Rules:
 * Purchasing confirms orders, Finance verifies payments, Marketing is read-only,
 * and Super Admin manages accounts but does not process orders, payments or stock.
 */
import type { Request } from "express";
import * as access from "../repositories/accessRepository.js";
import { audit } from "./auditService.js";
import { bad, forbidden, notFound } from "../lib/http.js";

export interface SessionUser {
  id: number; email: string; role: string; roleId: number; status: string; permissions: string[];
}

/**
 * Permissions a role may never hold, whether through role_permissions or a per-user allow override.
 * Enforced when the matrix or an override is edited, and again every time permissions are loaded.
 */
export const SEPARATION_RULES: Record<string, string[]> = {
  SUPER_ADMIN: ["orders.process", "cancellations.review", "inventory.manage", "catalog.manage", "payments.verify", "payments.void"],
  PURCHASING: ["payments.verify", "payments.void", "admins.manage", "roles.manage", "settings.manage"],
  FINANCE: ["orders.process", "cancellations.review", "inventory.manage", "catalog.manage", "admins.manage", "roles.manage", "settings.manage"],
  MARKETING: ["orders.process", "cancellations.review", "inventory.manage", "catalog.manage", "payments.verify", "payments.void",
              "admins.manage", "roles.manage", "settings.manage", "b2b.approve", "users.view"],
  B2C_CUSTOMER: ["shop.b2b"],
  B2B_PARTNER: ["shop.b2c"],
};
const isForbidden = (role: string, perm: string) => SEPARATION_RULES[role]?.includes(perm) ?? false;

/** Effective permissions = role grants + user allow − user deny, then minus anything the separation rules forbid. */
export async function loadUser(userId: number): Promise<SessionUser | undefined> {
  const u = await access.findUserWithRole(userId);
  if (!u) return undefined;
  const codes = (await access.effectivePermissionCodes(u.user_id, u.role_id)).filter((c) => !isForbidden(u.role, c));
  return { id: u.user_id, email: u.email, role: u.role, roleId: u.role_id, status: u.status, permissions: codes };
}

export async function setRolePermission(req: Request, roleId: number, permissionId: number, granted: boolean) {
  const [role, perm] = await Promise.all([access.roleCode(roleId), access.permissionCode(permissionId)]);
  if (!role || !perm) throw notFound();
  if (granted && isForbidden(role.code, perm.code)) {
    await audit(req, "permission.grant_blocked", { name: "role_permissions", key: `${role.code}:${perm.code}` }, null, "denied");
    throw forbidden(`Separation of duties: ${role.code} cannot hold ${perm.code}`);
  }
  if (role.code === "SUPER_ADMIN" && !granted && ["roles.manage", "admins.manage"].includes(perm.code)) throw bad("Super Admin must keep account and role management");
  if (granted) await access.grantRolePermission(roleId, permissionId);
  else await access.revokeRolePermission(roleId, permissionId);
  await audit(req, granted ? "permission.granted" : "permission.revoked", { name: "role_permissions", key: `${role.code}:${perm.code}` });
}

/** Per-user allow/deny override. Only Super Admin reaches this; forbidden combinations are blocked and logged. */
export async function setUserOverride(req: Request, userId: number, permissionId: number, effect: "allow" | "deny" | "none", reason: string) {
  const [user, perm] = await Promise.all([access.userRoleCode(userId), access.permissionCode(permissionId)]);
  if (!user || !perm) throw notFound();
  if (userId === req.user!.id) throw bad("You cannot change your own permissions");
  if (effect === "allow" && isForbidden(user.code, perm.code)) {
    await audit(req, "permission.override_blocked", { name: "user_permissions", key: `${userId}:${perm.code}` }, { role: user.code, reason }, "denied");
    throw forbidden(`Separation of duties: a ${user.code} account cannot be given ${perm.code}`);
  }
  if (effect === "none") await access.clearUserOverride(userId, permissionId);
  else await access.setUserOverride(userId, permissionId, effect);
  await audit(req, "permission.override_changed", { name: "user_permissions", key: `${userId}:${perm.code}` }, { role: user.code, effect, reason });
}
