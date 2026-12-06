<?php
/** Retail customer profile and saved delivery addresses. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = shop_user('B2C');
handle_post(function () use ($user) {
    $action = (string) input('action');
    if ($action === 'profile') {
        update_profile($user);
        return 'Profile saved.';
    }
    if ($action === 'address') {
        save_address($user['id'], input_int('address_id'));
        return 'Address saved.';
    }
    if ($action === 'remove_address') {
        remove_address($user['id'], input_int('address_id'));
        return 'Address removed.';
    }
    return null;
});
$profile = one('SELECT * FROM customer_profiles WHERE user_id = ?', [$user['id']]) ?? [];
$addresses = list_addresses($user['id']);
$stats = spend_stats($user['id']);
layout_retail_start('Profile');
page_header('Profile & addresses', 'Member since ' . e(fmt_date((string) scalar('SELECT created_at FROM users WHERE user_id = ?', [$user['id']]))));
echo '<div class="two-col"><div class="stack">';
card_open('Personal details');
echo '<form method="post" class="form-grid">' . csrf_field() . '<input type="hidden" name="action" value="profile">'
    . field('full_name', 'Full name', old('full_name', $profile['full_name'] ?? ''), 'text', 'required')
    . field('phone', 'Mobile number', old('phone', $profile['phone'] ?? ''), 'tel')
    . field('email_ro', 'Email', $user['email'], 'email', 'disabled')
    . '<div class="full form-actions"><button class="btn btn-primary" type="submit"' . confirm_attr('Save profile') . '>' . btn_text('Save profile') . '</button></div></form>';
card_close();
card_open('Saved addresses', '', modal_button('address-new', 'Add address', 'primary'));
data_table($addresses, [
    'Label' => fn ($a) => e($a['label'] ?: 'Address'),
    'Recipient' => fn ($a) => e($a['recipient_name']) . '<br><span class="small muted">' . e($a['phone']) . '</span>',
    'Address' => fn ($a) => e($a['address_text']),
    '' => fn ($a) => '<div class="row">' . modal_button('address-' . $a['address_id'], 'Edit') . post_button('Remove', ['action' => 'remove_address', 'address_id' => $a['address_id']], 'ghost-danger', 'Remove this address?') . '</div>',
], null, 'No saved addresses yet. Add one for faster checkout.');
card_close();
echo '</div><div class="stack">';
card_open('Your activity');
detail_list([['Orders placed', num($stats['orders'])], ['Total spent', money($stats['spent'])]]);
echo '<div class="row mt">' . button_link(app_url('modules/b2c/settings.php'), 'Account settings') . button_link(app_url('modules/b2c/payments.php'), 'Payment history') . '</div>';
card_close();
echo '</div></div>';
foreach (array_merge([['address_id' => 0, 'label' => '', 'recipient_name' => $profile['full_name'] ?? '', 'phone' => $profile['phone'] ?? '', 'address_text' => '']], $addresses) as $a) {
    modal_open($a['address_id'] ? 'address-' . $a['address_id'] : 'address-new', $a['address_id'] ? 'Edit address' : 'Add address');
    echo '<input type="hidden" name="action" value="address"><input type="hidden" name="address_id" value="' . (int) $a['address_id'] . '"><div class="form-grid">'
        . field('label', 'Label (e.g. Home, Office)', $a['label']) . field('recipient_name', 'Recipient name', $a['recipient_name'], 'text', 'required')
        . field('address_phone', 'Phone', $a['phone'], 'tel', 'required') . '<div class="full">' . textarea_field('address_text', 'Address', $a['address_text'], 'required') . '</div></div>';
    modal_close('Save address');
}
layout_retail_end();
