/** Access module: users, roles, permissions, role_permissions, user_permissions. */
import { q, one, pool, type Db } from "../data/db.js";

export const STAFF_ROLES = ["SUPER_ADMIN", "PURCHASING", "FINANCE", "MARKETING"];

export function findUserWithRole(userId: number) {
  return one(`SELECT u.user_id, u.email, u.status, r.code AS role, r.role_id
                FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = $1`, [userId]);
}

export function findUserByEmail(email: string, db: Db = pool) {
  return one(`SELECT u.*, r.code AS role FROM users u JOIN roles r ON r.role_id = u.role_id WHERE lower(u.email) = lower($1)`, [email], db);
}

/** Role grants plus per-user allow overrides, minus per-user deny overrides. */
export async function effectivePermissionCodes(userId: number, roleId: number) {
  const rows = await q<{ code: string }>(
    `SELECT p.code FROM permissions p
      WHERE (p.permission_id IN (SELECT permission_id FROM role_permissions WHERE role_id = $2)
             OR p.permission_id IN (SELECT permission_id FROM user_permissions WHERE user_id = $1 AND effect = 'allow'))
        AND p.permission_id NOT IN (SELECT permission_id FROM user_permissions WHERE user_id = $1 AND effect = 'deny')
      ORDER BY p.code`, [userId, roleId]);
  return rows.map((r) => r.code);
}

export function displayNames(userId: number) {
  return one(`SELECT COALESCE(cp.full_name, bp.contact_name, split_part(u.email,'@',1)) AS display_name, bp.business_name
                FROM users u LEFT JOIN customer_profiles cp ON cp.user_id = u.user_id LEFT JOIN business_profiles bp ON bp.user_id = u.user_id
               WHERE u.user_id = $1`, [userId]);
}

export function getPasswordHash(userId: number) {
  return one<{ password_hash: string }>(`SELECT password_hash FROM users WHERE user_id = $1`, [userId]);
}
export function setPasswordHash(userId: number, hash: string, db: Db = pool) {
  return q(`UPDATE users SET password_hash=$2, updated_at=now() WHERE user_id=$1`, [userId, hash], db);
}

export async function createUser(db: Db, roleCode: string, email: string, hash: string, status = "active") {
  const u = await one<{ user_id: number }>(
    `INSERT INTO users (role_id, email, password_hash, status) VALUES ((SELECT role_id FROM roles WHERE code=$1),$2,$3,$4) RETURNING user_id`,
    [roleCode, email, hash, status], db);
  return u!.user_id;
}

export function setUserStatus(userId: number, status: string, db: Db = pool) {
  return q(`UPDATE users SET status = $2, updated_at = now() WHERE user_id = $1`, [userId, status], db);
}
export function setUserRole(db: Db, userId: number, roleCode: string) {
  return q(`UPDATE users SET role_id = (SELECT role_id FROM roles WHERE code=$2), updated_at=now() WHERE user_id=$1`, [userId, roleCode], db);
}

const USERS = `
  SELECT u.user_id, u.email, u.status, u.created_at, u.updated_at, r.code AS role, r.name AS role_name,
         COALESCE(cp.full_name, bp.contact_name, split_part(u.email,'@',1)) AS display_name, bp.business_name,
         (SELECT MAX(created_at) FROM audit_logs a WHERE a.actor_user_id = u.user_id AND a.action = 'auth.login') AS last_login
    FROM users u JOIN roles r ON r.role_id = u.role_id
    LEFT JOIN customer_profiles cp ON cp.user_id = u.user_id LEFT JOIN business_profiles bp ON bp.user_id = u.user_id`;

export function listUsers(f: { role?: string; status?: string; search?: string; staff?: boolean; roleId?: number }) {
  const params: unknown[] = [];
  const conds: string[] = [];
  if (f.staff) { params.push(STAFF_ROLES); conds.push(`r.code = ANY($${params.length})`); }
  if (f.roleId) { params.push(f.roleId); conds.push(`u.role_id = $${params.length}`); }
  if (f.role && f.role !== "all") { params.push(f.role); conds.push(`r.code = $${params.length}`); }
  if (f.status && f.status !== "all") { params.push(f.status); conds.push(`u.status = $${params.length}`); }
  if (f.search) { params.push(`%${f.search}%`); conds.push(`(u.email ILIKE $${params.length} OR cp.full_name ILIKE $${params.length} OR bp.business_name ILIKE $${params.length})`); }
  return q(`${USERS} ${conds.length ? "WHERE " + conds.join(" AND ") : ""} ORDER BY ${f.roleId ? "u.email" : "u.created_at DESC"}`, params);
}

export function getUser(id: number) {
  return one(`${USERS} WHERE u.user_id = $1`, [id]);
}

