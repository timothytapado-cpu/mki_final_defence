<?php
/**
 * Business-rule tests (documentation/test-cases.md lists the same cases).
 *
 * Run from the project folder:   php tests/run_tests.php
 * It builds its own database (default name: metro_kitchen_test) so the demo database is never touched.
 * Drop that database afterwards if you like: mysql -u root -e "DROP DATABASE metro_kitchen_test;"
 * Windows / XAMPP:  C:\xamppwebdev\php\php.exe tests\run_tests.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (!getenv('DB_NAME')) {
    putenv('DB_NAME=metro_kitchen_test');
}
error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE);
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require dirname(__DIR__) . '/includes/bootstrap.php';
error_reporting(E_ALL);

$results = [];

function t(string $id, string $title, callable $fn): void
{
    global $results;
    try {
        $actual = $fn();
        $results[] = [$id, $title, $actual === true ? 'PASS' : 'FAIL', $actual === true ? '' : (string) $actual];
    } catch (Throwable $e) {
        $results[] = [$id, $title, 'FAIL', get_class($e) . ': ' . $e->getMessage()];
    }
}

/** Run one action like a page does (inside a transaction). Returns the error message, or null when it succeeded. */
function attempt(callable $fn): ?string
{
    try {
        tx($fn);
        return null;
    } catch (AppError $e) {
        return $e->getMessage();
    }
}

function login_as(string $email): array
{
    $_SESSION = [];
    sign_in_user((int) scalar('SELECT user_id FROM users WHERE email = ?', [$email]));
    return current_user(true);
}

function offer_for(string $channel, int $skip = 0): array
{
    return catalog_all_offers($channel)[$skip];
}

