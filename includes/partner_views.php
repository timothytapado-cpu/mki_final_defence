<?php
/** Application history card shared by the partner status and documents pages. */
function render_applications(array $apps): void
{
    foreach ($apps as $a) {
        $tone = ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red'][$a['status']] ?? 'slate';
        card_open('Application ' . $a['reference'], 'mt', badge(ucfirst($a['status']), $tone));
        detail_list([['Submitted', e(fmt_datetime($a['submitted_at']))], ['Business', e($a['business_name'])], ['Contact', e($a['contact_name']) . ' · ' . e($a['phone'])],
            ['Address', e($a['business_address'])], ['Reviewed', e(fmt_datetime($a['reviewed_at']))], ['Review note', e($a['review_reason'])]]);
        echo '<p class="strong mt small">Documents</p>';
        if (!$a['documents']) {
            echo '<p class="small muted">No documents uploaded.</p>';
        }
        echo '<ul class="list-plain">';
        foreach ($a['documents'] as $d) {
            echo '<li><span>' . e($d['document_type']) . '</span><span class="muted">' . e($d['original_filename']) . '</span></li>';
        }
        echo '</ul>';
        card_close();
    }
}
