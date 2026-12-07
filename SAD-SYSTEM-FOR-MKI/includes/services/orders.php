<?php
/**
 * Order lifecycle: checkout (price snapshots, stock deduction, payment record), status changes,
 * fulfillment, completion and cancellations. Purchasing processes orders; it never verifies payments.
 */

const ORDER_FLOW = ['pending', 'confirmed', 'preparing', 'dispatched', 'delivered', 'completed'];

/** Which status Purchasing may move an order to from its current status. */
const PURCHASING_TRANSITIONS = [
    'pending' => ['confirmed', 'cancelled'],
    'confirmed' => ['preparing', 'cancelled'],
    'preparing' => ['dispatched', 'cancelled'],
    'dispatched' => ['delivered', 'failed_delivery'],
    'failed_delivery' => ['dispatched', 'cancelled'],
];

const CANCELLABLE = ['pending', 'confirmed', 'preparing'];

/** Latest payment of an order (MySQL has no LATERAL join). */
const LATEST_PAYMENT_JOIN = 'LEFT JOIN payments p ON p.payment_id = (SELECT MAX(p2.payment_id) FROM payments p2 WHERE p2.order_id = o.order_id)
    LEFT JOIN payment_methods pm ON pm.method_id = p.method_id';

/** The channel always comes from the signed-in account's role, never from the request. */
function channel_of(array $user): string
{
    if ($user['role'] === ROLE_B2B && in_array('shop.b2b', $user['permissions'], true)) {
        if ($user['status'] !== 'active') {
            fail('Your business account is not approved yet.');
        }
        return 'B2B';
    }
    if ($user['role'] === ROLE_B2C && in_array('shop.b2c', $user['permissions'], true)) {
        return 'B2C';
    }
    fail('You do not have access to this catalog.');
}

function order_status_label(string $s): string
{
    return ORDER_STATUS[$s] ?? label_for($s);
}

