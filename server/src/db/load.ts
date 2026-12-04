/**
 * Loads the prebuilt demo-data snapshot (demo-data.sql.gz) into schema "mki".
 * Much faster than db:reset over a remote connection (e.g. Supabase), because it
 * sends a few large batches instead of thousands of small queries.
 *
 * Usage: npm run db:load   (set DATABASE_URL, and DB_SCHEMA=mki for the app)
 */
import fs from "node:fs";
import path from "node:path";
import zlib from "node:zlib";
import { fileURLToPath } from "node:url";
import { pool } from "../data/db.js";

const here = path.dirname(fileURLToPath(import.meta.url));
const sql = zlib.gunzipSync(fs.readFileSync(path.join(here, "demo-data.sql.gz"))).toString("utf8");

// Split into ~400 KB batches, only at lines where pg_dump starts a new statement.
const starts = /^(INSERT INTO|CREATE|ALTER|SELECT pg_catalog\.setval|SET|DROP|COMMENT) /;
const batches: string[] = [];
let current = "";
for (const line of sql.split("\n")) {
  if (current.length > 400_000 && starts.test(line)) {
    batches.push(current);
    current = "";
  }
  current += line + "\n";
}
if (current.trim()) batches.push(current);

const client = await pool.connect();
try {
  await client.query("BEGIN");
  for (let i = 0; i < batches.length; i++) {
    await client.query(batches[i]);
    process.stdout.write(`\rLoading demo data… ${Math.round(((i + 1) / batches.length) * 100)}%`);
  }
  await client.query("COMMIT");
  console.log("\nDemo data loaded into schema mki. Set DB_SCHEMA=mki for the app.");
} catch (err) {
  await client.query("ROLLBACK").catch(() => {});
  console.error("\nLoad failed, nothing was changed:", (err as Error).message);
  process.exitCode = 1;
} finally {
  client.release();
  await pool.end();
}
