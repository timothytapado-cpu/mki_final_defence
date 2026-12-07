<?php
/** Page chrome: public pages, the Top Tokyo Grocers storefront (B2C) and the sidebar workspaces (B2B and departments). */

const PORTALS = [
    'b2b' => [
        'badge' => 'Business partner',
        'footer' => 'Wholesale channel<br>Approved business accounts only.',
        'nav' => [
            ['index.php', 'Previous Orders', 'refresh'], ['products.php', 'Bulk Catalog', 'box'], ['quick-order.php', 'Quick Order', 'bolt'],
            ['cart.php', 'Cart', 'cart'], ['orders.php', 'Purchase Orders', 'doc'], ['orders.php?scope=history', 'Order History', 'log'],
            ['balances.php', 'Outstanding Balances', 'cash'], ['payments.php', 'Payment History', 'doc'], ['documents.php', 'Account & Documents', 'shield'],
            ['profile.php', 'Business Profile', 'users'], ['notifications.php', 'Notifications', 'bell'],
        ],
    ],
    'admin' => [
        'badge' => 'Super admin workspace',
        'footer' => 'Access governance only.<br>No order, payment or inventory processing.',
        'nav' => [
            ['index.php', 'Super Admin Dashboard', 'chart'], ['users.php', 'User Management', 'users'], ['admins.php', 'Admin Accounts', 'user'],
            ['approvals.php', 'B2B Applications', 'doc'], ['roles.php', 'Role Management', 'shield'], ['permissions.php', 'Permission Matrix', 'grid'],
            ['audit.php', 'Audit Trail', 'log'], ['settings.php', 'System Settings', 'cog'], ['settings.php?section=vat', 'VAT Configuration', 'percent'],
            ['settings.php?section=security', 'Account & Security', 'key'], ['oversight.php', 'Portal Oversight', 'eye'], ['order-receipts.php', 'Order Receipts', 'print'], ['profile.php', 'Profile', 'user'],
        ],
    ],
    'purchasing' => [
        'badge' => 'Purchasing workspace',
        'footer' => 'Fulfillment &amp; inventory<br>Payment information is read-only.',
        'nav' => [
            ['index.php', 'Purchasing Dashboard', 'chart'], ['orders.php?mode=incoming', 'Incoming Orders', 'doc'], ['orders.php?mode=B2C', 'B2C Orders', 'doc'],
            ['orders.php?mode=B2B', 'B2B Orders', 'doc'], ['orders.php?mode=fulfillment', 'Order Fulfillment', 'truck'], ['cancellations.php', 'Cancellation Requests', 'undo'],
            ['inventory.php?kind=finished', 'Finished Products Inventory', 'box'],
            ['low-stock.php', 'Low Stock Alerts', 'alert'], ['movements.php', 'Inventory History', 'log'], ['order-receipts.php', 'Order Receipts', 'print'], ['profile.php', 'Profile', 'user'],
        ],
    ],
    'finance' => [
        'badge' => 'Finance workspace',
        'footer' => 'Payment verification only.<br>Order information is read-only.',
        'nav' => [
            ['index.php', 'Finance Dashboard', 'cash'], ['payments.php?mode=queue', 'Payment Verification', 'cash'], ['payments.php?mode=B2C', 'B2C Payments', 'cash'],
            ['payments.php?mode=B2B', 'B2B Payments', 'cash'], ['cod.php', 'COD Collections', 'truck'], ['outstanding.php', 'Outstanding Balances', 'alert'],
            ['payments.php?mode=history', 'Payment History', 'log'], ['reversals.php', 'Voided / Reversed', 'undo'], ['gateway.php', 'Gateway Sync', 'bolt'],
            ['reports.php', 'Financial Reports', 'doc'], ['order-receipts.php', 'Order Receipts', 'print'], ['profile.php', 'Profile', 'user'],
        ],
    ],
    'marketing' => [
        'badge' => 'Marketing workspace',
        'footer' => 'Read-only analytics<br>Customer data is aggregated.',
        'nav' => [
            ['index.php', 'Marketing Dashboard', 'chart'], ['sales.php', 'Sales Overview', 'chart'], ['channel.php?channel=B2C', 'B2C Analytics', 'chart'],
            ['channel.php?channel=B2B', 'B2B Analytics', 'chart'], ['comparison.php', 'Revenue Comparison', 'chart'], ['products.php', 'Product Performance', 'box'],
            ['trends.php', 'Sales Trends', 'trend'], ['customers.php', 'Customer Statistics', 'users'], ['orders.php', 'Order Statistics', 'doc'],
            ['report.php', 'Analytical Reports', 'print'], ['profile.php', 'Profile', 'user'],
        ],
    ],
];

