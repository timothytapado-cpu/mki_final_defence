<?php
/** Authentication: one login for every role, registration, sessions and the signed-in user. */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/functions.php';

/** The signed-in user (with effective permissions), loaded fresh from the database on every request. */
function current_user(bool $refresh = false): ?array
{
    static $loaded = false;
    static $user = null;
    if ($loaded && !$refresh) {
        return $user;
    }
    $user = null;
    start_secure_session();
    $id = (int) ($_SESSION['user_id'] ?? 0);
    if ($id > 0 && session_expired()) {
        $_SESSION = ['flash' => [['message' => 'Your session expired. Please sign in again.', 'tone' => 'amber']]];
        session_regenerate_id(true);
        $id = 0;
    }
    if ($id > 0) {
        $u = one("SELECT u.user_id, u.email, u.status, u.role_id, r.code AS role,
                         COALESCE(cp.full_name, bp.contact_name, SUBSTRING_INDEX(u.email, '@', 1)) AS display_name, bp.business_name
                    FROM users u JOIN roles r ON r.role_id = u.role_id
                    LEFT JOIN customer_profiles cp ON cp.user_id = u.user_id
                    LEFT JOIN business_profiles bp ON bp.user_id = u.user_id
                   WHERE u.user_id = ?", [$id]);
        if ($u && $u['status'] !== 'deactivated') {
            $user = [
                'id' => (int) $u['user_id'], 'email' => $u['email'], 'status' => $u['status'], 'role' => $u['role'],
                'role_id' => (int) $u['role_id'], 'display_name' => $u['display_name'], 'business_name' => $u['business_name'],
            ];
            $user['permissions'] = load_permissions($user['id'], $user['role_id'], $user['role']);
        } else {
            unset($_SESSION['user_id']);
        }
    }
    $loaded = true;
    return $user;
}

function is_authenticated(): bool
{
    return current_user() !== null;
}

function verify_password(string $password, string $passwordHash): bool
{
    return password_verify($password, $passwordHash);
}

function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        redirect_to('login.php', ['next' => $_SERVER['REQUEST_URI'] ?? '']);
    }
    return $user;
}

/** Only the listed roles may open the page; everyone else sees the 403 screen. */
function require_role(string ...$roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        audit('access.denied', 'route', current_path(), ['role' => $user['role']], 'denied');
        redirect_to('unauthorized.php');
    }
    return $user;
}

/** Where each role lands after signing in. */
function home_for(array $user): string
{
    switch ($user['role']) {
        case ROLE_SUPER_ADMIN: return 'modules/admin/index.php';
        case ROLE_PURCHASING: return 'modules/purchasing/index.php';
        case ROLE_FINANCE: return 'modules/finance/index.php';
        case ROLE_MARKETING: return 'modules/marketing/index.php';
        case ROLE_B2B: return $user['status'] === 'active' ? 'modules/b2b/index.php' : 'modules/b2b/status.php';
        default: return 'modules/b2c/index.php';
    }
}

function sign_in_user(int $userId): void
{
    start_secure_session();
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['login_at'] = time();
    current_user(true);
}

/** True once the signed-in session is older than security.session_hours. */
function session_expired(): bool
{
    $hours = (float) (get_setting('security')['session_hours'] ?? 12);
    $loginAt = (int) ($_SESSION['login_at'] ?? 0);
    if ($loginAt === 0) {
        $_SESSION['login_at'] = time();
        return false;
    }
    return $hours > 0 && (time() - $loginAt) > $hours * 3600;
}

/**
 * Sign-in lockout: failed attempts for this email in the last lockout_minutes (15), counted from the audit log,
 * since the last successful sign-in or the last unlock by the Super Admin.
 */
function login_lock_status(string $email): array
{
    $security = get_setting('security');
    $maxAttempts = max(1, (int) ($security['max_login_attempts'] ?? 5));
    $lockMinutes = max(1, (int) ($security['lockout_minutes'] ?? 15));
    $recent = one("SELECT COUNT(*) AS n, MIN(created_at) AS first_at FROM audit_logs
                    WHERE action = 'auth.login_failed' AND LOWER(entity_key) = LOWER(?)
                      AND created_at > NOW() - INTERVAL ? MINUTE
                      AND created_at > GREATEST(
                          COALESCE((SELECT MAX(a.created_at) FROM audit_logs a JOIN users x ON x.user_id = a.actor_user_id
                                     WHERE a.action = 'auth.login' AND LOWER(x.email) = LOWER(?)), '1970-01-01'),
                          COALESCE((SELECT MAX(created_at) FROM audit_logs WHERE action = 'auth.unlocked' AND LOWER(entity_key) = LOWER(?)), '1970-01-01'))",
        [$email, $lockMinutes, $email, $email]);
    $failures = (int) $recent['n'];
    $left = $failures ? max(1, (int) ceil(($lockMinutes * 60 - (time() - strtotime($recent['first_at']))) / 60)) : 0;
    return ['locked' => $failures >= $maxAttempts, 'failures' => $failures, 'max' => $maxAttempts, 'minutes_left' => $left];
}

