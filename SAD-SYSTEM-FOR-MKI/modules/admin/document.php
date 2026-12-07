<?php
/** Serves a business document to the Super Admin. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_SUPER_ADMIN);
require_permission('b2b.approve');
$doc = one('SELECT * FROM business_documents WHERE document_id = ?', [(int) ($_GET['id'] ?? 0)]);
if (!$doc) {
    http_response_code(404);
    exit('Document not found.');
}
audit('business.document_viewed', 'business_documents', $doc['document_id']);
send_stored_file($doc['object_key'], $doc['mime_type'], $doc['original_filename']);
