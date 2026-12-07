<?php
/** System settings: general, delivery fees, VAT and security. Every change is audited with before / after values. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_SUPER_ADMIN);
require_permission('settings.manage');
$section = in_array($_GET['section'] ?? '', ['vat', 'security'], true) ? $_GET['section'] : 'general';
handle_post(function () {
    if (input('action') === 'email') {
        change_email((string) input('new_email'), (string) ($_POST['email_password'] ?? ''));
        return ['redirect' => 'modules/admin/settings.php', 'query' => ['section' => 'security'], 'message' => 'Email address changed. Use the new address the next time you sign in.'];
    }
    if (input('action') === 'password') {
        change_password((string) ($_POST['current_password'] ?? ''), (string) ($_POST['new_password'] ?? ''), (string) ($_POST['confirm_password'] ?? ''));
        return ['redirect' => 'modules/admin/settings.php', 'query' => ['section' => 'security'], 'message' => 'Password changed.'];
    }
    $key = (string) input('setting');
    update_setting($key, $_POST);
    return 'Settings saved.';
});
$titles = ['general' => 'System Settings', 'vat' => 'VAT Configuration', 'security' => 'Account & Security'];
layout_workspace_start($titles[$section], 'admin');
page_header($titles[$section], 'Changes apply immediately and are recorded in the audit trail.');
$form = function (string $key, string $title, string $fields) {
    card_open($title, 'mt');
    echo '<form method="post" class="form-grid">' . csrf_field() . '<input type="hidden" name="setting" value="' . e($key) . '">' . $fields
        . '<div class="full form-actions"><button class="btn btn-primary" type="submit"' . confirm_attr('Save') . '>' . btn_text('Save') . '</button></div></form>';
    card_close();
};
if ($section === 'general') {
    $g = get_setting('general');
    $fee = get_setting('delivery_fee');
    $form('general', 'Company', field('company_name', 'Company name', old('company_name', $g['company_name'] ?? ''), 'text', 'required')
        . field('support_email', 'Support email', old('support_email', $g['support_email'] ?? ''), 'email', 'required')
        . field('support_phone', 'Support phone', old('support_phone', $g['support_phone'] ?? ''), 'text', 'required')
        . '<div class="full">' . checkbox_field('maintenance_mode', 'Maintenance mode (informational banner)', !empty($g['maintenance_mode'])) . '</div>');
    $form('delivery_fee', 'Delivery fees', money_field('B2C', 'Retail (B2C) delivery fee', old('B2C', $fee['B2C'] ?? 0), 'required')
        . money_field('B2B', 'Business (B2B) delivery fee', old('B2B', $fee['B2B'] ?? 0), 'required'));
    $os = order_settings();
    $form('orders', 'Order rules', money_field('free_delivery_threshold', 'Free B2C delivery from (0 = off)', old('free_delivery_threshold', $os['free_delivery_threshold']), 'required')
        . field('payment_window_hours', 'Hours to fix a rejected or missing payment before auto-cancel', old('payment_window_hours', $os['payment_window_hours']), 'number', 'min="1" max="168" required')
        . field('max_delivery_attempts', 'Failed deliveries before auto-cancel', old('max_delivery_attempts', $os['max_delivery_attempts']), 'number', 'min="1" max="10" required'));
    $acc = payment_accounts();
    $accFields = '';
    foreach (QR_METHODS as $code) {
        $a = $acc[$code];
        $accFields .= '<h3 class="full form-section">' . e($a['label']) . '</h3>'
            . field("{$code}_account_name", 'Account name', old("{$code}_account_name", $a['account_name']), 'text', 'required maxlength="60"')
            . field("{$code}_account_number", $code === 'BANK_TRANSFER' ? 'Bank account number' : 'Mobile number', old("{$code}_account_number", $a['account_number']), 'text', 'required pattern="[0-9 \-]{8,19}"')
            . ($code === 'BANK_TRANSFER' ? field("{$code}_label", 'Bank name shown to customers', old("{$code}_label", $a['label']), 'text', 'required maxlength="30"')
                . field("{$code}_bank_code", 'Bank code (SWIFT/BIC)', old("{$code}_bank_code", $a['bank_code']), 'text', 'required maxlength="11"') : '');
    }
    $form('payment_accounts', 'E-payment accounts (shown in the payment QR codes)', $accFields
        . '<p class="full small muted">Customers scan a QR with these details and the exact amount at checkout, on unpaid orders and when partners pay a balance.</p>');
} elseif ($section === 'vat') {
    $v = get_setting('vat');
    $form('vat', 'Value-added tax', field('rate_percent', 'VAT rate (%)', old('rate_percent', round((float) ($v['rate'] ?? 0.12) * 100, 2)), 'number', 'step="0.01" min="0" max="50" required')
        . field('tin', 'Company TIN', old('tin', $v['tin'] ?? ''), 'text', 'required')
        . '<div class="full">' . checkbox_field('retail_prices_include_vat', 'Retail (B2C) prices already include VAT', !empty($v['retail_prices_include_vat'])) . '</div>'
        . '<p class="full small muted">B2B prices are always before VAT. Leave the box unticked to follow the Top Tokyo Grocers store, where retail prices are before VAT and VAT is added at checkout. Existing orders keep the rate and rule they were placed with.</p>');
} else {
    $me = current_user();
    $min = password_min_length();
    $lastPw = scalar("SELECT MAX(created_at) FROM audit_logs WHERE action = 'auth.password_changed' AND entity_key = ?", [(string) $me['id']]);
    echo '<div class="two-col mt">';
    card_open('Account access');
    detail_list([['Email address (sign-in)', '<span class="strong">' . e($me['email']) . '</span>'], ['Role', e(ROLE_LABEL[$me['role']] ?? $me['role'])],
        ['Password last changed', $lastPw ? e(fmt_datetime($lastPw)) : 'Not changed yet']]);
    echo '<h3 class="mt" style="font-size:15px">Change email</h3>'
        . '<form method="post" class="form-grid">' . csrf_field() . '<input type="hidden" name="action" value="email">'
        . field('new_email', 'New email address', old('new_email'), 'email', 'required autocomplete="email"')
        . field('email_password', 'Current password (to confirm it is you)', '', 'password', 'required autocomplete="current-password"')
        . '<div class="full form-actions"><button class="btn btn-primary" type="submit"' . confirm_attr('Change email') . '>' . btn_text('Change email') . '</button></div></form>';
    card_close();
    card_open('Change password');
    echo '<form method="post" class="form-grid">' . csrf_field() . '<input type="hidden" name="action" value="password">'
        . '<div class="full">' . field('current_password', 'Current password', '', 'password', 'required autocomplete="current-password"') . '</div>'
        . field('new_password', 'New password', '', 'password', 'required autocomplete="new-password" minlength="' . $min . '"')
        . field('confirm_password', 'Confirm new password', '', 'password', 'required autocomplete="new-password" data-match="f_new_password" minlength="' . $min . '"')
        . '<p class="full small muted">At least ' . $min . ' characters, with upper- and lower-case letters, a number and a symbol. It must differ from the current password.</p>'
        . '<div class="full form-actions"><button class="btn btn-primary" type="submit"' . confirm_attr('Change password') . '>' . btn_text('Change password') . '</button></div></form>';
    card_close();
    echo '</div>';
    $s = get_setting('security');
    $form('security', 'Sign-in rules (all accounts)', field('password_min_length', 'Minimum password length', old('password_min_length', $s['password_min_length'] ?? 8), 'number', 'min="8" max="64" required')
        . field('session_hours', 'Session length (hours)', old('session_hours', $s['session_hours'] ?? 12), 'number', 'min="1" max="72" required')
        . field('max_login_attempts', 'Max login attempts (account locks for 15 minutes)', old('max_login_attempts', $s['max_login_attempts'] ?? 5), 'number', 'min="3" max="20" required'));
}
layout_workspace_end();
