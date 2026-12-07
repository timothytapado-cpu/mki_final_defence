<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_SUPER_ADMIN);
require_permission('users.view');
$rows = list_users(['staff' => true]);
layout_workspace_start('Admin Accounts', 'admin');
page_header('Admin Accounts', 'Department accounts: Super Admin, Purchasing, Finance and Marketing.', [], can('admins.manage') ? button_link(app_url('modules/admin/admin-form.php'), 'New admin account', 'primary') : '');
card_open();
data_table($rows, users_cols(), fn ($u) => app_url('modules/admin/admin-form.php', ['id' => $u['user_id']]), 'No admin accounts.');
card_close();
layout_workspace_end();
