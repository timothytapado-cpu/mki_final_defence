<?php
/** Super Admin dashboard: accounts, pending B2B applications and security events. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_SUPER_ADMIN);
$k = admin_kpis();
$byRole = count_users_by_role();
$pending = list_applications('pending');
layout_workspace_start('Super Admin Dashboard', 'admin');
page_header('Super Admin Dashboard', 'Access governance: accounts, roles, permissions and the audit trail.', [], button_link(app_url('modules/admin/approvals.php'), 'Review B2B applications', 'primary'));
grid_open(4);
metric('Total accounts', num($k['users'] ?? 0), num($k['admins'] ?? 0) . ' active department admins', 'default', app_url('modules/admin/users.php'));
metric('Pending B2B applications', num($k['pending_applications'] ?? 0), 'Waiting for your review', ($k['pending_applications'] ?? 0) ? 'brand' : 'ok', app_url('modules/admin/approvals.php'));
metric('Audit events (24h)', num($k['events_24h'] ?? 0), 'All recorded actions', 'default', app_url('modules/admin/audit.php'));
metric('Denied / failed (7 days)', num($k['denied_7d'] ?? 0), 'Blocked access and failed logins', ($k['denied_7d'] ?? 0) ? 'brand' : 'ok', app_url('modules/admin/audit.php', ['outcome' => 'denied']));
grid_close();
echo '<div class="two-col mt">';
card_open('New accounts per month');
bar_chart(monthly_signups(6), ['Retail', 'Business'], false, 240);
card_close();
card_open('Accounts by role');
hbar_chart(array_map(fn ($r) => [$r['name'], (int) $r['n']], $byRole), false, '#1e293b');
card_close();
echo '</div><div class="two-col-wide mt">';
card_open('Pending applications', '', button_link(app_url('modules/admin/approvals.php'), 'All'));
data_table(array_slice($pending, 0, 6), [
    'Business' => fn ($a) => e($a['business_name']) . '<br><span class="small muted">' . e($a['reference']) . '</span>',
    'Contact' => fn ($a) => e($a['contact_name']),
    'Docs' => fn ($a) => num($a['document_count']),
    'Submitted' => fn ($a) => e(fmt_short($a['submitted_at'])),
], fn ($a) => app_url('modules/admin/application-details.php', ['id' => $a['application_id']]), 'No pending applications.');
card_close();
card_open('Recent activity', '', button_link(app_url('modules/admin/audit.php'), 'Audit trail'));
data_table(recent_audit(8), audit_cols(), fn ($a) => app_url('modules/admin/audit-details.php', ['id' => $a['audit_id']]));
card_close();
echo '</div>';
layout_workspace_end();
