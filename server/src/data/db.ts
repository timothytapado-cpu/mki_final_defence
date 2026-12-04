/**
 * Data access foundation: the PostgreSQL pool, query helpers and transactions.
 * Only repositories (src/repositories) import this module.
 */
import pg from "pg";
import "dotenv/config";

// Return numeric columns as JS numbers and bigint ids as numbers (safe for this data size).
pg.types.setTypeParser(1700, (v) => (v === null ? null : Number(v)));
pg.types.setTypeParser(20, (v) => (v === null ? null : Number(v)));

export const pool = new pg.Pool({
  connectionString: process.env.DATABASE_URL ?? "postgres://mki:mki@localhost:5432/mki",
  options: "-c timezone=Asia/Manila",
});

export type Db = pg.PoolClient | pg.Pool;

export async function q<T = any>(sql: string, params: unknown[] = [], db: Db = pool): Promise<T[]> {
  const r = await db.query(sql, params);
  return r.rows as T[];
}

export async function one<T = any>(sql: string, params: unknown[] = [], db: Db = pool): Promise<T | undefined> {
  const rows = await q<T>(sql, params, db);
  return rows[0];
}

export async function tx<T>(fn: (c: pg.PoolClient) => Promise<T>): Promise<T> {
  const c = await pool.connect();
  try {
    await c.query("BEGIN");
    const out = await fn(c);
    await c.query("COMMIT");
    return out;
  } catch (e) {
    await c.query("ROLLBACK");
    throw e;
  } finally {
    c.release();
  }
}

export async function healthCheck() {
  await pool.query("SELECT 1");
}
