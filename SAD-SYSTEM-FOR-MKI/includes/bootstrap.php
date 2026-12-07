<?php
/**
 * Loaded at the top of every page: configuration, database, session, sign-in, permissions,
 * the service layer (business rules) and the presentation helpers.
 *
 * Layers: pages (modules/*, root pages) -> services (includes/services) -> database (config/database.php)
 */

require_once dirname(__DIR__) . '/config/config.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/audit.php';

foreach (['storage', 'catalog', 'cart', 'orders', 'payments', 'gateway', 'inventory', 'partners', 'accounts', 'admin', 'reporting', 'qrpay', 'wallet'] as $service) {
    require_once __DIR__ . '/services/' . $service . '.php';
}

require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/charts.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/shop.php';
require_once __DIR__ . '/partner_views.php';
require_once __DIR__ . '/staff_views.php';

start_secure_session();
run_order_housekeeping();
