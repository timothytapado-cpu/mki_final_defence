<?php
/**
 * Simulated e-wallet: has this QR payment been made yet? The checkout page asks every few seconds and fills in the
 * reference number once the customer taps Pay on the phone. GET ?t=<token from the QR box>.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
$t = wallet_token_read((string) ($_GET['t'] ?? ''));
if (!$t) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid link']);
    exit;
}
$row = wallet_find($t);
echo json_encode($row ? ['paid' => true, 'reference' => $row['reference'], 'reference_display' => wallet_ref_display($row['reference']),
    'amount' => money($row['amount']), 'method' => payment_accounts()[$t['method']]['label']] : ['paid' => false]);
