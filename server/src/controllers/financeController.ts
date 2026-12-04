/**
 * Controller for the Finance portal: payment verification, collections, gateway sync and financial records.
 * Order contents, quantities and inventory are read-only here.
 */
import { Router } from "express";
import { z } from "zod";
import { requirePerm } from "../middleware/auth.js";
import * as paymentService from "../services/paymentService.js";
import * as gateway from "../services/gatewayService.js";
import { financeReport } from "../services/reportingService.js";
import { objectPath } from "../services/storageService.js";

export const financeController = Router();
financeController.use(requirePerm("payments.view"));

financeController.get("/dashboard", async (_req, res) => res.json(await paymentService.financeDashboard()));

financeController.get("/payments", async (req, res) => {
  res.json(await paymentService.listPayments(z.object({
    channel: z.enum(["B2B", "B2C"]).optional(), status: z.string().optional(), method: z.string().optional(),
    search: z.string().optional(), queue: z.coerce.boolean().optional(),
  }).parse(req.query)));
});
financeController.get("/payments/:id", async (req, res) => res.json(await paymentService.paymentDetail(Number(req.params.id))));
financeController.get("/payments/:id/proof", async (req, res) => res.sendFile(objectPath(await paymentService.proofFile(Number(req.params.id)))));

financeController.post("/payments/:id/verify", requirePerm("payments.verify"), async (req, res) => {
  const b = z.object({ amountReceived: z.number().positive(), reference: z.string().max(200).optional(), note: z.string().max(500).optional() }).parse(req.body);
  res.json({ ok: true, receiptNumber: await paymentService.verify(req, Number(req.params.id), b) });
});
financeController.post("/payments/:id/reject", requirePerm("payments.verify"), async (req, res) => {
  const { reason } = z.object({ reason: z.string().trim().min(5, "Give the customer a clear reason") }).parse(req.body);
  await paymentService.reject(req, Number(req.params.id), reason);
  res.json({ ok: true });
});
/** Void / reverse a verified payment. Always requires a reason, which is kept in the audit log. */
financeController.post("/payments/:id/void", requirePerm("payments.void"), async (req, res) => {
  const { reason } = z.object({ reason: z.string().trim().min(10, "Explain the reversal (at least 10 characters)") }).parse(req.body);
  await paymentService.voidPayment(req, Number(req.params.id), reason);
  res.json({ ok: true });
});
financeController.post("/refunds/:id/complete", requirePerm("payments.void"), async (req, res) => {
  await paymentService.completeRefund(req, Number(req.params.id));
  res.json({ ok: true });
});

financeController.get("/cod", async (_req, res) => res.json(await paymentService.collectOnDelivery()));
financeController.get("/outstanding", async (_req, res) => res.json(await paymentService.outstanding()));
financeController.get("/reversals", async (_req, res) => res.json(await paymentService.reversals()));
financeController.get("/gateway", async (_req, res) => res.json(await gateway.syncOverview()));

financeController.get("/payment-methods", async (_req, res) => res.json(await paymentService.listMethods()));
financeController.put("/payment-methods/:id", requirePerm("payments.verify"), async (req, res) => {
  const b = z.object({ name: z.string().trim().min(2).max(80), isActive: z.boolean() }).parse(req.body);
  await paymentService.updateMethod(req, Number(req.params.id), b.name, b.isActive);
  res.json({ ok: true });
});

financeController.get("/reports", requirePerm("finance.reports"), async (req, res) => {
  const f = z.object({ from: z.string().default(`${new Date().getFullYear()}-01-01`), to: z.string().default(new Date().toISOString().slice(0, 10)) }).parse(req.query);
  res.json(await financeReport(req, f));
});
