<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_SUPER_ADMIN);
require_permission('roles.manage');
layout_workspace_start('Role Management', 'admin');
page_header('Role Management', 'Each role gets its permissions from the matrix. Separation-of-duty rules block unsafe combinations.', [], button_link(app_url('modules/admin/permissions.php'), 'Open permission matrix', 'primary'));
card_open();
data_table(list_roles(), [
    'Role' => fn ($r) => '<span class="strong">' . e($r['name']) . '</span><br><code class="small">' . e($r['code']) . '</code>',
    'Accounts' => fn ($r) => num($r['user_count']),
    'Permissions' => fn ($r) => num($r['permission_count']),
    'Never allowed' => fn ($r) => '<span class="small muted">' . e(implode(', ', SEPARATION_RULES[$r['code']] ?? []) ?: '—') . '</span>',
], fn ($r) => app_url('modules/admin/role-details.php', ['id' => $r['role_id']]));
card_close();
layout_workspace_end();
