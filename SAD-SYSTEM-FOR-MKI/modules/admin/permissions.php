<?php
/** Role × permission matrix. Cells blocked by the separation rules cannot be granted. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_SUPER_ADMIN);
require_permission('roles.manage');
handle_post(function () {
    set_role_permission(input_int('role_id'), input_int('permission_id'), input('granted') === '1');
    return 'Permission matrix updated.';
});
$m = permission_matrix();
layout_workspace_start('Permission Matrix', 'admin');
page_header('Permission Matrix', 'Staff roles only. Click a cell to grant or revoke. Grey cells are blocked by the separation-of-duty rules.');
notice('B2C Retail Customer and B2B Business Partner are not listed: their shop permissions are fixed by the system and cannot be granted or revoked here.', 'blue');
card_open();
echo '<div class="table-wrap"><table class="table matrix"><thead><tr><th>Permission</th>';
foreach ($m['roles'] as $r) {
    echo '<th>' . e($r['name']) . '</th>';
}
echo '</tr></thead><tbody>';
foreach ($m['permissions'] as $p) {
    echo '<tr><td><code>' . e($p['code']) . '</code><br><span class="small muted">' . e($p['description']) . '</span></td>';
    foreach ($m['roles'] as $r) {
        $granted = isset($m['grants'][$r['role_id'] . ':' . $p['permission_id']]);
        if (is_forbidden_combo($r['code'], $p['code'])) {
            echo '<td class="blocked" title="Not allowed for this role">✕</td>';
            continue;
        }
        echo '<td>' . post_button($granted ? '✓' : '·', ['role_id' => $r['role_id'], 'permission_id' => $p['permission_id'], 'granted' => $granted ? '0' : '1'], $granted ? 'success' : 'ghost',
            ($granted ? 'Revoke ' : 'Grant ') . $p['code'] . ($granted ? ' from ' : ' to ') . $r['name'] . '?') . '</td>';
    }
    echo '</tr>';
}
echo '</tbody></table></div>';
card_close();
layout_workspace_end();