function icon(string $name, int $size = 18): string
{
    $paths = [
        'chart' => 'M4 19V5M4 19h16M8 15v-4M12 15V8M16 15v-6',
        'box' => 'M21 8 12 3 3 8v8l9 5 9-5V8ZM3 8l9 5 9-5M12 13v8',
        'bolt' => 'M13 2 4 14h7l-1 8 9-12h-7l1-8Z',
        'cart' => 'M3 4h2l2.2 11.1a2 2 0 0 0 2 1.6h8.5a2 2 0 0 0 1.9-1.4L21 8H6M10 20h.01M18 20h.01',
        'doc' => 'M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8l-5-5ZM14 3v5h5M9 13h6M9 17h6',
        'log' => 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01',
        'cash' => 'M2 7h20v10H2zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM6 7v10M18 7v10',
        'users' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8',
        'user' => 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z',
        'bell' => 'M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0',
        'shield' => 'M12 3 4 6v5c0 5 3.4 8.5 8 10 4.6-1.5 8-5 8-10V6l-8-3Z',
        'grid' => 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
        'cog' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM19.4 15a1.6 1.6 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.6 1.6 0 0 0-2.7 1.1V21a2 2 0 1 1-4 0v-.1a1.6 1.6 0 0 0-2.7-1.1l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1A1.6 1.6 0 0 0 3.4 14H3a2 2 0 1 1 0-4h.1a1.6 1.6 0 0 0 1.1-2.7l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1A1.6 1.6 0 0 0 9.7 3.4V3a2 2 0 1 1 4 0v.1a1.6 1.6 0 0 0 2.7 1.1l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.6 1.6 0 0 0 1.1 2.7H21a2 2 0 1 1 0 4h-.1a1.6 1.6 0 0 0-1.5 1.3Z',
        'percent' => 'M19 5 5 19M6.5 9a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5ZM17.5 20a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z',
        'key' => 'M21 2l-2 2m-7.6 7.6a5.5 5.5 0 1 1-7.8 7.8 5.5 5.5 0 0 1 7.8-7.8Zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4',
        'truck' => 'M1 3h15v13H1zM16 8h4l3 3v5h-7V8ZM5.5 21a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5ZM18.5 21a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z',
        'undo' => 'M3 7v6h6M21 17a9 9 0 0 0-15-6.7L3 13',
        'alert' => 'M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0ZM12 9v4M12 17h.01',
        'trend' => 'M23 6l-9.5 9.5-5-5L1 18M17 6h6v6',
        'print' => 'M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v8H6z',
        'eye-off' => 'M3 3l18 18M10.6 5.1A10.5 10.5 0 0 1 12 5c7 0 11 7 11 7a18.6 18.6 0 0 1-3.2 4M6.6 6.6A18.4 18.4 0 0 0 1 12s4 7 11 7a10.6 10.6 0 0 0 5.4-1.6M9.9 9.9a3 3 0 0 0 4.2 4.2',
        'eye' => 'M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        'search' => 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.4-4.4',
        'menu' => 'M3 6h18M3 12h18M3 18h18',
        'logout' => 'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9',
        'trash' => 'M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6',
        'pencil' => 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z',
        'check' => 'M20 6 9 17l-5-5',
        'x' => 'M18 6 6 18M6 6l12 12',
        'minus' => 'M5 12h14',
        'image' => 'M3 5h18v14H3zM3 16l5-5 4 4 3-3 6 6M15.5 9.5h.01',
        'tag' => 'M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8ZM7.5 7.5h.01',
        'plus' => 'M12 5v14M5 12h14',
        'save' => 'M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2ZM17 21v-8H7v8M7 3v5h8',
        'arrow-left' => 'M19 12H5M12 19l-7-7 7-7',
        'arrow-right' => 'M5 12h14M12 5l7 7-7 7',
        'refresh' => 'M23 4v6h-6M1 20v-6h6M3.5 9a9 9 0 0 1 14.8-3.4L23 10M1 14l4.6 4.4A9 9 0 0 0 20.5 15',
        'upload' => 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12',
        'filter' => 'M22 3H2l8 9.5V19l4 2v-8.5L22 3Z',
        'send' => 'M22 2 11 13M22 2l-7 20-4-9-9-4 20-7Z',
        'login' => 'M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3',
        'lock' => 'M5 11h14v10H5zM8 11V7a4 4 0 1 1 8 0v4',
        'calendar' => 'M3 4h18v18H3zM16 2v4M8 2v4M3 10h18',
        'store' => 'M3 9l1.5-5h15L21 9M3 9v11h18V9M3 9h18M9 20v-6h6v6',
        'ban' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM4.9 4.9l14.2 14.2',
        'user-plus' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM20 8v6M23 11h-6',
        'mail' => 'M4 4h16v16H4zM4 6l8 7 8-7',
    ];
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . ($paths[$name] ?? $paths['doc']) . '"/></svg>';
}