/** Turn the user's cart into a sales order. Runs inside the caller's transaction. */
function place_order(int $userId, string $channel, array $input): array
{
    $cartId = (int) scalar('SELECT cart_id FROM carts WHERE user_id = ?', [$userId]);
    $lines = $cartId ? q("SELECT ci.quantity, o.offer_id, o.channel, o.unit_price, o.unit_discount, o.min_order_qty, o.is_active AS offer_active,
                                 su.base_quantity, uom.name AS unit_name, v.variant_id, v.sku, v.variant_key, i.name, i.item_type,
                                 fpi.expiration_date
                            FROM cart_items ci
                            JOIN catalog_offers o ON o.offer_id = ci.offer_id
                            JOIN item_selling_units su ON su.selling_unit_id = o.selling_unit_id
                            JOIN units_of_measure uom ON uom.unit_id = su.unit_id
                            JOIN item_variants v ON v.variant_id = su.variant_id
                            JOIN items i ON i.item_id = v.item_id
                            LEFT JOIN finished_product_inventory fpi ON fpi.variant_id = v.variant_id
                           WHERE ci.cart_id = ? AND ci.removed_at IS NULL ORDER BY ci.cart_item_id", [$cartId]) : [];
    if (!$lines) {
        fail('Your cart is empty.');
    }
    foreach ($lines as $l) {
        if ($l['channel'] !== $channel) {
            fail('Cart contains items from another channel.');
        }
        if (!$l['offer_active']) {
            fail("{$l['name']} is no longer available.");
        }
        if (!empty($l['expiration_date']) && $l['expiration_date'] < date('Y-m-d')) {
            fail("{$l['name']} has expired (best before " . date('M j, Y', strtotime($l['expiration_date'])) . ') and cannot be ordered. Please remove it from your cart.');
        }
        if ((float) $l['quantity'] < (float) $l['min_order_qty']) {
            fail("{$l['name']}: minimum order is " . qty($l['min_order_qty']) . " {$l['unit_name']}.");
        }
    }

    $method = one('SELECT * FROM payment_methods WHERE code = ? AND is_active = 1', [$input['method_code'] ?? '']);
    if (!$method || ($method['channel'] !== 'BOTH' && $method['channel'] !== $channel)) {
        fail('Choose a payment method available for your account.');
    }
    $policy = $method['code'] === 'COD' ? 'cod' : (in_array($method['code'], ['CASH_AFTER_DELIVERY', 'CHEQUE_AFTER_DELIVERY'], true) ? 'post_delivery' : 'prepaid');
    $reference = trim((string) ($input['external_reference'] ?? ''));
    if ($policy === 'prepaid') {
        $reference = payment_reference($reference, $input['proof_object_key'] ?? null, 'Enter the reference number of your GCash, Maya or bank transfer payment.');
    }
    if ($policy === 'prepaid') {
        assert_reference_unused($reference, null);
    }

    $subtotal = 0.0;
    foreach ($lines as $l) {
        $subtotal += (float) $l['quantity'] * ((float) $l['unit_price'] - (float) $l['unit_discount']);
    }
    if ($channel === 'B2B') {
        $credit = b2b_credit_status($userId);
        if ($credit['overdue_count'] > 0) {
            fail("Your account has {$credit['overdue_count']} overdue order(s). Please settle them before placing a new order.");
        }
    }

    $orderNumber = next_number('sales_orders', 'order_number', $channel === 'B2B' ? 'PO' : 'RT');
    $termId = null;
    $creditDue = null;
    if ($channel === 'B2B') {
        $term = one("SELECT t.term_id, t.due_days FROM business_payment_terms t JOIN business_profiles b ON b.business_id = t.business_id
                      WHERE b.user_id = ? AND t.status = 'active' ORDER BY t.effective_at DESC LIMIT 1", [$userId]);
        if ($term) {
            $termId = (int) $term['term_id']; // the due date is set when the order is delivered (terms run from delivery)
        }
    }

    exec_sql("INSERT INTO sales_orders (order_number, user_id, channel, term_id, payment_policy, status, billing_name, billing_address,
                                        delivery_fee, vat_rate, submitted_at, credit_due_on, updated_at, prices_include_vat)
              VALUES (?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, NOW(), ?, NOW(), ?)",
        [$orderNumber, $userId, $channel, $termId, $policy, $input['billing_name'], $input['delivery_address'] ?? null,
            delivery_fee($channel, $subtotal), vat_rate(), $creditDue, prices_include_vat($channel) ? 1 : 0]);
    $orderId = last_id();

    foreach ($lines as $l) {
        exec_sql('INSERT INTO sales_order_items (order_id, offer_id, sku_snapshot, item_name_snapshot, variant_snapshot, unit_snapshot,
                                                 quantity, base_quantity_per_unit, unit_price, unit_discount)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$orderId, $l['offer_id'], $l['sku'], $l['name'], $l['variant_key'], $l['unit_name'], $l['quantity'], $l['base_quantity'], $l['unit_price'], $l['unit_discount']]);
        $orderItemId = last_id();
        $need = (float) $l['quantity'] * (float) $l['base_quantity'];
        $stock = scalar('SELECT stock_quantity FROM finished_product_inventory WHERE variant_id = ? FOR UPDATE', [$l['variant_id']]);
        if ($stock === null || (float) $stock + 1e-9 < $need) {
            fail("Not enough stock for {$l['name']}. Please lower the quantity.");
        }
        change_stock('finished', (int) $l['variant_id'], -$need);
        insert_movement((int) $l['variant_id'], $orderItemId, 'order_deduction', -$need, "Order {$orderNumber}", $userId);
    }

    exec_sql("INSERT INTO order_fulfillments (order_id, method, source_address_id, recipient_name, recipient_phone, delivery_address, status)
              VALUES (?, 'delivery', ?, ?, ?, ?, 'pending')",
        [$orderId, $input['address_id'] ?: null, $input['recipient_name'] ?: $input['billing_name'], $input['recipient_phone'] ?: null, $input['delivery_address'] ?? null]);

    $total = (float) scalar('SELECT total FROM order_totals WHERE order_id = ?', [$orderId]);
    // The credit limit caps only orders bought on credit (pay after delivery). Paying now by bank transfer is always allowed.
    if ($channel === 'B2B' && $policy !== 'prepaid' && $credit['limit'] !== null && $credit['credit_used'] + $total > $credit['limit'] + 0.005) {
        fail('This order (' . money($total) . ') is more than your available credit of ' . money($credit['available']) . ' (credit limit '
            . money($credit['limit']) . ', already used ' . money($credit['credit_used']) . '). Pay now by GCash, Maya or Bank transfer, lower the order, or pay an outstanding balance first.');
    }
    $paymentNumber = next_number('payments', 'payment_number', 'TXN');
    $pStatus = $policy === 'prepaid' ? 'pending' : 'awaiting';
    exec_sql('INSERT INTO payments (order_id, method_id, payment_number, amount, external_reference, proof_object_key, status, recorded_by)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$orderId, $method['method_id'], $paymentNumber, $total, $reference ?: null, $input['proof_object_key'] ?? null, $pStatus, $userId]);
    $paymentId = last_id();
    insert_payment_history($paymentId, null, $pStatus, $policy === 'prepaid' ? 'Payment reference submitted by customer' : 'Collect on/after delivery', $userId);
    // E-wallet and e-bank payments are tracked against the provider for Finance to reconcile (simulated gateway).
    if ($policy === 'prepaid') {
        open_gateway_transaction($paymentId, $method['code'], $paymentNumber, $reference);
    }
    insert_status_history($orderId, null, 'pending', 'Order submitted', $userId);

    exec_sql("UPDATE cart_items SET removed_at = NOW(), removal_reason = 'ordered' WHERE cart_id = ? AND removed_at IS NULL", [$cartId]); // soft: kept as history
    audit('order.submitted', 'sales_orders', $orderNumber, ['channel' => $channel, 'total' => $total]);
    notify($userId, "Order {$orderNumber} received", "We'll confirm it shortly. You can follow its status in My Orders.", "order:{$orderId}");
    return ['order_id' => $orderId, 'order_number' => $orderNumber, 'total' => $total];
}

