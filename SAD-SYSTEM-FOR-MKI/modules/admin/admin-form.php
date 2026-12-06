<?php
/** Create or edit a department admin account. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_SUPER_ADMIN);
require_permission('admins.manage');
$id = (int) ($_GET['id'] ?? 0);
handle_post(function () use ($id) {
    $name = require_text('full_name', 2, 'Full name', 160);
    $role = (string) input('role');
    if (!$id || (string) ($_POST['password'] ?? '') !== '') {
        require_password_confirmation();
    }
    if ($id) {
        update_admin($id, $name, $role, (string) ($_POST['password'] ?? ''));
        return 'Admin account saved.';
    }
    $newId = create_admin(require_email(), $name, $role, (string) ($_POST['password'] ?? ''));
    return ['redirect' => 'modules/admin/user-details.php', 'query' => ['id' => $newId], 'message' => 'Admin account created. Share the temporary password securely.'];
});
$u = $id ? get_user_row($id) : null;
if ($id && (!$u || !in_array($u['role'], STAFF_ROLES, true))) {
    redirect_to('modules/admin/admins.php');
}
$roleOptions = [];
foreach (STAFF_ROLES as $r) {
    $roleOptions[$r] = ROLE_LABEL[$r];
}
layout_workspace_start($u ? 'Edit admin' : 'New admin', 'admin');
page_header($u ? 'Edit ' . $u['email'] : 'New admin account', $u ? status_badge($u['status']) : 'Creates a department account that can sign in right away.', ['Admin Accounts', $u ? 'Edit' : 'New'],
    $u ? button_link(app_url('modules/admin/user-details.php', ['id' => $u['user_id']]), 'Status & overrides') : '');
card_open();
echo '<form method="post" class="form-grid">' . csrf_field()
    . field('full_name', 'Full name', old('full_name', $u['display_name'] ?? ''), 'text', 'required')
    . ($u ? field('email_ro', 'Email', $u['email'], 'email', 'disabled') : field('email', 'Email', old('email'), 'email', 'required'))
    . select_field('role', 'Department role', $roleOptions, old('role', $u['role'] ?? ROLE_PURCHASING))
    . field('password', $u ? 'Reset password (leave blank to keep)' : 'Temporary password', '', 'password', ($u ? '' : 'required ') . 'minlength="8" autocomplete="new-password"')
    . field('password_confirm', $u ? 'Confirm reset password' : 'Confirm temporary password', '', 'password', ($u ? '' : 'required ') . 'minlength="8" autocomplete="new-password" data-match="f_password"')
    . '<div class="full form-actions">' . button_link(app_url('modules/admin/admins.php'), 'Cancel') . '<button class="btn btn-primary" type="submit"' . confirm_attr('Save') . '>' . btn_text('Save') . '</button></div></form>';
card_close();
layout_workspace_end();
