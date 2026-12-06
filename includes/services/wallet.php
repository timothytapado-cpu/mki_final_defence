<?php
/**
 * Simulated e-wallet for the demo (GCash, Maya, bank app / InstaPay). No real money moves.
 *
 * The payment QR code holds a link to pay.php on this computer. Scanning it with a phone camera (phone on the same
 * Wi-Fi) opens a pretend wallet screen; tapping Pay there gives a reference number, like the real app's receipt.
 * The checkout page notices the payment and fills in that reference. When the order is placed with it, the
 * simulated provider confirms the payment through the same code path as the gateway webhook, and Finance still
 * verifies it as usual.
 */

/** Signed link data: which method, how much, and which bill (order or checkout number). */
function wallet_token(string $methodCode, float $amount, string $bill): string
{
    $data = $methodCode . '|' . number_format($amount, 2, '.', '') . '|' . $bill;
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=') . '.' . substr(hash_hmac('sha256', 'wallet|' . $data, GATEWAY_WEBHOOK_SECRET), 0, 24);
}

/** Reads a token back; null when it was changed or is not ours. */
function wallet_token_read(string $token): ?array
{
    $parts = explode('.', $token, 2);
    if (count($parts) !== 2) {
        return null;
    }
    $data = base64_decode(strtr($parts[0], '-_', '+/'), true);
    if ($data === false || !hash_equals(substr(hash_hmac('sha256', 'wallet|' . $data, GATEWAY_WEBHOOK_SECRET), 0, 24), $parts[1])) {
        return null;
    }
    $f = explode('|', $data, 3);
    if (count($f) !== 3 || !isset(PROVIDER_FOR_METHOD[$f[0]]) || !is_numeric($f[1]) || $f[2] === '') {
        return null;
    }
    return ['method' => $f[0], 'amount' => round((float) $f[1], 2), 'bill' => $f[2]];
}

/** The computer's address on the local network, so a phone on the same Wi-Fi can open the link. */
function lan_ip(): ?string
{
    $ok = fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && strpos($ip, '127.') !== 0;
    // A UDP "connect" sends nothing; it only asks the OS which network card it would use.
    $s = @stream_socket_client('udp://8.8.8.8:53', $errno, $errstr, 1);
    if ($s) {
        $ip = preg_replace('/:\d+$/', '', (string) stream_socket_get_name($s, false));
        fclose($s);
        if ($ok($ip)) {
            return $ip;
        }
    }
    $ip = gethostbyname((string) gethostname());
    return $ok($ip) ? $ip : null;
}

/**
 * Start of the link inside the QR code, e.g. http://192.168.1.5:82. "localhost" is swapped for the computer's
 * network address, because on a phone "localhost" means the phone itself.
 * Set PHONE_BASE_URL in config/local.php if the detected address is wrong.
 */
function phone_base_url(): string
{
    if (defined('PHONE_BASE_URL') && PHONE_BASE_URL !== '') {
        return rtrim(PHONE_BASE_URL, '/');
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $port = '';
    if (preg_match('/^(\[[^\]]+\]|[^:]+)(:\d+)?$/', $host, $m)) {
        $host = $m[1];
        $port = $m[2] ?? '';
    }
    if (in_array(strtolower($host), ['localhost', '127.0.0.1', '[::1]'], true) && ($ip = lan_ip())) {
        $host = $ip;
    }
    return ($https ? 'https' : 'http') . '://' . $host . $port;
}

/** Full link to the simulated wallet screen for this payment. */
function wallet_link(string $methodCode, float $amount, string $bill, bool $forPhone = true): string
{
    $path = app_url('pay.php', ['t' => wallet_token($methodCode, $amount, $bill)]);
    return $forPhone ? phone_base_url() . $path : $path;
}

/** Bill number for the QR at checkout. It stays the same while the customer is on the checkout page. */
function checkout_bill(int $userId): string
{
    if (empty($_SESSION['checkout_bill'])) {
        $_SESSION['checkout_bill'] = 'CART-' . $userId . '-' . strtoupper(bin2hex(random_bytes(3)));
    }
    return $_SESSION['checkout_bill'];
}

/** Reference numbers look like the app's: GCash 13 digits, Maya and bank 12 digits. */
function wallet_new_reference(string $methodCode): string
{
    $len = $methodCode === 'GCASH' ? 13 : 12;
    do {
        $ref = (string) random_int(1, 9);
        for ($i = 1; $i < $len; $i++) {
            $ref .= random_int(0, 9);
        }
    } while (one('SELECT 1 FROM wallet_simulations WHERE reference = ?', [$ref]));
    return $ref;
}

function wallet_find(array $t): ?array
{
    return one('SELECT * FROM wallet_simulations WHERE bill_ref = ? AND method_code = ? AND amount = ?', [$t['bill'], $t['method'], $t['amount']]);
}

/** The customer tapped Pay on the wallet screen. Paying the same bill twice returns the first receipt. */
function wallet_pay(array $t): array
{
    if ($t['amount'] <= 0) {
        fail('Nothing to pay.');
    }
    if ($row = one('SELECT * FROM wallet_simulations WHERE bill_ref = ? AND method_code = ? AND amount = ? FOR UPDATE', [$t['bill'], $t['method'], $t['amount']])) {
        return $row;
    }
    $ref = wallet_new_reference($t['method']);
    exec_sql('INSERT INTO wallet_simulations (bill_ref, method_code, amount, reference) VALUES (?, ?, ?, ?)', [$t['bill'], $t['method'], $t['amount'], $ref]);
    audit('wallet.simulated_payment', 'wallet_simulations', $ref, ['method' => $t['method'], 'amount' => $t['amount'], 'bill' => $t['bill']], 'success', true);
    return wallet_find($t);
}

/**
 * Called when a payment is saved with a reference: if that reference came from the simulated wallet, the simulated
 * provider confirms it (same path as the webhook). Finance still verifies the payment.
 */
function wallet_link_payment(int $paymentId, string $methodCode, ?string $reference): void
{
    $ref = preg_replace('/\s+/', '', (string) $reference);
    if ($ref === '') {
        return;
    }
    $sim = one('SELECT * FROM wallet_simulations WHERE reference = ? AND method_code = ? AND payment_id IS NULL FOR UPDATE', [$ref, $methodCode]);
    $t = one('SELECT provider, idempotency_key FROM gateway_transactions WHERE payment_id = ?', [$paymentId]);
    if (!$sim || !$t) {
        return;
    }
    exec_sql('UPDATE wallet_simulations SET payment_id = ? WHERE sim_id = ?', [$paymentId, $sim['sim_id']]);
    gateway_handle_event($t['provider'], ['id' => 'evt_wallet_' . $sim['sim_id'], 'type' => 'payment.succeeded',
        'data' => ['reference' => $t['idempotency_key'], 'amount' => (float) $sim['amount'], 'provider_reference' => $sim['reference']]]);
}

/** "1234567890123" shown as "1234 567 890123" like the app receipts. */
function wallet_ref_display(string $ref): string
{
    return strlen($ref) === 13 ? substr($ref, 0, 4) . ' ' . substr($ref, 4, 3) . ' ' . substr($ref, 7) : trim(chunk_split($ref, 4, ' '));
}
