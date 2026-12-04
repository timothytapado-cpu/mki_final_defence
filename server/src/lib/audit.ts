import type { Request } from "express";
import { q, type Db, pool } from "./db.js";

/** Append an audit record. Every status change, verification and override is logged with the acting role. */
export async function audit(
  req: Request | null,
  action: string,
  entity: { name?: string; key?: string | number } = {},
  changes: unknown = null,
  outcome: "success" | "denied" | "failure" = "success",
  db: Db = pool,
) {
  const u = req?.user;
  const ip = req?.ip?.replace(/^::ffff:/, "") || null;
  await q(
    `INSERT INTO audit_logs (actor_user_id, acting_role_id, actor_type, action, entity_name, entity_key, outcome, changes, ip_address)
     VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9)`,
    [u?.id ?? null, u?.roleId ?? null, u ? "user" : "system", action, entity.name ?? null,
     entity.key != null ? String(entity.key) : null, outcome, changes ? JSON.stringify(changes) : null,
     ip && /^[0-9a-f.:]+$/i.test(ip) ? ip : null],
    db,
  );
}

export async function notify(db: Db, userId: number, title: string, body: string, link?: string) {
  await q(`INSERT INTO notifications (user_id, title, body, link) VALUES ($1,$2,$3,$4)`,
    [userId, title, body, link ?? null], db);
}
