<?php
/**
 * QR codes for e-payments (GCash, Maya, bank transfer / InstaPay).
 * The QR shown at checkout links to the simulated wallet screen (see services/wallet.php), so it can be scanned with a
 * phone camera in the demo. qr_payment_payload() below builds the real QR Ph text for when a live provider is used.
 * The QR Ph content follows the QR Ph / EMVCo merchant-presented format: who receives the money, the amount in PHP and the
 * order (bill) number, closed by a CRC-16 checksum. The QR picture itself is drawn in the browser (assets/js/vendor/qrcode.js).
 * Demo only: the receiving accounts are MKI's sample accounts from System Settings, so no real money moves.
 */

const QR_METHODS = ['GCASH', 'MAYA', 'BANK_TRANSFER'];

/** Receiving account per e-payment method (Super Admin can change them in System Settings). */
function payment_accounts(): array
{
    $defaults = [
        'GCASH' => ['label' => 'GCash', 'account_name' => 'Metro Kitchen Innovations', 'account_number' => '09175550142', 'bank_code' => 'GXCHPHM2XXX'],
        'MAYA' => ['label' => 'Maya', 'account_name' => 'Metro Kitchen Innovations', 'account_number' => '09185550199', 'bank_code' => 'PAPHPHM1XXX'],
        'BANK_TRANSFER' => ['label' => 'BPI (InstaPay)', 'account_name' => 'Metro Kitchen Innovations Inc.', 'account_number' => '1234567890', 'bank_code' => 'BOPIPHMMXXX'],
    ];
    $saved = get_setting('payment_accounts');
    foreach ($defaults as $code => $d) {
        $defaults[$code] = array_merge($d, array_filter((array) ($saved[$code] ?? []), fn ($v) => $v !== '' && $v !== null));
    }
    return $defaults;
}

/** One EMVCo "ID + length + value" field. */
function emv_field(string $id, string $value): string
{
    return $id . sprintf('%02d', strlen($value)) . $value;
}

/** CRC-16/CCITT-FALSE (poly 0x1021, start 0xFFFF), the checksum QR Ph uses in field 63. */
function emv_crc16(string $data): string
{
    $crc = 0xFFFF;
    for ($i = 0, $n = strlen($data); $i < $n; $i++) {
        $crc ^= ord($data[$i]) << 8;
        for ($b = 0; $b < 8; $b++) {
            $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) & 0xFFFF : ($crc << 1) & 0xFFFF;
        }
    }
    return sprintf('%04X', $crc);
}

/** QR Ph payload for paying $amount with $methodCode; $billNumber is the order number (or a checkout reference). */
function qr_payment_payload(string $methodCode, float $amount, string $billNumber): string
{
    $acc = payment_accounts()[$methodCode] ?? null;
    if (!$acc) {
        fail('No QR code for this payment method.');
    }
    $ascii = fn (string $s, int $max) => substr(trim(preg_replace('/[^A-Za-z0-9 .\-]/', '', strtoupper($s))), 0, $max);
    $p = emv_field('00', '01')                                     // payload format
        . emv_field('01', '12')                                    // dynamic QR: one payment, fixed amount
        . emv_field('27', emv_field('00', 'com.p2pqrpay') . emv_field('01', $ascii($acc['bank_code'], 11)) . emv_field('03', $ascii($acc['account_number'], 19)))
        . emv_field('52', '5411')                                  // merchant category: grocery stores
        . emv_field('53', '608')                                   // currency: Philippine peso
        . emv_field('54', number_format($amount, 2, '.', ''))      // amount
        . emv_field('58', 'PH')
        . emv_field('59', $ascii($acc['account_name'], 25))
        . emv_field('60', 'SAN JUAN')
        . emv_field('62', emv_field('01', $ascii($billNumber, 25)));
    $p .= '6304';
    return $p . emv_crc16($p);
}

/**
 * The QR box shown to the customer: the code, who receives the money, the amount and the bill number.
 * The code holds a link to the simulated wallet screen (pay.php): scan it with a phone camera on the same Wi-Fi,
 * tap Pay, and the reference number appears here by itself. $attrs lets checkout tag each box with its method.
 */
function qr_payment_panel(string $methodCode, float $amount, string $billNumber, string $attrs = ''): string
{
    $acc = payment_accounts()[$methodCode];
    $token = wallet_token($methodCode, $amount, $billNumber);
    $phoneLink = phone_base_url() . app_url('pay.php', ['t' => $token]);
    $number = $methodCode === 'BANK_TRANSFER' ? $acc['account_number'] : preg_replace('/^(\d{4})(\d{3})(\d{4})$/', '$1 $2 $3', $acc['account_number']);
    $app = $methodCode === 'BANK_TRANSFER' ? 'bank app' : $acc['label'] . ' app';
    return '<div class="pay-qr-box" ' . $attrs . ' data-wallet-status="' . e(app_url('api/wallet-status.php', ['t' => $token])) . '">'
        . '<div class="pay-qr" data-qr="' . e($phoneLink) . '" role="img" aria-label="QR code to pay ' . e(money($amount)) . ' with ' . e($acc['label']) . '"><noscript>Turn on JavaScript to see the QR code.</noscript></div>'
        . '<div class="pay-qr-info"><p class="eyebrow">Scan to pay with ' . e($acc['label']) . '</p><p class="pay-qr-amount">' . money($amount) . '</p>'
        . '<p class="small">To <b>' . e($acc['account_name']) . '</b><br>' . e($acc['label']) . ' ' . e($number) . '</p>'
        . '<p class="small muted">Bill reference: ' . e($billNumber) . '</p>'
        . '<ol class="small muted pay-qr-steps"><li>Scan this code with your <b>phone camera</b> (not the ' . e($app) . '). The phone must be on the same Wi-Fi as this computer.</li>'
        . '<li>Tap <b>Pay</b> on the ' . e($acc['label']) . ' (simulation) screen.</li><li>The reference number fills in below by itself. You can also type it from your phone.</li></ol>'
        . '<p class="small"><a class="link" href="' . e(app_url('pay.php', ['t' => $token])) . '" target="_blank" rel="noopener">Can\'t scan? Open the payment screen on this computer</a></p>'
        . '<p class="notice notice-ok small" data-wallet-msg hidden></p>'
        . '<p class="small muted">Simulation only: no real money moves.</p></div></div>';
}
