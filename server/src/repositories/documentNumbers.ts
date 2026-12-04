/** Document numbers (RT-, PO-, TXN-, OR-) based on how many exist with that prefix this year. */
import { one, type Db } from "../data/db.js";

/** Next document number like RT-2026-0007, based on how many exist with that prefix. */
export async function nextNumber(db: Db, table: string, column: string, prefix: string): Promise<string> {
  const year = new Date().getFullYear();
  const like = `${prefix}-${year}-%`;
  const row = await one<{ n: number }>(
    `SELECT COUNT(*)::int AS n FROM ${table} WHERE ${column} LIKE $1`, [like], db);
  return `${prefix}-${year}-${String((row?.n ?? 0) + 1).padStart(4, "0")}`;
}
