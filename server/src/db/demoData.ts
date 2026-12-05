/**
 * Demo data snapshot (demo-data.sql.gz): every table plus the seeded accounts, catalog and
 * about 1,480 orders. Used by `npm run db:load` and by the API on first start, when the
 * database has no tables yet.
 */
import fs from "node:fs";
import path from "node:path";
import zlib from "node:zlib";
import { fileURLToPath } from "node:url";
import { pool, DB_SCHEMA } from "../data/db.js";

const here = path.dirname(fileURLToPath(import.meta.url));

/** The snapshot was dumped from schema "mki"; point every schema-qualified name at `schema` instead. */
function snapshotFor(schema: string) {
  const sql = zlib.gunzipSync(fs.readFileSync(path.join(here, "demo-data.sql.gz"))).toString("utf8");
  if (schema === "mki") return sql;
  // Only "mki." that is not part of an email address or domain (e.g. superadmin@mki.ph stays as is).
  return sql
    .replace(/^DROP SCHEMA IF EXISTS mki CASCADE;$/m, `DROP SCHEMA IF EXISTS ${schema} CASCADE;`)
    .replace(/^CREATE SCHEMA mki;$/m, `CREATE SCHEMA ${schema};`)
    .replace(/^SET search_path TO mki, public;$/m, `SET search_path TO ${schema}, public;`)
    .replace(/(?<![@.\w])mki\.(?=[a-z_])/g, `${schema}.`);
}

/** Replaces schema `schema` with the demo data, all in one transaction. */
export async function loadDemoData(schema = DB_SCHEMA, onProgress?: (pct: number) => void) {
  const sql = snapshotFor(schema);
  // Send ~400 KB batches, split only where pg_dump starts a new statement.
  const starts = /^(INSERT INTO|CREATE|ALTER|SELECT pg_catalog\.setval|SET|DROP|COMMENT) /;
  const batches: string[] = [];
  let current = "";
  for (const line of sql.split("\n")) {
    if (current.length > 400_000 && starts.test(line)) { batches.push(current); current = ""; }
    current += line + "\n";
  }
  if (current.trim()) batches.push(current);

  const client = await pool.connect();
  try {
    await client.query("BEGIN");
    for (let i = 0; i < batches.length; i++) {
      await client.query(batches[i]);
      onProgress?.(Math.round(((i + 1) / batches.length) * 100));
    }
    await client.query("COMMIT");
  } catch (err) {
    await client.query("ROLLBACK").catch(() => {});
    throw err;
  } finally {
    await client.query(`SET search_path TO ${DB_SCHEMA}, public`).catch(() => {});
    client.release();
  }
}

/** Explains the usual first-run database problems in plain words. */
export function explainDbError(err: any) {
  const url = process.env.DATABASE_URL ?? "postgres://mki:mki@localhost:5432/mki (default)";
  const safeUrl = url.replace(/:\/\/([^:]+):[^@]*@/, "://$1:****@");
  switch (err?.code) {
    case "ECONNREFUSED": return `Can't reach PostgreSQL at ${safeUrl}. Is PostgreSQL running, and is the port right? Set DATABASE_URL in server/.env.`;
    case "28P01": return `PostgreSQL rejected the user name or password in DATABASE_URL (${safeUrl}). Fix DATABASE_URL in server/.env.`;
    case "3D000": return `The database named in DATABASE_URL (${safeUrl}) doesn't exist. Create it first (see README, "Running locally").`;
    case "ENOTFOUND": return `The database host in DATABASE_URL (${safeUrl}) can't be found. Check server/.env.`;
    default: return `Database error: ${err?.message ?? err}`;
  }
}

/**
 * Runs when the API starts. If the database has no tables yet, loads the demo data so the
 * demo accounts (password Mki@2026!) work straight away. Never touches a database that has data.
 */
export async function ensureDatabase() {
  try {
    const r = await pool.query(`SELECT to_regclass($1) AS t`, [`${DB_SCHEMA}.users`]);
    if (r.rows[0].t) {
      const n = await pool.query(`SELECT COUNT(*)::int AS n FROM ${DB_SCHEMA}.users`);
      if (n.rows[0].n === 0) console.warn(`Database is set up but has no user accounts. Run "npm run db:load" to load the demo accounts.`);
      return;
    }
    console.log(`Database has no tables yet. Loading the demo data into schema "${DB_SCHEMA}" (first run only)…`);
    await loadDemoData(DB_SCHEMA);
    console.log(`Demo data loaded. Sign in with any demo account, password Mki@2026!`);
  } catch (err) {
    console.error(`\n*** ${explainDbError(err)}\n`);
  }
}
