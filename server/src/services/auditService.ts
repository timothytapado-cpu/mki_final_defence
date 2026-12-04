/** Cross-cutting: every status change, verification, override and denial writes an audit_logs row with the acting role. */
import type { Request } from "express";
import type { Db } from "../data/db.js";
import { insertAudit, insertNotification } from "../repositories/governanceRepository.js";

export function audit(
  req: Request | null,
  action: string,
  entity: { name?: string; key?: string | number } = {},
  changes: unknown = null,
  outcome: "success" | "denied" | "failure" = "success",
  db?: Db,
) {
  const u = req?.user;
  const ip = req?.ip?.replace(/^::ffff:/, "") || null;
  return insertAudit({
    actorUserId: u?.id ?? null, actingRoleId: u?.roleId ?? null, actorType: u ? "user" : "system",
    action, entityName: entity.name ?? null, entityKey: entity.key != null ? String(entity.key) : null,
    outcome, changes, ip: ip && /^[0-9a-f.:]+$/i.test(ip) ? ip : null,
  }, db);
}

export function notify(db: Db, userId: number, title: string, body: string, link?: string) {
  return insertNotification(db, userId, title, body, link ?? null);
}
