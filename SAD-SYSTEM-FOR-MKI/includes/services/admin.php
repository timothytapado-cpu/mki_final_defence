<?php
/** Super Admin: accounts, admin users, roles and permissions, audit trail. No order, payment or stock processing. */

const USERS_SELECT = "
  SELECT u.user_id, u.email, u.status, u.created_at, u.updated_at, r.code AS role, r.name AS role_name,
         COALESCE(cp.full_name, bp.contact_name, SUBSTRING_INDEX(u.email, '@', 1)) AS display_name, bp.business_name,
         (SELECT MAX(created_at) FROM audit_logs a WHERE a.actor_user_id = u.user_id AND a.action = 'auth.login') AS last_login
    FROM users u JOIN roles r ON r.role_id = u.role_id
    LEFT JOIN customer_profiles cp ON cp.user_id = u.user_id LEFT JOIN business_profiles bp ON bp.user_id = u.user_id";

function list_users(array $f): array
{
    $params = [];
    $conds = [];
    if (!empty($f['staff'])) {
        $params = array_merge($params, STAFF_ROLES);
        $conds[] = 'r.code IN (' . in_list(STAFF_ROLES) . ')';
    }
    if (!empty($f['role_id'])) {
        $params[] = (int) $f['role_id'];
        $conds[] = 'u.role_id = ?';
    }
    if (!empty($f['role']) && $f['role'] !== 'all') {
        $params[] = $f['role'];
        $conds[] = 'r.code = ?';
    }
    if (!empty($f['status']) && $f['status'] !== 'all') {
        $params[] = $f['status'];
        $conds[] = 'u.status = ?';
    }
    if (!empty($f['search'])) {
        $like = "%{$f['search']}%";
        array_push($params, $like, $like, $like);
        $conds[] = '(u.email LIKE ? OR cp.full_name LIKE ? OR bp.business_name LIKE ?)';
    }
    $order = !empty($f['role_id']) ? 'u.email' : 'u.created_at DESC';
    return q(USERS_SELECT . ($conds ? ' WHERE ' . implode(' AND ', $conds) : '') . " ORDER BY {$order}", $params);
}

function get_user_row(int $id): ?array
{
    return one(USERS_SELECT . ' WHERE u.user_id = ?', [$id]);
}

function set_account_status(int $userId, string $status, string $reason): void
{
    if ($userId === current_user()['id']) {
        fail('You cannot change your own account status.');
    }
    $before = one('SELECT r.code, u.status FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ?', [$userId]);
    if (!$before) {
        fail('Account not found.');
    }
    if (!in_array($status, ['active', 'deactivated'], true)) {
        fail('Unknown status.');
    }
    if ($before['code'] === ROLE_B2B && $status === 'active' && $before['status'] !== 'deactivated') {
        fail('Use B2B Applications to approve business accounts.');
    }
    exec_sql('UPDATE users SET status = ?, updated_at = NOW() WHERE user_id = ?', [$status, $userId]);
    audit('user.status_changed', 'users', $userId, ['from' => $before['status'], 'to' => $status, 'reason' => $reason]);
}

function create_admin(string $email, string $fullName, string $role, string $password): int
{
    if (!in_array($role, STAFF_ROLES, true)) {
        fail('Choose a department role.');
    }
    if (email_exists($email)) {
        fail('That email is already used.');
    }
    if (mb_strlen($password) < 8) {
        fail('Temporary password must be at least 8 characters.');
    }
    $userId = create_user($role, $email, $password);
    upsert_customer_profile($userId, $fullName, null);
    audit('admin.created', 'users', $userId, ['email' => $email, 'role' => $role]);
    return $userId;
}

function update_admin(int $id, string $fullName, string $role, string $resetPassword): void
{
    $before = one('SELECT r.code FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ?', [$id]);
    if (!$before || !in_array($before['code'], STAFF_ROLES, true)) {
        fail('Admin account not found.');
    }
    if (!in_array($role, STAFF_ROLES, true)) {
        fail('Choose a department role.');
    }
    if ($id === current_user()['id'] && $role !== $before['code']) {
        fail('You cannot change your own role.');
    }
    exec_sql('UPDATE users SET role_id = (SELECT role_id FROM roles WHERE code = ?), updated_at = NOW() WHERE user_id = ?', [$role, $id]);
    upsert_customer_profile($id, $fullName, null);
    if ($resetPassword !== '') {
        if (mb_strlen($resetPassword) < 8) {
            fail('New password must be at least 8 characters.');
        }
        exec_sql('UPDATE users SET password_hash = ? WHERE user_id = ?', [hash_password($resetPassword), $id]);
    }
    audit('admin.updated', 'users', $id, ['fromRole' => $before['code'], 'toRole' => $role, 'passwordReset' => $resetPassword !== '']);
}

