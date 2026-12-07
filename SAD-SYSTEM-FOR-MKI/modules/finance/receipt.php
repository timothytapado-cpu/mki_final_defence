<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

require_role(ROLE_FINANCE);
require_permission('payments.view');
$o = order_detail((int) ($_GET['id'] ?? 0));
layout_workspace_start('Receipt', 'finance');
$o ? render_receipt($o) : empty_state('Order not found', '');
layout_workspace_end();
