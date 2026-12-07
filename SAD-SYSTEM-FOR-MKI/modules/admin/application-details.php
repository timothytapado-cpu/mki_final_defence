<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_SUPER_ADMIN);
require_permission('b2b.approve');
$id = (int) ($_GET['id'] ?? 0);
handle_post(function () use ($id) {
    if (input('action') === 'credit_limit') {
        $a = one('SELECT business_id FROM business_applications WHERE application_id = ?', [$id]);
        $raw = trim((string) input('credit_limit'));
        set_credit_limit((int) ($a['business_id'] ?? 0), $raw === '' ? null : (float) clean_number($raw));
        return 'Credit limit saved.';
    }
    $decision = input('decision') === 'approved' ? 'approved' : 'rejected';
    $reason = $decision === 'approved' ? trim((string) input('reason')) ?: 'Documents verified' : require_text('reason', 5, 'Reason', 500);
    $raw = trim((string) input('credit_limit'));
    review_application($id, $decision, $reason, input_int('due_days', 30), $raw === '' ? null : (float) clean_number($raw));
    return $decision === 'approved' ? 'Business approved. The partner can now order.' : 'Application rejected. The business can correct and resubmit.';
});
$d = application_detail($id);
layout_workspace_start('Application', 'admin');
if (!$d) {
    empty_state('Application not found', '', button_link(app_url('modules/admin/approvals.php'), 'Back', 'default'));
    layout_workspace_end();
    exit;
}
$a = $d['application'];
$actions = $a['status'] === 'pending' ? modal_button('approve-modal', 'Approve', 'success') . modal_button('reject-modal', 'Reject', 'danger') : '';
page_header($a['business_name'], e($a['reference']) . ' ' . status_badge($a['status']), ['B2B Applications', $a['reference']], $actions);
echo '<div class="two-col-wide"><div class="stack">';
card_open('Business details');
detail_list([['Business name', e($a['business_name'])], ['Contact person', e($a['contact_name'])], ['Email', e($a['contact_email'])], ['Phone', e($a['phone'])], ['Company TIN', e($a['tin'] ?? '—')], ['Billing address', e($a['business_address'])], ['Shipping address', e($a['shipping_address'] ?? '—')],
    ['Submitted', e(fmt_datetime($a['submitted_at']))], ['Application no.', (string) (int) $a['application_no']], ['Account status', status_badge($a['account_status'])]]);
card_close();
if ($a['status'] !== 'pending') {
    card_open('Decision');
    detail_list([['Decision', status_badge($a['status'])], ['By', e($a['reviewed_by_email'])], ['When', e(fmt_datetime($a['reviewed_at']))], ['Reason', e($a['review_reason'])]]);
    card_close();
}
if ($a['status'] === 'approved') {
    $credit = b2b_credit_status((int) $a['user_id']);
    card_open('Credit limit');
    detail_list([['Credit limit', $credit['limit'] === null ? 'No limit' : money($credit['limit'])], ['Outstanding balance', money($credit['outstanding'])],
        ['Credit used (pay after delivery)', money($credit['credit_used'])], ['Available credit', $credit['limit'] === null ? '—' : money($credit['available'])], ['Overdue orders', num($credit['overdue_count'])]]);
    echo '<form method="post" class="form-actions">' . csrf_field() . '<input type="hidden" name="action" value="credit_limit">'
        . money_field('credit_limit', 'New credit limit (blank = no limit)', $credit['limit'] === null ? '' : $credit['limit']) . field_help('Usual range: ₱100,000 to ₱150,000.')
        . '<button class="btn btn-primary" type="submit"' . confirm_attr('Save limit') . '>' . btn_text('Save limit') . '</button></form>';
    card_close();
}
echo '</div><div class="stack">';
card_open('Documents');
data_table($d['documents'], [
    'Type' => fn ($doc) => e($doc['document_type']),
    'File' => fn ($doc) => '<a class="link" target="_blank" href="' . e(app_url('modules/admin/document.php', ['id' => $doc['document_id']])) . '">' . e($doc['original_filename']) . '</a>',
    'Uploaded' => fn ($doc) => e(fmt_short($doc['uploaded_at'])),
], null, 'No documents were uploaded.');
card_close();
if ($d['previous']) {
    card_open('Earlier applications');
    data_table($d['previous'], ['No.' => fn ($p) => (int) $p['application_no'], 'Status' => fn ($p) => status_badge($p['status']), 'Reason' => fn ($p) => e($p['review_reason'] ?: '—'), 'Reviewed' => fn ($p) => e(fmt_short($p['reviewed_at']))],
        fn ($p) => app_url('modules/admin/application-details.php', ['id' => $p['application_id']]));
    card_close();
}
echo '</div></div>';
modal_open('approve-modal', 'Approve business');
echo '<input type="hidden" name="decision" value="approved">' . field('due_days', 'Payment terms (days after delivery)', '30', 'number', 'min="0" max="120" required')
    . money_field('credit_limit', 'Credit limit (blank = no limit)', '100000') . field_help('Usual range: ₱100,000 to ₱150,000 of pay-after-delivery orders at a time.')
    . textarea_field('reason', 'Note (optional)', 'Documents verified');
modal_close('Approve and activate', 'success');
modal_open('reject-modal', 'Reject application');
echo '<input type="hidden" name="decision" value="rejected">' . textarea_field('reason', 'Reason (shown to the business)', '', 'required minlength="5" placeholder="e.g. Business permit is expired. Please upload a valid permit."');
modal_close('Reject', 'danger');
layout_workspace_end();
