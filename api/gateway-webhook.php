<?php
/**
 * Payment provider webhook (simulated GCash / Maya / InstaPay).
 * POST api/gateway-webhook.php?provider=gcash with a JSON body and header X-Signature: hex HMAC-SHA256 of the body
 * using GATEWAY_WEBHOOK_SECRET. A confirmation never verifies a payment: Finance still verifies it.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST only']);
    exit;
}
$raw = (string) file_get_contents('php://input');
$sig = (string) ($_SERVER['HTTP_X_SIGNATURE'] ?? '');
$provider = (string) ($_GET['provider'] ?? '');
if ($sig === '' || !hash_equals(gateway_sign($raw), $sig)) {
    audit('gateway.bad_signature', 'gateway_events', $provider, null, 'denied', true);
    http_response_code(401);
    echo json_encode(['error' => 'Invalid signature']);
    exit;
}
$event = json_decode($raw, true);
try {
    $result = tx(fn () => gateway_handle_event($provider, is_array($event) ? $event : []));
    echo json_encode($result);
} catch (AppError $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
}
