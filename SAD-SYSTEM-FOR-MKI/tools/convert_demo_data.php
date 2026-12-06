<?php
/**
 * Developer tool (not needed to run the app).
 * Converts the benchmark system's PostgreSQL demo-data snapshot (demo-data.sql.gz from the
 * Node/PostgreSQL version) into MySQL INSERT statements: database/demo_data.sql.
 *
 * Usage: php tools/convert_demo_data.php path/to/demo-data.sql.gz
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$source = $argv[1] ?? '';
if ($source === '' || !is_file($source)) {
    fwrite(STDERR, "Usage: php tools/convert_demo_data.php demo-data.sql.gz\n");
    exit(1);
}

$sql = gzdecode((string) file_get_contents($source));
$lines = explode("\n", $sql);
$manila = new DateTimeZone('Asia/Manila');
$utc = new DateTimeZone('UTC');

$tables = [];   // table => list of row strings
$current = null;
$latest = null; // latest timestamp in the snapshot (the "snapshot time")

foreach ($lines as $line) {
    if (preg_match('/^INSERT INTO mki\.(\w+) VALUES$/', $line, $m)) {
        $current = $m[1];
        $tables[$current] = $tables[$current] ?? [];
        continue;
    }
    if ($current === null) {
        continue;
    }
    if (!preg_match('/^\t\((.*)\)([,;])$/', $line, $m)) {
        $current = null;
        continue;
    }
    // Timestamps: '2025-01-06 11:12:58.601+00' (UTC) -> '2025-01-06 19:12:58' (Manila local time)
    $row = preg_replace_callback(
        "/'(\\d{4}-\\d\\d-\\d\\d \\d\\d:\\d\\d:\\d\\d)(?:\\.\\d+)?\\+00'/",
        function (array $t) use ($utc, $manila, &$latest) {
            $d = new DateTime($t[1], $utc);
            $d->setTimezone($manila);
            $s = $d->format('Y-m-d H:i:s');
            if ($latest === null || $s > $latest) {
                $latest = $s;
            }
            return "'" . $s . "'";
        },
        $m[1]
    );
    $tables[$current][] = '(' . $row . ')';
    if ($m[2] === ';') {
        $current = null;
    }
}

// Insert parents before children.
$order = [
    'roles', 'permissions', 'users', 'role_permissions', 'user_permissions',
    'customer_profiles', 'customer_addresses', 'business_profiles', 'business_applications', 'business_documents', 'business_payment_terms',
    'item_categories', 'units_of_measure', 'items', 'item_variants', 'variant_attributes', 'variant_attribute_values',
    'item_variant_attribute_values', 'item_selling_units', 'catalog_offers',
    'finished_product_inventory', 'raw_material_inventory',
    'carts', 'cart_items', 'sales_orders', 'sales_order_items', 'stock_movements', 'order_status_history',
    'cancellation_requests', 'order_fulfillments', 'fulfillment_attempts',
    'payment_methods', 'payments', 'gateway_transactions', 'gateway_events', 'payment_status_history',
    'receipts', 'invoices', 'refunds', 'audit_logs', 'system_settings', 'notifications',
];
$missing = array_diff(array_keys($tables), $order);
if ($missing) {
    fwrite(STDERR, 'Unknown tables: ' . implode(', ', $missing) . "\n");
    exit(1);
}

$out = "-- MKI demo data (converted from the benchmark PostgreSQL snapshot).\n";
$out .= "-- Import AFTER database/metro_kitchen_db.sql. Timestamps are Asia/Manila local time.\n";
$out .= "-- snapshot_time: {$latest}\n";
$out .= "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n";
$rows = 0;
foreach ($order as $table) {
    if (empty($tables[$table])) {
        continue;
    }
    foreach (array_chunk($tables[$table], 250) as $chunk) {
        $out .= "INSERT INTO {$table} VALUES\n" . implode(",\n", $chunk) . ";\n";
        $rows += count($chunk);
    }
}
$out .= "SET FOREIGN_KEY_CHECKS = 1;\n";

$target = dirname(__DIR__) . '/database/demo_data.sql';
file_put_contents($target, $out);
echo "Wrote {$rows} rows to {$target} (snapshot time {$latest})\n";
