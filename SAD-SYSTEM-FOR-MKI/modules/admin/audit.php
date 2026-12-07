<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_SUPER_ADMIN);
require_permission('audit.view');
$f = ['search' => trim((string) ($_GET['search'] ?? '')), 'outcome' => (string) ($_GET['outcome'] ?? 'all'), 'role' => (string) ($_GET['role'] ?? 'all'), 'page' => (int) ($_GET['page'] ?? 1)];
$r = list_audit($f);
$roles = ['all' => 'All roles'];
foreach (list_roles() as $x) {
    $roles[$x['code']] = $x['name'];
}
layout_workspace_start('Audit Trail', 'admin');
page_header('Audit Trail', num($r['total']) . ' event(s). The audit log is append-only: entries cannot be edited or deleted.');
filter_bar(field('search', 'Action, record or email', $f['search'], 'search') . select_field('outcome', 'Outcome', ['all' => 'All', 'success' => 'Success', 'failure' => 'Failure', 'denied' => 'Denied'], $f['outcome'])
    . select_field('role', 'Role', $roles, $f['role']));
card_open(null, 'mt');
data_table($r['rows'], audit_cols(), fn ($a) => app_url('modules/admin/audit-details.php', ['id' => $a['audit_id']]), 'No events.', 0);
pagination(min($r['total'], 50 * 40), $r['page'], 50);
card_close();
layout_workspace_end();
