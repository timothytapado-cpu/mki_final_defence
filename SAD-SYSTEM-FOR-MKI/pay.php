<?php
/**
 * Simulated e-wallet screen (demo). Opened by scanning the payment QR code with a phone camera, or from the
 * "Open the payment screen" link. Tapping Pay records a pretend payment and shows a receipt with a reference number,
 * like the real GCash / Maya / bank app does. No real money moves.
 */
require __DIR__ . '/includes/bootstrap.php';

$t = wallet_token_read((string) ($_GET['t'] ?? ''));
$acc = $t ? payment_accounts()[$t['method']] : null;
$error = null;
$paid = $t ? wallet_find($t) : null;
if ($t && is_post() && !$paid) {
    try {
        verify_csrf();
        $paid = tx(fn () => wallet_pay($t));
    } catch (AppError $e) {
        $error = $e->getMessage();
    }
}
$theme = ['GCASH' => 'wallet-gcash', 'MAYA' => 'wallet-maya', 'BANK_TRANSFER' => 'wallet-bank'][$t['method'] ?? ''] ?? 'wallet-bank';

html_head(($acc ? $acc['label'] : 'Payment') . ' (simulation)', 'wallet-body ' . $theme);
echo '<main class="wallet-screen"><header class="wallet-top"><span class="wallet-name">' . e($acc ? $acc['label'] : 'E-wallet') . '</span><span class="wallet-tag">Simulation</span></header>';
if (!$t) {
    echo '<section class="wallet-card"><h1>Link not valid</h1><p class="muted">This payment link is not valid or was changed. Go back to the checkout page and scan the QR code again.</p></section>';
} elseif ($paid) {
    echo '<section class="wallet-card wallet-done"><div class="wallet-check" aria-hidden="true">' . icon('check', 34) . '</div>'
        . '<h1>Payment sent</h1><p class="wallet-amount">' . money($paid['amount']) . '</p>'
        . '<dl class="wallet-rows"><div><dt>To</dt><dd>' . e($acc['account_name']) . '</dd></div>'
        . '<div><dt>Bill reference</dt><dd>' . e($paid['bill_ref']) . '</dd></div>'
        . '<div><dt>Date</dt><dd>' . e(date('M j, Y g:i A', strtotime((string) $paid['paid_at']))) . '</dd></div></dl>'
        . '<p class="wallet-ref-label">Reference No.</p><p class="wallet-ref">' . e(wallet_ref_display($paid['reference'])) . '</p>'
        . '<p class="small muted">Go back to the checkout page on the computer. The reference number fills in by itself, or type it there.</p></section>';
} else {
    echo '<section class="wallet-card"><p class="muted small">Pay to</p><h1>' . e($acc['account_name']) . '</h1>'
        . '<p class="muted small">' . e($acc['label']) . ' ' . e($acc['account_number']) . '</p>'
        . '<p class="wallet-amount">' . money($t['amount']) . '</p>'
        . '<dl class="wallet-rows"><div><dt>Bill reference</dt><dd>' . e($t['bill']) . '</dd></div>'
        . '<div><dt>Demo balance</dt><dd>' . money(max(50000, $t['amount'])) . '</dd></div></dl>'
        . ($error ? '<p class="notice notice-red">' . e($error) . '</p>' : '')
        . '<form method="post">' . csrf_field()
        . '<button class="btn btn-primary wallet-pay" type="submit" data-confirm="Pay ' . e(money($t['amount'])) . ' to ' . e($acc['account_name']) . '? This is a simulation: no real money moves." data-confirm-label="Pay">Pay ' . money($t['amount']) . '</button></form>'
        . '<p class="small muted">Simulation for the MKI demo. No real money moves.</p></section>';
}
echo '</main></body></html>';
