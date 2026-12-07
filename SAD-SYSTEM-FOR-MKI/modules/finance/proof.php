<?php
/** Shows an uploaded proof of payment to Finance. Files in storage/ are never served directly. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_FINANCE);
require_permission('payments.view');
$p = one('SELECT payment_number, proof_object_key FROM payments WHERE payment_id = ?', [(int) ($_GET['id'] ?? 0)]);
if (!$p || !$p['proof_object_key']) {
    http_response_code(404);
    exit('No proof of payment.');
}
audit('payment.proof_viewed', 'payments', $p['payment_number']);
$ext = strtolower(pathinfo($p['proof_object_key'], PATHINFO_EXTENSION));
send_stored_file($p['proof_object_key'], ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'][$ext] ?? 'application/octet-stream', 'proof-' . $p['payment_number'] . '.' . $ext);
