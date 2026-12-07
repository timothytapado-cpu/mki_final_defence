<?php
/** Customer and partner self-service: profile, addresses, notifications. Own records only. */

function register_retail(): int
{
    $fullName = require_text('full_name', 2, 'Full name', 160);
    $email = require_email();
    $phone = require_text('phone', 7, 'Mobile number', 32);
    $password = (string) ($_POST['password'] ?? '');
    if (mb_strlen($password) < password_min_length()) {
        fail('Password must be at least ' . password_min_length() . ' characters.');
    }
    require_password_confirmation();
    if (empty($_POST['agree'])) {
        fail('Please agree to the terms and privacy policy.');
    }
    if (email_exists($email)) {
        fail('An account with this email already exists.');
    }
    $userId = create_user(ROLE_B2C, $email, $password);
    upsert_customer_profile($userId, $fullName, $phone);
    return $userId;
}

function list_addresses(int $userId): array
{
    return q('SELECT * FROM customer_addresses WHERE user_id = ? AND is_active = 1 ORDER BY address_id', [$userId]);
}

function save_address(int $userId, int $addressId): void
{
    $label = mb_substr((string) input('label'), 0, 80) ?: null;
    $name = require_text('recipient_name', 2, 'Recipient name', 160);
    $phone = require_text('address_phone', 7, 'Phone number', 32);
    $text = require_text('address_text', 5, 'Address');
    if ($addressId > 0) {
        exec_sql('UPDATE customer_addresses SET label = ?, recipient_name = ?, phone = ?, address_text = ?, updated_at = NOW() WHERE address_id = ? AND user_id = ?',
            [$label, $name, $phone, $text, $addressId, $userId]);
    } else {
        exec_sql('INSERT INTO customer_addresses (user_id, label, recipient_name, phone, address_text) VALUES (?, ?, ?, ?, ?)', [$userId, $label, $name, $phone, $text]);
    }
}

function remove_address(int $userId, int $addressId): void
{
    exec_sql('UPDATE customer_addresses SET is_active = 0, updated_at = NOW() WHERE address_id = ? AND user_id = ?', [$addressId, $userId]);
}

function update_profile(array $user): void
{
    if ($user['role'] === ROLE_B2B) {
        $ship = trim((string) input('shipping_address'));
        exec_sql('UPDATE business_profiles SET contact_name = ?, phone = ?, business_address = ?, shipping_address = ?, updated_at = NOW() WHERE user_id = ?',
            [require_text('contact_name', 2, 'Contact person', 160), require_text('phone', 7, 'Phone number', 32), require_text('business_address', 5, 'Billing address'),
                $ship !== '' ? $ship : null, $user['id']]);
        audit('profile.updated', 'business_profiles', $user['id']);
    } else {
        $phone = (string) input('phone');
        upsert_customer_profile($user['id'], require_text('full_name', 2, 'Full name', 160), $phone !== '' ? $phone : null);
        audit('profile.updated', 'customer_profiles', $user['id']);
    }
}

function list_notifications(int $userId): array
{
    return q('SELECT * FROM notifications WHERE user_id = ? AND deleted_at IS NULL ORDER BY created_at DESC, notification_id DESC LIMIT 100', [$userId]);
}

function unread_notifications(int $userId): int
{
    return (int) scalar('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0 AND deleted_at IS NULL', [$userId]);
}

