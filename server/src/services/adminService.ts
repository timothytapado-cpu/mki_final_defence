/** Super Admin account management: admin accounts, role assignment and account status. */
import type { Request } from "express";
import bcrypt from "bcryptjs";
import { tx } from "../data/db.js";
import * as access from "../repositories/accessRepository.js";
import * as biz from "../repositories/businessRepository.js";
import { audit } from "./auditService.js";
import * as gov from "../repositories/governanceRepository.js";
import * as orders from "../repositories/orderRepository.js";
import { bad, notFound } from "../lib/http.js";

export async function setAccountStatus(req: Request, userId: number, status: "active" | "deactivated", reason: string) {
  if (userId === req.user!.id) throw bad("You cannot change your own account status");
  const before = await access.userRoleCode(userId);
  if (!before) throw notFound();
  if (before.code === "B2B_PARTNER" && status === "active" && before.status !== "deactivated") throw bad("Use B2B Applications to approve business accounts");
  await access.setUserStatus(userId, status);
  await audit(req, "user.status_changed", { name: "users", key: userId }, { from: before.status, to: status, reason });
}

export async function createAdmin(req: Request, b: { email: string; fullName: string; role: string; password: string }) {
  return tx(async (c) => {
    if (await access.emailExists(b.email, c)) throw bad("That email is already used");
    const userId = await access.createUser(c, b.role, b.email, await bcrypt.hash(b.password, 10));
    await biz.upsertCustomerProfile(c, userId, b.fullName, null);
    await audit(req, "admin.created", { name: "users", key: userId }, { email: b.email, role: b.role }, "success", c);
    return userId;
  });
}

export async function updateAdmin(req: Request, id: number, b: { fullName: string; role: string; resetPassword?: string }) {
  const before = await access.userRoleCode(id);
  if (!before || !access.STAFF_ROLES.includes(before.code)) throw notFound("Admin account not found");
  if (id === req.user!.id && b.role !== before.code) throw bad("You cannot change your own role");
  await tx(async (c) => {
    await access.setUserRole(c, id, b.role);
    await biz.upsertCustomerProfile(c, id, b.fullName, null);
    if (b.resetPassword) await access.setPasswordHash(id, await bcrypt.hash(b.resetPassword, 10), c);
    await audit(req, "admin.updated", { name: "users", key: id }, { fromRole: before.code, toRole: b.role, passwordReset: !!b.resetPassword }, "success", c);
  });
}

export async function dashboard() {
  const [kpis, byRole, recent, signups] = await Promise.all([access.adminKpis(), access.countUsersByRole(), gov.recentAudit(8), access.monthlySignups(12)]);
  return { kpis, byRole, recent, signups };
}
export const listUsers = access.listUsers;
export async function userDetail(id: number) {
  const user = await access.getUser(id);
  if (!user) throw notFound();
  const [overrides, activity, orderCount, permissions] = await Promise.all([
    access.userOverrides(id), gov.auditByActor(id), orders.orderCountForUser(id), access.permissionMatrix().then((m) => m.permissions),
  ]);
  return { user, overrides, activity, orderCount, permissions };
}
export const listRoles = access.listRoles;
export async function roleDetail(id: number) {
  const role = await access.getRole(id);
  if (!role) throw notFound();
  const [permissions, users] = await Promise.all([access.rolePermissions(id), access.listUsers({ roleId: id })]);
  return { role, permissions, users: users.slice(0, 50) };
}
export const permissionMatrix = access.permissionMatrix;
export const listAudit = gov.listAudit;
export async function auditEntry(id: number) {
  const a = await gov.getAudit(id);
  if (!a) throw notFound();
  return a;
}
export const listApplications = biz.listApplications;
export async function documentFile(id: number) {
  const d = await biz.getDocument(id);
  if (!d) throw notFound();
  return d as { object_key: string; mime_type: string };
}
