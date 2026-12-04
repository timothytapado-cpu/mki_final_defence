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

/** Next document number like RT-2026-0007, based on how many exist with that prefix. */
export async function nextNumber(db: Db, table: string, column: string, prefix: string): Promise<string> {
  const year = new Date().getFullYear();
  const like = `${prefix}-${year}-%`;
  const row = await one<{ n: number }>(
    `SELECT COUNT(*)::int AS n FROM ${table} WHERE ${column} LIKE $1`, [like], db);
  return `${prefix}-${year}-${String((row?.n ?? 0) + 1).padStart(4, "0")}`;
}
