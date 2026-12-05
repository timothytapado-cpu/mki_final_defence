import express, { type NextFunction, type Request, type Response } from "express";
import cookieParser from "cookie-parser";
import path from "node:path";
import fs from "node:fs";
import { ZodError } from "zod";
import "dotenv/config";
import { HttpError } from "./lib/http.js";
import { attachUser, requireAuth } from "./middleware/auth.js";
import { authController } from "./controllers/authController.js";
import { shopController } from "./controllers/shopController.js";
import { purchasingController } from "./controllers/purchasingController.js";
import { financeController } from "./controllers/financeController.js";
import { adminController } from "./controllers/adminController.js";
import { marketingController } from "./controllers/marketingController.js";
import { gatewayController } from "./controllers/gatewayController.js";
import { healthCheck } from "./data/db.js";
import { ensureDatabase } from "./db/demoData.js";

export const app = express();
app.set("trust proxy", true);
// Keep the raw body so gateway webhook signatures can be checked byte-for-byte.
app.use(express.json({ limit: "15mb", verify: (req, _res, buf) => { (req as Request).rawBody = Buffer.from(buf); } }));
app.use(cookieParser());
app.use(attachUser);

app.get("/api/health", async (_req, res) => {
  await healthCheck();
  res.json({ ok: true });
});
// Application / controller layer: one router per portal, each calling the service layer.
app.use("/api/auth", authController);
app.use("/api/shop", shopController);
app.use("/api/purchasing", requireAuth, purchasingController);
app.use("/api/finance", requireAuth, financeController);
app.use("/api/admin", requireAuth, adminController);
app.use("/api/marketing", requireAuth, marketingController);
app.use("/api/gateway", gatewayController);
app.use("/api", (_req, _res, next) => next(new HttpError(404, "Not found")));

// Serve the built React app in production (single container).
const clientDist = path.resolve(process.env.CLIENT_DIST ?? "../client/dist");
if (fs.existsSync(clientDist)) {
  app.use(express.static(clientDist));
  app.get(/^(?!\/api).*/, (_req, res) => res.sendFile(path.join(clientDist, "index.html")));
}

app.use((err: unknown, _req: Request, res: Response, _next: NextFunction) => {
  if (err instanceof ZodError) {
    return res.status(400).json({ error: err.issues[0]?.message ?? "Invalid input", issues: err.issues });
  }
  if (err instanceof HttpError) return res.status(err.status).json({ error: err.message });
  if ((err as any)?.code === "22P02") return res.status(400).json({ error: "Invalid identifier or value" });
  console.error(err);
  res.status(500).json({ error: "Something went wrong. Please try again." });
});

const port = Number(process.env.PORT ?? 4000);
if (process.env.NODE_ENV !== "test") {
  // First run on a new computer: load the demo data if the database is still empty.
  await ensureDatabase();
  app.listen(port, () => console.log(`MKI API listening on http://localhost:${port}`));
}
