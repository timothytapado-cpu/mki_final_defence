/** Account management for customers and partners: own profile, addresses, notifications, balances and payment history. */
import type { Request } from "express";
import { tx } from "../data/db.js";
import * as orders from "../repositories/orderRepository.js";
import * as payments from "../repositories/paymentRepository.js";
import * as biz from "../repositories/businessRepository.js";
import * as gov from "../repositories/governanceRepository.js";
import { audit } from "./auditService.js";
import { forbidden } from "../lib/http.js";

export async function profile(req: Request) {
  const u = req.user!;
  const p = u.role === "B2B_PARTNER" ? await biz.getBusinessProfile(u.id) : await biz.getCustomerProfile(u.id);
  const [addresses, stats] = await Promise.all([biz.listAddresses(u.id), orders.spendStats(u.id)]);
  return { email: u.email, role: u.role, profile: p, addresses, stats };
}

export async function updateRetailProfile(req: Request, fullName: string, phone: string | null) {
  if (req.user!.role !== "B2C_CUSTOMER") throw forbidden();
  await tx((c) => biz.upsertCustomerProfile(c, req.user!.id, fullName, phone));
  await audit(req, "profile.updated", { name: "customer_profiles", key: req.user!.id });
}

export async function updateBusinessContact(req: Request, contactName: string, phone: string, businessAddress: string) {
  if (req.user!.role !== "B2B_PARTNER") throw forbidden();
  await biz.updateBusinessContact(req.user!.id, contactName, phone, businessAddress);
  await audit(req, "profile.updated", { name: "business_profiles", key: req.user!.id });
}

export const addAddress = biz.insertAddress;
export const editAddress = biz.updateAddress;
export const removeAddress = biz.deactivateAddress;
export const notifications = gov.listNotifications;
export const markNotificationsRead = gov.markAllRead;
export const ownOrders = orders.listOwnOrders;
export const ownPayments = payments.ownPayments;
export const paymentMethods = payments.activeMethodsFor;

export async function balances(userId: number) {
  const rows = await orders.ownOpenBalances(userId);
  return { rows, outstanding: rows.reduce((s, r) => s + Number(r.total), 0), overdue: rows.filter((r) => r.credit_due_on && new Date(r.credit_due_on) < new Date()).length };
}
