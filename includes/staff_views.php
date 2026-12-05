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
    ]);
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
            ['Method', e($p['method_name'])], ['Amount', money($p['amount'])], ['Status', payment_badge($p['status'])], ['Reference', e($p['external_reference'])]]);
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
        . '<div class="full form-actions"><button class="btn btn-primary" type="submit">Save</button></div></form>';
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
        'Method' => fn ($p) => e($p['method_name']) . ($p['external_reference'] ? '<br><span class="small muted">Ref ' . e($p['external_reference']) . '</span>' : ''),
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
