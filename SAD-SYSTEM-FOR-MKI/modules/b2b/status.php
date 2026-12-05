<?php
/** Where a business account waits while its application is reviewed, or resubmits after a rejection. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = require_role(ROLE_B2B);
if ($user['status'] === 'active') {
    redirect_to('modules/b2b/index.php');
}
handle_post(function () use ($user) {
    resubmit_business($user);
    audit('business.resubmitted', 'users', $user['id']);
    return 'Application resubmitted. The Super Admin will review it again.';
});
$account = own_business_account($user);
$p = $account['profile'] ?? [];
$latest = $account['applications'][0] ?? null;
layout_workspace_start('Application status', 'b2b', [['status.php', 'Application status', 'doc'], ['profile.php', 'Business Profile', 'users']]);
page_header('Business account application', 'Reference ' . e($latest['reference'] ?? '—'));
if ($user['status'] === 'pending') {
    notice('<strong>Your application is under review.</strong> The Super Admin checks your business details and documents. You will be notified here once it is decided, usually within 1 to 2 business days.', 'amber');
} elseif ($user['status'] === 'rejected') {
    notice('<strong>Your application was not approved.</strong> ' . e($latest['review_reason'] ?? '') . ' You can correct your details and resubmit below.', 'red');
} else {
    notice('This account is ' . e($user['status']) . '. Contact Metro Kitchen Innovations for help.', 'red');
}
if ($user['status'] === 'rejected') {
    card_open('Resubmit your application', 'mt');
    echo '<form method="post" enctype="multipart/form-data" class="form-grid">' . csrf_field()
        . field('business_name', 'Business name', old('business_name', $p['business_name'] ?? ''), 'text', 'required')
        . field('contact_name', 'Contact person', old('contact_name', $p['contact_name'] ?? ''), 'text', 'required')
        . field('phone', 'Phone number', old('phone', $p['phone'] ?? ''), 'tel', 'required')
        . '<div class="full">' . textarea_field('business_address', 'Business address', old('business_address', $p['business_address'] ?? ''), 'required') . '</div>';
    foreach (BUSINESS_DOC_TYPES as $i => $type) {
        echo '<label class="field"><span>' . e($type) . '</span><input type="file" name="doc_file_' . $i . '" accept=".pdf,.png,.jpg,.jpeg"><input type="hidden" name="doc_type_' . $i . '" value="' . e($type) . '"></label>';
    }
    echo '<div class="full form-actions"><button class="btn btn-primary" type="submit">Resubmit application</button></div></form>';
    card_close();
}
render_applications($account['applications']);
layout_workspace_end();