function html_head(string $title, string $bodyClass = ''): void
{
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="csrf-token" content="' . e(csrf_token()) . '">'
        . '<title>' . e($title) . ' | ' . e(APP_SHORT_NAME) . '</title>'
        . '<link rel="icon" href="' . e(app_url('assets/images/logos/mkilogo.jpg')) . '">'
        . '<link rel="stylesheet" href="' . e(asset('css/main.css')) . '">'
        . '<script src="' . e(asset('js/vendor/qrcode.js')) . '" defer></script><script src="' . e(asset('js/main.js')) . '" defer></script></head><body class="' . e($bodyClass) . '">';
}

function layout_public_start(string $title): void
{
    html_head($title, 'public');
    $user = current_user();
    echo '<header class="public-header"><div class="wrap public-header-inner">'
        . '<a class="brand-lockup" href="' . e(app_url()) . '"><img src="' . e(app_url('assets/images/logos/mkilogo.jpg')) . '" alt="" class="brand-logo"><span>Metro Kitchen Innovations Inc.</span></a>'
        . '<div class="header-actions">';
    if ($user) {
        echo button_link(app_url(home_for($user)), 'Go to my workspace', 'primary');
    } else {
        echo button_link(app_url('register-business.php'), 'Register your business') . button_link(app_url('login.php'), 'Log in', 'primary');
    }
    echo '</div></div></header><main class="public-main">';
}

function layout_public_end(): void
{
    echo '</main><footer class="public-footer"><div class="wrap"><span>© ' . date('Y') . ' Metro Kitchen Innovations Inc. · Academic demonstration</span>'
        . '<span><a href="' . e(app_url('pages/about.php')) . '">About</a> · <a href="' . e(app_url('pages/contact.php')) . '">Contact</a> · '
        . '<a href="' . e(app_url('pages/privacy-policy.php')) . '">Privacy</a> · <a href="' . e(app_url('pages/terms-and-conditions.php')) . '">Terms</a></span></div></footer></body></html>';
}