/** Checkout: billing name from the account, own-address check, then place_order. */
function checkout(array $user, string $channel, array $in): array
{
    if ($channel === 'B2B') {
        $billing = scalar('SELECT business_name FROM business_profiles WHERE user_id = ?', [$user['id']]);
    } else {
        $billing = $in['recipient_name'] ?: (scalar('SELECT full_name FROM customer_profiles WHERE user_id = ?', [$user['id']]) ?: $user['email']);
    }
    if (!empty($in['address_id']) && !one('SELECT 1 FROM customer_addresses WHERE address_id = ? AND user_id = ?', [$in['address_id'], $user['id']])) {
        fail('Choose one of your saved addresses.');
    }
    if (mb_strlen(trim((string) ($in['delivery_address'] ?? ''))) < 5) {
        fail('Enter a delivery address.');
    }
    $result = place_order($user['id'], $channel, $in + ['billing_name' => $billing]);
    unset($_SESSION['checkout_bill']); // the next checkout gets a new QR bill number
    return $result;
}

function insert_status_history(int $orderId, ?string $from, string $to, ?string $reason, ?int $by): void
{
    exec_sql('INSERT INTO order_status_history (order_id, from_status, to_status, reason, changed_by) VALUES (?, ?, ?, ?, ?)', [$orderId, $from, $to, $reason, $by]);
}

