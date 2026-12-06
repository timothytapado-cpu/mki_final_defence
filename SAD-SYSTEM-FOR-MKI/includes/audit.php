<?php
/** Governance: append-only audit trail, notifications and system settings. */

/** Every status change, verification, override and denial writes an audit_logs row with the acting role. */
function audit(string $action, ?string $entityName = null, $entityKey = null, $changes = null, string $outcome = 'success', bool $asSystem = false): void
{
    $u = ($asSystem || !empty($GLOBALS['audit_as_system'])) ? null : current_user();
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $row = [$u['id'] ?? null, $u['role_id'] ?? null, $u ? 'user' : 'system', $action, $entityName,
        $entityKey !== null ? (string) $entityKey : null, $outcome,
        $changes !== null ? json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null, $ip];
    // Denials and failures must survive the rollback of the action that caused them.
    if ($outcome !== 'success' && get_pdo_connection()->inTransaction()) {
        $GLOBALS['pending_audits'][] = $row;
        return;
    }
    write_audit_row($row);
}

function write_audit_row(array $row): void
{
    exec_sql(
        'INSERT INTO audit_logs (actor_user_id, acting_role_id, actor_type, action, entity_name, entity_key, outcome, changes, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        $row
    );
}

function flush_pending_audits(): void
{
    $rows = $GLOBALS['pending_audits'] ?? [];
    $GLOBALS['pending_audits'] = [];
    foreach ($rows as $row) {
        write_audit_row($row);
    }
}

function notify(int $userId, string $title, string $body, ?string $link = null): void
{
    exec_sql('INSERT INTO notifications (user_id, title, body, link) VALUES (?, ?, ?, ?)', [$userId, $title, $body, $link]);
}

function get_setting(string $key): array
{
    static $cache = [];
    if (!array_key_exists($key, $cache)) {
        $v = scalar('SELECT setting_value FROM system_settings WHERE setting_key = ?', [$key]);
        $cache[$key] = $v ? (json_decode($v, true) ?: []) : [];
    }
    return $cache[$key];
}

function vat_rate(): float
{
    return (float) (get_setting('vat')['rate'] ?? 0.12);
}

/**
 * Whether catalog prices already include VAT. Business (B2B) prices never do. Retail (B2C) follows the
 * VAT setting; the Top Tokyo Grocers store shows prices before tax and adds VAT at checkout, so it is off by default.
 */
function prices_include_vat(string $channel): bool
{
    return $channel === 'B2C' && !empty(get_setting('vat')['retail_prices_include_vat']);
}

/** Short price note for a channel, e.g. "VAT included" or "+ 12% VAT at checkout". */
function vat_note(string $channel): string
{
    return prices_include_vat($channel) ? 'VAT included' : '+ ' . num(vat_rate() * 100) . '% VAT at checkout';
}

/** Order rules: payment window, delivery attempts, free-delivery threshold (B2C). */
function order_settings(): array
{
    return get_setting('orders') + ['payment_window_hours' => 24, 'max_delivery_attempts' => 3, 'free_delivery_threshold' => 1500];
}

/** Flat fee per channel; B2C orders whose subtotal reaches the free-delivery threshold ship free. */
function delivery_fee(string $channel, ?float $subtotal = null): float
{
    $threshold = (float) (order_settings()['free_delivery_threshold'] ?? 0);
    if ($channel === 'B2C' && $subtotal !== null && $threshold > 0 && $subtotal >= $threshold) {
        return 0.0;
    }
    return (float) (get_setting('delivery_fee')[$channel] ?? 0);
}