function mark_notifications_read(int $userId): void
{
    exec_sql('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$userId]);
}

/** Delete one of your own notifications. Returns false when it is not yours (or already gone). */
function delete_notification(int $userId, int $notificationId): bool
{
    return exec_sql('UPDATE notifications SET deleted_at = NOW() WHERE notification_id = ? AND user_id = ? AND deleted_at IS NULL', [$notificationId, $userId]) > 0; // soft delete
}

/** Delete your read notifications ('read') or all of them ('all'). Returns how many were deleted. */
function delete_notifications(int $userId, string $which): int
{
    if ($which === 'read') {
        return exec_sql('UPDATE notifications SET deleted_at = NOW() WHERE user_id = ? AND is_read = 1 AND deleted_at IS NULL', [$userId]);
    }
    if ($which === 'all') {
        return exec_sql('UPDATE notifications SET deleted_at = NOW() WHERE user_id = ? AND deleted_at IS NULL', [$userId]);
    }
    fail('Choose which notifications to delete.');
    return 0;
}

/** Notification links are stored portal-neutral ("order:12"); turn them into a URL for this user's portal. */
function notification_url(?string $link, string $portal): ?string
{
    if (!$link) {
        return null;
    }
    if (preg_match('/^order:(\d+)$/', $link, $m) || preg_match('#^/orders/(\d+)#', $link, $m)) {
        return app_url("modules/{$portal}/order-details.php", ['id' => $m[1]]);
    }
    if ($link === 'b2b:status' || $link === '/b2b/status') {
        return app_url('modules/b2b/status.php');
    }
    if ($link === 'b2b:index' || $link === '/b2b') {
        return app_url('modules/b2b/index.php');
    }
    return null;
}

function balances(int $userId): array
{
    $rows = own_open_balances($userId);
    $outstanding = 0.0;
    $overdue = 0;
    foreach ($rows as $r) {
        $outstanding += (float) $r['total'];
        if ($r['credit_due_on'] && strtotime($r['credit_due_on']) < strtotime(date('Y-m-d'))) {
            $overdue++;
        }
    }
    return ['rows' => $rows, 'outstanding' => $outstanding, 'overdue' => $overdue];
}

/** A customer's or partner's own spending per month (cancelled orders excluded). */
function monthly_spend(int $userId, int $months): array
{
    $from = date('Y-m-01', strtotime('-' . ($months - 1) . ' months', strtotime(date('Y-m-01'))));
    $rows = q("SELECT DATE_FORMAT(o.submitted_at, '%Y-%m') AS m, SUM(t.total) AS total FROM sales_orders o JOIN order_totals t ON t.order_id = o.order_id
                WHERE o.user_id = ? AND o.status <> 'cancelled' AND o.submitted_at >= ? GROUP BY m", [$userId, $from]);
    $by = array_column($rows, 'total', 'm');
    $out = [];
    for ($i = $months - 1; $i >= 0; $i--) {
        $ts = strtotime("-{$i} months", strtotime(date('Y-m-01')));
        $out[] = ['label' => date('M', $ts), 'Spend' => (float) ($by[date('Y-m', $ts)] ?? 0)];
    }
    return $out;
}

/** Products a partner orders most (for quick reordering). */
function frequent_offers(int $userId, string $channel, int $limit = 8): array
{
    $ids = array_column(q('SELECT soi.offer_id, SUM(soi.quantity) AS qty FROM sales_order_items soi JOIN sales_orders o ON o.order_id = soi.order_id
                            WHERE o.user_id = ? GROUP BY soi.offer_id ORDER BY qty DESC LIMIT ' . (int) $limit, [$userId]), 'offer_id');
    $out = [];
    foreach ($ids as $id) {
        if ($p = catalog_offer($channel, (int) $id)) {
            $out[] = $p;
        }
    }
    return $out;
}

/**
 * Forgot password. Says when no account uses the email (Tim, 2026-12-07) so nobody waits for a reset that never comes.
 * That reveals which emails are registered, so one computer (IP address) gets 5 tries per 15 minutes and every try is audited.
 */
const RESET_TRIES = 5;
const RESET_WINDOW_MIN = 15;

function request_password_reset(string $emailInput, string $ip): string
{
    $tries = (int) scalar("SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'auth.password_reset%' AND ip_address <=> ?
                            AND created_at >= NOW() - INTERVAL " . RESET_WINDOW_MIN . ' MINUTE', [$ip]);
    if ($tries >= RESET_TRIES) {
        fail('Too many password requests from this computer. Please wait ' . RESET_WINDOW_MIN . ' minutes and try again.');
    }
    $email = strtolower(trim($emailInput));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fail('Enter a valid email address.');
    }
    $user = one('SELECT user_id, status FROM users WHERE email = ?', [$email]);
    if (!$user) {
        audit('auth.password_reset_unknown_email', 'users', $email, null, 'failure', true);
        fail('No account uses ' . $email . '. Check the spelling, or create a new account below.');
    }
    if ($user['status'] === 'pending') {
        audit('auth.password_reset_requested', 'users', $user['user_id'], ['status' => 'pending'], 'denied', true);
        fail('This business account is still waiting for approval, so its password cannot be reset yet. You will get an email once it is approved.');
    }
    if (in_array($user['status'], ['rejected', 'deactivated'], true)) {
        audit('auth.password_reset_requested', 'users', $user['user_id'], ['status' => $user['status']], 'denied', true);
        fail('This account is ' . $user['status'] . '. Please contact Metro Kitchen Innovations to reactivate it.');
    }
    audit('auth.password_reset_requested', 'users', $user['user_id'], null, 'success', true);
    return 'Request sent for ' . $email . '. The system administrator will contact you to reset the password.';
}