export function userOverrides(userId: number) {
  return q(`SELECT p.permission_id, p.code, p.description, up.effect FROM user_permissions up JOIN permissions p ON p.permission_id = up.permission_id WHERE up.user_id = $1 ORDER BY p.code`, [userId]);
}
export function setUserOverride(userId: number, permissionId: number, effect: "allow" | "deny") {
  return q(`INSERT INTO user_permissions (user_id, permission_id, effect) VALUES ($1,$2,$3)
            ON CONFLICT (user_id, permission_id) DO UPDATE SET effect = EXCLUDED.effect, updated_at = now()`,
    [userId, permissionId, effect]);
}
export function clearUserOverride(userId: number, permissionId: number) {
  return q(`DELETE FROM user_permissions WHERE user_id = $1 AND permission_id = $2`, [userId, permissionId]);
}

export function userRoleCode(userId: number) {
  return one<{ code: string; status: string }>(`SELECT r.code, u.status FROM users u JOIN roles r ON r.role_id=u.role_id WHERE u.user_id = $1`, [userId]);
}

export function countUsersByRole() {
  return q(`SELECT r.name, r.code, COUNT(u.user_id)::int AS n FROM roles r LEFT JOIN users u ON u.role_id = r.role_id GROUP BY r.role_id ORDER BY r.role_id`);
}

export function adminKpis() {
  return one(`
    SELECT (SELECT COUNT(*)::int FROM users) AS users,
           (SELECT COUNT(*)::int FROM users u JOIN roles r ON r.role_id=u.role_id WHERE r.code = ANY($1) AND u.status='active') AS admins,
           (SELECT COUNT(*)::int FROM business_applications WHERE status='pending') AS pending_applications,
           (SELECT COUNT(*)::int FROM audit_logs WHERE created_at > now() - interval '24 hours') AS events_24h,
           (SELECT COUNT(*)::int FROM audit_logs WHERE outcome <> 'success' AND created_at > now() - interval '7 days') AS denied_7d`, [STAFF_ROLES]);
}

export function emailExists(email: string, db: Db = pool) {
  return one(`SELECT 1 FROM users WHERE lower(email) = lower($1)`, [email], db);
}

// ---------- Roles and permissions ----------
export function listRoles() {
  return q(`SELECT r.*, (SELECT COUNT(*)::int FROM users u WHERE u.role_id = r.role_id) AS user_count,
                   (SELECT COUNT(*)::int FROM role_permissions rp WHERE rp.role_id = r.role_id) AS permission_count
              FROM roles r ORDER BY r.role_id`);
}
export function getRole(id: number) {
  return one(`SELECT * FROM roles WHERE role_id = $1`, [id]);
}
export function rolePermissions(roleId: number) {
  return q(`SELECT p.*, (rp.role_id IS NOT NULL) AS granted FROM permissions p
              LEFT JOIN role_permissions rp ON rp.permission_id = p.permission_id AND rp.role_id = $1 ORDER BY p.code`, [roleId]);
}
export async function permissionMatrix() {
  const [roles, permissions, grants] = await Promise.all([
    q(`SELECT role_id, code, name FROM roles ORDER BY role_id`),
    q(`SELECT * FROM permissions ORDER BY code`),
    q(`SELECT role_id, permission_id FROM role_permissions`),
  ]);
  return { roles, permissions, grants };
}
export function roleCode(roleId: number) {
  return one<{ code: string }>(`SELECT code FROM roles WHERE role_id = $1`, [roleId]);
}
export function permissionCode(permissionId: number) {
  return one<{ code: string }>(`SELECT code FROM permissions WHERE permission_id = $1`, [permissionId]);
}
export function grantRolePermission(roleId: number, permissionId: number) {
  return q(`INSERT INTO role_permissions (role_id, permission_id) VALUES ($1,$2) ON CONFLICT DO NOTHING`, [roleId, permissionId]);
}
export function revokeRolePermission(roleId: number, permissionId: number) {
  return q(`DELETE FROM role_permissions WHERE role_id=$1 AND permission_id=$2`, [roleId, permissionId]);
}

/** New customer and business accounts per month for the last `months` months (Super Admin dashboard chart). */
export function monthlySignups(months: number) {
  return q(`WITH m AS (SELECT generate_series(date_trunc('month', now()) - make_interval(months => $1::int - 1), date_trunc('month', now()), interval '1 month') AS month)
            SELECT to_char(m.month, 'Mon YYYY') AS label,
                   COUNT(u.user_id) FILTER (WHERE r.code = 'B2C_CUSTOMER')::int AS retail,
                   COUNT(u.user_id) FILTER (WHERE r.code = 'B2B_PARTNER')::int AS business
              FROM m
              LEFT JOIN users u ON date_trunc('month', u.created_at) = m.month
              LEFT JOIN roles r ON r.role_id = u.role_id
             GROUP BY m.month ORDER BY m.month`, [months]);
}
