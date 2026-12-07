<?php

require_once dirname(__DIR__) . '/config/config.php';

// PHP 7.4 compatibility (older XAMPP builds).
if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        return strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}

/** Escape for HTML output. */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** URL inside the app. Path segments are encoded, so folders with spaces work. */
function app_url(string $path = '', array $query = []): string
{
    $path = ltrim($path, '/');
    $base = implode('/', array_map('rawurlencode', explode('/', APP_BASE_URL)));
    $url = $base . '/' . implode('/', array_map('rawurlencode', $path === '' ? [] : explode('/', $path)));
    $query = array_filter($query, fn ($v) => $v !== null && $v !== '');
    return $query ? $url . '?' . http_build_query($query) : $url;
}

function asset(string $path): string
{
    $file = APP_ROOT . '/assets/' . ltrim($path, '/');
    $v = is_file($file) ? filemtime($file) : 0;
    return app_url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

/** Product image: demo data stores "/products/x.png"; files live in assets/images/products. */
/**
 * Product photo URL. Photos are stored as their Top Tokyo Grocers (Shopify CDN) address.
 * If tools/download_product_images.php has saved a local copy in assets/images/products/,
 * the local copy is used, so the store also works offline.
 */
function product_image(?string $url): ?string
{
    if (!$url) {
        return null;
    }
    $file = basename((string) parse_url($url, PHP_URL_PATH));
    if ($file !== '' && is_file(APP_ROOT . '/assets/images/products/' . $file)) {
        return app_url('assets/images/products/' . rawurlencode($file));
    }
    return preg_match('#^https?://#i', $url) ? $url : null;
}

/** Days from today until an expiration date (negative = already expired). */
function days_to_expiry(?string $date): ?int
{
    if (!$date) {
        return null;
    }
    return (int) floor((strtotime(substr($date, 0, 10)) - strtotime(date('Y-m-d'))) / 86400);
}

/** Expiration date as a colored badge: red when expired, amber within 60 days. */
function expiry_badge(?string $date): string
{
    $days = days_to_expiry($date);
    if ($days === null) {
        return '<span class="muted">—</span>';
    }
    if ($days < 0) {
        return badge('Expired ' . fmt_date($date), 'red');
    }
    if ($days <= 60) {
        return badge('Expires ' . fmt_date($date) . ' (' . $days . ' day' . ($days === 1 ? '' : 's') . ')', 'amber');
    }
    return badge('Expires ' . fmt_date($date), 'slate');
}

/** Multi-line product description, escaped, with line breaks kept. */
function description_html(?string $text, string $fallback = ''): string
{
    return nl2br(e(($text ?? '') !== '' ? $text : $fallback));
}

function redirect_to(string $path, array $query = []): void
{
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : app_url($path, $query)), true, 303);
    exit;
}

/** Redirect back to the current page (after a POST). */
function redirect_self(?array $query = null): void
{
    $uri = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
    $q = $query ?? $_GET;
    unset($q['open']); // a dialog opened by a link (e.g. Restock) stays closed after it saves
    header('Location: ' . $uri . ($q ? '?' . http_build_query($q) : ''), true, 303);
    exit;
}

// ---------------------------------------------------------------------
// Request input
// ---------------------------------------------------------------------
function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $key, $default = '')
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

/** Typed numbers may carry thousands commas and a peso sign ("₱1,500.00"); strip them before reading the value. */
function clean_number($v): string
{
    return str_replace([',', '₱', ' ', "\u{00A0}"], '', trim((string) $v));
}

function input_int(string $key, int $default = 0): int
{
    $v = clean_number(input($key, ''));
    return is_numeric($v) ? (int) $v : $default;
}

function input_float(string $key, ?float $default = null): ?float
{
    $v = clean_number(input($key, ''));
    return is_numeric($v) ? (float) $v : $default;
}

/** Thrown for user-facing validation / business-rule errors. */
class AppError extends RuntimeException
{
}

function fail(string $message): void
{
    throw new AppError($message);
}

/** The password typed twice must match (registration, new passwords). */
function require_password_confirmation(string $field = 'password', string $confirmField = 'password_confirm'): string
{
    $p = (string) ($_POST[$field] ?? '');
    if (!array_key_exists($confirmField, $_POST) || (string) $_POST[$confirmField] === '') {
        fail('Type the password again in "Confirm password".');
    }
    if ($p !== (string) $_POST[$confirmField]) {
        fail('The passwords do not match. Type the same password in both boxes.');
    }
    return $p;
}

