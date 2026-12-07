<?php

if (!defined('APP_ROOT')) {
    http_response_code(404);
    exit;
}

/*
 * MySQL connection (XAMPP defaults: host 127.0.0.1, port 3306, user root, no password).
 * Override with environment variables DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS,
 * or by defining the same constants in config/local.php.
 */
function db_config(): array
{
    $get = function (string $key, string $default): string {
        if (defined($key)) {
            return (string) constant($key);
        }
        $v = getenv($key);
        return ($v === false || $v === '') ? $default : $v;
    };
    return [
        'host' => $get('DB_HOST', '127.0.0.1'),
        'port' => $get('DB_PORT', '3306'),
        'name' => preg_replace('/[^A-Za-z0-9_]/', '', $get('DB_NAME', 'metro_kitchen_db')),
        'user' => $get('DB_USER', 'root'),
        'pass' => defined('DB_PASS') ? (string) DB_PASS : (getenv('DB_PASS') === false ? '' : (string) getenv('DB_PASS')),
    ];
}

function get_pdo_connection(): PDO
{
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $c = db_config();
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ];
    try {
        $server = new PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $c['host'], $c['port']), $c['user'], $c['pass'], $options);
    } catch (PDOException $e) {
        show_setup_error(
            'Cannot connect to MySQL',
            'Open the XAMPP Control Panel and click <b>Start</b> next to <b>MySQL</b>, then reload this page.',
            $e->getMessage()
        );
    }
    $server->exec("SET time_zone = '+08:00'");
    $server->exec("CREATE DATABASE IF NOT EXISTS `{$c['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $server->exec("USE `{$c['name']}`");

    // First run: build the database. A lock makes other tabs wait instead of building it at the same time
    // (two builds at once used to clash and leave pages loading forever).
    if (!is_installed($server)) {
        $server->query("SELECT GET_LOCK('mki_install', 300)")->fetchColumn();
        try {
            if (!is_installed($server)) {
                install_database($server);
            }
        } finally {
            $server->query("SELECT RELEASE_LOCK('mki_install')")->fetchColumn();
        }
    }

    upgrade_database($server);

    $connection = $server;
    return $connection;
}