function order_row(int $id): array
{
    return one('SELECT o.*, t.total, t.subtotal, t.vat_amount, (SELECT status FROM payments WHERE order_id = o.order_id ORDER BY payment_id DESC LIMIT 1) AS payment_status
                  FROM sales_orders o JOIN order_totals t ON t.order_id = o.order_id WHERE o.order_id = ?', [$id]);
}

function stock_of(int $variantId): float
{
    return (float) scalar('SELECT stock_quantity FROM finished_product_inventory WHERE variant_id = ?', [$variantId]);
}

function place(array $user, string $channel, int $offerId, float $qty, string $method, string $ref = ''): array
{
    exec_sql('DELETE FROM cart_items WHERE cart_id = ?', [cart_id_for($user['id'])]);
    cart_add($user['id'], $channel, $offerId, $qty);
    return tx(fn () => checkout($user, $channel, ['method_code' => $method, 'external_reference' => $ref, 'address_id' => null,
        'recipient_name' => 'Test Recipient', 'recipient_phone' => '09170000000', 'delivery_address' => '1 Test St., Quezon City']));
}

$b2c = 'customer@demo.mki.ph';
$b2b = 'partner@demo.mki.ph';

// ---------- Authentication ----------
t('TC-01', 'Valid email and password signs in', function () use ($b2c) {
    return attempt(fn () => authenticate($b2c, 'Mki@2026!')) === null ?: 'sign-in refused';
});
t('TC-02', 'Wrong password is refused', function () use ($b2c) {
    $e = attempt(fn () => authenticate($b2c, 'wrong'));
    return $e === 'Incorrect email or password.' ?: "got: {$e}";
});
t('TC-03', 'Account locks after max_login_attempts (5) failures, even with the right password', function () {
    $email = 'finance@mki.ph';
    for ($i = 0; $i < 5; $i++) {
        attempt(fn () => authenticate($email, 'wrong-' . $i));
    }
    $e = attempt(fn () => authenticate($email, 'Mki@2026!'));
    return ($e !== null && strpos($e, 'locked') !== false) ?: "got: " . var_export($e, true);
});
t('TC-04', 'Lock is per account: other accounts still sign in', function () {
    return attempt(fn () => authenticate('purchasing@mki.ph', 'Mki@2026!')) === null ?: 'other account locked';
});
t('TC-04b', 'Lock lifts after 15 minutes (database clock moved forward 16 minutes)', function () {
    exec_sql('SET timestamp = UNIX_TIMESTAMP() + 16 * 60'); // audit_logs is append-only, so move the clock instead
    $e = attempt(fn () => authenticate('finance@mki.ph', 'Mki@2026!'));
    exec_sql('SET timestamp = DEFAULT');
    return $e === null ?: "still locked: {$e}";
});
t('TC-05', 'Session older than session_hours (12) is signed out', function () use ($b2c) {
    login_as($b2c);
    $_SESSION['login_at'] = time() - 13 * 3600;
    return current_user(true) === null ?: 'user still signed in';
});
t('TC-06', 'Session within session_hours stays signed in', function () use ($b2c) {
    login_as($b2c);
    $_SESSION['login_at'] = time() - 11 * 3600;
    return current_user(true) !== null ?: 'user was signed out';
});

// ---------- Expired products ----------
$expiredOffer = offer_for('B2C', 3);
t('TC-07', 'Expired product is hidden from the shop', function () use ($expiredOffer) {
    exec_sql('UPDATE finished_product_inventory SET expiration_date = CURDATE() - INTERVAL 1 DAY WHERE variant_id = ?', [$expiredOffer['variant_id']]);
    $ids = array_column(catalog_all_offers('B2C'), 'offer_id');
    return !in_array($expiredOffer['offer_id'], $ids) && catalog_offer('B2C', (int) $expiredOffer['offer_id']) === null ?: 'still listed';
});
t('TC-08', 'Checkout refuses an expired product already in the cart', function () use ($b2c, $expiredOffer) {
    $u = login_as($b2c);
    exec_sql('DELETE FROM cart_items WHERE cart_id = ?', [cart_id_for($u['id'])]);
    exec_sql('INSERT INTO cart_items (cart_id, offer_id, quantity) VALUES (?, ?, 1)', [cart_id_for($u['id']), $expiredOffer['offer_id']]);
    $e = attempt(fn () => checkout($u, 'B2C', ['method_code' => 'COD', 'external_reference' => '', 'address_id' => null, 'recipient_name' => 'X',
        'recipient_phone' => '0917', 'delivery_address' => '1 Test St., Quezon City']));
    exec_sql('UPDATE finished_product_inventory SET expiration_date = CURDATE() + INTERVAL 90 DAY WHERE variant_id = ?', [$expiredOffer['variant_id']]);
    return ($e !== null && strpos($e, 'expired') !== false) ?: 'got: ' . var_export($e, true);
});

// ---------- VAT and delivery fee ----------
$cheap = null;
foreach (catalog_all_offers('B2C') as $o) {
    if ((float) $o['unit_price'] < 500 && (float) $o['available_units'] > 50) {
        $cheap = $o;
        break;
    }
}
t('TC-09', 'B2C order below PHP 999: VAT 12% added on top + PHP 49 delivery', function () use ($b2c, $cheap) {
    $u = login_as($b2c);
    $r = place($u, 'B2C', (int) $cheap['offer_id'], 1, 'COD');
    $o = order_row($r['order_id']);
    $sub = (float) $cheap['unit_price'] - (float) $cheap['unit_discount'];
    $expect = round($sub + round($sub * 0.12, 2) + 49, 2);
    return abs((float) $o['total'] - $expect) < 0.01 && (float) $o['delivery_fee'] === 49.0 ?: "total {$o['total']} expected {$expect}";
});
t('TC-10', 'B2C order of PHP 999 or more ships free', function () use ($b2c, $cheap) {
    $u = login_as($b2c);
    $qty = (int) ceil(999 / ((float) $cheap['unit_price'] - (float) $cheap['unit_discount']));
    $r = place($u, 'B2C', (int) $cheap['offer_id'], $qty, 'COD');
    return (float) order_row($r['order_id'])['delivery_fee'] === 0.0 ?: 'fee charged';
});

// ---------- Rejected payments ----------
$state = [];
t('TC-11', 'Finance rejects a GCash payment; the order stays open with payment Rejected', function () use ($b2c, $cheap, &$state) {
    $u = login_as($b2c);
    $r = place($u, 'B2C', (int) $cheap['offer_id'], 2, 'GCASH', 'GC-1111');
    $state['order'] = $r['order_id'];
    login_as('finance@mki.ph');
    $pid = (int) scalar('SELECT MAX(payment_id) FROM payments WHERE order_id = ?', [$r['order_id']]);
    $e = attempt(fn () => reject_payment($pid, 'Reference not found in GCash'));
    return $e === null && order_row($r['order_id'])['payment_status'] === 'rejected' ?: "got: {$e}";
});
t('TC-12', 'Customer cannot resubmit the same rejected reference', function () use ($b2c, &$state) {
    $u = login_as($b2c);
    $e = attempt(fn () => resubmit_payment($u, $state['order'], 'GC-1111', null));
    return ($e !== null && strpos($e, 'already rejected') !== false) ?: 'got: ' . var_export($e, true);
});
t('TC-13', 'Customer resubmits a new reference; a new payment goes back to Pending', function () use ($b2c, &$state) {
    $u = login_as($b2c);
    $e = attempt(fn () => resubmit_payment($u, $state['order'], 'GC-2222', null));
    $n = (int) scalar('SELECT COUNT(*) FROM payments WHERE order_id = ?', [$state['order']]);
    return $e === null && order_row($state['order'])['payment_status'] === 'pending' && $n === 2 ?: "got: {$e}, payments {$n}";
});
t('TC-14', 'Another customer cannot resubmit on this order', function () use (&$state) {
    $u = login_as('partner@demo.mki.ph');
    $e = attempt(fn () => resubmit_payment($u, $state['order'], 'GC-3333', null));
    return $e === 'Order not found.' ?: 'got: ' . var_export($e, true);
});
t('TC-15', 'Pending payment older than 24 h is NOT auto-cancelled (waiting for Finance)', function () use (&$state) {
    exec_sql('UPDATE payments SET updated_at = NOW() - INTERVAL 30 HOUR WHERE order_id = ?', [$state['order']]);
    tx(fn () => auto_cancel_unpaid_orders());
    return order_row($state['order'])['status'] === 'pending' ?: 'order was cancelled';
});
t('TC-16', 'Rejected payment not fixed within 24 h: order auto-cancelled, stock restored, payment voided', function () use ($b2c, $cheap) {
    $u = login_as($b2c);
    $before = stock_of((int) $cheap['variant_id']);
    $r = place($u, 'B2C', (int) $cheap['offer_id'], 3, 'MAYA', 'MY-1');
    login_as('finance@mki.ph');
    $pid = (int) scalar('SELECT MAX(payment_id) FROM payments WHERE order_id = ?', [$r['order_id']]);
    attempt(fn () => reject_payment($pid, 'Amount does not match'));
    exec_sql('UPDATE payments SET updated_at = NOW() - INTERVAL 25 HOUR WHERE payment_id = ?', [$pid]);
    $n = tx(fn () => auto_cancel_unpaid_orders());
    $o = order_row($r['order_id']);
    $mv = scalar("SELECT COUNT(*) FROM stock_movements m JOIN sales_order_items i ON i.order_item_id = m.order_item_id WHERE i.order_id = ? AND m.movement_type = 'cancellation_restore'", [$r['order_id']]);
    return $o['status'] === 'cancelled' && $o['payment_status'] === 'voided' && abs(stock_of((int) $cheap['variant_id']) - $before) < 0.001 && $mv == 1 && $n >= 1
        ?: "status {$o['status']}, payment {$o['payment_status']}, stock " . stock_of((int) $cheap['variant_id']) . " vs {$before}";
});

// ---------- Purchasing cancel / reject ----------
t('TC-17', 'Purchasing cannot cancel without a reason', function () use ($b2c, $cheap, &$state) {
    $u = login_as($b2c);
    $state['p'] = place($u, 'B2C', (int) $cheap['offer_id'], 1, 'COD')['order_id'];
    login_as('purchasing@mki.ph');
    $e = attempt(fn () => advance_order($state['p'], 'cancelled', ''));
    return $e !== null ?: 'cancelled without reason';
});
t('TC-18', 'Purchasing rejects a pending order: cancelled, stock restored, COD payment voided', function () use ($cheap, &$state) {
    login_as('purchasing@mki.ph');
    $before = stock_of((int) $cheap['variant_id']);
    $e = attempt(fn () => advance_order($state['p'], 'cancelled', 'Customer unreachable for confirmation'));
    $o = order_row($state['p']);
    return $e === null && $o['status'] === 'cancelled' && $o['payment_status'] === 'voided' && stock_of((int) $cheap['variant_id']) > $before ?: "got: {$e} / {$o['status']}";
});
t('TC-19', 'Purchasing can cancel an order that is being prepared, but not one already dispatched', function () use ($b2c, $cheap) {
    $u = login_as($b2c);
    $a = place($u, 'B2C', (int) $cheap['offer_id'], 1, 'COD')['order_id'];
    $b = place($u, 'B2C', (int) $cheap['offer_id'], 1, 'COD')['order_id'];
    login_as('purchasing@mki.ph');
    foreach (['confirmed', 'preparing'] as $to) {
        attempt(fn () => advance_order($a, $to));
    }
    foreach (['confirmed', 'preparing', 'dispatched'] as $to) {
        attempt(fn () => advance_order($b, $to));
    }
    $ea = attempt(fn () => advance_order($a, 'cancelled', 'Payment problem, customer unreachable'));
    $eb = attempt(fn () => advance_order($b, 'cancelled', 'Changed mind'));
    return $ea === null && $eb !== null && order_row($a)['status'] === 'cancelled' ? true : "preparing: {$ea}; dispatched: " . var_export($eb, true);
});
t('TC-20', 'Cancelling after Finance verified the payment records a pending refund', function () use ($b2c, $cheap) {
    $u = login_as($b2c);
    $r = place($u, 'B2C', (int) $cheap['offer_id'], 1, 'GCASH', 'GC-REF-9');
    login_as('finance@mki.ph');
    $pid = (int) scalar('SELECT MAX(payment_id) FROM payments WHERE order_id = ?', [$r['order_id']]);
    attempt(fn () => verify_payment($pid, $r['total'], 'GC-REF-9', 'OK'));
    login_as('purchasing@mki.ph');
    attempt(fn () => advance_order($r['order_id'], 'confirmed'));
    $e = attempt(fn () => advance_order($r['order_id'], 'cancelled', 'Item damaged in warehouse'));
    $refund = scalar("SELECT COUNT(*) FROM refunds WHERE payment_id = ? AND status = 'pending'", [$pid]);
    return $e === null && $refund == 1 ?: "got: {$e}, refunds {$refund}";
});

// ---------- Failed deliveries ----------
t('TC-21', 'Third failed delivery cancels the order and restores stock (failed_delivery_restore)', function () use ($b2c, $cheap) {
    $u = login_as($b2c);
    $before = stock_of((int) $cheap['variant_id']);
    $id = place($u, 'B2C', (int) $cheap['offer_id'], 2, 'COD')['order_id'];
    login_as('purchasing@mki.ph');
    foreach (['confirmed', 'preparing'] as $to) {
        attempt(fn () => advance_order($id, $to));
    }
    $log = [];
    for ($i = 1; $i <= 3; $i++) {
        attempt(fn () => advance_order($id, 'dispatched'));
        attempt(fn () => advance_order($id, 'failed_delivery', "Nobody home (attempt {$i})"));
        $log[] = order_row($id)['status'];
    }
    $mv = scalar("SELECT COUNT(*) FROM stock_movements m JOIN sales_order_items i ON i.order_item_id = m.order_item_id WHERE i.order_id = ? AND m.movement_type = 'failed_delivery_restore'", [$id]);
    return $log === ['failed_delivery', 'failed_delivery', 'cancelled'] && $mv == 1 && abs(stock_of((int) $cheap['variant_id']) - $before) < 0.001
        ?: 'statuses ' . implode(',', $log) . ", restore rows {$mv}";
});
t('TC-22', 'Purchasing can cancel from Failed delivery', function () use ($b2c, $cheap) {
    $u = login_as($b2c);
    $id = place($u, 'B2C', (int) $cheap['offer_id'], 1, 'COD')['order_id'];
    login_as('purchasing@mki.ph');
    foreach (['confirmed', 'preparing', 'dispatched'] as $to) {
        attempt(fn () => advance_order($id, $to));
    }
    attempt(fn () => advance_order($id, 'failed_delivery', 'Wrong address'));
    $e = attempt(fn () => advance_order($id, 'cancelled', 'Customer moved away'));
    return $e === null && order_row($id)['status'] === 'cancelled' ?: "got: {$e}";
});

// ---------- B2B credit ----------
$b2bOffer = offer_for('B2B', 0);
t('TC-22b', 'Demo data: partner@demo.mki.ph has a PHP 150,000 limit and one overdue order, so ordering is blocked', function () use ($b2b, $b2bOffer) {
    $u = login_as($b2b);
    $c = b2b_credit_status($u['id']);
    $e = null;
    try {
        place($u, 'B2B', (int) $b2bOffer['offer_id'], (float) $b2bOffer['min_order_qty'], 'CASH_AFTER_DELIVERY');
    } catch (AppError $ex) {
        $e = $ex->getMessage();
    }
    return $c['limit'] === 150000.0 && $c['overdue_count'] === 1 && $e !== null && strpos($e, 'overdue') !== false ? true : json_encode($c) . ' / ' . var_export($e, true);
});
t('TC-32', 'Partner pays the overdue balance by bank transfer: payment goes to Finance as Pending, order still blocked until verified', function () use ($b2b, $b2bOffer) {
    $u = login_as($b2b);
    $id = (int) scalar("SELECT order_id FROM sales_orders WHERE order_number = 'PO-2026-0001'");
    $e = attempt(fn () => pay_balance($u, $id, 'BANK_TRANSFER', 'BDO-778899', null));
    $again = attempt(fn () => pay_balance($u, $id, 'BANK_TRANSFER', 'BDO-778800', null));
    $blocked = null;
    try {
        place($u, 'B2B', (int) $b2bOffer['offer_id'], (float) $b2bOffer['min_order_qty'], 'CASH_AFTER_DELIVERY');
    } catch (AppError $ex) {
        $blocked = $ex->getMessage();
    }
    return ($e === null && order_row($id)['payment_status'] === 'pending' && $again !== null && $blocked !== null)
        ?: "pay: {$e}; status " . order_row($id)['payment_status'] . '; second pay: ' . var_export($again, true) . '; blocked: ' . var_export($blocked, true);
});
t('TC-33', 'Finance verifies the balance payment: order Completed, overdue cleared, partner can order again', function () use ($b2b, $b2bOffer) {
    $id = (int) scalar("SELECT order_id FROM sales_orders WHERE order_number = 'PO-2026-0001'");
    login_as('finance@mki.ph');
    $pid = (int) scalar('SELECT MAX(payment_id) FROM payments WHERE order_id = ?', [$id]);
    $e = attempt(fn () => verify_payment($pid, (float) scalar('SELECT amount FROM payments WHERE payment_id = ?', [$pid]), 'BDO-778899', 'Seen in BDO statement'));
    $u = login_as($b2b);
    $c = b2b_credit_status($u['id']);
    $r = null;
    try {
        $r = place($u, 'B2B', (int) $b2bOffer['offer_id'], (float) $b2bOffer['min_order_qty'], 'CASH_AFTER_DELIVERY');
    } catch (AppError $ex) {
        $r = $ex->getMessage();
    }
    return ($e === null && order_row($id)['status'] === 'completed' && $c['overdue_count'] === 0 && is_array($r))
        ?: "verify: {$e}; status " . order_row($id)['status'] . '; ' . json_encode($c) . '; order: ' . var_export($r, true);
});
t('TC-23', 'B2B order within the credit limit is accepted', function () use ($b2b, $b2bOffer) {
    $u = login_as($b2b);
    exec_sql('UPDATE sales_orders SET credit_due_on = CURDATE() + INTERVAL 10 DAY WHERE user_id = ?', [$u['id']]); // settle the overdue state for this test
    exec_sql('UPDATE business_profiles SET credit_limit = 100000 WHERE user_id = ?', [$u['id']]);
    $r = place($u, 'B2B', (int) $b2bOffer['offer_id'], (float) $b2bOffer['min_order_qty'], 'CASH_AFTER_DELIVERY');
    return $r['order_id'] > 0 ?: 'refused';
});
t('TC-24', 'B2B order that would exceed the credit limit is refused', function () use ($b2b, $b2bOffer) {
    $u = login_as($b2b);
    $out = b2b_credit_status($u['id'])['outstanding'];
    exec_sql('UPDATE business_profiles SET credit_limit = ? WHERE user_id = ?', [$out + 100, $u['id']]);
    $e = null;
    try {
        place($u, 'B2B', (int) $b2bOffer['offer_id'], (float) $b2bOffer['min_order_qty'], 'CASH_AFTER_DELIVERY');
    } catch (AppError $ex) {
        $e = $ex->getMessage();
    }
    return ($e !== null && strpos($e, 'credit limit') !== false) ?: 'got: ' . var_export($e, true);
});
t('TC-25', 'B2B partner with an overdue order cannot order', function () use ($b2b, $b2bOffer) {
    $u = login_as($b2b);
    exec_sql('UPDATE business_profiles SET credit_limit = NULL WHERE user_id = ?', [$u['id']]);
    $unpaid = (int) scalar("SELECT o.order_id FROM sales_orders o " . LATEST_PAYMENT_JOIN . " WHERE o.user_id = ? AND o.status <> 'cancelled' AND p.status <> 'verified' ORDER BY o.order_id LIMIT 1", [$u['id']]);
    exec_sql('UPDATE sales_orders SET credit_due_on = CURDATE() - INTERVAL 1 DAY WHERE order_id = ?', [$unpaid]);
    $e = null;
    try {
        place($u, 'B2B', (int) $b2bOffer['offer_id'], (float) $b2bOffer['min_order_qty'], 'CASH_AFTER_DELIVERY');
    } catch (AppError $ex) {
        $e = $ex->getMessage();
    }
    return ($e !== null && strpos($e, 'overdue') !== false) ?: 'got: ' . var_export($e, true);
});
t('TC-26', 'B2B prices never include VAT: VAT 12% is added, no delivery fee', function () use ($b2b) {
    $u = login_as($b2b);
    $o = one("SELECT o.order_id FROM sales_orders o WHERE o.user_id = ? AND o.channel = 'B2B' ORDER BY order_id LIMIT 1", [$u['id']]);
    $r = order_row((int) $o['order_id']);
    return abs((float) $r['total'] - round((float) $r['subtotal'] * 1.12, 2)) < 0.02 && (float) $r['delivery_fee'] === 0.0 ?: "subtotal {$r['subtotal']} total {$r['total']}";
});

// ---------- Review fixes ----------
t('TC-27', 'A GCash reference already used on another order is refused at checkout', function () use ($b2c, $cheap) {
    $u = login_as($b2c);
    $e = null;
    try {
        place($u, 'B2C', (int) $cheap['offer_id'], 1, 'GCASH', 'gc-ref-9'); // used in TC-20 (letter case does not matter)
    } catch (AppError $ex) {
        $e = $ex->getMessage();
    }
    return ($e !== null && strpos($e, 'already used') !== false) ?: 'got: ' . var_export($e, true);
});
t('TC-28', 'A reference already used on another order is refused on resubmit', function () use ($b2c, $cheap) {
    $u = login_as($b2c);
    $r = place($u, 'B2C', (int) $cheap['offer_id'], 1, 'GCASH', 'GC-NEW-1');
    login_as('finance@mki.ph');
    $pid = (int) scalar('SELECT MAX(payment_id) FROM payments WHERE order_id = ?', [$r['order_id']]);
    attempt(fn () => reject_payment($pid, 'Not found'));
    $u = login_as($b2c);
    $e = attempt(fn () => resubmit_payment($u, $r['order_id'], 'GC-2222', null)); // GC-2222 belongs to the TC-13 order
    return ($e !== null && strpos($e, 'already used') !== false) ?: 'got: ' . var_export($e, true);
});
t('TC-29', 'Auto-cancel also covers Preparing orders and is recorded as System, not the signed-in customer', function () use ($b2c, $cheap) {
    $u = login_as($b2c);
    $r = place($u, 'B2C', (int) $cheap['offer_id'], 1, 'GCASH', 'GC-PREP-1');
    login_as('purchasing@mki.ph');
    attempt(fn () => advance_order($r['order_id'], 'confirmed'));
    attempt(fn () => advance_order($r['order_id'], 'preparing'));
    login_as('finance@mki.ph');
    $pid = (int) scalar('SELECT MAX(payment_id) FROM payments WHERE order_id = ?', [$r['order_id']]);
    attempt(fn () => reject_payment($pid, 'Not found'));
    exec_sql('UPDATE payments SET updated_at = NOW() - INTERVAL 25 HOUR WHERE payment_id = ?', [$pid]);
    login_as($b2c); // a customer is signed in when the rule runs
    tx(fn () => auto_cancel_unpaid_orders());
    $h = one("SELECT changed_by FROM order_status_history WHERE order_id = ? AND to_status = 'cancelled'", [$r['order_id']]);
    $st = order_row($r['order_id'])['status'];
    return ($st === 'cancelled' && $h && $h['changed_by'] === null) ?: "status {$st}, changed_by " . var_export($h['changed_by'] ?? 'none', true);
});
t('TC-30', 'B2B due date is set at delivery: delivery date + payment-term days', function () use ($b2b, $b2bOffer) {
    $u = login_as($b2b);
    exec_sql('UPDATE business_profiles SET credit_limit = NULL WHERE user_id = ?', [$u['id']]);
    exec_sql('UPDATE sales_orders SET credit_due_on = CURDATE() + INTERVAL 10 DAY WHERE user_id = ? AND credit_due_on IS NOT NULL', [$u['id']]);
    $r = place($u, 'B2B', (int) $b2bOffer['offer_id'], (float) $b2bOffer['min_order_qty'], 'CASH_AFTER_DELIVERY');
    $before = order_row($r['order_id'])['credit_due_on'];
    login_as('purchasing@mki.ph');
    foreach (['confirmed', 'preparing', 'dispatched', 'delivered'] as $to) {
        attempt(fn () => advance_order($r['order_id'], $to));
    }
    $days = (int) scalar("SELECT t.due_days FROM business_payment_terms t JOIN business_profiles b ON b.business_id = t.business_id WHERE b.user_id = ? AND t.status = 'active'", [$u['id']]);
    $after = order_row($r['order_id'])['credit_due_on'];
    return ($before === null && $after === date('Y-m-d', strtotime("+{$days} days"))) ?: "before {$before}, after {$after}, terms {$days}";
});
t('TC-31', 'Super Admin can unlock a locked account; the user can sign in right away', function () {
    $email = 'marketing@mki.ph';
    for ($i = 0; $i < 5; $i++) {
        attempt(fn () => authenticate($email, 'bad-' . $i));
    }
    $locked = login_lock_status($email)['locked'];
    login_as('superadmin@mki.ph');
    $e = attempt(fn () => unlock_login($email));
    $ok = attempt(fn () => authenticate($email, 'Mki@2026!'));
    return ($locked && $e === null && $ok === null) ?: 'locked ' . var_export($locked, true) . ", unlock {$e}, sign-in {$ok}";
});

// ---------- Super Admin workspace ----------
t('TC-34', 'Permission matrix lists staff roles only and refuses changes to customer / partner roles', function () {
    login_as('superadmin@mki.ph');
    $codes = array_column(permission_matrix()['roles'], 'code');
    $b2c = (int) scalar('SELECT role_id FROM roles WHERE code = ?', [ROLE_B2C]);
    $perm = (int) scalar("SELECT permission_id FROM permissions WHERE code = 'orders.view_all'");
    $e = attempt(fn () => set_role_permission($b2c, $perm, true));
    return (!in_array(ROLE_B2C, $codes, true) && !in_array(ROLE_B2B, $codes, true) && count($codes) === 4 && $e !== null) ?: implode(',', $codes) . ' / ' . var_export($e, true);
});
t('TC-35', 'Super Admin changes email: wrong password refused, duplicate refused, then changed and can sign in with it', function () {
    login_as('superadmin@mki.ph');
    $bad = attempt(fn () => change_email('admin2@mki.ph', 'wrong'));
    $dup = attempt(fn () => change_email('finance@mki.ph', 'Mki@2026!'));
    $ok = attempt(fn () => change_email('Admin2@MKI.ph', 'Mki@2026!'));
    $signIn = attempt(fn () => authenticate('admin2@mki.ph', 'Mki@2026!'));
    attempt(fn () => change_email('superadmin@mki.ph', 'Mki@2026!')); // put it back
    return ($bad !== null && $dup !== null && $ok === null && $signIn === null) ?: var_export([$bad, $dup, $ok, $signIn], true);
});
t('TC-36', 'Super Admin changes password: mismatch and weak passwords refused, strong one accepted', function () {
    login_as('superadmin@mki.ph');
    $mismatch = attempt(fn () => change_password('Mki@2026!', 'Strong#Pass1', 'Strong#Pass2'));
    $weak = attempt(fn () => change_password('Mki@2026!', 'weakpassword', 'weakpassword'));
    $ok = attempt(fn () => change_password('Mki@2026!', 'Strong#Pass1', 'Strong#Pass1'));
    $signIn = attempt(fn () => authenticate('superadmin@mki.ph', 'Strong#Pass1'));
    attempt(fn () => change_password('Strong#Pass1', 'Mki@2026!', 'Mki@2026!')); // put it back
    return ($mismatch !== null && $weak !== null && $ok === null && $signIn === null) ?: var_export([$mismatch, $weak, $ok, $signIn], true);
});

// ---------- Purchasing: Finished Products Inventory ----------
function new_product(array $over = []): array
{
    return array_merge(['name' => 'Yuzu ponzu 500ml', 'description' => 'Citrus soy dipping sauce.', 'category_id' => 1, 'retail_unit' => 'bottle', 'b2c_price' => 320,
        'b2b_enabled' => true, 'case_size' => 12, 'b2b_price' => 3000, 'b2b_min_qty' => 2, 'opening_stock' => 60, 'reorder_level' => 12,
        'expiration_date' => date('Y-m-d', strtotime('+200 days')), 'image_url' => '', 'is_active' => true], $over);
}
t('TC-37', 'Purchasing creates a product: next FG SKU, B2C bottle + B2B case of 12 offers, opening stock as a Receiving movement', function () {
    login_as('purchasing@mki.ph');
    $sku = next_product_sku();
    $id = 0;
    $e = attempt(function () use (&$id) { $id = create_product(new_product()); });
    $offers = $id ? offers_for_variant($id) : [];
    $inv = $id ? stock_item('finished', $id) : null;
    $mv = $id ? movements_for_variant($id) : [];
    $b2c = array_values(array_filter(catalog_all_offers('B2C'), fn ($o) => ($o['name'] ?? '') === 'Yuzu ponzu 500ml'));
    $ok = $e === null && $sku === 'FG-053' && $inv && $inv['sku'] === 'FG-053' && (float) $inv['stock_quantity'] === 60.0 && count($offers) === 2
        && count($mv) === 1 && $mv[0]['movement_type'] === 'receiving' && (float) $mv[0]['quantity_delta'] === 60.0 && count($b2c) === 1;
    return $ok ?: var_export([$e, $sku, $inv['sku'] ?? null, count($offers), count($mv), count($b2c)], true);
});
t('TC-38', 'Create product refuses a duplicate name, a zero price, a past expiration date and a B2B case without a price', function () {
    login_as('purchasing@mki.ph');
    $dup = attempt(fn () => create_product(new_product(['name' => 'YUZU PONZU 500ML'])));
    $price = attempt(fn () => create_product(new_product(['name' => 'Test A', 'b2c_price' => 0])));
    $past = attempt(fn () => create_product(new_product(['name' => 'Test B', 'expiration_date' => '2020-01-01'])));
    $b2b = attempt(fn () => create_product(new_product(['name' => 'Test C', 'b2b_price' => 0])));
    $retailOnly = attempt(fn () => create_product(new_product(['name' => 'Test D', 'b2b_enabled' => false, 'b2b_price' => 0])));
    $d = (int) scalar("SELECT v.variant_id FROM item_variants v JOIN items i ON i.item_id = v.item_id WHERE i.name = 'Test D'");
    return ($dup && $price && $past && $b2b && $retailOnly === null && count(offers_for_variant($d)) === 1) ?: var_export([$dup, $price, $past, $b2b, $retailOnly], true);
});
t('TC-39', 'Adjust stock: removing more than on hand and "Receiving" with a negative quantity are refused; a valid removal is logged', function () {
    login_as('purchasing@mki.ph');
    $id = (int) scalar("SELECT v.variant_id FROM item_variants v JOIN items i ON i.item_id = v.item_id WHERE i.name = 'Yuzu ponzu 500ml'");
    $tooMany = attempt(fn () => adjust_stock('finished', $id, -1000, 'manual_adjustment', 'count', null));
    $recvOut = attempt(fn () => adjust_stock('finished', $id, -5, 'receiving', 'wrong type', null));
    $ok = attempt(fn () => adjust_stock('finished', $id, -6, 'manual_adjustment', '6 pcs damaged', null));
    $now = (float) stock_item('finished', $id)['stock_quantity'];
    return ($tooMany && $recvOut && $ok === null && $now === 54.0) ?: var_export([$tooMany, $recvOut, $ok, $now], true);
});
t('TC-40', 'Edit product record: renaming to an existing product name is refused; deactivating hides it from the B2C catalog', function () {
    login_as('purchasing@mki.ph');
    $item = one("SELECT item_id, description FROM items WHERE name = 'Yuzu ponzu 500ml'");
    $dup = attempt(fn () => update_item((int) $item['item_id'], 'Frozen wasabi 750g', null, true));
    $off = attempt(fn () => update_item((int) $item['item_id'], 'Yuzu ponzu 500ml', $item['description'], false, null, 2));
    $shown = array_filter(catalog_all_offers('B2C'), fn ($o) => ($o['name'] ?? '') === 'Yuzu ponzu 500ml');
    $cat = (int) scalar('SELECT category_id FROM items WHERE item_id = ?', [$item['item_id']]);
    return ($dup && $off === null && !$shown && $cat === 2) ?: var_export([$dup, $off, count($shown), $cat], true);
});

t('TC-41', 'Money typed with a peso sign and commas is read correctly ("₱12,500.50" = 12500.5; "1,200" pieces = 1200)', function () {
    $_POST = ['amount' => '₱12,500.50', 'stock' => '1,200'];
    $a = input_float('amount');
    $b = input_int('stock');
    $_POST = [];
    return ($a === 12500.5 && $b === 1200) ?: var_export([$a, $b], true);
});
t('TC-42', 'Every action that changes data asks for confirmation; search, filter and add to cart do not', function () {
    $ask = ['Verify and issue receipt', 'Void payment', 'Reject payment', 'Mark refunded', 'Confirm order', 'Dispatch', 'Mark delivered', 'Place order', 'Send payment', 'Remove', 'Unlock sign-in', 'Save', 'Create product', 'Approve and activate'];
    $skip = ['Search', 'Apply filters', 'Add to cart', 'Update quantities'];
    $missing = array_filter($ask, fn ($l) => confirm_message($l) === null);
    $extra = array_filter($skip, fn ($l) => confirm_message($l) !== null);
    return (!$missing && !$extra) ?: 'missing: ' . implode(', ', $missing) . ' / extra: ' . implode(', ', $extra);
});

t('TC-43', 'Registration needs the password typed twice: a missing or different confirmation is refused', function () {
    $_POST = ['full_name' => 'Ana Cruz', 'email' => 'ana.test@example.com', 'phone' => '09171234567', 'password' => 'Password1', 'agree' => '1'];
    $missing = attempt(fn () => register_retail());
    $_POST['password_confirm'] = 'Password2';
    $diff = attempt(fn () => register_retail());
    $_POST['password_confirm'] = 'Password1';
    $ok = attempt(fn () => register_retail());
    $_POST = [];
    return ($missing && $diff && $ok === null) ?: var_export([$missing, $diff, $ok], true);
});

t('TC-44', 'GCash / Maya / bank transfer need the real reference: a screenshot alone or an AUTO- reference is refused', function () {
    $shot = attempt(fn () => payment_reference('', 'uploads/proof-test.png', 'missing'));
    $auto = attempt(fn () => payment_reference('AUTO-261207-ACD2A1', 'uploads/proof-test.png', 'missing'));
    $typed = payment_reference(' GC-123 ', null, 'missing');
    return ($shot === 'missing' && $auto !== null && $typed === 'GC-123') ?: var_export([$shot, $auto, $typed], true);
});
t('TC-45', 'Order receipts are grouped by channel (B2C, then B2B) and by receipt type (official, not yet paid, cancelled)', function () {
    $rows = [
        ['order_id' => 1, 'channel' => 'B2B', 'status' => 'delivered', 'payment_status' => 'awaiting', 'submitted_at' => '2026-12-01'],
        ['order_id' => 2, 'channel' => 'B2C', 'status' => 'cancelled', 'payment_status' => 'voided', 'submitted_at' => '2026-12-02'],
        ['order_id' => 3, 'channel' => 'B2C', 'status' => 'completed', 'payment_status' => 'verified', 'submitted_at' => '2026-12-01'],
    ];
    $g = receipt_groups($rows);
    $ok = count($g) === 2 && $g[0]['channel'] === 'B2C' && $g[0]['rows'][0]['order_id'] === 3 && $g[0]['rows'][1]['order_id'] === 2 && $g[1]['channel'] === 'B2B'
        && array_keys($g[0]['kinds']) === ['official', 'cancelled'];
    return $ok ?: json_encode($g);
});

t('TC-46', 'Notifications: delete one, delete read, delete all; nobody can delete another user\'s notification', function () {
    $me = login_as('customer@demo.mki.ph');
    $other = (int) scalar("SELECT user_id FROM users WHERE email = 'partner@demo.mki.ph'");
    notify((int) $me['id'], 'A', 'a'); notify((int) $me['id'], 'B', 'b'); notify((int) $me['id'], 'C', 'c'); notify($other, 'X', 'x');
    $mine = (int) scalar("SELECT notification_id FROM notifications WHERE user_id = ? AND title = 'A'", [$me['id']]);
    $theirs = (int) scalar("SELECT notification_id FROM notifications WHERE user_id = ? AND title = 'X'", [$other]);
    $one = delete_notification((int) $me['id'], $mine);
    $notMine = delete_notification((int) $me['id'], $theirs);
    exec_sql("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND title = 'B'", [$me['id']]);
    $read = delete_notifications((int) $me['id'], 'read');
    $all = delete_notifications((int) $me['id'], 'all');
    $left = (int) scalar('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND deleted_at IS NULL', [$me['id']]);
    $theirsLeft = (int) scalar('SELECT COUNT(*) FROM notifications WHERE notification_id = ?', [$theirs]);
    return ($one && !$notMine && $read === 1 && $all >= 1 && $left === 0 && $theirsLeft === 1) ?: var_export([$one, $notMine, $read, $all, $left, $theirsLeft], true);
});

t('TC-47', 'E-payment QR (QR Ph format) carries the receiving account, the exact amount and the order number, with a valid CRC', function () {
    $p = qr_payment_payload('GCASH', 2007.04, 'RT-2026-0009');
    $body = substr($p, 0, -4);
    $acc = payment_accounts()['GCASH'];
    $ok = strpos($p, '000201') === 0 && strpos($p, '54072007.04') !== false && strpos($p, '5303608') !== false && strpos($p, 'RT-2026-0009') !== false
        && strpos($p, $acc['account_number']) !== false && substr($body, -4) === '6304' && substr($p, -4) === emv_crc16($body) && emv_crc16('123456789') === '29B1';
    $none = attempt(fn () => qr_payment_payload('COD', 100, 'X'));
    return ($ok && $none !== null) ?: $p;
});

t('TC-48', 'Simulated e-wallet: the QR link is signed (a changed amount is refused) and paying twice gives the same reference', function () {
    $tok = wallet_token('GCASH', 512.50, 'CART-T-48');
    $read = wallet_token_read($tok);
    $forged = wallet_token_read(rtrim(strtr(base64_encode('GCASH|1.00|CART-T-48'), '+/', '-_'), '=') . substr($tok, strpos($tok, '.')));
    $a = tx(fn () => wallet_pay($read));
    $b = tx(fn () => wallet_pay($read));
    $ok = $read && $read['amount'] === 512.5 && $forged === null && preg_match('/^\d{13}$/', $a['reference']) && $a['reference'] === $b['reference']
        && strpos(wallet_link('GCASH', 512.50, 'CART-T-48', false), 'pay.php?t=') !== false;
    return $ok ?: var_export([$read, $forged, $a['reference'] ?? null, $b['reference'] ?? null], true);
});

t('TC-49', 'Order paid on the simulated wallet: the provider confirms it automatically, but the payment still waits for Finance', function () use ($b2c, $cheap) {
    $u = login_as($b2c);
    $sub = (float) $cheap['unit_price'] - (float) $cheap['unit_discount'];
    $total = round($sub + round($sub * 0.12, 2) + 49, 2);
    $sim = tx(fn () => wallet_pay(['method' => 'MAYA', 'amount' => $total, 'bill' => 'CART-T-49']));
    $r = place($u, 'B2C', (int) $cheap['offer_id'], 1, 'MAYA', $sim['reference']);
    $pay = one('SELECT p.payment_id, p.status, gt.provider_status FROM payments p JOIN gateway_transactions gt ON gt.payment_id = p.payment_id WHERE p.order_id = ?', [$r['order_id']]);
    $linked = (int) scalar('SELECT payment_id FROM wallet_simulations WHERE sim_id = ?', [$sim['sim_id']]);
    return ($pay['provider_status'] === 'succeeded' && $pay['status'] === 'pending' && $linked === (int) $pay['payment_id']) ?: var_export([$pay, $linked], true);
});

t('TC-50', 'Cart refuses more than the available stock (adding, adding again, and changing the quantity); checkout still refuses it too', function () use ($b2c, $cheap) {
    $u = login_as($b2c);
    exec_sql('DELETE FROM cart_items WHERE cart_id = ?', [cart_id_for($u['id'])]);
    $offer = catalog_offer('B2C', (int) $cheap['offer_id']);
    $avail = (float) $offer['available_units'];
    $tooMany = attempt(fn () => cart_add($u['id'], 'B2C', (int) $cheap['offer_id'], $avail + 1));
    $okAll = attempt(fn () => cart_add($u['id'], 'B2C', (int) $cheap['offer_id'], $avail));
    $oneMore = attempt(fn () => cart_add($u['id'], 'B2C', (int) $cheap['offer_id'], 1));
    $itemId = (int) scalar('SELECT cart_item_id FROM cart_items WHERE cart_id = ?', [cart_id_for($u['id'])]);
    $setOver = attempt(fn () => cart_set_quantity($u['id'], $itemId, $avail + 5));
    $over = cart_over_stock(cart_view($u['id'], 'B2C'));
    exec_sql('UPDATE cart_items SET quantity = ? WHERE cart_item_id = ?', [$avail + 1, $itemId]); // stock fell after it was added
    $flagged = count(cart_over_stock(cart_view($u['id'], 'B2C')));
    $checkout = attempt(fn () => checkout($u, 'B2C', ['method_code' => 'COD', 'external_reference' => '', 'address_id' => null,
        'recipient_name' => 'T', 'recipient_phone' => '09170000000', 'delivery_address' => '1 Test St., Quezon City']));
    exec_sql('DELETE FROM cart_items WHERE cart_id = ?', [cart_id_for($u['id'])]);
    $ok = $tooMany && strpos($tooMany, 'Only') === 0 && $okAll === null && $oneMore && strpos($oneMore, 'already have') !== false
        && $setOver && !$over && $flagged === 1 && $checkout && strpos($checkout, 'Not enough stock') === 0;
    return $ok ?: var_export([$tooMany, $okAll, $oneMore, $setOver, $flagged, $checkout], true);
});

t('TC-51', 'Credit limit caps only pay-after-delivery orders: above the available credit, Bank transfer (pay now) is accepted and uses no credit, cash after delivery is refused', function () use ($b2b, $b2bOffer) {
    $u = login_as($b2b);
    exec_sql('UPDATE sales_orders SET credit_due_on = CURDATE() + INTERVAL 10 DAY WHERE user_id = ? AND credit_due_on IS NOT NULL', [$u['id']]);
    $before = b2b_credit_status($u['id']);
    exec_sql('UPDATE business_profiles SET credit_limit = ? WHERE user_id = ?', [$before['credit_used'] + 100, $u['id']]);
    $bt = place($u, 'B2B', (int) $b2bOffer['offer_id'], (float) $b2bOffer['min_order_qty'], 'BANK_TRANSFER', 'BT-TC51-' . mt_rand(1000, 9999));
    $after = b2b_credit_status($u['id']);
    $e = null;
    try {
        place($u, 'B2B', (int) $b2bOffer['offer_id'], (float) $b2bOffer['min_order_qty'], 'CASH_AFTER_DELIVERY');
    } catch (AppError $ex) {
        $e = $ex->getMessage();
    }
    exec_sql('UPDATE business_profiles SET credit_limit = 150000 WHERE user_id = ?', [$u['id']]);
    $ok = $bt['order_id'] > 0 && abs($after['credit_used'] - $before['credit_used']) < 0.01 && $after['outstanding'] > $before['outstanding']
        && $e !== null && strpos($e, 'available credit') !== false && strpos($e, 'Bank transfer') !== false;
    return $ok ?: var_export([$before, $after, $e], true);
});

t('TC-52', 'Business partners can pay by GCash and Maya too: a B2B order by GCash and an outstanding balance paid by Maya are accepted', function () use ($b2b, $b2bOffer) {
    $u = login_as($b2b);
    exec_sql('UPDATE sales_orders SET credit_due_on = CURDATE() + INTERVAL 10 DAY WHERE user_id = ? AND credit_due_on IS NOT NULL', [$u['id']]);
    $methods = array_column(payment_methods_for('B2B'), 'code');
    $r = place($u, 'B2B', (int) $b2bOffer['offer_id'], (float) $b2bOffer['min_order_qty'], 'GCASH', 'GC-B2B-' . mt_rand(1000, 9999));
    $c = place($u, 'B2B', (int) $b2bOffer['offer_id'], (float) $b2bOffer['min_order_qty'], 'CHEQUE_AFTER_DELIVERY');
    $e = attempt(fn () => pay_balance($u, (int) $c['order_id'], 'MAYA', 'MY-B2B-' . mt_rand(1000, 9999), null));
    $ok = in_array('GCASH', $methods, true) && in_array('MAYA', $methods, true) && in_array('CHEQUE_AFTER_DELIVERY', $methods, true)
        && order_row($r['order_id'])['payment_status'] === 'pending' && $e === null && order_row($c['order_id'])['payment_status'] === 'pending';
    return $ok ?: var_export([$methods, $e, order_row($c['order_id'])['payment_status']], true);
});

t('TC-53', 'Inventory shows Out of stock (none left, or less than one B2B case) separately from Low stock, matching what the B2B catalog shows', function () {
    login_as('purchasing@mki.ph');
    $v = (int) scalar('SELECT variant_id FROM finished_product_inventory ORDER BY variant_id LIMIT 1');
    $old = (float) scalar('SELECT stock_quantity FROM finished_product_inventory WHERE variant_id = ?', [$v]);
    exec_sql('UPDATE finished_product_inventory SET stock_quantity = 0 WHERE variant_id = ?', [$v]);
    $outIds = array_map('intval', array_column(list_stock('finished', '', 'out'), 'variant_id'));
    $lowIds = array_map('intval', array_column(list_stock('finished', '', 'low'), 'variant_id'));
    $restock = array_map('intval', array_column(list_stock('finished', '', 'restock'), 'variant_id'));
    $ok = in_array($v, $outIds, true) && !in_array($v, $lowIds, true) && in_array($v, $restock, true) && out_of_stock_count() >= 1
        && stock_status(0, 10) === 'out' && stock_status(5, 10) === 'low' && stock_status(11, 10) === 'ok' && stock_status(3, 10, 6) === 'b2b_out';
    // Fewer pieces than one B2B case: the B2B catalog shows it as out of stock, so the inventory's Out of stock list must too.
    $case = (float) scalar('SELECT MAX(su.base_quantity) FROM catalog_offers o JOIN item_selling_units su ON su.selling_unit_id = o.selling_unit_id WHERE su.variant_id = ? AND o.channel = \'B2B\' AND o.is_active = 1', [$v]);
    if ($case > 1) {
        exec_sql('UPDATE finished_product_inventory SET stock_quantity = ? WHERE variant_id = ?', [$case - 1, $v]);
        $ok = $ok && in_array($v, array_map('intval', array_column(list_stock('finished', '', 'out'), 'variant_id')), true)
            && (float) one(OFFER_SELECT . ' AND v.variant_id = ?', ['B2B', $v])['available_units'] === 0.0;
    }
    exec_sql('UPDATE finished_product_inventory SET stock_quantity = ? WHERE variant_id = ?', [$old, $v]);
    return $ok ?: var_export([$outIds, $lowIds], true);
});

t('TC-54', 'One inventory for both channels: a B2B case order lowers the same stock the B2C shop sells from', function () use ($b2b, $b2bOffer) {
    $u = login_as($b2b);
    exec_sql('UPDATE sales_orders SET credit_due_on = CURDATE() + INTERVAL 10 DAY WHERE user_id = ? AND credit_due_on IS NOT NULL', [$u['id']]);
    $variant = (int) $b2bOffer['variant_id'];
    $b2c = one(OFFER_SELECT . ' AND v.variant_id = ?', ['B2C', $variant]);
    $before = stock_of($variant);
    $per = (float) $b2bOffer['base_quantity'];
    place($u, 'B2B', (int) $b2bOffer['offer_id'], (float) $b2bOffer['min_order_qty'], 'BANK_TRANSFER', 'BT-TC54-' . mt_rand(1000, 9999));
    $after = stock_of($variant);
    $b2cAfter = $b2c ? (float) one(OFFER_SELECT . ' AND v.variant_id = ?', ['B2C', $variant])['available_units'] : null;
    $ok = abs(($before - $after) - $per * (float) $b2bOffer['min_order_qty']) < 0.001 && ($b2c === null || abs($b2cAfter - floor($after)) < 0.001)
        && (int) scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE '%inventory%'") === 1;
    return $ok ?: var_export([$before, $after, $per, $b2cAfter], true);
});

t('TC-55', 'Add stock saves the batch expiration date: empty shelf takes the new date, a later batch keeps the earlier date, a past date is refused', function () {
    login_as('purchasing@mki.ph');
    $id = (int) scalar("SELECT v.variant_id FROM item_variants v JOIN items i ON i.item_id = v.item_id WHERE i.name = 'Yuzu ponzu 500ml'");
    $exp = fn () => substr((string) scalar('SELECT expiration_date FROM finished_product_inventory WHERE variant_id = ?', [$id]), 0, 10);
    $on = (float) stock_item('finished', $id)['stock_quantity'];
    adjust_stock('finished', $id, -$on, 'manual_adjustment', 'Expired', null);
    $d1 = date('Y-m-d', strtotime('+200 days'));
    $d2 = date('Y-m-d', strtotime('+400 days'));
    $d0 = date('Y-m-d', strtotime('+100 days'));
    adjust_stock('finished', $id, 10, 'receiving', 'Delivery from supplier', null, $d2); // empty shelf: new date
    $a = $exp() === $d2;
    adjust_stock('finished', $id, 10, 'receiving', 'Delivery from supplier', null, $d1); // earlier batch arrives: earlier date wins
    $b = $exp() === $d1;
    adjust_stock('finished', $id, 10, 'receiving', 'Delivery from supplier', null, $d2); // later batch: keep the earlier date
    $c = $exp() === $d1;
    $past = attempt(fn () => adjust_stock('finished', $id, 5, 'receiving', 'old batch', null, date('Y-m-d', strtotime('-1 day'))));
    $bad = attempt(fn () => adjust_stock('finished', $id, 5, 'receiving', 'bad date', null, '2027-02-30'));
    adjust_stock('finished', $id, 5, 'receiving', 'early', null, $d0);
    $e = $exp() === $d0 && (float) stock_item('finished', $id)['stock_quantity'] === 35.0;
    return ($a && $b && $c && $past && $bad && $e) ?: var_export([$a, $b, $c, $past, $bad, $e, $exp()], true);
});

t('TC-56', 'Soft delete: deleted notifications, removed and ordered cart lines, and revoked permissions stay in the database, hidden from normal views', function () {
    $b2cOffer = offer_for('B2C', 0);
    $me = login_as('customer@demo.mki.ph');
    notify((int) $me['id'], 'Soft', 's');
    $nid = (int) scalar("SELECT notification_id FROM notifications WHERE user_id = ? AND title = 'Soft' ORDER BY notification_id DESC LIMIT 1", [$me['id']]);
    delete_notification((int) $me['id'], $nid);
    $nKept = (int) scalar('SELECT COUNT(*) FROM notifications WHERE notification_id = ? AND deleted_at IS NOT NULL', [$nid]) === 1
        && !in_array($nid, array_map('intval', array_column(list_notifications((int) $me['id']), 'notification_id')), true);
    exec_sql("UPDATE cart_items SET removed_at = NOW(), removal_reason = 'removed' WHERE cart_id = ? AND removed_at IS NULL", [cart_id_for($me['id'])]);
    $offer = (int) $b2cOffer['offer_id'];
    tx(fn () => cart_add((int) $me['id'], 'B2C', $offer, 1));
    $line = (int) scalar('SELECT cart_item_id FROM cart_items WHERE cart_id = ? AND offer_id = ? AND removed_at IS NULL', [cart_id_for($me['id']), $offer]);
    tx(fn () => cart_remove((int) $me['id'], $line));
    tx(fn () => cart_add((int) $me['id'], 'B2C', $offer, 2)); // same product again after removing it
    $cart = cart_view((int) $me['id'], 'B2C');
    $cartOk = (int) scalar("SELECT COUNT(*) FROM cart_items WHERE cart_item_id = ? AND removal_reason = 'removed'", [$line]) === 1
        && count($cart['items']) === 1 && (float) $cart['items'][0]['quantity'] === 2.0 && cart_count((int) $me['id']) === 1;
    tx(fn () => checkout($me, 'B2C', ['method_code' => 'COD', 'external_reference' => '', 'address_id' => null,
        'recipient_name' => 'Test Recipient', 'recipient_phone' => '09170000000', 'delivery_address' => '1 Test St., Quezon City']));
    $ordered = (int) scalar("SELECT COUNT(*) FROM cart_items WHERE cart_id = ? AND removal_reason = 'ordered'", [cart_id_for($me['id'])]) >= 1 && cart_count((int) $me['id']) === 0;
    login_as('superadmin@mki.ph');
    $role = (int) scalar("SELECT role_id FROM roles WHERE code = 'marketing'");
    $perm = (int) scalar("SELECT rp.permission_id FROM role_permissions rp WHERE rp.role_id = ? AND rp.revoked_at IS NULL LIMIT 1", [$role]);
    tx(fn () => set_role_permission($role, $perm, false));
    $revoked = (int) scalar('SELECT COUNT(*) FROM role_permissions WHERE role_id = ? AND permission_id = ? AND revoked_at IS NOT NULL', [$role, $perm]) === 1
        && !role_permissions($role)[array_search($perm, array_map('intval', array_column(role_permissions($role), 'permission_id')), true)]['granted'];
    tx(fn () => set_role_permission($role, $perm, true));
    $regranted = (int) scalar('SELECT COUNT(*) FROM role_permissions WHERE role_id = ? AND permission_id = ? AND revoked_at IS NULL', [$role, $perm]) === 1;
    return ($nKept && $cartOk && $ordered && $revoked && $regranted) ?: var_export([$nKept, $cartOk, $ordered, $revoked, $regranted], true);
});

t('TC-57', 'Forgot password: an email with no account is told so; a real account gets the request; 5 tries per 15 minutes per computer', function () {
    $_SESSION = [];
    $ip = '10.9.' . mt_rand(1, 250) . '.' . mt_rand(1, 250);
    $_SERVER['REMOTE_ADDR'] = $ip;
    $unknown = attempt(fn () => request_password_reset('nobody-' . mt_rand() . '@example.com', $ip));
    $known = null;
    for ($i = 0; $i < 4; $i++) {
        $known = attempt(fn () => request_password_reset('customer@demo.mki.ph', $ip));
    }
    $limited = attempt(fn () => request_password_reset('customer@demo.mki.ph', $ip));
    unset($_SERVER['REMOTE_ADDR']);
    $ok = $unknown && strpos($unknown, 'No account uses') === 0 && $known === null && $limited && strpos($limited, 'Too many') === 0;
    return $ok ?: var_export([$unknown, $known, $limited], true);
});

// ---------- Report ----------
$pass = count(array_filter($results, fn ($r) => $r[2] === 'PASS'));
foreach ($results as $r) {
    printf("%-6s %-4s %s%s\n", $r[0], $r[2], $r[1], $r[3] !== '' ? "\n            -> {$r[3]}" : '');
}
printf("\n%d of %d passed (database: %s, %s)\n", $pass, count($results), db_config()['name'], date('Y-m-d H:i'));
exit($pass === count($results) ? 0 : 1);