/** Retail storefront chrome for Top Tokyo Grocers. */
function layout_retail_start(string $title): void
{
    html_head($title, 'retail');
    $user = current_user();
    $count = cart_count($user['id']);
    $unread = unread_notifications($user['id']);
    $here = basename(current_path());
    $link = fn ($file, $label) => '<a href="' . e(app_url('modules/b2c/' . $file)) . '" class="' . ($here === $file ? 'active' : '') . '">' . e($label) . '</a>';
    echo '<div class="topstrip"><div class="wrap"><span>TOP TOKYO GROCERS / RETAIL BY METRO KITCHEN</span><span class="hide-sm">' . (prices_include_vat('B2C') ? 'Prices include VAT' : 'Prices before VAT') . ' • Free delivery on orders ' . money0(order_settings()['free_delivery_threshold']) . '+</span></div></div>'
        . '<header class="retail-header"><div class="wrap retail-header-inner">'
        . '<a href="' . e(app_url('modules/b2c/index.php')) . '" class="retail-brand">Top Tokyo Grocers</a>'
        . '<nav class="retail-nav">' . $link('index.php', 'Home') . $link('products.php', 'Categories') . $link('orders.php', 'My Orders') . '</nav>'
        . '<form class="search" method="get" action="' . e(app_url('modules/b2c/products.php')) . '">' . icon('search', 16) . '<input name="search" placeholder="Search your favorites…" value="' . e($_GET['search'] ?? '') . '"></form>'
        . '<div class="retail-icons">'
        . '<a href="' . e(app_url('modules/b2c/notifications.php')) . '" class="icon-btn" aria-label="Notifications">' . icon('bell') . ($unread ? '<span class="dot"></span>' : '') . '</a>'
        . '<details class="menu"><summary class="icon-btn" aria-label="Account">' . icon('users') . '</summary><div class="menu-pop">'
        . '<p class="strong">' . e($user['display_name']) . '</p><p class="muted small">' . e($user['email']) . '</p>'
        . '<a href="' . e(app_url('modules/b2c/profile.php')) . '">Profile & addresses</a><a href="' . e(app_url('modules/b2c/settings.php')) . '">Account settings</a>'
        . '<a href="' . e(app_url('modules/b2c/orders.php', ['scope' => 'history'])) . '">Order history</a><a href="' . e(app_url('modules/b2c/payments.php')) . '">Payment history</a>'
        . '<a href="' . e(app_url('logout.php')) . '" class="text-brand">Sign out</a></div></details>'
        . '<a href="' . e(app_url('modules/b2c/cart.php')) . '" class="icon-btn" aria-label="Cart">' . icon('cart') . ($count ? '<span class="count">' . $count . '</span>' : '') . '</a>'
        . '</div></div></header><main class="wrap retail-main">';
}

function layout_retail_end(): void
{
    echo '</main><footer class="retail-footer"><div class="wrap"><span>Metro Kitchen Innovations Inc.</span><span>'
        . '<a href="' . e(app_url('pages/contact.php')) . '">Help center</a> · <a href="' . e(app_url('pages/privacy-policy.php')) . '">Privacy</a> · '
        . '<a href="' . e(app_url('pages/terms-and-conditions.php')) . '">Terms</a> | ' . (prices_include_vat('B2C') ? 'Retail prices include VAT' : 'VAT added at checkout') . '</span></div></footer></body></html>';
}

/** Is a sidebar link the current page? Compares file name and the distinguishing query value. */
function nav_active(string $target, string $portal): bool
{
    $parts = explode('?', $target, 2);
    if ('modules/' . $portal . '/' . $parts[0] !== current_path()) {
        return false;
    }
    parse_str($parts[1] ?? '', $want);
    $siblings = array_filter(PORTALS[$portal]['nav'], fn ($n) => explode('?', $n[0])[0] === $parts[0]);
    if (count($siblings) === 1) {
        return true;
    }
    foreach ($want as $k => $v) {
        if ((string) ($_GET[$k] ?? '') !== (string) $v) {
            return false;
        }
    }
    if (!$want) {
        // The bare link is active only when no sibling's query matches.
        foreach ($siblings as $s) {
            parse_str(explode('?', $s[0], 2)[1] ?? '', $sq);
            foreach ($sq as $k => $v) {
                if (isset($_GET[$k]) && (string) $_GET[$k] === (string) $v) {
                    return false;
                }
            }
        }
    }
    return true;
}

