<?php
/** One account: activate / deactivate (with reason) and per-user permission overrides (separation rules enforced). */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$me = require_role(ROLE_SUPER_ADMIN);
require_permission('users.view');
$id = (int) ($_GET['id'] ?? 0);
handle_post(function () use ($id) {
    $action = (string) input('action');
    if ($action === 'status') {
        require_permission('admins.manage');
        set_account_status($id, (string) input('status'), require_text('reason', 5, 'Reason', 500));
        return 'Account status updated.';
    }
    if ($action === 'unlock') {
        require_permission('admins.manage');
        $email = (string) scalar('SELECT email FROM users WHERE user_id = ?', [$id]);
        unlock_login($email);
        return 'Sign-in unlocked. The user can try again now.';
    }
    if ($action === 'override') {
        require_permission('roles.manage');
        set_user_override($id, input_int('permission_id'), in_array(input('effect'), ['allow', 'deny', 'none'], true) ? (string) input('effect') : 'none', require_text('reason', 5, 'Reason', 500));
        return 'Permission override saved.';
    }
    return null;
});
$u = get_user_row($id);
layout_workspace_start($u['email'] ?? 'Account not found', 'admin');
if (!$u) {
    empty_state('Account not found', '', button_link(app_url('modules/admin/users.php'), 'Back', 'default'));
    layout_workspace_end();
    exit;
}
$self = $u['user_id'] == $me['id'];
$actions = '';
if (!$self && can('admins.manage')) {
    $actions = $u['status'] === 'deactivated' ? modal_button('status-modal', 'Reactivate account', 'success') : modal_button('status-modal', 'Deactivate account', 'danger');
}
if (in_array($u['role'], STAFF_ROLES, true)) {
    $actions .= button_link(app_url('modules/admin/admin-form.php', ['id' => $u['user_id']]), 'Edit admin');
}
$lock = login_lock_status($u['email']);
if ($lock['locked'] && can('admins.manage')) {
    $actions = post_button('Unlock sign-in', ['action' => 'unlock'], 'warning', 'Unlock sign-in for this account now?') . $actions;
}
page_header($u['business_name'] ?: $u['display_name'], e($u['email']) . ' · ' . e($u['role_name']) . ' ' . status_badge($u['status']), ['User Management', $u['email']], $actions);
if ($lock['locked']) {
    notice("Sign-in is locked after {$lock['failures']} failed attempts. It unlocks by itself in {$lock['minutes_left']} minute(s), or use Unlock sign-in.", 'red');
}
if ($u['role'] === ROLE_B2B && $u['status'] === 'pending') {
    notice('This business account is waiting for approval. Review it in <a class="link" href="' . e(app_url('modules/admin/approvals.php')) . '">B2B Applications</a>.', 'amber');
}
$perms = load_permissions((int) $u['user_id'], (int) scalar('SELECT role_id FROM users WHERE user_id = ?', [$id]), $u['role']);
$overrides = array_column(user_overrides($id), 'effect', 'code');
echo '<div class="two-col-wide"><div class="stack">';
card_open('Account');
detail_list([['Email', e($u['email'])], ['Role', e($u['role_name'])], ['Status', status_badge($u['status'])], ['Joined', e(fmt_datetime($u['created_at']))], ['Last login', e(fmt_datetime($u['last_login']))]]);
card_close();
card_open('Effective permissions');
echo $perms ? '<div class="row">' . implode(' ', array_map(fn ($c) => badge($c, isset($overrides[$c]) ? 'blue' : 'slate'), $perms)) . '</div>' : '<p class="empty">No permissions.</p>';
echo '<p class="small muted mt">Blue = granted by a user override. Separation-of-duty rules always win.</p>';
card_close();
echo '</div><div class="stack">';
card_open('Permission overrides', '', can('roles.manage') && !$self ? modal_button('override-modal', 'Change override', 'warning') : '');
data_table(user_overrides($id), ['Permission' => fn ($o) => '<code>' . e($o['code']) . '</code>', 'Description' => fn ($o) => e($o['description']), 'Effect' => fn ($o) => badge($o['effect'], $o['effect'] === 'allow' ? 'green' : 'red')], null, 'No overrides. The role permissions apply.');
card_close();
card_open('Recent activity by this account');
data_table(audit_by_actor($id, 10), ['When' => fn ($a) => e(fmt_short($a['created_at'])), 'Action' => fn ($a) => '<code>' . e($a['action']) . '</code>', 'Outcome' => fn ($a) => badge($a['outcome'], $a['outcome'] === 'success' ? 'green' : 'red')],
    fn ($a) => app_url('modules/admin/audit-details.php', ['id' => $a['audit_id']]), 'No activity.');
card_close();
echo '</div></div>';
modal_open('status-modal', $u['status'] === 'deactivated' ? 'Reactivate account' : 'Deactivate account');
echo '<input type="hidden" name="action" value="status"><input type="hidden" name="status" value="' . ($u['status'] === 'deactivated' ? 'active' : 'deactivated') . '">'
    . '<p class="small muted">' . ($u['status'] === 'deactivated' ? 'The person can sign in again.' : 'The person is signed out and cannot sign in until reactivated.') . '</p>'
    . textarea_field('reason', 'Reason (kept in the audit trail)', '', 'required minlength="5"');
modal_close($u['status'] === 'deactivated' ? 'Reactivate' : 'Deactivate', $u['status'] === 'deactivated' ? 'success' : 'danger');
$permOptions = [];
foreach (q('SELECT permission_id, code FROM permissions ORDER BY code') as $p) {
    $permOptions[$p['permission_id']] = $p['code'] . (is_forbidden_combo($u['role'], $p['code']) ? ' (blocked for this role)' : '');
}
modal_open('override-modal', 'Permission override');
echo '<input type="hidden" name="action" value="override">' . select_field('permission_id', 'Permission', $permOptions)
    . select_field('effect', 'Effect', ['allow' => 'Allow (add to this user)', 'deny' => 'Deny (remove from this user)', 'none' => 'Remove override (use role)'])
    . textarea_field('reason', 'Reason', '', 'required minlength="5"');
modal_close('Save override', 'warning');
layout_workspace_end();
