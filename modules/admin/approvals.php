<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_SUPER_ADMIN);
require_permission('b2b.approve');
$status = in_array($_GET['status'] ?? '', ['pending', 'approved', 'rejected', 'all'], true) ? $_GET['status'] : 'pending';
$rows = list_applications($status);
layout_workspace_start('B2B Applications', 'admin');
page_header('B2B Applications', 'Check each business and its documents before approving. Approval activates the account and sets payment terms.');
tabs(array_map(fn ($s) => [ucfirst($s), app_url('modules/admin/approvals.php', ['status' => $s]), $s === $status], ['pending', 'approved', 'rejected', 'all']));
card_open();
data_table($rows, [
    'Reference' => fn ($a) => e($a['reference']) . ((int) $a['application_no'] > 1 ? '<br><span class="small muted">Resubmission #' . (int) $a['application_no'] . '</span>' : ''),
    'Business' => fn ($a) => '<span class="strong">' . e($a['business_name']) . '</span><br><span class="small muted">' . e($a['contact_email']) . '</span>',
    'Contact' => fn ($a) => e($a['contact_name']) . '<br><span class="small muted">' . e($a['phone']) . '</span>',
    'Documents' => fn ($a) => num($a['document_count']),
    'Submitted' => fn ($a) => e(fmt_short($a['submitted_at'])),
    'Status' => fn ($a) => status_badge($a['status']),
], fn ($a) => app_url('modules/admin/application-details.php', ['id' => $a['application_id']]), 'No applications.');
card_close();
layout_workspace_end();