/** Restore the stock an order deducted (approved cancellation). */
function restore_stock(int $orderId, string $type, string $reason, ?int $by): void
{
    $lines = q("SELECT soi.order_item_id, soi.quantity * soi.base_quantity_per_unit AS qty, v.variant_id, i.item_type
                  FROM sales_order_items soi
                  JOIN catalog_offers o ON o.offer_id = soi.offer_id
                  JOIN item_selling_units su ON su.selling_unit_id = o.selling_unit_id
                  JOIN item_variants v ON v.variant_id = su.variant_id
                  JOIN items i ON i.item_id = v.item_id
                 WHERE soi.order_id = ?", [$orderId]);
    foreach ($lines as $it) {
        change_stock('finished', (int) $it['variant_id'], (float) $it['qty']);
        insert_movement((int) $it['variant_id'], (int) $it['order_item_id'], $type, (float) $it['qty'], $reason, $by);
    }
}

/**
 * Cancels an order: status + history, stock back to inventory, open payment voided,
 * or a pending refund recorded when the payment was already verified (Finance completes it).
 */
function cancel_order(int $orderId, string $reason, string $restoreType, ?int $cancellationId = null): void
{
    $o = set_order_status($orderId, 'cancelled', $reason);
    $by = empty($GLOBALS['audit_as_system']) ? (current_user()['id'] ?? null) : null;
    exec_sql("UPDATE order_fulfillments SET status = 'cancelled', updated_at = NOW() WHERE order_id = ?", [$orderId]);
    restore_stock($orderId, $restoreType, "Cancelled {$o['order_number']}", $by);
    $pay = one('SELECT payment_id, status, amount FROM payments WHERE order_id = ? ORDER BY payment_id DESC LIMIT 1', [$orderId]);
    if ($pay && in_array($pay['status'], ['awaiting', 'pending', 'rejected'], true)) {
        exec_sql("UPDATE payments SET status = 'voided', updated_at = NOW() WHERE payment_id = ?", [$pay['payment_id']]);
        insert_payment_history((int) $pay['payment_id'], $pay['status'], 'voided', 'Order cancelled before payment', $by);
    } elseif ($pay && $pay['status'] === 'verified') {
        exec_sql("INSERT INTO refunds (payment_id, cancellation_id, amount, status, reason, recorded_by) VALUES (?, ?, ?, 'pending', 'Order cancelled after payment', ?)",
            [$pay['payment_id'], $cancellationId, $pay['amount'], $by]);
    }
}

/**
 * Prepaid orders whose payment was rejected (or never submitted) and not fixed within
 * orders.payment_window_hours are cancelled and their stock restored. Payments still
 * waiting for Finance (pending) are never auto-cancelled.
 */
function auto_cancel_unpaid_orders(): int
{
    $hours = max(1, (int) order_settings()['payment_window_hours']);
    $stale = q("SELECT o.order_id, o.order_number, p.status AS payment_status FROM sales_orders o " . LATEST_PAYMENT_JOIN . "
                 WHERE o.status IN ('pending','confirmed','preparing') AND o.payment_policy = 'prepaid'
                   AND p.status IN ('rejected','awaiting') AND p.updated_at < NOW() - INTERVAL ? HOUR", [$hours]);
    $prev = $GLOBALS['audit_as_system'] ?? false;
    $GLOBALS['audit_as_system'] = true;
    try {
        foreach ($stale as $o) {
            $why = $o['payment_status'] === 'rejected' ? 'payment was rejected and not resubmitted' : 'no payment was received';
            cancel_order((int) $o['order_id'], "Cancelled automatically: {$why} within {$hours} hours", 'cancellation_restore');
        }
    } finally {
        $GLOBALS['audit_as_system'] = $prev;
    }
    return count($stale);
}

/** Runs the time-based order rules at most once a minute (on page loads; XAMPP has no cron). */
function run_order_housekeeping(): void
{
    try {
        if (!scalar("SELECT GET_LOCK('mki_housekeeping', 0)")) {
            return;
        }
        $last = get_setting('housekeeping')['last_run'] ?? 0;
        if (time() - (int) $last >= 60) {
            tx(function () {
                exec_sql("INSERT INTO system_settings (setting_key, setting_value) VALUES ('housekeeping', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()",
                    [json_encode(['last_run' => time()])]);
                auto_cancel_unpaid_orders();
            });
        }
        scalar("SELECT RELEASE_LOCK('mki_housekeeping')");
    } catch (Throwable $e) {
        error_log('Order housekeeping failed: ' . $e->getMessage());
    }
}

/**
 * B2B credit: limit (NULL = none); outstanding = every open order not yet verified by Finance; credit_used = the part
 * bought on credit (pay after delivery: cash or cheque), which is what the limit caps; orders past their due date.
 * Orders paid now (GCash, Maya, bank transfer) are not credit, so they never use up the limit.
 */
function b2b_credit_status(int $userId): array
{
    $limit = scalar('SELECT credit_limit FROM business_profiles WHERE user_id = ?', [$userId]);
    $row = one("SELECT COALESCE(SUM(t.total), 0) AS outstanding,
                       COALESCE(SUM(CASE WHEN o.payment_policy <> 'prepaid' THEN t.total ELSE 0 END), 0) AS credit_used,
                       COALESCE(SUM(o.credit_due_on IS NOT NULL AND o.credit_due_on < CURDATE()), 0) AS overdue_count
                  FROM sales_orders o JOIN order_totals t ON t.order_id = o.order_id " . LATEST_PAYMENT_JOIN . "
                 WHERE o.user_id = ? AND o.channel = 'B2B' AND o.status <> 'cancelled' AND (p.status IS NULL OR p.status <> 'verified')", [$userId]);
    $limit = $limit === null ? null : (float) $limit;
    return ['limit' => $limit, 'outstanding' => (float) $row['outstanding'], 'credit_used' => (float) $row['credit_used'],
        'available' => $limit === null ? null : max(0.0, $limit - (float) $row['credit_used']), 'overdue_count' => (int) $row['overdue_count']];
}

/**
 * GCash, Maya and bank transfers are only accepted with the real reference number from the customer's app or bank.
 * The system never makes one up (Tim, 2026-12-07): a screenshot alone is not enough, Finance matches the reference.
 */
function payment_reference(string $typed, ?string $proofKey, string $missingMessage): string
{
    $typed = trim($typed);
    if ($typed === '') {
        fail($missingMessage);
    }
    if (strncmp(strtoupper($typed), 'AUTO-', 5) === 0) {
        fail('Enter the reference number shown in your GCash, Maya or bank app.');
    }
    return $typed;
}

/** One e-wallet / bank reference pays for one order only: refuse a reference already used on another order's payment. */
function assert_reference_unused(string $reference, ?int $orderId): void
{
    $used = one("SELECT o.order_number FROM payments p JOIN sales_orders o ON o.order_id = p.order_id
                  WHERE LOWER(p.external_reference) = LOWER(?) AND p.status <> 'voided'" . ($orderId ? ' AND p.order_id <> ?' : '') . ' LIMIT 1',
        $orderId ? [$reference, $orderId] : [$reference]);
    if ($used) {
        fail('This payment reference was already used for another order. Enter the reference of this payment.');
    }
}

/** Ways a business partner can settle an outstanding balance from the portal. */
const B2B_BALANCE_METHODS = ['GCASH' => 'GCash', 'MAYA' => 'Maya', 'BANK_TRANSFER' => 'Bank transfer / InstaPay', 'CHEQUE_AFTER_DELIVERY' => 'Cheque'];

/**
 * B2B partner pays an outstanding balance: sends the GCash / Maya / bank-transfer reference (or cheque number) and proof.
 * The payment goes to Finance as "pending"; the balance and any overdue block clear once Finance verifies it.
 */
function pay_balance(array $user, int $orderId, string $methodCode, string $reference, ?string $proofKey): string
{
    $o = lock_order($orderId);
    if (!$o || (int) $o['user_id'] !== (int) $user['id'] || $o['channel'] !== 'B2B') {
        fail('Order not found.');
    }
    if ($o['status'] === 'cancelled') {
        fail('This order was cancelled.');
    }
    $pay = one('SELECT * FROM payments WHERE order_id = ? ORDER BY payment_id DESC LIMIT 1 FOR UPDATE', [$orderId]);
    if (!$pay || $pay['status'] === 'verified') {
        fail('This order is already paid.');
    }
    if ($pay['status'] === 'pending') {
        fail('A payment for this order is already waiting for Finance to verify it.');
    }
    if (!isset(B2B_BALANCE_METHODS[$methodCode])) {
        fail('Choose GCash, Maya, bank transfer or cheque.');
    }
    $method = one("SELECT method_id, code, name FROM payment_methods WHERE code = ? AND is_active = 1 AND channel IN ('B2B','BOTH')", [$methodCode]);
    if (!$method) {
        fail('That payment method is not available.');
    }
    $missing = ['CHEQUE_AFTER_DELIVERY' => 'Enter the cheque number.', 'GCASH' => 'Enter the GCash reference number.', 'MAYA' => 'Enter the Maya reference number.'][$methodCode]
        ?? 'Enter the bank transfer reference number.';
    $reference = payment_reference($reference, $proofKey, $missing);
    if (mb_strlen($reference) < 3 || mb_strlen($reference) > 100) {
        fail($missing);
    }
    assert_reference_unused($reference, $orderId);
    if ($pay['status'] === 'awaiting') {
        exec_sql("UPDATE payments SET method_id = ?, external_reference = ?, proof_object_key = ?, status = 'pending', updated_at = NOW() WHERE payment_id = ?",
            [$method['method_id'], $reference, $proofKey, $pay['payment_id']]);
        $paymentId = (int) $pay['payment_id'];
        $number = $pay['payment_number'];
        insert_payment_history($paymentId, 'awaiting', 'pending', "Partner paid by {$method['name']}", $user['id']);
    } else { // rejected: keep it as history and open a new payment
        $number = next_number('payments', 'payment_number', 'TXN');
        exec_sql("INSERT INTO payments (order_id, method_id, payment_number, amount, external_reference, proof_object_key, status, recorded_by)
                  VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)", [$orderId, $method['method_id'], $number, $pay['amount'], $reference, $proofKey, $user['id']]);
        $paymentId = last_id();
        insert_payment_history($paymentId, null, 'pending', "Partner paid by {$method['name']} after {$pay['payment_number']} was rejected", $user['id']);
    }
    open_gateway_transaction($paymentId, $method['code'], $number, $reference);
    audit('payment.balance_submitted', 'payments', $number, ['order' => $o['order_number'], 'method' => $method['code']]);
    notify((int) $user['id'], "Payment for {$o['order_number']} received", 'Finance will verify it. Your balance clears once it is verified.', "order:{$orderId}");
    return $number;
}

/** Customer sends a new reference (and proof) after Finance rejected the payment. */
function resubmit_payment(array $user, int $orderId, string $reference, ?string $proofKey): void
{
    $o = lock_order($orderId);
    if (!$o || (int) $o['user_id'] !== (int) $user['id']) {
        fail('Order not found.');
    }
    if ($o['status'] === 'cancelled') {
        fail('This order was cancelled.');
    }
    $pay = one('SELECT * FROM payments WHERE order_id = ? ORDER BY payment_id DESC LIMIT 1 FOR UPDATE', [$orderId]);
    if (!$pay || !in_array($pay['status'], ['rejected', 'awaiting'], true) || $o['payment_policy'] !== 'prepaid') {
        fail('This order has no payment waiting for a new reference.');
    }
    $reference = payment_reference($reference, $proofKey, 'Enter the reference number of your new GCash, Maya or bank transfer payment.');
    if (mb_strlen($reference) > 100) {
        fail('The reference number is too long.');
    }
    if ($pay['external_reference'] !== null && strcasecmp($pay['external_reference'], $reference) === 0) {
        fail('That reference was already rejected. Enter the reference of a new or corrected payment.');
    }
    assert_reference_unused($reference, $orderId);
    $method = one('SELECT code FROM payment_methods WHERE method_id = ?', [$pay['method_id']]);
    $n = next_number('payments', 'payment_number', 'TXN');
    exec_sql("INSERT INTO payments (order_id, method_id, payment_number, amount, external_reference, proof_object_key, status, recorded_by)
              VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)", [$orderId, $pay['method_id'], $n, $pay['amount'], $reference, $proofKey, $user['id']]);
    $newId = last_id();
    insert_payment_history($newId, null, 'pending', "Resubmitted by customer after {$pay['payment_number']} was {$pay['status']}", $user['id']);
    open_gateway_transaction($newId, $method['code'], $n, $reference);
    audit('payment.resubmitted', 'payments', $n, ['order' => $o['order_number'], 'previous' => $pay['payment_number']]);
    notify((int) $user['id'], "Payment for {$o['order_number']} resubmitted", 'Finance will verify your new payment reference shortly.', "order:{$orderId}");
}

function lock_order(int $orderId): ?array
{
    return one('SELECT o.*, (SELECT status FROM payments WHERE order_id = o.order_id ORDER BY payment_id DESC LIMIT 1) AS payment_status
                  FROM sales_orders o WHERE o.order_id = ? FOR UPDATE', [$orderId]);
}

/** Status + history + fulfillment status, always together. */
function set_order_status(int $orderId, string $to, ?string $reason): array
{
    $o = lock_order($orderId);
    if (!$o) {
        fail('Order not found.');
    }
    $by = !empty($GLOBALS['audit_as_system']) ? null : (current_user()['id'] ?? null);
    exec_sql("UPDATE sales_orders SET status = ?, updated_at = NOW(), confirmed_at = CASE WHEN ? = 'confirmed' THEN NOW() ELSE confirmed_at END WHERE order_id = ?",
        [$to, $to, $orderId]);
    insert_status_history($orderId, $o['status'], $to, $reason, $by);
    if ($to === 'delivered') {
        exec_sql("UPDATE order_fulfillments SET status = 'delivered', fulfilled_at = NOW(), updated_at = NOW() WHERE order_id = ?", [$orderId]);
    } elseif (in_array($to, ['dispatched', 'failed_delivery', 'preparing'], true)) {
        exec_sql('UPDATE order_fulfillments SET status = ?, updated_at = NOW() WHERE order_id = ?', [$to, $orderId]);
    }
    audit('order.status_changed', 'sales_orders', $o['order_number'], ['from' => $o['status'], 'to' => $to, 'reason' => $reason]);
    $label = order_status_label($to);
    notify((int) $o['user_id'], "Order {$o['order_number']}: {$label}", $reason ?: "Your order is now {$label}.", "order:{$orderId}");
    return $o;
}

/** An order is completed once it is delivered and its payment is verified. */
function maybe_complete(int $orderId): void
{
    $status = scalar('SELECT status FROM sales_orders WHERE order_id = ?', [$orderId]);
    if ($status === 'delivered' && one("SELECT 1 FROM payments WHERE order_id = ? AND status = 'verified'", [$orderId])) {
        set_order_status($orderId, 'completed', 'Delivered and payment verified');
    }
}

/** Purchasing moves an order along the flow, with the prepaid dispatch gate and fulfillment attempts. */
function advance_order(int $orderId, string $to, string $reason = ''): void
{
    $o = lock_order($orderId);
    if (!$o) {
        fail('Order not found.');
    }
    if (!in_array($to, PURCHASING_TRANSITIONS[$o['status']] ?? [], true)) {
        fail('An order that is ' . order_status_label($o['status']) . ' cannot move to ' . order_status_label($to) . '.');
    }
    if ($to === 'dispatched' && $o['payment_policy'] === 'prepaid' && $o['payment_status'] !== 'verified') {
        fail('Prepaid order: wait for Finance to verify the payment before dispatch.');
    }
    if ($to === 'failed_delivery' && $reason === '') {
        fail('Record why the delivery failed.');
    }
    if ($to === 'cancelled') {
        if (mb_strlen(trim($reason)) < 5) {
            fail('Give the reason for cancelling this order.');
        }
        cancel_order($orderId, 'Cancelled by Purchasing: ' . trim($reason), 'cancellation_restore');
        return;
    }
    $fulfillmentId = (int) scalar('SELECT fulfillment_id FROM order_fulfillments WHERE order_id = ?', [$orderId]);
    if ($to === 'dispatched') {
        $n = (int) scalar('SELECT COALESCE(MAX(attempt_no), 0) + 1 FROM fulfillment_attempts WHERE fulfillment_id = ?', [$fulfillmentId]);
        exec_sql("INSERT INTO fulfillment_attempts (fulfillment_id, attempt_no, started_at, outcome, recorded_by) VALUES (?, ?, NOW(), 'in_transit', ?)",
            [$fulfillmentId, $n, current_user()['id']]);
    }
    if ($to === 'delivered' || $to === 'failed_delivery') {
        $attempt = scalar('SELECT attempt_id FROM fulfillment_attempts WHERE fulfillment_id = ? ORDER BY attempt_no DESC LIMIT 1', [$fulfillmentId]);
        if ($attempt) {
            exec_sql('UPDATE fulfillment_attempts SET ended_at = NOW(), outcome = ?, failure_reason = ? WHERE attempt_id = ?',
                [$to === 'delivered' ? 'delivered' : 'failed', $reason ?: null, $attempt]);
        }
    }
    set_order_status($orderId, $to, $reason ?: null);
    if ($to === 'failed_delivery') {
        $max = max(1, (int) order_settings()['max_delivery_attempts']);
        $failed = (int) scalar("SELECT COUNT(*) FROM fulfillment_attempts WHERE fulfillment_id = ? AND outcome = 'failed'", [$fulfillmentId]);
        if ($failed >= $max) {
            cancel_order($orderId, "Cancelled automatically after {$failed} failed delivery attempts", 'failed_delivery_restore');
        }
    }
    if ($to === 'delivered' && $o['term_id']) {
        // B2B credit terms run from delivery: due date = delivery date + the partner's term days.
        exec_sql('UPDATE sales_orders o JOIN business_payment_terms t ON t.term_id = o.term_id
                     SET o.credit_due_on = CURDATE() + INTERVAL t.due_days DAY WHERE o.order_id = ?', [$orderId]);
    }
    if ($to === 'delivered') {
        exec_sql('INSERT IGNORE INTO invoices (order_id, invoice_number) VALUES (?, ?)', [$orderId, 'DR-' . $o['order_number']]);
        maybe_complete($orderId);
    }
}

// ---------- Reads ----------
const ORDER_LIST = "
  SELECT o.order_id, o.order_number, o.channel, o.status, o.payment_policy, o.submitted_at, o.credit_due_on, o.user_id, o.billing_name,
         t.subtotal, t.vat_amount, t.total, p.status AS payment_status, pm.name AS payment_method,
         (SELECT COUNT(*) FROM sales_order_items i WHERE i.order_id = o.order_id) AS line_count,
         (SELECT GROUP_CONCAT(i.item_name_snapshot SEPARATOR ', ') FROM sales_order_items i WHERE i.order_id = o.order_id) AS item_names,
         (SELECT status FROM cancellation_requests cr WHERE cr.order_id = o.order_id ORDER BY requested_at DESC LIMIT 1) AS cancellation_status
    FROM sales_orders o JOIN order_totals t ON t.order_id = o.order_id
    " . LATEST_PAYMENT_JOIN;

/** Own-record filter: customers and partners only ever list orders where user_id = their id. */
function list_own_orders(int $userId, string $scope, string $search = ''): array
{
    $params = [$userId];
    $where = ' WHERE o.user_id = ?';
    if ($scope === 'active') {
        $where .= " AND o.status NOT IN ('completed','cancelled')";
    } elseif ($scope === 'history') {
        $where .= " AND o.status IN ('completed','cancelled')";
    }
    if ($search !== '') {
        $params[] = "%{$search}%";
        $where .= ' AND o.order_number LIKE ?';
    }
    return q(ORDER_LIST . $where . ' ORDER BY o.submitted_at DESC', $params);
}

function own_open_balances(int $userId): array
{
    return q(ORDER_LIST . " WHERE o.user_id = ? AND o.status <> 'cancelled' AND p.status IN ('awaiting','pending','rejected')
                           ORDER BY o.credit_due_on IS NULL, o.credit_due_on, o.submitted_at", [$userId]);
}

function order_detail(int $orderId): ?array
{
    $order = one(ORDER_LIST . ' WHERE o.order_id = ?', [$orderId]);
    if (!$order) {
        return null;
    }
    $base = one('SELECT billing_address, delivery_fee, vat_rate, prices_include_vat, confirmed_at FROM sales_orders WHERE order_id = ?', [$orderId]);
    $order += $base;
    // Items come grouped by product category so receipts can show them under category headings.
    $order['items'] = q("SELECT soi.*, it.image_url, COALESCE(cat.name, 'Other items') AS category_name FROM sales_order_items soi
                          LEFT JOIN catalog_offers co ON co.offer_id = soi.offer_id
                          LEFT JOIN item_selling_units su ON su.selling_unit_id = co.selling_unit_id
                          LEFT JOIN item_variants v ON v.variant_id = su.variant_id
                          LEFT JOIN items it ON it.item_id = v.item_id
                          LEFT JOIN item_categories cat ON cat.category_id = it.category_id
                         WHERE soi.order_id = ? ORDER BY category_name, soi.order_item_id", [$orderId]);
    $order['customer'] = one('SELECT u.email, COALESCE(cp.full_name, bp.business_name) AS name, COALESCE(cp.phone, bp.phone) AS phone,
                                     bp.tin, bp.business_address, bp.shipping_address
                                FROM users u LEFT JOIN customer_profiles cp ON cp.user_id = u.user_id LEFT JOIN business_profiles bp ON bp.user_id = u.user_id
                               WHERE u.user_id = ?', [$order['user_id']]);
    $order['history'] = q('SELECT h.*, r.name AS changed_by_role FROM order_status_history h LEFT JOIN users u ON u.user_id = h.changed_by
                             LEFT JOIN roles r ON r.role_id = u.role_id WHERE order_id = ? ORDER BY created_at, history_id', [$orderId]);
    $order['fulfillment'] = one('SELECT * FROM order_fulfillments WHERE order_id = ?', [$orderId]);
    $order['attempts'] = $order['fulfillment'] ? q('SELECT * FROM fulfillment_attempts WHERE fulfillment_id = ? ORDER BY attempt_no', [$order['fulfillment']['fulfillment_id']]) : [];
    $order['payments'] = q('SELECT p.*, pm.name AS method_name, pm.code AS method_code FROM payments p JOIN payment_methods pm ON pm.method_id = p.method_id
                              WHERE order_id = ? ORDER BY payment_id', [$orderId]);
    $order['cancellations'] = q('SELECT * FROM cancellation_requests WHERE order_id = ? ORDER BY requested_at DESC', [$orderId]);
    $order['receipt'] = one("SELECT r.* FROM receipts r JOIN payments p ON p.payment_id = r.payment_id WHERE p.order_id = ? AND r.status = 'issued' ORDER BY r.issued_at DESC LIMIT 1", [$orderId]);
    $order['invoice'] = one('SELECT * FROM invoices WHERE order_id = ?', [$orderId]);
    return $order;
}

/** Own-record access: a customer or partner can only open their own orders. */
function own_order(array $user, int $orderId): array
{
    channel_of($user);
    $d = order_detail($orderId);
    if (!$d || (int) $d['user_id'] !== $user['id']) {
        fail('Order not found.');
    }
    return $d;
}

function request_cancellation(array $user, int $orderId, string $reason): void
{
    $o = own_order($user, $orderId);
    if (!in_array($o['status'], CANCELLABLE, true)) {
        fail('This order can no longer be cancelled because it has already been dispatched.');
    }
    foreach ($o['cancellations'] as $cr) {
        if ($cr['status'] === 'pending') {
            fail('A cancellation request is already under review.');
        }
    }
    exec_sql('INSERT INTO cancellation_requests (order_id, requested_by, reason) VALUES (?, ?, ?)', [$orderId, $user['id'], $reason]);
    audit('cancellation.requested', 'cancellation_requests', last_id(), ['order' => $o['order_number'], 'reason' => $reason]);
}

/** Purchasing approves or rejects. Approval restores stock and closes or refunds the payment. */
function review_cancellation(int $id, string $decision, string $reason): void
{
    $cr = one('SELECT cr.*, o.status AS order_status, o.order_number, o.user_id FROM cancellation_requests cr JOIN sales_orders o ON o.order_id = cr.order_id
                WHERE cancellation_id = ? FOR UPDATE', [$id]);
    if (!$cr) {
        fail('Cancellation request not found.');
    }
    if ($cr['status'] !== 'pending') {
        fail('This request was already reviewed.');
    }
    $by = current_user()['id'];
    exec_sql('UPDATE cancellation_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_reason = ? WHERE cancellation_id = ?', [$decision, $by, $reason, $id]);
    $orderId = (int) $cr['order_id'];
    if ($decision === 'approved') {
        if (!in_array($cr['order_status'], CANCELLABLE, true)) {
            fail('Order already dispatched; it can no longer be cancelled.');
        }
        cancel_order($orderId, "Cancellation approved: {$reason}", 'cancellation_restore', $id);
    } else {
        notify((int) $cr['user_id'], "Cancellation for {$cr['order_number']} declined", $reason, "order:{$orderId}");
    }
    audit("cancellation.{$decision}", 'cancellation_requests', $id, ['order' => $cr['order_number'], 'reason' => $reason]);
}

// ---------- Purchasing views ----------
const STAFF_ORDERS = "
  SELECT o.order_id, o.order_number, o.channel, o.status, o.payment_policy, o.submitted_at, o.billing_name,
         t.total, p.status AS payment_status, pm.name AS payment_method,
         (SELECT COALESCE(SUM(i.quantity), 0) FROM sales_order_items i WHERE i.order_id = o.order_id) AS units,
         (SELECT COUNT(*) FROM sales_order_items i WHERE i.order_id = o.order_id) AS line_count,
         f.delivery_address
    FROM sales_orders o JOIN order_totals t ON t.order_id = o.order_id
    LEFT JOIN order_fulfillments f ON f.order_id = o.order_id
    " . LATEST_PAYMENT_JOIN;

function list_staff_orders(array $f): array
{
    $params = [];
    $conds = [];
    if (!empty($f['channel'])) {
        $params[] = $f['channel'];
        $conds[] = 'o.channel = ?';
    }
    $status = $f['status'] ?? 'all';
    if ($status === 'open') {
        $conds[] = "o.status NOT IN ('completed','cancelled')";
    } elseif ($status === 'needs_action') {
        $conds[] = "o.status IN ('pending','confirmed','preparing')";
    } elseif ($status === 'fulfillment') {
        $conds[] = "o.status IN ('confirmed','preparing','dispatched','failed_delivery')";
    } elseif ($status !== 'all' && $status !== '') {
        $params[] = $status;
        $conds[] = 'o.status = ?';
    }
    if (!empty($f['search'])) {
        $params[] = "%{$f['search']}%";
        $params[] = "%{$f['search']}%";
        $conds[] = '(o.order_number LIKE ? OR o.billing_name LIKE ?)';
    }
    $limit = (int) ($f['limit'] ?? 300);
    return q(STAFF_ORDERS . ($conds ? ' WHERE ' . implode(' AND ', $conds) : '') . " ORDER BY o.submitted_at DESC LIMIT {$limit}", $params);
}

function order_pipeline_counts(): array
{
    return one("SELECT SUM(status = 'pending') AS incoming, SUM(status = 'pending' AND channel = 'B2C') AS incoming_b2c,
                       SUM(status = 'pending' AND channel = 'B2B') AS incoming_b2b, SUM(status = 'confirmed') AS confirmed,
                       SUM(status = 'preparing') AS preparing, SUM(status = 'dispatched') AS dispatched, SUM(status = 'failed_delivery') AS failed
                  FROM sales_orders") ?? [];
}

function list_cancellations(string $status): array
{
    $sql = 'SELECT cr.*, o.order_number, o.channel, o.status AS order_status, o.billing_name, t.total, p.status AS payment_status
              FROM cancellation_requests cr JOIN sales_orders o ON o.order_id = cr.order_id JOIN order_totals t ON t.order_id = o.order_id
              ' . LATEST_PAYMENT_JOIN;
    return $status === 'all' ? q($sql . ' ORDER BY cr.requested_at DESC') : q($sql . ' WHERE cr.status = ? ORDER BY cr.requested_at DESC', [$status]);
}

function oversight_counts(): array
{
    return one("SELECT (SELECT COUNT(*) FROM sales_orders WHERE status NOT IN ('completed','cancelled')) AS open_orders,
                       (SELECT COUNT(*) FROM payments WHERE status = 'pending') AS payments_pending,
                       (SELECT COUNT(*) FROM finished_product_inventory WHERE stock_quantity <= low_stock_threshold) AS low_stock,
                       (SELECT COUNT(*) FROM cancellation_requests WHERE status = 'pending') AS cancellations_pending") ?? [];
}

/** Orders received per day for the last $days days, split by channel. */
function daily_orders_by_channel(int $days): array
{
    $rows = q('SELECT DATE(submitted_at) AS d, SUM(channel = "B2C") AS b2c, SUM(channel = "B2B") AS b2b FROM sales_orders
                WHERE submitted_at >= CURDATE() - INTERVAL ? DAY GROUP BY DATE(submitted_at)', [$days - 1]);
    $by = array_column($rows, null, 'd');
    $out = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $out[] = ['label' => date('M d', strtotime($d)), 'B2C' => (int) ($by[$d]['b2c'] ?? 0), 'B2B' => (int) ($by[$d]['b2b'] ?? 0)];
    }
    return $out;
}

function spend_stats(int $userId): array
{
    return one("SELECT COUNT(*) AS orders, COALESCE(SUM(t.total), 0) AS spent FROM sales_orders o JOIN order_totals t ON t.order_id = o.order_id
                 WHERE o.user_id = ? AND o.status <> 'cancelled'", [$userId]) ?? ['orders' => 0, 'spent' => 0];
}
