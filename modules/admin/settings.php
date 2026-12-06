<?php
/** System settings: general, delivery fees, VAT and security. Every change is audited with before / after values. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_SUPER_ADMIN);
require_permission('settings.manage');
$section = in_array($_GET['section'] ?? '', ['vat', 'security'], true) ? $_GET['section'] : 'general';
handle_post(function () {
    $key = (string) input('setting');
    update_setting($key, $_POST);
    return 'Settings saved.';
});
$titles = ['general' => 'System Settings', 'vat' => 'VAT Configuration', 'security' => 'Security Settings'];
layout_workspace_start($titles[$section], 'admin');
page_header($titles[$section], 'Changes apply immediately and are recorded in the audit trail.');
$form = function (string $key, string $title, string $fields) {
    card_open($title, 'mt');
    echo '<form method="post" class="form-grid">' . csrf_field() . '<input type="hidden" name="setting" value="' . e($key) . '">' . $fields
        . '<div class="full form-actions"><button class="btn btn-primary" type="submit">' . btn_text('Save') . '</button></div></form>';
    card_close();
};
if ($section === 'general') {
    $g = get_setting('general');
    $fee = get_setting('delivery_fee');
    $form('general', 'Company', field('company_name', 'Company name', old('company_name', $g['company_name'] ?? ''), 'text', 'required')
        . field('support_email', 'Support email', old('support_email', $g['support_email'] ?? ''), 'email', 'required')
        . field('support_phone', 'Support phone', old('support_phone', $g['support_phone'] ?? ''), 'text', 'required')
        . '<div class="full">' . checkbox_field('maintenance_mode', 'Maintenance mode (informational banner)', !empty($g['maintenance_mode'])) . '</div>');
    $form('delivery_fee', 'Delivery fees', field('B2C', 'Retail (B2C) delivery fee ₱', old('B2C', $fee['B2C'] ?? 0), 'number', 'step="0.01" min="0" required')
        . field('B2B', 'Business (B2B) delivery fee ₱', old('B2B', $fee['B2B'] ?? 0), 'number', 'step="0.01" min="0" required'));
    $os = order_settings();
    $form('orders', 'Order rules', field('free_delivery_threshold', 'Free B2C delivery from ₱ (0 = off)', old('free_delivery_threshold', $os['free_delivery_threshold']), 'number', 'step="0.01" min="0" required')
        . field('payment_window_hours', 'Hours to fix a rejected or missing payment before auto-cancel', old('payment_window_hours', $os['payment_window_hours']), 'number', 'min="1" max="168" required')
        . field('max_delivery_attempts', 'Failed deliveries before auto-cancel', old('max_delivery_attempts', $os['max_delivery_attempts']), 'number', 'min="1" max="10" required'));
} elseif ($section === 'vat') {
    $v = get_setting('vat');
    $form('vat', 'Value-added tax', field('rate_percent', 'VAT rate (%)', old('rate_percent', round((float) ($v['rate'] ?? 0.12) * 100, 2)), 'number', 'step="0.01" min="0" max="50" required')
        . field('tin', 'Company TIN', old('tin', $v['tin'] ?? ''), 'text', 'required')
        . '<div class="full">' . checkbox_field('retail_prices_include_vat', 'Retail (B2C) prices already include VAT', !empty($v['retail_prices_include_vat'])) . '</div>'
        . '<p class="full small muted">B2B prices are always before VAT. Leave the box unticked to follow the Top Tokyo Grocers store, where retail prices are before VAT and VAT is added at checkout. Existing orders keep the rate and rule they were placed with.</p>');
} else {
    $s = get_setting('security');
    $form('security', 'Sign-in and passwords', field('password_min_length', 'Minimum password length', old('password_min_length', $s['password_min_length'] ?? 8), 'number', 'min="8" max="64" required')
        . field('session_hours', 'Session length (hours)', old('session_hours', $s['session_hours'] ?? 12), 'number', 'min="1" max="72" required')
        . field('max_login_attempts', 'Max login attempts (account locks for 15 minutes)', old('max_login_attempts', $s['max_login_attempts'] ?? 5), 'number', 'min="3" max="20" required'));
}
layout_workspace_end();
