/** Read-only report aggregation for Marketing (and the Finance report). Nothing here writes business data. */
import type { Request } from "express";
import * as analytics from "../repositories/analyticsRepository.js";
import * as payments from "../repositories/paymentRepository.js";
import { audit } from "./auditService.js";

export type Range = analytics.Range;

export function previousYear(f: Range): Range {
  const from = new Date(f.from), to = new Date(f.to);
  from.setFullYear(from.getFullYear() - 1); to.setFullYear(to.getFullYear() - 1);
  return { ...f, from: from.toISOString().slice(0, 10), to: to.toISOString().slice(0, 10) };
}

export async function dashboard(f: Range) {
  const [current, previous, trend, top] = await Promise.all([analytics.kpis(f), analytics.kpis(previousYear(f)), analytics.monthlyChannelTrend(f), analytics.topProducts(f, 1)]);
  const share = trend.reduce((a, r) => ({ b2c: a.b2c + r.b2c, b2b: a.b2b + r.b2b }), { b2c: 0, b2b: 0 });
  return { current, previous, trend, top: top[0], share };
}

export async function sales(f: Range) {
  const [kpis, monthly, byCategory] = await Promise.all([analytics.kpis(f), analytics.monthlySales(f), analytics.salesByCategory(f)]);
  return { kpis, monthly, byCategory };
}

export async function channel(f: Range) {
  const [kpis, previous, monthly, products, methods] = await Promise.all([
    analytics.kpis(f), analytics.kpis(previousYear(f)), analytics.monthlyForChannel(f), analytics.productUnits(f), analytics.methodMix(f),
  ]);
  return { kpis, previous, monthly, products, methods };
}

export async function comparison(f: Range) {
  const [b2c, b2b, quarterly] = await Promise.all([analytics.kpis({ ...f, channel: "B2C" }), analytics.kpis({ ...f, channel: "B2B" }), analytics.quarterlyChannels(f)]);
  return { b2c, b2b, quarterly };
}

export const products = analytics.productPerformance;
export async function trends(f: Range) {
  const [weekly, weekday] = await Promise.all([analytics.weeklyTrend(f), analytics.weekdayTrend(f)]);
  return { weekly, weekday };
}
export const customers = analytics.customerStats;
export const orderStats = analytics.orderStats;

export async function marketingReport(req: Request, f: Range) {
  const [current, previous, b2c, b2b, products] = await Promise.all([
    analytics.kpis(f), analytics.kpis(previousYear(f)), analytics.kpis({ ...f, channel: "B2C" }), analytics.kpis({ ...f, channel: "B2B" }), analytics.topProducts(f, 10),
  ]);
  await audit(req, "report.generated", { name: "marketing_report" }, f);
  return { range: f, current, previous, b2c, b2b, products, generatedAt: new Date().toISOString() };
}

export async function financeReport(req: Request, f: { from: string; to: string }) {
  const r = await payments.financialReport(f.from, f.to);
  await audit(req, "report.generated", { name: "finance_report" }, f);
  return { range: f, ...r };
}
