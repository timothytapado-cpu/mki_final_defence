<?php
/** Printable order receipts (one order, or every order in a filter). */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

staff_order_receipts_page('purchasing', ROLE_PURCHASING, 'orders.view_all');
