<?php
/** Finance sees orders read-only (no status changes). */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_FINANCE);
require_permission('payments.view');
$o = order_detail((int) ($_GET['id'] ?? 0));
layout_workspace_start($o ? 'Order ' . $o['order_number'] : 'Order not found', 'finance');
if (!$o) {
    empty_state('Order not found', '');
} else {
    page_header('Order ' . $o['order_number'], channel_badge($o['channel']) . ' ' . order_badge($o['status']) . ' <span class="muted">Read-only for Finance</span>', ['Orders', $o['order_number']],
        (($o['receipt'] || in_array($o['status'], ['delivered', 'completed'], true)) ? button_link(app_url('modules/finance/receipt.php', ['id' => $o['order_id']]), 'Official receipt') . ' ' : '') . button_link(app_url('modules/finance/order-receipts.php', ['id' => $o['order_id']]), 'Print order receipt', 'info'));
    staff_order_view($o, 'finance');
}
layout_workspace_end();
