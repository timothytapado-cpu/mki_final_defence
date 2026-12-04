/** System-wide settings (Governance module). VAT and delivery fees feed order calculation. */
import type { Request } from "express";
import { z } from "zod";
import type { Db } from "../data/db.js";
import * as gov from "../repositories/governanceRepository.js";
import { audit } from "./auditService.js";
import { notFound } from "../lib/http.js";

export const SETTING_SCHEMAS: Record<string, z.ZodTypeAny> = {
  general: z.object({ company_name: z.string().min(2), support_email: z.string().email(), support_phone: z.string().min(5), maintenance_mode: z.boolean() }),
  vat: z.object({ rate: z.number().min(0).max(0.5), retail_prices_include_vat: z.boolean(), tin: z.string().min(5) }),
  delivery_fee: z.object({ B2C: z.number().min(0), B2B: z.number().min(0) }),
  security: z.object({ password_min_length: z.number().int().min(8).max(64), session_hours: z.number().int().min(1).max(72), max_login_attempts: z.number().int().min(3).max(20) }),
};

export async function vatRate(db?: Db) {
  return Number((await gov.getSetting<{ rate: number }>("vat", db))?.rate ?? 0.12);
}
export async function deliveryFee(channel: "B2B" | "B2C", db?: Db) {
  return Number((await gov.getSetting<Record<string, number>>("delivery_fee", db))?.[channel] ?? 0);
}
export async function passwordMinLength() {
  return Number((await gov.getSetting<{ password_min_length: number }>("security"))?.password_min_length ?? 8);
}

export async function allSettings() {
  const rows = await gov.listSettings();
  return Object.fromEntries(rows.map((r) => [r.setting_key, { value: r.setting_value, updatedAt: r.updated_at, updatedBy: r.updated_by_email }]));
}

export async function updateSetting(req: Request, key: string, body: unknown) {
  const schema = SETTING_SCHEMAS[key];
  if (!schema) throw notFound("Unknown setting");
  const value = schema.parse(body);
  const before = await gov.getSetting(key);
  await gov.upsertSetting(key, value, req.user!.id);
  await audit(req, "settings.updated", { name: "system_settings", key }, { before, after: value });
}
