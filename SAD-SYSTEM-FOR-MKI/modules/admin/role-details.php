<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_SUPER_ADMIN);
require_permission('roles.manage');
$id = (int) ($_GET['id'] ?? 0);
handle_post(function () use ($id) {
    set_role_permission($id, input_int('permission_id'), input('granted') === '1');
    return 'Role permissions updated.';
});
$role = one('SELECT * FROM roles WHERE role_id = ?', [$id]);
layout_workspace_start($role['name'] ?? 'Role', 'admin');
if (!$role) {
    empty_state('Role not found', '');
    layout_workspace_end();
    exit;
}
page_header($role['name'], '<code>' . e($role['code']) . '</code>', ['Role Management', $role['name']]);
if (!in_array($role['code'], STAFF_ROLES, true)) {
    notice('This is a customer role. Its permissions are fixed by the system and cannot be changed.', 'blue');
}
echo '<div class="two-col-wide">';
card_open('Permissions');
data_table(role_permissions($id), [
    'Permission' => fn ($p) => '<code>' . e($p['code']) . '</code><br><span class="small muted">' . e($p['description']) . '</span>',
    'Granted' => fn ($p) => $p['granted'] ? badge('Granted', 'green') : (is_forbidden_combo($role['code'], $p['code']) ? badge('Blocked', 'slate') : '<span class="muted">—</span>'),
    '' => fn ($p) => (is_forbidden_combo($role['code'], $p['code']) || !in_array($role['code'], STAFF_ROLES, true)) ? '' : post_button($p['granted'] ? 'Revoke' : 'Grant', ['permission_id' => $p['permission_id'], 'granted' => $p['granted'] ? '0' : '1'], $p['granted'] ? 'warning' : 'success'),
]);
card_close();
card_open('Accounts with this role');
data_table(array_slice(list_users(['role_id' => $id]), 0, 25), users_cols(), fn ($u) => app_url('modules/admin/user-details.php', ['id' => $u['user_id']]), 'No accounts.');
card_close();
echo '</div>';
layout_workspace_end();
