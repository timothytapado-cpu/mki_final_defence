<?php
/** Business profile (contact details) and password. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_B2B);
handle_post(function () use ($user) {
    if (input('action') === 'profile') {
        update_profile($user);
        return 'Business profile saved.';
    }
    return handle_password_post();
});
$p = one('SELECT * FROM business_profiles WHERE user_id = ?', [$user['id']]) ?? [];
$nav = $user['status'] === 'active' ? null : [['status.php', 'Application status', 'doc'], ['profile.php', 'Business Profile', 'users']];
layout_workspace_start('Business Profile', 'b2b', $nav);
page_header('Business Profile', e($user['email']));
echo '<div class="two-col-wide">';
card_open('Business details');
echo '<form method="post" class="form-grid">' . csrf_field() . '<input type="hidden" name="action" value="profile">'
    . field('business_name_ro', 'Business name', $p['business_name'] ?? '', 'text', 'disabled')
    . field('contact_name', 'Contact person', old('contact_name', $p['contact_name'] ?? ''), 'text', 'required')
    . field('phone', 'Phone number', old('phone', $p['phone'] ?? ''), 'tel', 'required')
    . field('tin_ro', 'Company TIN', $p['tin'] ?? '', 'text', 'disabled')
    . '<div class="full">' . textarea_field('business_address', 'Company billing address', old('business_address', $p['business_address'] ?? ''), 'required') . '</div>'
    . '<div class="full">' . textarea_field('shipping_address', 'Company shipping address', old('shipping_address', $p['shipping_address'] ?? '')) . '</div>'
    . '<p class="full small muted">To change the registered company name or TIN, contact MKI so the Super Admin can review it.</p>'
    . '<div class="full form-actions"><button class="btn btn-primary" type="submit"' . confirm_attr('Save') . '>' . btn_text('Save') . '</button></div></form>';
card_close();
password_card();
echo '</div>';
layout_workspace_end();
