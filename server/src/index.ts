import express, { type NextFunction, type Request, type Response } from "express";
import cookieParser from "cookie-parser";
import path from "node:path";
import fs from "node:fs";
import { ZodError } from "zod";
import "dotenv/config";
import { HttpError } from "./lib/http.js";
import { attachUser, requireAuth } from "./middleware/auth.js";
import { authRouter } from "./routes/auth.js";
import { shopRouter } from "./routes/shop.js";
import { purchasingRouter } from "./routes/purchasing.js";
import { financeRouter } from "./routes/finance.js";
import { adminRouter } from "./routes/admin.js";
import { marketingRouter } from "./routes/marketing.js";
import { q } from "./lib/db.js";

export const app = express();
app.set("trust proxy", true);
app.use(express.json({ limit: "15mb" }));
app.use(cookieParser());
app.use(attachUser);

app.get("/api/health", async (_req, res) => {
  await q("SELECT 1");
  res.json({ ok: true });
});
app.use("/api/auth", authRouter);
app.use("/api/shop", shopRouter);
app.use("/api/purchasing", requireAuth, purchasingRouter);
app.use("/api/finance", requireAuth, financeRouter);
app.use("/api/admin", requireAuth, adminRouter);
app.use("/api/marketing", requireAuth, marketingRouter);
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
  app.listen(port, () => console.log(`MKI API listening on http://localhost:${port}`));
}
