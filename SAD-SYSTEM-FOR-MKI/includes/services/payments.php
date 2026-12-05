<?php
/**
 * Payment validation and receipts. Only Finance reaches the write functions (payments.verify / payments.void).
 * Order contents and inventory are never changed here, except that an order returns from
 * "completed" to "delivered" when its payment is voided.
 */

function insert_payment_history(int $paymentId, ?string $from, string $to, string $reason, ?int $by, ?int $gatewayEventId = null): void
{
    exec_sql('INSERT INTO payment_status_history (payment_id, from_status, to_status, reason, changed_by, gateway_event_id) VALUES (?, ?, ?, ?, ?, ?)',
        [$paymentId, $from, $to, $reason, $by, $gatewayEventId]);
}

function lock_payment(int $paymentId): ?array
{
    return one('SELECT p.*, pm.code AS method_code, o.order_number, o.user_id, o.status AS order_status FROM payments p
                  JOIN payment_methods pm ON pm.method_id = p.method_id JOIN sales_orders o ON o.order_id = p.order_id
                 WHERE payment_id = ? FOR UPDATE', [$paymentId]);
}

function change_payment(int $paymentId, string $to, string $reason): array
{
    $p = lock_payment($paymentId);
    if (!$p) {
        fail('Payment not found.');
    }
    $by = current_user()['id'];
    exec_sql("UPDATE payments SET status = ?, updated_at = NOW(),
                confirmed_by = CASE WHEN ? = 'verified' THEN ? ELSE confirmed_by END,
                confirmed_at = CASE WHEN ? = 'verified' THEN NOW() ELSE confirmed_at END,
                received_at = CASE WHEN ? = 'verified' THEN COALESCE(received_at, NOW()) ELSE received_at END
              WHERE payment_id = ?", [$to, $to, $by, $to, $to, $paymentId]);
    insert_payment_history($paymentId, $p['status'], $to, $reason, $by);
    audit("payment.{$to}", 'payments', $p['payment_number'], ['from' => $p['status'], 'to' => $to, 'reason' => $reason, 'order' => $p['order_number']]);
    return $p;
}

function verify_payment(int $id, float $amountReceived, string $reference, string $note): string
{
    $cur = lock_payment($id);
    if (!$cur) {
        fail('Payment not found.');
    }
    if (!in_array($cur['status'], ['pending', 'awaiting'], true)) {
        fail('A ' . (PAYMENT_STATUS[$cur['status']] ?? $cur['status']) . ' payment cannot be verified.');
    }
    if ($cur['order_status'] === 'cancelled') {
        fail('This order was cancelled.');
    }
    if (in_array($cur['method_code'], COLLECT_ON_DELIVERY, true) && !in_array($cur['order_status'], ['delivered', 'completed'], true)) {
        fail('Collect-on-delivery payments are verified after the order is delivered.');
    }
    if (abs($amountReceived - (float) $cur['amount']) > 0.009) {
        fail('Amount received must match the amount due (' . money($cur['amount']) . ').');
    }
    if ($reference !== '') {
        exec_sql('UPDATE payments SET external_reference = ? WHERE payment_id = ?', [$reference, $id]);
    }
    $p = change_payment($id, 'verified', $note !== '' ? $note : 'Payment verified by Finance');
    $receiptNumber = next_number('receipts', 'receipt_number', 'OR');
    exec_sql('INSERT INTO receipts (payment_id, receipt_number) VALUES (?, ?)', [$id, $receiptNumber]);
    maybe_complete((int) $p['order_id']);
    notify((int) $p['user_id'], "Payment for {$p['order_number']} verified", "Official receipt {$receiptNumber} is ready to download.", "order:{$p['order_id']}");
    return $receiptNumber;
}

function reject_payment(int $id, string $reason): void
{
    $cur = lock_payment($id);
    if (!$cur) {
        fail('Payment not found.');
    }
    if ($cur['status'] !== 'pending') {
        fail('Only payments pending verification can be rejected.');
    }
    $p = change_payment($id, 'rejected', $reason);
    notify((int) $p['user_id'], "Payment for {$p['order_number']} could not be verified", $reason, "order:{$p['order_id']}");
}

/** Void / reverse a verified payment. Always requires a reason, which is kept in the audit log. */
function void_payment(int $id, string $reason): void
{
    $cur = lock_payment($id);
    if (!$cur) {
        fail('Payment not found.');
    }
    if ($cur['status'] !== 'verified') {
        fail('Only verified payments can be voided.');
    }
    if (mb_strlen($reason) < 10) {
        fail('Explain the reversal (at least 10 characters).');
    }
    $p = change_payment($id, 'voided', $reason);
    exec_sql("UPDATE receipts SET status = 'voided', voided_at = NOW(), void_reason = ? WHERE payment_id = ?", [$reason, $id]);
    $by = current_user()['id'];
    if ($cur['order_status'] === 'completed') {
        exec_sql("UPDATE sales_orders SET status = 'delivered', updated_at = NOW() WHERE order_id = ?", [$p['order_id']]);
        insert_status_history((int) $p['order_id'], 'completed', 'delivered', "Payment voided: {$reason}", $by);
    }
    // Open a fresh payment record so the balance can be collected again.
    if ($cur['order_status'] !== 'cancelled') {
        $n = next_number('payments', 'payment_number', 'TXN');
        exec_sql("INSERT INTO payments (order_id, method_id, payment_number, amount, status, recorded_by) VALUES (?, ?, ?, ?, 'awaiting', ?)",
            [$p['order_id'], $p['method_id'], $n, $p['amount'], $by]);
        insert_payment_history(last_id(), null, 'awaiting', "Reopened after {$p['payment_number']} was voided", $by);
    }
}

function complete_refund(int $id): void
{
    $r = one("SELECT * FROM refunds WHERE refund_id = ? AND status = 'pending'", [$id]);
    if (!$r) {
        fail('Refund not found or already completed.');
    }
    exec_sql("UPDATE refunds SET status = 'completed', updated_at = NOW() WHERE refund_id = ?", [$id]);
    audit('refund.completed', 'refunds', $id, ['amount' => (float) $r['amount']]);
}

/** Payment methods are Finance-owned: Finance can rename or switch a method on or off. */
function update_payment_method(int $id, string $name, bool $isActive): void
{
    $before = one('SELECT * FROM payment_methods WHERE method_id = ?', [$id]);
    if (!$before) {
        fail('Payment method not found.');
    }
    exec_sql('UPDATE payment_methods SET name = ?, is_active = ? WHERE method_id = ?', [$name, $isActive ? 1 : 0, $id]);
    audit('payment_method.updated', 'payment_methods', $before['code'], ['before' => ['name' => $before['name'], 'isActive' => (bool) $before['is_active']], 'after' => ['name' => $name, 'isActive' => $isActive]]);
}

function payment_methods_for(string $channel): array
{
    return q("SELECT method_id, code, name FROM payment_methods WHERE is_active = 1 AND channel IN (?, 'BOTH') ORDER BY method_id", [$channel]);
}

// ---------- Reads ----------
const PAYMENTS_SELECT = "
  SELECT p.payment_id, p.payment_number, p.amount, p.status, p.external_reference, (p.proof_object_key IS NOT NULL) AS has_proof,
         p.received_at, p.confirmed_at, p.created_at, p.updated_at,
         pm.code AS method_code, pm.name AS method_name, o.order_id, o.order_number, o.channel, o.status AS order_status,
         o.billing_name, o.payment_policy, o.credit_due_on, o.submitted_at, t.total AS order_total,
         r.receipt_number, r.status AS receipt_status, gt.provider_status AS gateway_status
    FROM payments p JOIN payment_methods pm ON pm.method_id = p.method_id
    JOIN sales_orders o ON o.order_id = p.order_id JOIN order_totals t ON t.order_id = o.order_id
    LEFT JOIN receipts r ON r.payment_id = p.payment_id
    LEFT JOIN gateway_transactions gt ON gt.payment_id = p.payment_id";

function list_payments(array $f): array
{
    $params = [];
    $conds = [];
    if (!empty($f['queue'])) {
        $conds[] = "(p.status = 'pending' OR (p.status = 'awaiting' AND o.status = 'delivered'))";
    }
    if (!empty($f['channel'])) {
        $params[] = $f['channel'];
        $conds[] = 'o.channel = ?';
    }
    if (!empty($f['status']) && $f['status'] !== 'all') {
        $params[] = $f['status'];
        $conds[] = 'p.status = ?';
    }
    if (!empty($f['method']) && $f['method'] !== 'all') {
        $params[] = $f['method'];
        $conds[] = 'pm.code = ?';
    }
    if (!empty($f['search'])) {
        $like = "%{$f['search']}%";
        array_push($params, $like, $like, $like, $like);
        $conds[] = '(p.payment_number LIKE ? OR o.order_number LIKE ? OR p.external_reference LIKE ? OR o.billing_name LIKE ?)';
    }
    $order = !empty($f['queue']) ? 'p.created_at' : 'p.created_at DESC';
    return q(PAYMENTS_SELECT . ($conds ? ' WHERE ' . implode(' AND ', $conds) : '') . " ORDER BY {$order} LIMIT 300", $params);
}

function payment_detail(int $id): ?array
{
    $payment = one(PAYMENTS_SELECT . ' WHERE p.payment_id = ?', [$id]);
    if (!$payment) {
        return null;
    }
    return [
        'payment' => $payment,
        'history' => q('SELECT h.*, r.name AS changed_by_role FROM payment_status_history h LEFT JOIN users u ON u.user_id = h.changed_by
                          LEFT JOIN roles r ON r.role_id = u.role_id WHERE payment_id = ? ORDER BY created_at, history_id', [$id]),
        'items' => q('SELECT item_name_snapshot, sku_snapshot, unit_snapshot, quantity, unit_price, unit_discount FROM sales_order_items WHERE order_id = ?', [$payment['order_id']]),
        'refunds' => q('SELECT * FROM refunds WHERE payment_id = ? ORDER BY created_at', [$id]),
        'gateway' => gateway_for_payment($id),
    ];
}

function finance_kpis(): array
{
    return one("SELECT SUM(p.status = 'pending') AS pending_verification,
                       COALESCE(SUM(CASE WHEN p.status = 'verified' AND DATE(p.confirmed_at) = CURDATE() THEN p.amount END), 0) AS verified_today,
                       COALESCE(SUM(CASE WHEN p.status = 'verified' AND DATE_FORMAT(p.confirmed_at, '%Y-%m') = DATE_FORMAT(NOW(), '%Y-%m') THEN p.amount END), 0) AS verified_month,
                       COALESCE(SUM(CASE WHEN p.status IN ('awaiting','pending') AND o.status <> 'cancelled' THEN p.amount END), 0) AS outstanding,
                       SUM(pm.code = 'COD' AND p.status = 'awaiting' AND o.status = 'delivered') AS cod_to_reconcile,
                       SUM(o.channel = 'B2B' AND p.status IN ('awaiting','pending') AND o.credit_due_on < CURDATE() AND o.status <> 'cancelled') AS overdue_b2b
                  FROM payments p JOIN sales_orders o ON o.order_id = p.order_id JOIN payment_methods pm ON pm.method_id = p.method_id") ?? [];
}

function verification_queue(int $limit): array
{
    return q(PAYMENTS_SELECT . " WHERE p.status = 'pending' OR (p.status = 'awaiting' AND o.status = 'delivered') ORDER BY p.created_at LIMIT {$limit}");
}

function collected_this_month_by_method(): array
{
    return q("SELECT pm.name, COALESCE(SUM(p.amount), 0) AS amount, COUNT(*) AS n FROM payments p JOIN payment_methods pm ON pm.method_id = p.method_id
               WHERE p.status = 'verified' AND DATE_FORMAT(p.confirmed_at, '%Y-%m') = DATE_FORMAT(NOW(), '%Y-%m') GROUP BY pm.name ORDER BY amount DESC");
}

/** Verified collections per month for the last $months months, by channel. */
function monthly_collections(int $months): array
{
    $from = date('Y-m-01', strtotime('-' . ($months - 1) . ' months', strtotime(date('Y-m-01'))));
    $rows = q("SELECT DATE_FORMAT(p.confirmed_at, '%Y-%m') AS m, SUM(CASE WHEN o.channel = 'B2C' THEN p.amount ELSE 0 END) AS b2c,
                      SUM(CASE WHEN o.channel = 'B2B' THEN p.amount ELSE 0 END) AS b2b
                 FROM payments p JOIN sales_orders o ON o.order_id = p.order_id
                WHERE p.status = 'verified' AND p.confirmed_at >= ? GROUP BY m", [$from]);
    $by = array_column($rows, null, 'm');
    $out = [];
    for ($i = $months - 1; $i >= 0; $i--) {
        $ts = strtotime("-{$i} months", strtotime(date('Y-m-01')));
        $key = date('Y-m', $ts);
        $out[] = ['label' => date('M Y', $ts), 'B2C' => (float) ($by[$key]['b2c'] ?? 0), 'B2B' => (float) ($by[$key]['b2b'] ?? 0)];
    }
    return $out;
}

function collect_on_delivery_payments(): array
{
    return q(PAYMENTS_SELECT . ' WHERE pm.code IN (' . in_list(COLLECT_ON_DELIVERY) . ") ORDER BY (p.status = 'awaiting' AND o.status = 'delivered') DESC, p.created_at DESC LIMIT 300", COLLECT_ON_DELIVERY);
}

function outstanding_payments(): array
{
    $latest = 'NOT EXISTS (SELECT 1 FROM payments p2 WHERE p2.order_id = p.order_id AND p2.payment_id > p.payment_id)';
    return [
        'rows' => q(PAYMENTS_SELECT . " WHERE p.status IN ('awaiting','pending','rejected') AND o.status <> 'cancelled' AND {$latest}
                                       ORDER BY o.credit_due_on IS NULL, o.credit_due_on, o.submitted_at"),
        'byPartner' => q("SELECT o.billing_name, o.channel, COUNT(*) AS orders, SUM(p.amount) AS balance, SUM(o.credit_due_on < CURDATE()) AS overdue
                            FROM payments p JOIN sales_orders o ON o.order_id = p.order_id
                           WHERE p.status IN ('awaiting','pending','rejected') AND o.status <> 'cancelled' AND {$latest}
                           GROUP BY o.billing_name, o.channel ORDER BY balance DESC"),
    ];
}

function reversals(): array
{
    return [
        'voided' => q(PAYMENTS_SELECT . " WHERE p.status = 'voided' AND EXISTS (SELECT 1 FROM payment_status_history h WHERE h.payment_id = p.payment_id AND h.from_status = 'verified') ORDER BY p.updated_at DESC"),
        'refunds' => q('SELECT rf.*, p.payment_number, p.payment_id, o.order_number FROM refunds rf JOIN payments p ON p.payment_id = rf.payment_id
                          JOIN sales_orders o ON o.order_id = p.order_id ORDER BY rf.created_at DESC'),
    ];
}

function own_payments(int $userId): array
{
    return q("SELECT p.payment_id, p.payment_number, p.amount, p.status, p.external_reference, p.confirmed_at, p.created_at,
                     pm.name AS method_name, o.order_id, o.order_number, r.receipt_number
                FROM payments p JOIN sales_orders o ON o.order_id = p.order_id JOIN payment_methods pm ON pm.method_id = p.method_id
                LEFT JOIN receipts r ON r.payment_id = p.payment_id AND r.status = 'issued'
               WHERE o.user_id = ? ORDER BY p.created_at DESC", [$userId]);
}

function list_payment_methods(): array
{
    return q('SELECT pm.*, (SELECT COUNT(*) FROM payments p WHERE p.method_id = pm.method_id) AS payment_count FROM payment_methods pm ORDER BY method_id');
}
