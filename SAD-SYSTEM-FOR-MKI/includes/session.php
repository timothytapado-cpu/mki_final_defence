<?php

require_once dirname(__DIR__) . '/config/config.php';

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    if (headers_sent($file, $line)) {
        throw new RuntimeException(sprintf('Cannot start a session after output began in %s:%d.', $file, $line));
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    // Sessions last security.session_hours (Admin > Settings); the sign-in time is also checked in current_user().
    $hours = 12;
    if (function_exists('get_setting')) {
        try {
            $hours = max(1, (int) (get_setting('security')['session_hours'] ?? 12));
        } catch (Throwable $e) {
            $hours = 12;
        }
    }
    ini_set('session.gc_maxlifetime', (string) ($hours * 3600));

    session_name('MKI_SESSION');
    session_set_cookie_params([
        'lifetime' => $hours * 3600,
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if (!session_start()) {
        throw new RuntimeException('Unable to start the session.');
    }
}
