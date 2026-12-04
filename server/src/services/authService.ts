/** Authentication and account registration (B2C self-registration, B2B partner application). */
import type { Request } from "express";
import bcrypt from "bcryptjs";
import { tx, type Db } from "../data/db.js";
import * as access from "../repositories/accessRepository.js";
import * as biz from "../repositories/businessRepository.js";
import { audit } from "./auditService.js";
import { saveDataUrl } from "./storageService.js";
import { bad, forbidden, HttpError } from "../lib/http.js";

export const STAFF_ROLES = access.STAFF_ROLES;

export const PORTAL_ROLES: Record<string, string[]> = {
  retail: ["B2C_CUSTOMER"],
  business: ["B2B_PARTNER"],
  staff: access.STAFF_ROLES,
};

/** One sign-in for every role. `portal` is optional and only narrows the allowed roles when given. */
export async function authenticate(req: Request, email: string, password: string, portal?: string) {
  const u = await access.findUserByEmail(email);
  const ok = u && (await bcrypt.compare(password, u.password_hash));
  if (!ok || (portal && !PORTAL_ROLES[portal].includes(u.role))) {
    await audit(req, "auth.login_failed", { name: "users", key: email }, { portal: portal ?? "single" }, "failure");
    throw new HttpError(401, "Incorrect email or password");
  }
  if (u.status === "deactivated") throw new HttpError(403, "This account has been deactivated. Contact the system administrator.");
  return u.user_id as number;
}

export async function registerRetail(b: { fullName: string; email: string; phone: string; password: string }) {
  return tx(async (c) => {
    if (await access.emailExists(b.email, c)) throw bad("An account with this email already exists");
    const userId = await access.createUser(c, "B2C_CUSTOMER", b.email, await bcrypt.hash(b.password, 10));
    await biz.upsertCustomerProfile(c, userId, b.fullName, b.phone);
    return userId;
  });
}

export interface DocUpload { type: string; filename: string; dataUrl: string }
const DOC_TYPES = { "application/pdf": "pdf", "image/png": "png", "image/jpeg": "jpg" };

async function saveDocuments(c: Db, applicationId: number, docs: DocUpload[]) {
  for (const d of docs) {
    const { key, mime } = await saveDataUrl(d.dataUrl, DOC_TYPES, "", d.filename);
    await biz.insertDocument(c, applicationId, d.type, key, d.filename, mime);
  }
}

export interface BusinessInput { businessName: string; contactName: string; phone: string; businessAddress: string; documents: DocUpload[] }

export async function registerBusiness(b: BusinessInput & { email: string; password: string }) {
  return tx(async (c) => {
    if (await access.emailExists(b.email, c)) throw bad("An account with this email already exists");
    const userId = await access.createUser(c, "B2B_PARTNER", b.email, await bcrypt.hash(b.password, 10), "pending");
    const businessId = await biz.insertBusinessProfile(c, userId, b);
    const applicationId = await biz.insertApplication(c, businessId, 1, b);
    await saveDocuments(c, applicationId, b.documents);
    return { userId, applicationId };
  });
}

/** A rejected partner submits a new application (application_no increments). */
export async function resubmitBusiness(req: Request, b: BusinessInput) {
  const u = req.user!;
  if (u.role !== "B2B_PARTNER" || u.status !== "rejected") throw bad("Only rejected business applications can be resubmitted");
  await tx(async (c) => {
    const profile = await biz.getBusinessProfile(u.id, c);
    const no = await biz.nextApplicationNo(c, profile.business_id);
    await biz.updateBusinessProfile(c, profile.business_id, b);
    const applicationId = await biz.insertApplication(c, profile.business_id, no, { ...b, email: u.email });
    await saveDocuments(c, applicationId, b.documents);
    await access.setUserStatus(u.id, "pending", c);
    await audit(req, "business.application_resubmitted", { name: "business_applications", key: applicationId }, null, "success", c);
  });
}

export async function changePassword(req: Request, current: string, next: string) {
  const u = await access.getPasswordHash(req.user!.id);
  if (!u || !(await bcrypt.compare(current, u.password_hash))) throw bad("Your current password is incorrect");
  await access.setPasswordHash(req.user!.id, await bcrypt.hash(next, 10));
  await audit(req, "auth.password_changed", { name: "users", key: req.user!.id });
}

export async function sessionProfile(userId: number) {
  return access.displayNames(userId);
}

export function assertRole(req: Request, ...roles: string[]) {
  if (!roles.includes(req.user!.role)) throw forbidden();
}
