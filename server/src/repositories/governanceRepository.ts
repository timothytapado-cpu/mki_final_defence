/** Governance module: audit_logs (append-only), system_settings, notifications. */
import { q, one, pool, type Db } from "../data/db.js";

export interface AuditRow {
  actorUserId: number | null; actingRoleId: number | null; actorType: "user" | "system";
  action: string; entityName: string | null; entityKey: string | null;
  outcome: "success" | "denied" | "failure"; changes: unknown; ip: string | null;
}

export function insertAudit(r: AuditRow, db: Db = pool) {
  return q(
    `INSERT INTO audit_logs (actor_user_id, acting_role_id, actor_type, action, entity_name, entity_key, outcome, changes, ip_address)
     VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9)`,
    [r.actorUserId, r.actingRoleId, r.actorType, r.action, r.entityName, r.entityKey, r.outcome,
     r.changes ? JSON.stringify(r.changes) : null, r.ip], db);
}

export function listAudit(f: { search?: string; outcome?: string; role?: string; page: number }) {
  const params: unknown[] = [];
  const conds: string[] = [];
  if (f.search) { params.push(`%${f.search}%`); conds.push(`(a.action ILIKE $${params.length} OR a.entity_key ILIKE $${params.length} OR u.email ILIKE $${params.length})`); }
  if (f.outcome && f.outcome !== "all") { params.push(f.outcome); conds.push(`a.outcome = $${params.length}`); }
  if (f.role && f.role !== "all") { params.push(f.role); conds.push(`r.code = $${params.length}`); }
  const where = conds.length ? "WHERE " + conds.join(" AND ") : "";
  const from = `FROM audit_logs a LEFT JOIN users u ON u.user_id=a.actor_user_id LEFT JOIN roles r ON r.role_id=a.acting_role_id ${where}`;
  return Promise.all([
    one<{ n: number }>(`SELECT COUNT(*)::int AS n ${from}`, params),
    q(`SELECT a.*, u.email AS actor, r.name AS role ${from} ORDER BY a.created_at DESC LIMIT 50 OFFSET $${params.length + 1}`, [...params, (f.page - 1) * 50]),
  ]).then(([total, rows]) => ({ rows, total: total!.n, page: f.page }));
}

export function getAudit(id: number) {
  return one(`SELECT a.*, host(a.ip_address) AS ip, u.email AS actor, r.name AS role FROM audit_logs a LEFT JOIN users u ON u.user_id=a.actor_user_id
                LEFT JOIN roles r ON r.role_id=a.acting_role_id WHERE audit_id=$1`, [id]);
}

export function recentAudit(limit: number) {
  return q(`SELECT a.audit_id, a.action, a.entity_name, a.entity_key, a.outcome, a.created_at, u.email AS actor, r.name AS role
              FROM audit_logs a LEFT JOIN users u ON u.user_id = a.actor_user_id LEFT JOIN roles r ON r.role_id = a.acting_role_id
             ORDER BY a.created_at DESC LIMIT $1`, [limit]);
}

export function auditByActor(userId: number, limit = 15) {
  return q(`SELECT audit_id, action, entity_name, entity_key, outcome, created_at FROM audit_logs WHERE actor_user_id = $1 ORDER BY created_at DESC LIMIT $2`, [userId, limit]);
}

// ---------- System settings ----------
export async function getSetting<T = any>(key: string, db: Db = pool): Promise<T | undefined> {
  const r = await one<{ setting_value: T }>(`SELECT setting_value FROM system_settings WHERE setting_key = $1`, [key], db);
  return r?.setting_value;
}

export function listSettings() {
  return q(`SELECT s.*, u.email AS updated_by_email FROM system_settings s LEFT JOIN users u ON u.user_id = s.updated_by ORDER BY setting_key`);
}

export function upsertSetting(key: string, value: unknown, userId: number) {
  return q(`INSERT INTO system_settings (setting_key, setting_value, updated_by) VALUES ($1,$2,$3)
            ON CONFLICT (setting_key) DO UPDATE SET setting_value=$2, updated_by=$3, updated_at=now()`, [key, JSON.stringify(value), userId]);
}

// ---------- Notifications ----------
export function insertNotification(db: Db, userId: number, title: string, body: string, link: string | null) {
  return q(`INSERT INTO notifications (user_id, title, body, link) VALUES ($1,$2,$3,$4)`, [userId, title, body, link], db);
}
export function listNotifications(userId: number) {
  return q(`SELECT * FROM notifications WHERE user_id = $1 ORDER BY created_at DESC LIMIT 100`, [userId]);
}
export function markAllRead(userId: number) {
  return q(`UPDATE notifications SET is_read = true WHERE user_id = $1`, [userId]);
}