/** Small in-place upgrades so an existing database picks up new columns and settings without a reset. */
function upgrade_database(PDO $pdo): void
{
    $has = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE()
                          AND table_name = 'business_profiles' AND column_name = 'credit_limit'")->fetchColumn();
    if (!(int) $has) {
        $pdo->exec('ALTER TABLE business_profiles ADD COLUMN credit_limit DECIMAL(15,2) NULL');
    }
    // Soft delete everywhere (Tim, 2026-12-07): the last four places that removed rows now only mark them.
    $col = function (string $table, string $column) use ($pdo): bool {
        $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
        $st->execute([$table, $column]);
        return (int) $st->fetchColumn() > 0;
    };
    foreach ([['notifications', 'deleted_at', 'DATETIME NULL'], ['role_permissions', 'revoked_at', 'DATETIME NULL'],
              ['user_permissions', 'revoked_at', 'DATETIME NULL'], ['cart_items', 'removed_at', 'DATETIME NULL'],
              ['cart_items', 'removal_reason', 'VARCHAR(16) NULL']] as [$t, $c, $def]) {
        if (!$col($t, $c)) {
            $pdo->exec("ALTER TABLE {$t} ADD COLUMN {$c} {$def}");
        }
    }
    // A removed cart line is kept, so the same product can be in a cart more than once over time: swap the unique key for a plain one.
    $uniq = $pdo->query("SELECT DISTINCT index_name FROM information_schema.statistics WHERE table_schema = DATABASE()
                           AND table_name = 'cart_items' AND non_unique = 0 AND index_name <> 'PRIMARY'")->fetchAll(PDO::FETCH_COLUMN);
    if ($uniq) {
        $pdo->exec('ALTER TABLE cart_items ADD KEY cart_items_active (cart_id, offer_id, removed_at)');
        foreach ($uniq as $ix) {
            $pdo->exec('ALTER TABLE cart_items DROP INDEX `' . str_replace('`', '', $ix) . '`');
        }
    }
    // Raw materials were removed from the system (Tim, 2026-12-07): drop their ledger from older databases.
    $pdo->exec('DROP TRIGGER IF EXISTS raw_inventory_ledger');
    $pdo->exec('DROP TABLE IF EXISTS raw_material_inventory');
    $pdo->exec("UPDATE permissions SET description = 'View finished-product inventory' WHERE code = 'inventory.view'");
    $pdo->exec("INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES
        ('orders', '{\"payment_window_hours\": 24, \"max_delivery_attempts\": 3, \"free_delivery_threshold\": 999}')");
    // Higher B2B credit limits (Tim, 2026-12-07): PHP 150,000 for Sakura Kitchen, PHP 100,000 for other partners still on
    // the old PHP 50,000 default. Applied once; limits the Super Admin set to other values are left alone.
    if ($pdo->exec("INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES ('upgrade_credit_limit_2026_12', '{\"applied\": true}')")) {
        $pdo->exec("UPDATE business_profiles SET credit_limit = CASE WHEN business_name = 'Sakura Kitchen' THEN 150000 ELSE 100000 END WHERE credit_limit = 50000");
    }
    // GCash and Maya for business partners too (Tim, 2026-12-07): same e-payments as retail, plus cheque.
    $pdo->exec("UPDATE payment_methods SET channel = 'BOTH' WHERE code IN ('GCASH', 'MAYA') AND channel = 'B2C'");
    // Simulated e-wallet (scan the payment QR with a phone).
    $pdo->exec("CREATE TABLE IF NOT EXISTS wallet_simulations (
        sim_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, bill_ref VARCHAR(40) NOT NULL, method_code VARCHAR(40) NOT NULL,
        amount DECIMAL(15,2) NOT NULL, reference VARCHAR(30) NOT NULL UNIQUE, payment_id BIGINT NULL,
        paid_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_wallet_bill (bill_ref, method_code, amount),
        FOREIGN KEY (payment_id) REFERENCES payments(payment_id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Lower delivery fee (Tim, 2026-12-07): PHP 49, free from PHP 999. Applied once, and only where the old
    // defaults (PHP 80 / PHP 1,500) were never changed by the Super Admin.
    if ($pdo->exec("INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES ('upgrade_delivery_fee_2026_12', '{\"applied\": true}')")) {
        $fee = json_decode((string) $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key = 'delivery_fee'")->fetchColumn(), true);
        if (is_array($fee) && (float) ($fee['B2C'] ?? 0) === 80.0) {
            $fee['B2C'] = 49;
            $pdo->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = 'delivery_fee'")->execute([json_encode($fee)]);
        }
        $ord = json_decode((string) $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key = 'orders'")->fetchColumn(), true);
        if (is_array($ord) && (float) ($ord['free_delivery_threshold'] ?? 0) === 1500.0) {
            $ord['free_delivery_threshold'] = 999;
            $pdo->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = 'orders'")->execute([json_encode($ord)]);
        }
    }
}

/** The database is ready once setup has finished: the triggers are the last thing it adds. */
function is_installed(PDO $pdo): bool
{
    return (int) $pdo->query('SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = DATABASE()')->fetchColumn() > 0;
}

/** First run: create the tables, load the demo data, move the demo dates up to today, add the triggers. */
function install_database(PDO $pdo): void
{
    @set_time_limit(600);
    $dir = APP_ROOT . '/database';
    try {
        run_sql_file($pdo, $dir . '/metro_kitchen_db.sql');
        $demo = $dir . '/demo_data.sql';
        if (is_file($demo)) {
            run_sql_file($pdo, $demo);
            shift_demo_dates($pdo, $demo);
        }
        run_sql_file($pdo, $dir . '/triggers.sql');
    } catch (Throwable $e) {
        // Leave no half-built database behind: the next page load starts over.
        $name = db_config()['name'];
        $pdo->exec("DROP DATABASE IF EXISTS `{$name}`");
        show_setup_error('Database setup failed', 'Reload the page to try again. If it keeps failing, drop the database in phpMyAdmin and reload.', $e->getMessage());
    }
}

/** Runs a .sql file statement by statement. Understands DELIMITER lines (as phpMyAdmin does). */
function run_sql_file(PDO $pdo, string $path): void
{
    $delimiter = ';';
    $buffer = '';
    $handle = fopen($path, 'rb');
    if ($handle === false) {
        throw new RuntimeException("Cannot read {$path}");
    }
    while (($line = fgets($handle)) !== false) {
        $trim = trim($line);
        if ($buffer === '' && ($trim === '' || strpos($trim, '--') === 0)) {
            continue;
        }
        if (preg_match('/^DELIMITER\s+(\S+)/i', $trim, $m)) {
            $delimiter = $m[1];
            continue;
        }
        $buffer .= $line;
        if (substr(rtrim($buffer), -strlen($delimiter)) === $delimiter) {
            $statement = substr(rtrim($buffer), 0, -strlen($delimiter));
            if (trim($statement) !== '') {
                $pdo->exec($statement);
            }
            $buffer = '';
        }
    }
    fclose($handle);
    if (trim($buffer) !== '') {
        $pdo->exec($buffer);
    }
}

/**
 * The demo data was captured on a fixed day. Move every date forward by the number of days since then,
 * so "today", "this month" and the recent-orders queues look live on the day you run the demo.
 */
function shift_demo_dates(PDO $pdo, string $demoFile): void
{
    $head = (string) file_get_contents($demoFile, false, null, 0, 600);
    if (!preg_match('/snapshot_time: (\d{4}-\d\d-\d\d)/', $head, $m)) {
        return;
    }
    $days = (int) floor((strtotime(date('Y-m-d')) - strtotime($m[1])) / 86400);
    if ($days <= 0) {
        return;
    }
    $cols = $pdo->query("SELECT table_name AS t, column_name AS c FROM information_schema.columns
                          WHERE table_schema = DATABASE() AND data_type IN ('datetime','date')
                            AND table_name IN (SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE')")->fetchAll();
    foreach ($cols as $col) {
        $pdo->exec("UPDATE `{$col['t']}` SET `{$col['c']}` = `{$col['c']}` + INTERVAL {$days} DAY WHERE `{$col['c']}` IS NOT NULL");
    }
}

function show_setup_error(string $title, string $help, string $detail): void
{
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>' . htmlspecialchars($title) . '</title>'
        . '<div style="font-family:system-ui,sans-serif;max-width:640px;margin:80px auto;padding:24px;border:1px solid #e2e8f0;border-radius:12px">'
        . '<h1 style="color:#c8102e;font-size:22px">' . htmlspecialchars($title) . '</h1><p>' . $help . '</p>'
        . '<pre style="white-space:pre-wrap;background:#f8fafc;padding:12px;border-radius:8px;font-size:12px">' . htmlspecialchars($detail) . '</pre></div>';
    exit;
}

// ---------------------------------------------------------------------
// Query helpers. Always parameterized (prepared statements).
// ---------------------------------------------------------------------

/** All rows. */
function q(string $sql, array $params = []): array
{
    $st = get_pdo_connection()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** First row or null. */
function one(string $sql, array $params = []): ?array
{
    $st = get_pdo_connection()->prepare($sql);
    $st->execute($params);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

/** First column of the first row. */
function scalar(string $sql, array $params = [])
{
    $st = get_pdo_connection()->prepare($sql);
    $st->execute($params);
    $v = $st->fetchColumn();
    return $v === false ? null : $v;
}

/** INSERT / UPDATE / DELETE. Returns affected rows. */
function exec_sql(string $sql, array $params = []): int
{
    $st = get_pdo_connection()->prepare($sql);
    $st->execute($params);
    return $st->rowCount();
}

function last_id(): int
{
    return (int) get_pdo_connection()->lastInsertId();
}

/** Run $fn inside a transaction (nested calls join the outer one). */
function tx(callable $fn)
{
    $pdo = get_pdo_connection();
    if ($pdo->inTransaction()) {
        return $fn();
    }
    $pdo->beginTransaction();
    try {
        $result = $fn();
        $pdo->commit();
        if (function_exists('flush_pending_audits')) {
            flush_pending_audits();
        }
        return $result;
    } catch (Throwable $e) {
        $pdo->rollBack();
        if (function_exists('flush_pending_audits')) {
            flush_pending_audits();
        }
        throw $e;
    }
}

/** Builds "?, ?, ?" for an IN (...) list. */
function in_list(array $values): string
{
    return implode(',', array_fill(0, max(1, count($values)), '?'));
}