/** Super Admin lifts a sign-in lock early (recorded in the audit trail). */
function unlock_login(string $email): void
{
    if (!login_lock_status($email)['locked']) {
        fail('This account is not locked.');
    }
    audit('auth.unlocked', 'users', strtolower($email), ['by' => 'super_admin']);
}

/** One sign-in for every role. */
function authenticate(string $email, string $password): int
{
    $lock = login_lock_status($email);
    if ($lock['locked']) {
        $left = $lock['minutes_left'];
        audit('auth.login_locked', 'users', $email, ['attempts' => $lock['failures']], 'denied');
        fail(sprintf('Too many failed sign-in attempts. This account is locked for %d more minute%s.', $left, $left === 1 ? '' : 's'));
    }
    $u = one('SELECT u.*, r.code AS role FROM users u JOIN roles r ON r.role_id = u.role_id WHERE LOWER(u.email) = LOWER(?)', [$email]);
    if (!$u || !verify_password($password, $u['password_hash'])) {
        audit('auth.login_failed', 'users', $email, ['portal' => 'single'], 'failure');
        fail('Incorrect email or password.');
    }
    if ($u['status'] === 'deactivated') {
        fail('This account has been deactivated. Contact the system administrator.');
    }
    return (int) $u['user_id'];
}

function sign_out(): void
{
    start_secure_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

/** Change the signed-in account's email (sign-in name). Requires the current password. */
function change_email(string $newEmail, string $currentPassword): void
{
    $user = current_user();
    $newEmail = strtolower(trim($newEmail));
    if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
        fail('Enter a valid email address.');
    }
    $hash = scalar('SELECT password_hash FROM users WHERE user_id = ?', [$user['id']]);
    if (!$hash || !verify_password($currentPassword, $hash)) {
        audit('auth.email_change_failed', 'users', $user['id'], null, 'failure');
        fail('Your current password is incorrect.');
    }
    if (strcasecmp($newEmail, $user['email']) === 0) {
        fail('That is already your email address.');
    }
    if (email_exists($newEmail)) {
        fail('Another account already uses that email address.');
    }
    exec_sql('UPDATE users SET email = ?, updated_at = NOW() WHERE user_id = ?', [$newEmail, $user['id']]);
    audit('auth.email_changed', 'users', $user['id'], ['from' => $user['email'], 'to' => $newEmail]);
    current_user(true);
}

function password_min_length(): int
{
    return (int) (get_setting('security')['password_min_length'] ?? 8);
}

function hash_password(string $password): string
{
    return password_hash($password, PASSWORD_BCRYPT);
}

function email_exists(string $email): bool
{
    return (bool) one('SELECT 1 FROM users WHERE LOWER(email) = LOWER(?)', [$email]);
}

function create_user(string $roleCode, string $email, string $password, string $status = 'active'): int
{
    exec_sql('INSERT INTO users (role_id, email, password_hash, status) VALUES ((SELECT role_id FROM roles WHERE code = ?), ?, ?, ?)',
        [$roleCode, $email, hash_password($password), $status]);
    return last_id();
}

function upsert_customer_profile(int $userId, string $fullName, ?string $phone): void
{
    exec_sql('INSERT INTO customer_profiles (user_id, full_name, phone) VALUES (?, ?, ?)
              ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), phone = COALESCE(VALUES(phone), phone), updated_at = NOW()',
        [$userId, $fullName, $phone]);
}

function change_password(string $current, string $next, ?string $confirm = null): void
{
    $user = current_user();
    $hash = scalar('SELECT password_hash FROM users WHERE user_id = ?', [$user['id']]);
    if (!$hash || !verify_password($current, $hash)) {
        fail('Your current password is incorrect.');
    }
    if ($confirm !== null && $next !== $confirm) {
        fail('The new passwords do not match.');
    }
    if (mb_strlen($next) < password_min_length()) {
        fail('Use at least ' . password_min_length() . ' characters for your new password.');
    }
    if ($user['role'] === ROLE_SUPER_ADMIN && !(preg_match('/[A-Z]/', $next) && preg_match('/[a-z]/', $next) && preg_match('/\d/', $next) && preg_match('/[^A-Za-z0-9]/', $next))) {
        fail('Use upper- and lower-case letters, a number and a symbol in the new password.');
    }
    if (verify_password($next, $hash)) {
        fail('The new password must be different from the current one.');
    }
    exec_sql('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE user_id = ?', [hash_password($next), $user['id']]);
    audit('auth.password_changed', 'users', $user['id']);
}
