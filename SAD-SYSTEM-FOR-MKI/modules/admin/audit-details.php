<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_SUPER_ADMIN);
require_permission('audit.view');
$a = audit_entry((int) ($_GET['id'] ?? 0));
layout_workspace_start('Audit entry', 'admin');
if (!$a) {
    empty_state('Entry not found', '');
} else {
    page_header('Audit entry #' . $a['audit_id'], '<code>' . e($a['action']) . '</code>', ['Audit Trail', '#' . $a['audit_id']]);
    card_open();
    $changes = $a['changes'] ? json_encode(json_decode($a['changes'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
    detail_list([['When', e(fmt_datetime($a['created_at']))], ['Actor', e($a['actor'] ?: 'System') . ' · ' . e($a['actor_type'])], ['Role', e($a['role'])], ['Action', '<code>' . e($a['action']) . '</code>'],
        ['Record', e(trim(($a['entity_name'] ?? '') . ' ' . ($a['entity_key'] ?? '')))], ['Outcome', badge($a['outcome'], $a['outcome'] === 'success' ? 'green' : 'red')],
        ['IP address', e($a['ip_address'])], ['Request', e($a['request_id'])], ['Details', $changes ? '<pre class="small" style="white-space:pre-wrap;margin:0">' . e($changes) . '</pre>' : null]]);
    card_close();
}
layout_workspace_end();
