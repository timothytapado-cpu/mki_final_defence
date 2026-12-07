<?php
/** Account settings: password change. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = shop_user('B2C');
handle_post(fn () => handle_password_post());
layout_retail_start('Account settings');
page_header('Account settings', 'Signed in as ' . e($user['email']));
echo '<div class="two-col"><div>';
password_card();
echo '</div><div>';
card_open('Privacy');
echo '<p class="small muted">Your personal details are visible only to you and to the staff who process your orders. Marketing sees aggregated figures only.</p>'
    . '<p class="mt"><a class="link" href="' . e(app_url('pages/privacy-policy.php')) . '">Read our privacy policy</a></p>';
card_close();
echo '</div></div>';
layout_retail_end();
