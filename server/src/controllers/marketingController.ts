/**
 * Controller for the Marketing portal: read-only, aggregated analytics. There are no write routes here,
 * and no response carries customer names, emails or addresses (Data Privacy Act, RA 10173).
 */
import { Router } from "express";
import { z } from "zod";
import { requirePerm } from "../middleware/auth.js";
import * as reporting from "../services/reportingService.js";

export const marketingController = Router();
marketingController.use(requirePerm("analytics.view"));

const rangeSchema = z.object({
  from: z.string().default(`${new Date().getFullYear()}-01-01`),
  to: z.string().default(new Date().toISOString().slice(0, 10)),
  channel: z.enum(["all", "B2B", "B2C"]).default("all"),
});

marketingController.get("/dashboard", async (req, res) => res.json(await reporting.dashboard(rangeSchema.parse(req.query))));
marketingController.get("/sales", async (req, res) => res.json(await reporting.sales(rangeSchema.parse(req.query))));
marketingController.get("/channel/:channel", async (req, res) => {
  const channel = z.enum(["B2B", "B2C"]).parse(req.params.channel);
  res.json(await reporting.channel({ ...rangeSchema.parse(req.query), channel }));
});
marketingController.get("/comparison", async (req, res) => res.json(await reporting.comparison(rangeSchema.parse(req.query))));
marketingController.get("/products", async (req, res) => res.json(await reporting.products(rangeSchema.parse(req.query))));
marketingController.get("/trends", async (req, res) => res.json(await reporting.trends(rangeSchema.parse(req.query))));
marketingController.get("/customers", async (req, res) => res.json(await reporting.customers(rangeSchema.parse(req.query))));
marketingController.get("/orders", async (req, res) => res.json(await reporting.orderStats(rangeSchema.parse(req.query))));
marketingController.get("/report", requirePerm("analytics.reports"), async (req, res) => res.json(await reporting.marketingReport(req, rangeSchema.parse(req.query))));