function admin_kpis(): array
{
    return one('SELECT (SELECT COUNT(*) FROM users) AS users,
                       (SELECT COUNT(*) FROM users u JOIN roles r ON r.role_id = u.role_id WHERE r.code IN (' . in_list(STAFF_ROLES) . ") AND u.status = 'active') AS admins,
                       (SELECT COUNT(*) FROM business_applications WHERE status = 'pending') AS pending_applications,
                       (SELECT COUNT(*) FROM audit_logs WHERE created_at > NOW() - INTERVAL 24 HOUR) AS events_24h,
                       (SELECT COUNT(*) FROM audit_logs WHERE outcome <> 'success' AND created_at > NOW() - INTERVAL 7 DAY) AS denied_7d", STAFF_ROLES) ?? [];
}

function count_users_by_role(): array
{
    return q('SELECT r.name, r.code, COUNT(u.user_id) AS n FROM roles r LEFT JOIN users u ON u.role_id = r.role_id GROUP BY r.role_id, r.name, r.code ORDER BY r.role_id');
}

/** New customer and business accounts per month for the last $months months. */
function monthly_signups(int $months): array
{
    $from = date('Y-m-01', strtotime('-' . ($months - 1) . ' months', strtotime(date('Y-m-01'))));
    $rows = q("SELECT DATE_FORMAT(u.created_at, '%Y-%m') AS m, SUM(r.code = 'B2C_CUSTOMER') AS retail, SUM(r.code = 'B2B_PARTNER') AS business
                 FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.created_at >= ? GROUP BY m", [$from]);
    $by = array_column($rows, null, 'm');
    $out = [];
    for ($i = $months - 1; $i >= 0; $i--) {
        $ts = strtotime("-{$i} months", strtotime(date('Y-m-01')));
        $k = date('Y-m', $ts);
        $out[] = ['label' => date('M Y', $ts), 'Retail' => (int) ($by[$k]['retail'] ?? 0), 'Business' => (int) ($by[$k]['business'] ?? 0)];
    }
    return $out;
}

function recent_audit(int $limit): array
{
    return q("SELECT a.audit_id, a.action, a.entity_name, a.entity_key, a.outcome, a.created_at, u.email AS actor, r.name AS role
                FROM audit_logs a LEFT JOIN users u ON u.user_id = a.actor_user_id LEFT JOIN roles r ON r.role_id = a.acting_role_id
               ORDER BY a.created_at DESC, a.audit_id DESC LIMIT {$limit}");
}

function list_audit(array $f): array
{
    $params = [];
    $conds = [];
    if (!empty($f['search'])) {
        $like = "%{$f['search']}%";
        array_push($params, $like, $like, $like);
        $conds[] = '(a.action LIKE ? OR a.entity_key LIKE ? OR u.email LIKE ?)';
    }
    if (!empty($f['outcome']) && $f['outcome'] !== 'all') {
        $params[] = $f['outcome'];
        $conds[] = 'a.outcome = ?';
    }
    if (!empty($f['role']) && $f['role'] !== 'all') {
        $params[] = $f['role'];
        $conds[] = 'r.code = ?';
    }
    $from = 'FROM audit_logs a LEFT JOIN users u ON u.user_id = a.actor_user_id LEFT JOIN roles r ON r.role_id = a.acting_role_id '
        . ($conds ? 'WHERE ' . implode(' AND ', $conds) : '');
    $page = max(1, (int) ($f['page'] ?? 1));
    $offset = ($page - 1) * 50;
    return [
        'total' => (int) scalar("SELECT COUNT(*) {$from}", $params),
        'rows' => q("SELECT a.*, u.email AS actor, r.name AS role {$from} ORDER BY a.created_at DESC, a.audit_id DESC LIMIT 50 OFFSET {$offset}", $params),
        'page' => $page,
    ];
}

function audit_entry(int $id): ?array
{
    return one('SELECT a.*, u.email AS actor, r.name AS role FROM audit_logs a LEFT JOIN users u ON u.user_id = a.actor_user_id
                  LEFT JOIN roles r ON r.role_id = a.acting_role_id WHERE audit_id = ?', [$id]);
}

function audit_by_actor(int $userId, int $limit = 15): array
{
    return q("SELECT audit_id, action, entity_name, entity_key, outcome, created_at FROM audit_logs WHERE actor_user_id = ? ORDER BY created_at DESC, audit_id DESC LIMIT {$limit}", [$userId]);
}

function list_roles(): array
{
    return q('SELECT r.*, (SELECT COUNT(*) FROM users u WHERE u.role_id = r.role_id) AS user_count,
                     (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.role_id AND rp.revoked_at IS NULL) AS permission_count
                FROM roles r ORDER BY r.role_id');
}

function role_permissions(int $roleId): array
{
    return q('SELECT p.*, (rp.role_id IS NOT NULL) AS granted FROM permissions p
                LEFT JOIN role_permissions rp ON rp.permission_id = p.permission_id AND rp.role_id = ? AND rp.revoked_at IS NULL ORDER BY p.code', [$roleId]);
}

function permission_matrix(): array
{
    $grants = [];
    foreach (q('SELECT role_id, permission_id FROM role_permissions WHERE revoked_at IS NULL') as $g) {
        $grants[$g['role_id'] . ':' . $g['permission_id']] = true;
    }
    return ['roles' => q('SELECT role_id, code, name FROM roles WHERE code IN (' . implode(',', array_fill(0, count(STAFF_ROLES), '?')) . ') ORDER BY role_id', STAFF_ROLES), 'permissions' => q('SELECT * FROM permissions ORDER BY code'), 'grants' => $grants];
}

function user_overrides(int $userId): array
{
    return q('SELECT p.permission_id, p.code, p.description, up.effect FROM user_permissions up JOIN permissions p ON p.permission_id = up.permission_id WHERE up.user_id = ? AND up.revoked_at IS NULL ORDER BY p.code', [$userId]);
}
