/**
 * Replaces the app's schema (DB_SCHEMA, default "public") with the demo-data snapshot.
 * Much faster than db:reset, especially over the internet (e.g. Supabase).
 *
 * Usage: npm run db:load
 */
import { pool, DB_SCHEMA } from "../data/db.js";
import { explainDbError, loadDemoData } from "./demoData.js";

try {
  await loadDemoData(DB_SCHEMA, (pct) => process.stdout.write(`\rLoading demo data… ${pct}%`));
  console.log(`\nDemo data loaded into schema "${DB_SCHEMA}". Every demo account uses the password Mki@2026!`);
} catch (err) {
  console.error(`\nLoad failed, nothing was changed. ${explainDbError(err)}`);
  process.exitCode = 1;
} finally {
  await pool.end();
}
