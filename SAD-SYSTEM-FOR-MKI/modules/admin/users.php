<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_SUPER_ADMIN);
require_permission('users.view');
$f = ['role' => (string) ($_GET['role'] ?? 'all'), 'status' => (string) ($_GET['status'] ?? 'all'), 'search' => trim((string) ($_GET['search'] ?? ''))];
$rows = list_users($f);
$roles = ['all' => 'All roles'];
foreach (list_roles() as $r) {
    $roles[$r['code']] = $r['name'];
}
layout_workspace_start('User Management', 'admin');
page_header('User Management', num(count($rows)) . ' account(s). Open an account to change its status or permission overrides.', [], button_link(app_url('modules/admin/admin-form.php'), 'New admin account', 'primary'));
filter_bar(field('search', 'Name, business or email', $f['search'], 'search') . select_field('role', 'Role', $roles, $f['role'])
    . select_field('status', 'Status', ['all' => 'All', 'active' => 'Active', 'pending' => 'Pending', 'rejected' => 'Rejected', 'deactivated' => 'Deactivated'], $f['status']));
card_open(null, 'mt');
data_table($rows, users_cols(), fn ($u) => app_url('modules/admin/user-details.php', ['id' => $u['user_id']]), 'No accounts match.');
card_close();
layout_workspace_end();
