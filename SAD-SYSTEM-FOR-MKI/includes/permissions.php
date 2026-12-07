<?php
/**
 * Role & permission validation. Implements the Final Role Separation Rules:
 * Purchasing confirms orders and approves cancellations, Finance verifies (and may void) payments,
 * Marketing is read-only and sees aggregated data only, and Super Admin manages accounts and
 * approves B2B partners but does not process orders, payments or stock.
 *
 * Permissions themselves live in the database (permissions, role_permissions, user_permissions).
 */

require_once __DIR__ . '/auth.php';

/** Permissions a role may never hold, whether granted to the role or to one user. */
const SEPARATION_RULES = [
    'SUPER_ADMIN' => ['orders.process', 'cancellations.review', 'inventory.manage', 'catalog.manage', 'payments.verify', 'payments.void'],
    'PURCHASING' => ['payments.verify', 'payments.void', 'admins.manage', 'roles.manage', 'settings.manage'],
    'FINANCE' => ['orders.process', 'cancellations.review', 'inventory.manage', 'catalog.manage', 'admins.manage', 'roles.manage', 'settings.manage'],
    'MARKETING' => ['orders.process', 'cancellations.review', 'inventory.manage', 'catalog.manage', 'payments.verify', 'payments.void',
        'admins.manage', 'roles.manage', 'settings.manage', 'b2b.approve', 'users.view'],
    'B2C_CUSTOMER' => ['shop.b2b'],
    'B2B_PARTNER' => ['shop.b2c'],
];

function is_forbidden_combo(string $role, string $permission): bool
{
    return in_array($permission, SEPARATION_RULES[$role] ?? [], true);
}

/** Effective permissions = role grants + user allow - user deny, minus anything the separation rules forbid. */
function load_permissions(int $userId, int $roleId, string $role): array
{
    $rows = q(
        "SELECT p.code FROM permissions p
          WHERE (p.permission_id IN (SELECT permission_id FROM role_permissions WHERE role_id = ? AND revoked_at IS NULL)
                 OR p.permission_id IN (SELECT permission_id FROM user_permissions WHERE user_id = ? AND effect = 'allow' AND revoked_at IS NULL))
            AND p.permission_id NOT IN (SELECT permission_id FROM user_permissions WHERE user_id = ? AND effect = 'deny' AND revoked_at IS NULL)
          ORDER BY p.code",
        [$roleId, $userId, $userId]
    );
    $codes = array_column($rows, 'code');
    return array_values(array_filter($codes, fn ($c) => !is_forbidden_combo($role, $c)));
}

function role_has_permission(string $role, string $permission): bool
{
    $user = current_user();
    return $user !== null && $user['role'] === $role && in_array($permission, $user['permissions'], true);
}

function has_permission(string $permission): bool
{
    $user = current_user();
    return $user !== null && in_array($permission, $user['permissions'], true);
}

function can(string $permission): bool
{
    return has_permission($permission);
}

/** Require every listed permission. Denials are written to the audit trail. */
function require_permission(string ...$codes): void
{
    $user = require_login();
    $missing = array_values(array_filter($codes, fn ($c) => !in_array($c, $user['permissions'], true)));
    if ($missing) {
        audit('access.denied', 'route', current_path(), ['missing' => $missing], 'denied');
        if (is_post()) {
            fail('You do not have permission to do that.');
        }
        redirect_to('unauthorized.php');
    }
}

/** Change one cell of the role permission matrix (Super Admin). */
function set_role_permission(int $roleId, int $permissionId, bool $granted): void
{
    $role = one('SELECT code FROM roles WHERE role_id = ?', [$roleId]);
    $perm = one('SELECT code FROM permissions WHERE permission_id = ?', [$permissionId]);
    if (!$role || !$perm) {
        fail('Role or permission not found.');
    }
    if (!in_array($role['code'], STAFF_ROLES, true)) {
        // Customer and partner roles have a fixed set of shop permissions; they are not managed in the matrix.
        audit('permission.customer_role_blocked', 'role_permissions', "{$role['code']}:{$perm['code']}", null, 'denied');
        fail('Customer and business partner permissions are fixed and cannot be changed.');
    }
    if ($granted && is_forbidden_combo($role['code'], $perm['code'])) {
        audit('permission.grant_blocked', 'role_permissions', "{$role['code']}:{$perm['code']}", null, 'denied');
        fail("Separation of duties: {$role['code']} cannot hold {$perm['code']}.");
    }
    if ($role['code'] === ROLE_SUPER_ADMIN && !$granted && in_array($perm['code'], ['roles.manage', 'admins.manage'], true)) {
        fail('Super Admin must keep account and role management.');
    }
    if ($granted) {
        exec_sql('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE revoked_at = NULL', [$roleId, $permissionId]);
    } else {
        exec_sql('UPDATE role_permissions SET revoked_at = NOW() WHERE role_id = ? AND permission_id = ? AND revoked_at IS NULL', [$roleId, $permissionId]); // soft: the row is kept
    }
    audit($granted ? 'permission.granted' : 'permission.revoked', 'role_permissions', "{$role['code']}:{$perm['code']}");
}

/** Per-user allow/deny override. Forbidden combinations are blocked and logged. */
function set_user_override(int $userId, int $permissionId, string $effect, string $reason): void
{
    $user = one('SELECT r.code FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ?', [$userId]);
    $perm = one('SELECT code FROM permissions WHERE permission_id = ?', [$permissionId]);
    if (!$user || !$perm) {
        fail('User or permission not found.');
    }
    if ($userId === current_user()['id']) {
        fail('You cannot change your own permissions.');
    }
    if ($effect === 'allow' && is_forbidden_combo($user['code'], $perm['code'])) {
        audit('permission.override_blocked', 'user_permissions', "{$userId}:{$perm['code']}", ['role' => $user['code'], 'reason' => $reason], 'denied');
        fail("Separation of duties: a {$user['code']} account cannot be given {$perm['code']}.");
    }
    if ($effect === 'none') {
        exec_sql('UPDATE user_permissions SET revoked_at = NOW(), updated_at = NOW() WHERE user_id = ? AND permission_id = ? AND revoked_at IS NULL', [$userId, $permissionId]); // soft: the row is kept
    } else {
        exec_sql('INSERT INTO user_permissions (user_id, permission_id, effect) VALUES (?, ?, ?)
                  ON DUPLICATE KEY UPDATE effect = VALUES(effect), revoked_at = NULL, updated_at = NOW()', [$userId, $permissionId, $effect]);
    }
    audit('permission.override_changed', 'user_permissions', "{$userId}:{$perm['code']}", ['role' => $user['code'], 'effect' => $effect, 'reason' => $reason]);
}
