<?php
/**
 * Payment gateway sync (simulated GCash / Maya / InstaPay). E-wallet and e-bank payments get a
 * gateway_transactions row at checkout. Providers report results through a signed webhook
 * (api/gateway-webhook.php), stored once each in gateway_events.
 * A provider confirmation never verifies a payment by itself: Finance still verifies it.
 */

function open_gateway_transaction(int $paymentId, string $methodCode, string $paymentNumber, ?string $reference): void
{
    $provider = PROVIDER_FOR_METHOD[$methodCode] ?? null;
    if (!$provider) {
        return;
    }
    exec_sql("INSERT INTO gateway_transactions (payment_id, provider, external_reference, idempotency_key, provider_status)
              VALUES (?, ?, ?, ?, 'pending') ON DUPLICATE KEY UPDATE updated_at = updated_at",
        [$paymentId, $provider, $reference ?: null, $paymentNumber]);
    wallet_link_payment($paymentId, $methodCode, $reference);
}

function gateway_sign(string $rawBody): string
{
    return hash_hmac('sha256', $rawBody, GATEWAY_WEBHOOK_SECRET);
}

/**
 * Process one provider event. $event = ['id' => ..., 'type' => 'payment.succeeded|payment.failed|payment.pending',
 * 'data' => ['reference' => ..., 'amount' => ..., 'provider_reference' => ...]].
 */
function gateway_handle_event(string $provider, array $event): array
{
    $statusFor = ['payment.succeeded' => 'succeeded', 'payment.failed' => 'failed', 'payment.pending' => 'pending'];
    if (!in_array($provider, PROVIDER_FOR_METHOD, true)) {
        fail('Unknown provider');
    }
    if (empty($event['id']) || !isset($statusFor[$event['type'] ?? '']) || empty($event['data']['reference'])) {
        fail('Malformed event');
    }
    $ref = (string) $event['data']['reference'];
    if (one('SELECT 1 FROM gateway_events WHERE provider = ? AND external_event_id = ?', [$provider, $event['id']])) {
        return ['received' => true, 'duplicate' => true];
    }
    $t = one('SELECT gt.*, p.status AS payment_status, p.amount, p.payment_number FROM gateway_transactions gt JOIN payments p ON p.payment_id = gt.payment_id
               WHERE gt.provider = ? AND (gt.external_reference = ? OR gt.idempotency_key = ?) FOR UPDATE', [$provider, $ref, $ref]);
    if (!$t) {
        exec_sql("INSERT INTO gateway_events (gateway_transaction_id, provider, external_event_id, event_type, processing_status, processed_at, error_note)
                  VALUES (NULL, ?, ?, ?, 'unmatched', NOW(), ?)", [$provider, $event['id'], $event['type'], "No transaction for reference {$ref}"]);
        return ['received' => true, 'matched' => false];
    }
    $status = $statusFor[$event['type']];
    $error = null;
    if ($status === 'succeeded' && isset($event['data']['amount']) && abs((float) $event['data']['amount'] - (float) $t['amount']) > 0.009) {
        $status = 'amount_mismatch';
        $error = 'Provider reported ' . money($event['data']['amount']) . '; payment is ' . money($t['amount']);
    }
    exec_sql('INSERT INTO gateway_events (gateway_transaction_id, provider, external_event_id, event_type, processing_status, processed_at, error_note)
              VALUES (?, ?, ?, ?, ?, NOW(), ?)', [$t['gateway_transaction_id'], $provider, $event['id'], $event['type'], $error ? 'failed' : 'processed', $error]);
    exec_sql('UPDATE gateway_transactions SET provider_status = ?, external_reference = COALESCE(?, external_reference), updated_at = NOW() WHERE gateway_transaction_id = ?',
        [$status, $event['data']['provider_reference'] ?? null, $t['gateway_transaction_id']]);
    audit('gateway.event_processed', 'gateway_transactions', $t['payment_number'], ['provider' => $provider, 'event' => $event['type'], 'status' => $status], $error ? 'failure' : 'success', true);
    return ['received' => true, 'matched' => true, 'status' => $status];
}

/** Demo helper for Finance: pretend the provider sent its confirmation now (same code path as the webhook). */
function gateway_simulate_confirmation(int $paymentId): void
{
    $t = one('SELECT gt.*, p.amount FROM gateway_transactions gt JOIN payments p ON p.payment_id = gt.payment_id WHERE gt.payment_id = ?', [$paymentId]);
    if (!$t) {
        fail('This payment has no gateway transaction.');
    }
    if ($t['provider_status'] === 'succeeded') {
        fail('The provider already confirmed this payment.');
    }
    gateway_handle_event($t['provider'], ['id' => 'evt_sim_' . bin2hex(random_bytes(6)), 'type' => 'payment.succeeded',
        'data' => ['reference' => $t['idempotency_key'], 'amount' => (float) $t['amount']]]);
    audit('gateway.simulated', 'gateway_transactions', $t['idempotency_key'], ['provider' => $t['provider']]);
}

function gateway_for_payment(int $paymentId): array
{
    $t = one('SELECT * FROM gateway_transactions WHERE payment_id = ?', [$paymentId]);
    return ['transaction' => $t, 'events' => $t ? q('SELECT * FROM gateway_events WHERE gateway_transaction_id = ? ORDER BY received_at', [$t['gateway_transaction_id']]) : []];
}

function gateway_sync_overview(): array
{
    return [
        'kpis' => one("SELECT SUM(gt.provider_status = 'succeeded' AND p.status = 'pending') AS confirmed_awaiting_finance,
                              SUM(gt.provider_status = 'pending' AND p.status = 'pending') AS awaiting_provider,
                              SUM(gt.provider_status IN ('failed','amount_mismatch')) AS failed,
                              (SELECT COUNT(*) FROM gateway_events WHERE processing_status = 'unmatched') AS unmatched_events
                         FROM gateway_transactions gt JOIN payments p ON p.payment_id = gt.payment_id") ?? [],
        'transactions' => q('SELECT gt.*, p.payment_number, p.amount, p.status AS payment_status, o.order_number FROM gateway_transactions gt
                               JOIN payments p ON p.payment_id = gt.payment_id JOIN sales_orders o ON o.order_id = p.order_id
                              ORDER BY (gt.provider_status = "succeeded" AND p.status = "pending") DESC, gt.updated_at DESC LIMIT 60'),
        'events' => q('SELECT e.*, p.payment_number FROM gateway_events e LEFT JOIN gateway_transactions gt ON gt.gateway_transaction_id = e.gateway_transaction_id
                         LEFT JOIN payments p ON p.payment_id = gt.payment_id ORDER BY e.received_at DESC LIMIT 15'),
    ];
}