/** Validates and saves one settings group (Super Admin). Changes are audited with before and after values. */
function update_setting(string $key, array $in): void
{
    $before = get_setting($key);
    switch ($key) {
        case 'general':
            $value = [
                'company_name' => require_text('company_name', 2, 'Company name', 200),
                'support_email' => require_email('support_email'),
                'support_phone' => require_text('support_phone', 5, 'Support phone', 40),
                'maintenance_mode' => !empty($in['maintenance_mode']),
            ];
            break;
        case 'vat':
            $rate = input_float('rate_percent');
            if ($rate === null || $rate < 0 || $rate > 50) {
                fail('VAT rate must be between 0 and 50%.');
            }
            $value = ['rate' => round($rate / 100, 4), 'retail_prices_include_vat' => !empty($in['retail_prices_include_vat']),
                'tin' => require_text('tin', 5, 'TIN', 30)];
            break;
        case 'payment_accounts':
            $value = [];
            foreach (payment_accounts() as $code => $a) {
                $num = preg_replace('/[^0-9]/', '', (string) input("{$code}_account_number"));
                if (strlen($num) < 8 || strlen($num) > 19) {
                    fail($a['label'] . ': enter an account number of 8 to 19 digits.');
                }
                $value[$code] = ['account_name' => require_text("{$code}_account_name", 2, $a['label'] . ' account name', 60), 'account_number' => $num];
                if ($code === 'BANK_TRANSFER') {
                    $value[$code]['label'] = require_text("{$code}_label", 2, 'Bank name', 30);
                    $bic = strtoupper(trim((string) input("{$code}_bank_code")));
                    if (!preg_match('/^[A-Z0-9]{8}([A-Z0-9]{3})?$/', $bic)) {
                        fail('Enter the bank code (SWIFT/BIC) with 8 or 11 letters and numbers.');
                    }
                    $value[$code]['bank_code'] = $bic;
                }
            }
            break;
        case 'delivery_fee':
            $b2c = input_float('B2C');
            $b2b = input_float('B2B');
            if ($b2c === null || $b2b === null || $b2c < 0 || $b2b < 0) {
                fail('Delivery fees must be zero or more.');
            }
            $value = ['B2C' => $b2c, 'B2B' => $b2b];
            break;
        case 'security':
            $min = input_int('password_min_length');
            $hours = input_int('session_hours');
            $attempts = input_int('max_login_attempts');
            if ($min < 8 || $min > 64) {
                fail('Minimum password length must be between 8 and 64.');
            }
            if ($hours < 1 || $hours > 72) {
                fail('Session length must be between 1 and 72 hours.');
            }
            if ($attempts < 3 || $attempts > 20) {
                fail('Login attempts must be between 3 and 20.');
            }
            $value = ['password_min_length' => $min, 'session_hours' => $hours, 'max_login_attempts' => $attempts];
            break;
        case 'orders':
            $window = input_int('payment_window_hours');
            $attempts = input_int('max_delivery_attempts');
            $free = input_float('free_delivery_threshold');
            if ($window < 1 || $window > 168) {
                fail('Payment window must be between 1 and 168 hours.');
            }
            if ($attempts < 1 || $attempts > 10) {
                fail('Delivery attempts must be between 1 and 10.');
            }
            if ($free === null || $free < 0) {
                fail('Free-delivery threshold must be zero (off) or more.');
            }
            $value = ['payment_window_hours' => $window, 'max_delivery_attempts' => $attempts, 'free_delivery_threshold' => $free];
            break;
        default:
            fail('Unknown setting.');
    }
    exec_sql('INSERT INTO system_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)
              ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by), updated_at = NOW()',
        [$key, json_encode($value), current_user()['id']]);
    audit('settings.updated', 'system_settings', $key, ['before' => $before, 'after' => $value]);
}

/** Next document number like RT-2026-0007, based on how many exist with that prefix this year. */
function next_number(string $table, string $column, string $prefix): string
{
    $year = date('Y');
    $n = (int) scalar("SELECT COUNT(*) FROM {$table} WHERE {$column} LIKE ?", ["{$prefix}-{$year}-%"]);
    do {
        $n++;
        $candidate = sprintf('%s-%s-%04d', $prefix, $year, $n);
    } while (scalar("SELECT 1 FROM {$table} WHERE {$column} = ?", [$candidate]));
    return $candidate;
}
