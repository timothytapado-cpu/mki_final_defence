<?php
/** Account & documents: account status, payment terms and the application history with its documents. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = shop_user('B2B');
$account = own_business_account($user);
$term = $account['term'];
layout_workspace_start('Account & Documents', 'b2b');
page_header('Account & Documents', 'Your verified business account.');
grid_open(3);
metric('Account status', ucfirst($user['status']), 'Approved by the Super Admin', 'ok');
metric('Payment terms', $term ? (int) $term['due_days'] . ' days' : 'None', $term ? 'Effective ' . fmt_date($term['effective_at']) : 'Prepaid or on delivery');
metric('Applications', num(count($account['applications'])), 'Submitted');
grid_close();
render_applications($account['applications']);
layout_workspace_end();