/** Sidebar workspace used by the B2B portal and every department. */
function layout_workspace_start(string $title, string $portal, ?array $nav = null): void
{
    html_head($title, 'workspace');
    $cfg = PORTALS[$portal];
    $user = current_user();
    $nav = $nav ?? $cfg['nav'];
    $base = 'modules/' . $portal . '/';
    echo '<div class="ws"><aside class="sidebar" id="sidebar"><div class="sidebar-top"><a href="' . e(app_url()) . '" class="sidebar-brand">'
        . '<img src="' . e(app_url('assets/images/logos/mkilogo.jpg')) . '" alt=""><span><b>Metro Kitchen</b><small>INNOVATIONS INC.</small></span></a>'
        . '<p class="sidebar-badge">' . e($cfg['badge']) . '</p></div><p class="sidebar-label">WORKSPACE</p><nav class="sidebar-nav">';
    foreach ($nav as [$href, $label, $ic]) {
        $parts = explode('?', $href, 2);
        parse_str($parts[1] ?? '', $q);
        echo '<a href="' . e(app_url($base . $parts[0], $q)) . '" class="' . (nav_active($href, $portal) ? 'active' : '') . '">' . icon($ic, 17) . '<span>' . e($label) . '</span></a>';
    }
    echo '</nav><div class="sidebar-foot">' . $cfg['footer'] . '</div></aside><div class="sidebar-backdrop" data-sidebar-close></div>'
        . '<div class="ws-main"><header class="topbar"><button class="icon-btn menu-toggle" data-sidebar-open aria-label="Open menu">' . icon('menu') . '</button>';
    if ($portal === 'b2b') {
        echo '<form class="search topbar-search" method="get" action="' . e(app_url('modules/b2b/products.php')) . '">' . icon('search', 16) . '<input name="search" placeholder="Search the wholesale catalog…" value="' . e($_GET['search'] ?? '') . '"></form>';
    } else {
        echo '<div class="topbar-title">' . e($cfg['badge']) . '</div>';
    }
    echo '<div class="topbar-right">';
    if ($portal === 'b2b' && $user['status'] === 'active') {
        $unread = unread_notifications($user['id']);
        $count = cart_count($user['id']);
        echo '<a href="' . e(app_url('modules/b2b/notifications.php')) . '" class="icon-btn" aria-label="Notifications">' . icon('bell') . ($unread ? '<span class="dot"></span>' : '') . '</a>'
            . '<a href="' . e(app_url('modules/b2b/cart.php')) . '" class="icon-btn" aria-label="Cart">' . icon('cart') . ($count ? '<span class="count">' . $count . '</span>' : '') . '</a>';
    }
    echo '<details class="menu"><summary class="account-btn">' . icon('users') . '<span class="hide-sm">My account</span></summary><div class="menu-pop">'
        . '<p class="strong">' . e($user['business_name'] ?: $user['display_name']) . '</p><p class="muted small">' . e($user['email']) . '</p>'
        . '<p class="small text-brand">' . e(ROLE_LABEL[$user['role']] ?? $user['role']) . '</p>'
        . '<a href="' . e(app_url($base . 'profile.php')) . '">Profile</a><a href="' . e(app_url('logout.php')) . '">' . icon('logout', 16) . ' Sign out</a></div></details>'
        . '</div></header><main class="ws-content">';
}

function layout_workspace_end(): void
{
    echo '</main></div></div></body></html>';
}
