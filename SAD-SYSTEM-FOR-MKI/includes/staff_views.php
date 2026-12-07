<?php
/** Views shared by the department portals (Purchasing, Finance, Super Admin oversight). */

/** Read-only order summary used by every department. $side is extra HTML for the right column (e.g. actions). */
function staff_order_view(array $o, string $portal, string $side = ''): void
{
    echo '<div class="two-col"><div class="stack">';
    card_open('Items');
    data_table($o['items'], [
        'Product' => fn ($i) => '<span class="strong">' . e($i['item_name_snapshot']) . '</span><br><span class="small muted">' . e($i['sku_snapshot']) . ' · ' . e($i['unit_snapshot']) . '</span>',
        'Price' => fn ($i) => money($i['unit_price']),
        'Qty' => fn ($i) => qty($i['quantity']),
        'Base units' => fn ($i) => qty((float) $i['quantity'] * (float) $i['base_quantity_per_unit']),
        'Line total' => fn ($i) => money((float) $i['quantity'] * ((float) $i['unit_price'] - (float) $i['unit_discount'])),
    ], null, 'Nothing to show yet.', 0);
    echo order_totals_html($o);
    card_close();
    card_open('Customer & delivery');
    $f = $o['fulfillment'] ?? [];
    detail_list([['Billed to', e($o['billing_name'])], ['Channel', channel_badge($o['channel'])], ['Recipient', e($f['recipient_name'] ?? '')], ['Phone', e($f['recipient_phone'] ?? '')],
        ['Delivery address', e($f['delivery_address'] ?? '')], ['Delivery status', e(label_for((string) ($f['status'] ?? 'pending')))]]);
    if ($o['attempts']) {
        echo '<p class="strong small mt">Delivery attempts</p>';
        data_table($o['attempts'], [
            '#' => fn ($a) => (int) $a['attempt_no'],
            'Started' => fn ($a) => e(fmt_datetime($a['started_at'])),
            'Ended' => fn ($a) => e(fmt_datetime($a['ended_at'])),
            'Outcome' => fn ($a) => e(label_for((string) $a['outcome'])),
            'Note' => fn ($a) => e($a['failure_reason'] ?: '—'),
        ]);
    }
    card_close();
    if ($o['cancellations']) {
        card_open('Cancellation requests');
        data_table($o['cancellations'], [
            'Requested' => fn ($c) => e(fmt_datetime($c['requested_at'])),
            'Reason' => fn ($c) => e($c['reason']),
            'Status' => fn ($c) => badge(ucfirst($c['status']), ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red'][$c['status']] ?? 'slate'),
            'Review' => fn ($c) => e($c['review_reason'] ?: '—'),
        ], $portal === 'purchasing' ? fn ($c) => app_url('modules/purchasing/cancellation-details.php', ['id' => $c['cancellation_id']]) : null);
        card_close();
    }
    echo '</div><div class="stack">' . $side;
    card_open('Payment (read-only)');
    foreach ($o['payments'] as $p) {
        detail_list([['Payment', $portal === 'finance' ? '<a class="link" href="' . e(app_url('modules/finance/payment-details.php', ['id' => $p['payment_id']])) . '">' . e($p['payment_number']) . '</a>' : e($p['payment_number'])],
            ['Method', e($p['method_name'])], ['Amount', money($p['amount'])], ['Status', payment_badge($p['status'])], ['Reference', reference_html($p['external_reference'])]]);
    }
    echo '<p class="small muted mt">Policy: ' . e(label_for($o['payment_policy'])) . ($o['credit_due_on'] ? ' · due ' . e(fmt_date($o['credit_due_on'])) : '') . '</p>';
    card_close();
    card_open('Status history');
    status_timeline($o['history'], ORDER_STATUS);
    card_close();
    echo '</div></div>';
}

/** Staff profile page: name, password and the person's own recent activity. */
function staff_profile_page(string $portal, string $role): void
{
    $user = require_role($role);
    handle_post(function () use ($user) {
        if (input('action') === 'profile') {
            update_profile($user);
            return 'Profile saved.';
        }
        return handle_password_post();
    });
    layout_workspace_start('Profile', $portal);
    page_header('Profile', e(ROLE_LABEL[$user['role']] ?? $user['role']) . ' · ' . e($user['email']));
    echo '<div class="two-col-wide"><div class="stack">';
    card_open('Your details');
    $p = one('SELECT * FROM customer_profiles WHERE user_id = ?', [$user['id']]) ?? [];
    echo '<form method="post" class="form-grid">' . csrf_field() . '<input type="hidden" name="action" value="profile">'
        . field('full_name', 'Full name', old('full_name', $p['full_name'] ?? $user['display_name']), 'text', 'required') . field('phone', 'Phone', old('phone', $p['phone'] ?? ''), 'tel')
        . '<div class="full form-actions"><button class="btn btn-primary" type="submit"' . confirm_attr('Save') . '>' . btn_text('Save') . '</button></div></form>';
    card_close();
    password_card();
    echo '</div><div>';
    card_open('Permissions');
    echo '<div class="row">' . implode(' ', array_map(fn ($c) => badge($c, 'slate'), $user['permissions'])) . '</div>';
    card_close();
    card_open('Your recent activity', 'mt');
    data_table(audit_by_actor($user['id'], 12), [
        'When' => fn ($a) => e(fmt_datetime($a['created_at'])),
        'Action' => fn ($a) => e($a['action']),
        'Record' => fn ($a) => e(trim(($a['entity_name'] ?? '') . ' ' . ($a['entity_key'] ?? ''))),
        'Outcome' => fn ($a) => badge($a['outcome'], $a['outcome'] === 'success' ? 'green' : 'red'),
    ], null, 'No activity yet.');
    card_close();
    echo '</div></div>';
    layout_workspace_end();
}

/** Simple tab strip of links. $tabs = [[label, url, active], ...] */
function tabs(array $tabs): void
{
    echo '<div class="chips">';
    foreach ($tabs as [$label, $url, $active]) {
        echo '<a class="chip ' . ($active ? 'active' : '') . '" href="' . e($url) . '">' . $label . '</a>';
    }
    echo '</div>';
}

function purchasing_order_cols(): array
{
    return [
        'Order' => fn ($o) => e($o['order_number']),
        'Channel' => fn ($o) => channel_badge($o['channel']),
        'Customer' => fn ($o) => e($o['billing_name']),
        'Placed' => fn ($o) => e(fmt_short($o['submitted_at'])),
        'Items' => fn ($o) => num($o['line_count']) . ' line(s)',
        'Total' => fn ($o) => money($o['total']),
        'Payment' => fn ($o) => e($o['payment_method']) . '<br>' . payment_badge($o['payment_status']),
        'Status' => fn ($o) => order_badge($o['status']),
    ];
}

function finance_payment_cols(): array
{
    return [
        'Payment' => fn ($p) => e($p['payment_number']),
        'Order' => fn ($p) => e($p['order_number']) . ' ' . channel_badge($p['channel']),
        'Customer' => fn ($p) => e($p['billing_name']),
        'Method' => fn ($p) => e($p['method_name']) . ($p['external_reference'] ? '<br><span class="small muted">Ref ' . reference_html($p['external_reference']) . '</span>' : ''),
        'Amount' => fn ($p) => money($p['amount']),
        'Provider' => fn ($p) => gateway_badge($p['gateway_status']),
        'Status' => fn ($p) => payment_badge($p['status']) . ($p['status'] === 'awaiting' && $p['order_status'] === 'delivered' ? '<br><span class="small text-brand">Delivered, collect</span>' : ''),
        'Date' => fn ($p) => e(fmt_short($p['created_at'])),
    ];
}

function finance_href(): callable
{
    return fn ($p) => app_url('modules/finance/payment-details.php', ['id' => $p['payment_id']]);
}

function status_badge(string $s): string
{
    return badge(ucfirst($s), ['active' => 'green', 'pending' => 'amber', 'rejected' => 'red', 'deactivated' => 'slate'][$s] ?? 'slate');
}

function users_cols(): array
{
    return [
        'Account' => fn ($u) => '<span class="strong">' . e($u['business_name'] ?: $u['display_name']) . '</span><br><span class="small muted">' . e($u['email']) . '</span>',
        'Role' => fn ($u) => e($u['role_name']),
        'Status' => fn ($u) => status_badge($u['status']),
        'Joined' => fn ($u) => e(fmt_date($u['created_at'])),
        'Last login' => fn ($u) => e($u['last_login'] ? fmt_short($u['last_login']) : '—'),
    ];
}

function audit_cols(): array
{
    return [
        'When' => fn ($a) => e(fmt_datetime($a['created_at'])),
        'Actor' => fn ($a) => e($a['actor'] ?: 'System') . '<br><span class="small muted">' . e($a['role'] ?? '') . '</span>',
        'Action' => fn ($a) => '<code>' . e($a['action']) . '</code>',
        'Record' => fn ($a) => e(trim(($a['entity_name'] ?? '') . ' ' . ($a['entity_key'] ?? ''))),
        'Outcome' => fn ($a) => badge($a['outcome'], $a['outcome'] === 'success' ? 'green' : ($a['outcome'] === 'denied' ? 'red' : 'amber')),
    ];
}

/** Marketing pages: signed-in Marketing user plus the date range / channel filter. */
function marketing_start(string $title, string $subtitle, bool $channelFilter = true, string $actions = ''): array
{
    require_role(ROLE_MARKETING);
    require_permission('analytics.view');
    $f = report_range();
    layout_workspace_start($title, 'marketing');
    page_header($title, $subtitle . ' <span class="muted">· ' . e(fmt_date($f['from'])) . ' to ' . e(fmt_date($f['to'])) . '</span>', [], $actions);
    filter_bar(field('from', 'From', $f['from'], 'date') . field('to', 'To', $f['to'], 'date')
        . ($channelFilter ? select_field('channel', 'Channel', ['all' => 'All channels', 'B2C' => 'B2C (retail)', 'B2B' => 'B2B (business)'], $f['channel'])
            : (isset($_GET['channel']) ? '<input type="hidden" name="channel" value="' . e($f['channel']) . '">' : '')), 'Update');
    echo '<div class="mt"></div>';
    return $f;
}

function trend_note(float $now, float $before): string
{
    if (!$before) {
        return 'No sales in the same period last year';
    }
    $pct = pct_change($now, $before);
    return ($pct >= 0 ? '▲ ' : '▼ ') . num(abs($pct), 1) . '% vs same period last year';
}

/**
 * Printable order receipt, laid out like the Top Tokyo Grocers (Shopify) order confirmation:
 * store logo and order number, order summary with product photos, Subtotal / Shipping / Taxes / Total,
 * then customer information (shipping address, billing address, shipping method, payment method).
 */
function render_order_receipt(array $o): void
{
    $vat = get_setting('vat');
    $general = get_setting('general');
    $f = $o['fulfillment'] ?? null;
    $c = $o['customer'] ?? [];
    $pay = $o['payments'] ? end($o['payments']) : null;
    $inclusive = !empty($o['prices_include_vat']);
    $shipTo = trim(implode("\n", array_filter([$f['recipient_name'] ?? $o['billing_name'], $f['delivery_address'] ?? $o['billing_address'], $f['recipient_phone'] ?? ''])));
    $billTo = trim(implode("\n", array_filter([$o['billing_name'], $o['channel'] === 'B2B' ? ($c['business_address'] ?? '') : ($o['billing_address'] ?? ''), $c['email'] ?? '',
        !empty($c['tin']) ? 'TIN ' . $c['tin'] : ''])));
    echo '<article class="order-receipt">';
    echo '<header class="or-head"><img src="' . e(app_url('assets/images/logos/toptokyologo.png')) . '" alt="Top Tokyo Grocers">'
        . '<div class="or-number"><span>ORDER ' . e($o['order_number']) . '</span><small>' . e(fmt_datetime($o['submitted_at'])) . '</small></div></header>';
    echo '<h2 class="or-title">' . ($o['status'] === 'cancelled' ? 'This order was cancelled' : 'Thank you for your purchase!') . '</h2>'
        . '<p class="or-lead">' . e($o['channel'] === 'B2B' ? 'Business (commissary) order' : 'Retail order') . ' · Status: ' . e(order_status_label($o['status']))
        . ' · Payment: ' . e(PAYMENT_STATUS[$o['payment_status']] ?? ($o['payment_status'] ?? '—')) . '</p>';
    echo '<h3 class="or-section">Order summary</h3><table class="or-items"><tbody>';
    $lastCat = null;
    foreach ($o['items'] as $i) {
        $cat = $i['category_name'] ?? 'Other items';
        if ($cat !== $lastCat) {
            $catItems = array_filter($o['items'], fn ($x) => ($x['category_name'] ?? 'Other items') === $cat);
            $catTotal = array_sum(array_map(fn ($x) => (float) $x['quantity'] * ((float) $x['unit_price'] - (float) $x['unit_discount']), $catItems));
            echo '<tr class="or-cat"><td colspan="2">' . e($cat) . ' <span class="muted">(' . count($catItems) . ')</span></td><td class="or-amount">' . money($catTotal) . '</td></tr>';
            $lastCat = $cat;
        }
        $img = product_image($i['image_url'] ?? null);
        $line = (float) $i['quantity'] * ((float) $i['unit_price'] - (float) $i['unit_discount']);
        echo '<tr><td class="or-thumb">' . ($img ? '<img src="' . e($img) . '" alt="" onerror="this.style.visibility=\'hidden\'">' : '<span>' . e(initials($i['item_name_snapshot'])) . '</span>') . '</td>'
            . '<td><span class="strong">' . e($i['item_name_snapshot']) . ' × ' . e(qty($i['quantity'])) . '</span><br><span class="small muted">' . e($i['unit_snapshot']) . ' · '
            . e($i['sku_snapshot']) . ' · ' . money($i['unit_price']) . ' each</span></td><td class="or-amount">' . money($line) . '</td></tr>';
    }
    echo '</tbody></table>';
    echo '<table class="or-totals"><tr><td>Subtotal</td><td>' . money($o['subtotal']) . '</td></tr>'
        . '<tr><td>Shipping</td><td>' . ((float) $o['delivery_fee'] > 0 ? money($o['delivery_fee']) : 'Free') . '</td></tr>'
        . '<tr><td>Taxes (VAT ' . num((float) $o['vat_rate'] * 100) . '%' . ($inclusive ? ', included' : '') . ')</td><td>' . money($o['vat_amount']) . '</td></tr>'
        . '<tr class="or-grand"><td>Total</td><td>' . money($o['total']) . ' <small>PHP</small></td></tr></table>';
    echo '<h3 class="or-section">Customer information</h3><div class="or-info">'
        . '<div><h4>Shipping address</h4><p>' . nl2br(e($shipTo ?: '—')) . '</p></div>'
        . '<div><h4>Billing address</h4><p>' . nl2br(e($billTo ?: '—')) . '</p></div>'
        . '<div><h4>Shipping method</h4><p>Standard delivery' . ($f ? ' · ' . e(ucfirst(str_replace('_', ' ', (string) ($f['status'] ?? '')))) : '') . '</p></div>'
        . '<div><h4>Payment method</h4><p>' . e($pay['method_name'] ?? ($o['payment_method'] ?? '—')) . ($pay ? '<br><span class="small muted">' . e($pay['payment_number']) . ($pay['external_reference'] ? ' · Ref ' . e($pay['external_reference']) : '') . '</span>' : '')
        . ($o['receipt'] ? '<br><span class="small muted">Official receipt ' . e($o['receipt']['receipt_number']) . '</span>' : '') . '</p></div></div>';
    echo '<footer class="or-foot"><p>' . e($general['company_name'] ?? 'Metro Kitchen Innovations Inc.') . ' · Top Tokyo Grocers · VAT Reg. TIN ' . e($vat['tin'] ?? '') . '</p>'
        . '<p>Questions about this order? Contact us at ' . e($general['support_email'] ?? '') . ' or ' . e($general['support_phone'] ?? '') . '.</p></footer>';
    echo '</article>';
}

const RECEIPT_KIND = ['official' => 'Official receipt (paid)', 'unpaid' => 'Order receipt (not yet paid)', 'cancelled' => 'Cancelled order'];

function receipt_kind(array $o): string
{
    if ($o['status'] === 'cancelled') {
        return 'cancelled';
    }
    return ($o['payment_status'] ?? '') === 'verified' ? 'official' : 'unpaid';
}

function receipt_kind_badge(array $o): string
{
    $k = receipt_kind($o);
    return badge(['official' => 'Official', 'unpaid' => 'Not yet paid', 'cancelled' => 'Cancelled'][$k], ['official' => 'green', 'unpaid' => 'amber', 'cancelled' => 'slate'][$k]);
}

/** Receipts in categories: B2C retail, then B2B business; inside each, official receipts, then unpaid, then cancelled. */
function receipt_groups(array $rows): array
{
    $order = ['official' => 0, 'unpaid' => 1, 'cancelled' => 2];
    $groups = [];
    foreach (['B2C' => 'B2C retail receipts', 'B2B' => 'B2B business receipts'] as $ch => $title) {
        $g = array_values(array_filter($rows, fn ($r) => $r['channel'] === $ch));
        if (!$g) {
            continue;
        }
        usort($g, fn ($a, $b) => [$order[receipt_kind($a)], $b['submitted_at']] <=> [$order[receipt_kind($b)], $a['submitted_at']]);
        $kinds = [];
        foreach ($g as $r) {
            $kinds[receipt_kind($r)] = ($kinds[receipt_kind($r)] ?? 0) + 1;
        }
        uksort($kinds, fn ($a, $b) => $order[$a] <=> $order[$b]);
        $groups[] = ['channel' => $ch, 'title' => $title, 'rows' => $g, 'kinds' => $kinds];
    }
    return $groups;
}

/**
 * Order receipts page for staff (Purchasing, Finance, Super Admin): one receipt (?id=) or every order
 * in the chosen filter, printed one per page.
 */
function staff_order_receipts_page(string $portal, string $role, string $permission): void
{
    require_role($role);
    require_permission($permission);
    $id = (int) ($_GET['id'] ?? 0);
    if ($id) {
        $o = order_detail($id);
        layout_workspace_start($o ? 'Receipt ' . $o['order_number'] : 'Order not found', $portal);
        if (!$o) {
            empty_state('Order not found', '', button_link(app_url("modules/{$portal}/order-receipts.php"), 'Back', 'default'));
        } else {
            echo '<div class="row between mb no-print"><a class="link" href="' . e(app_url("modules/{$portal}/order-receipts.php")) . '">← All order receipts</a>'
                . '<button class="btn btn-info" data-print>' . btn_text('Print receipt') . '</button></div>';
            render_order_receipt($o);
        }
        layout_workspace_end();
        return;
    }
    $f = ['channel' => in_array($_GET['channel'] ?? '', ['B2C', 'B2B'], true) ? $_GET['channel'] : '', 'status' => (string) ($_GET['status'] ?? 'all'),
        'search' => trim((string) ($_GET['search'] ?? '')), 'from' => (string) ($_GET['from'] ?? ''), 'to' => (string) ($_GET['to'] ?? '')];
    $rows = array_values(array_filter(list_staff_orders($f + ['limit' => 500]), function ($r) use ($f) {
        $d = substr((string) $r['submitted_at'], 0, 10);
        return ($f['from'] === '' || $d >= $f['from']) && ($f['to'] === '' || $d <= $f['to']);
    }));
    $printAll = !empty($_GET['print']);
    layout_workspace_start('Order Receipts', $portal);
    page_header('Order Receipts', 'Print the receipt of any order, or every order in the filter (one receipt per page).', [],
        $rows ? button_link(app_url("modules/{$portal}/order-receipts.php", array_filter($f) + ['print' => 1]), 'Print all ' . count($rows) . ' receipts', 'info') : '');
    echo '<form method="get" class="filter-bar card">'
        . field('search', 'Order number or customer', $f['search'], 'search')
        . select_field('channel', 'Channel', ['' => 'All', 'B2C' => 'B2C', 'B2B' => 'B2B'], $f['channel'])
        . select_field('status', 'Status', ['all' => 'All', 'open' => 'Open', 'completed' => 'Completed', 'cancelled' => 'Cancelled'], $f['status'])
        . field('from', 'From', $f['from'], 'date') . field('to', 'To', $f['to'], 'date')
        . '<button class="btn btn-default" type="submit"' . confirm_attr('Filter') . '>' . btn_text('Filter') . '</button></form>';
    if ($printAll) {
        echo '<div class="no-print notice notice-blue mt">Showing ' . count($rows) . ' receipt(s). <button class="btn btn-info btn-sm" data-print>' . btn_text('Print now') . '</button></div>';
        // Printed in categories: one section per channel, and inside it official receipts first, then unpaid, then cancelled.
        foreach (receipt_groups($rows) as $group) {
            echo '<div class="print-group"><h2>' . e($group['title']) . '</h2><p class="muted">' . num(count($group['rows'])) . ' receipt(s) · '
                . e(implode(' · ', array_map(fn ($k, $n) => RECEIPT_KIND[$k] . ': ' . $n, array_keys($group['kinds']), $group['kinds']))) . '</p></div>';
            foreach ($group['rows'] as $r) {
                $o = order_detail((int) $r['order_id']);
                if ($o) {
                    echo '<div class="print-page"><p class="print-cat">' . e($group['title']) . ' · ' . e(RECEIPT_KIND[receipt_kind($r)]) . '</p>';
                    render_order_receipt($o);
                    echo '</div>';
                }
            }
        }
        layout_workspace_end();
        return;
    }
    if (!$rows) {
        card_open('', 'mt');
        echo '<p class="empty">No orders match this filter.</p>';
        card_close();
    }
    $cols = ['Receipt type' => fn ($o) => receipt_kind_badge($o)] + purchasing_order_cols();
    $cols[''] = fn ($o) => button_link(app_url("modules/{$portal}/order-receipts.php", ['id' => $o['order_id']]), 'Receipt', 'info', 'style="height:32px;padding:0 10px;font-size:12px"');
    foreach (receipt_groups($rows) as $group) {
        card_open($group['title'] . ' (' . num(count($group['rows'])) . ')', 'mt', button_link(app_url("modules/{$portal}/order-receipts.php", ['channel' => $group['channel']] + array_filter($f) + ['print' => 1]), 'Print these ' . count($group['rows']), 'info'));
        echo '<p class="small muted mb">' . e(implode(' · ', array_map(fn ($k, $n) => RECEIPT_KIND[$k] . ': ' . $n, array_keys($group['kinds']), $group['kinds']))) . '</p>';
        data_table($group['rows'], $cols, fn ($o) => app_url("modules/{$portal}/order-receipts.php", ['id' => $o['order_id']]), 'No orders match this filter.');
        card_close();
    }
    layout_workspace_end();
}