function require_text(string $key, int $min, string $label, int $max = 2000): string
{
    $v = (string) input($key, '');
    if (mb_strlen($v) < $min) {
        fail($min <= 1 ? "Enter {$label}." : "{$label} must be at least {$min} characters.");
    }
    if (mb_strlen($v) > $max) {
        fail("{$label} is too long.");
    }
    return $v;
}

function require_email(string $key = 'email'): string
{
    $v = strtolower((string) input($key, ''));
    if (!filter_var($v, FILTER_VALIDATE_EMAIL)) {
        fail('Enter a valid email address.');
    }
    return $v;
}

// ---------------------------------------------------------------------
// Flash messages and CSRF
// ---------------------------------------------------------------------
function flash(string $message, string $tone = 'ok'): void
{
    start_secure_session();
    $_SESSION['flash'][] = ['message' => $message, 'tone' => $tone];
}

function take_flashes(): array
{
    start_secure_session();
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = (string) ($_POST['_csrf'] ?? '');
    if (!hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        fail('Your session expired. Please try again.');
    }
}

/**
 * Standard POST handling for a page: checks CSRF, runs the action, shows a flash message and redirects
 * (Post/Redirect/Get). Validation errors are shown on the same page with the form values kept.
 */
function handle_post(callable $action): void
{
    if (!is_post()) {
        return;
    }
    try {
        verify_csrf();
        $result = tx($action);
        if (is_string($result) && $result !== '') {
            flash($result);
        }
        if (is_array($result) && isset($result['location'])) {
            // Same-site path to go back to (e.g. the page the shopper added an item from).
            if (!empty($result['message'])) {
                flash($result['message']);
            }
            header('Location: ' . $result['location'], true, 303);
            exit;
        }
        if (is_array($result) && isset($result['redirect'])) {
            if (!empty($result['message'])) {
                flash($result['message']);
            }
            redirect_to($result['redirect'], $result['query'] ?? []);
        }
        redirect_self();
    } catch (AppError $e) {
        $GLOBALS['form_error'] = $e->getMessage();
    }
}

function form_error(): ?string
{
    return $GLOBALS['form_error'] ?? null;
}

/** Previous value of a field after a failed POST. */
function old(string $key, $default = '')
{
    return is_post() ? ($_POST[$key] ?? $default) : $default;
}

// ---------------------------------------------------------------------
// Formatting
// ---------------------------------------------------------------------
function money($n): string
{
    return '₱' . number_format((float) ($n ?? 0), 2);
}

function money0($n): string
{
    return '₱' . number_format((float) ($n ?? 0), 0);
}

function money_short($n): string
{
    $n = (float) $n;
    if (abs($n) >= 1e6) {
        return '₱' . number_format($n / 1e6, 1) . 'M';
    }
    if (abs($n) >= 1e3) {
        return '₱' . number_format($n / 1e3, 0) . 'k';
    }
    return '₱' . number_format($n, 0);
}

function num($n, int $decimals = 0): string
{
    $n = (float) ($n ?? 0);
    $s = number_format($n, $decimals);
    if ($decimals > 0 && strpos($s, '.') !== false) {
        $s = rtrim(rtrim($s, '0'), '.');
    }
    return $s;
}

/** Quantity: whole numbers without decimals, fractions with up to 3. */
function qty($n): string
{
    return num($n, 3);
}

function fmt_date(?string $s): string
{
    return $s ? date('M d, Y', strtotime($s)) : '—';
}

function fmt_datetime(?string $s): string
{
    return $s ? date('M d, Y h:i A', strtotime($s)) : '—';
}

function fmt_short(?string $s): string
{
    return $s ? date('M d, H:i', strtotime($s)) : '—';
}

function pct_change($current, $previous): float
{
    $previous = (float) $previous;
    return $previous ? (((float) $current - $previous) / $previous) * 100 : 0.0;
}

function label_for(string $code): string
{
    return ucfirst(str_replace('_', ' ', strtolower($code)));
}

function initials(string $s): string
{
    $words = preg_split('/\s+/', trim($s)) ?: [];
    $out = '';
    foreach (array_slice($words, 0, 2) as $w) {
        $out .= mb_strtoupper(mb_substr($w, 0, 1));
    }
    return $out;
}

/** Current page path relative to the app root, e.g. "modules/b2c/orders.php". */
function current_path(): string
{
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    return ltrim(substr($script, strlen(APP_BASE_URL)), '/');
}
