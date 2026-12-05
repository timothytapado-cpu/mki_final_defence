<?php

if (!defined('APP_ROOT')) {
    http_response_code(404);
    exit;
}

define('APP_NAME', 'Metro Kitchen Innovations Inc. (Top Tokyo Grocers) System');
define('APP_SHORT_NAME', 'Metro Kitchen Innovations');
define('DEMO_PASSWORD', 'Mki@2026!');

// Roles (codes stored in the roles table)
define('ROLE_SUPER_ADMIN', 'SUPER_ADMIN');
define('ROLE_PURCHASING', 'PURCHASING');
define('ROLE_FINANCE', 'FINANCE');
define('ROLE_MARKETING', 'MARKETING');
define('ROLE_B2C', 'B2C_CUSTOMER');
define('ROLE_B2B', 'B2B_PARTNER');

const STAFF_ROLES = [ROLE_SUPER_ADMIN, ROLE_PURCHASING, ROLE_FINANCE, ROLE_MARKETING];

const ROLE_LABEL = [
    'SUPER_ADMIN' => 'Super Admin', 'PURCHASING' => 'Purchasing', 'FINANCE' => 'Finance', 'MARKETING' => 'Marketing',
    'B2C_CUSTOMER' => 'B2C Customer', 'B2B_PARTNER' => 'B2B Partner',
];

const ORDER_STATUS = [
    'pending' => 'Pending', 'confirmed' => 'Confirmed', 'preparing' => 'Preparing', 'dispatched' => 'Out for delivery',
    'delivered' => 'Delivered', 'completed' => 'Paid / Completed', 'cancelled' => 'Cancelled', 'failed_delivery' => 'Failed delivery',
];

const PAYMENT_STATUS = [
    'awaiting' => 'Awaiting collection', 'pending' => 'Pending verification', 'verified' => 'Verified',
    'rejected' => 'Rejected', 'voided' => 'Voided',
];

const MOVEMENT_LABEL = [
    'order_deduction' => 'Order deduction', 'cancellation_restore' => 'Cancellation restore',
    'failed_delivery_restore' => 'Failed delivery restore', 'manual_adjustment' => 'Manual adjustment', 'receiving' => 'Receiving',
];

// Payment methods collected on or after delivery (verified by Finance after delivery)
const COLLECT_ON_DELIVERY = ['COD', 'CASH_AFTER_DELIVERY', 'CHEQUE_AFTER_DELIVERY'];
// E-wallet / e-bank methods: the customer pays first and enters a reference number (simulated gateway)
const PREPAID_METHODS = ['GCASH', 'MAYA', 'BANK_TRANSFER'];
const PROVIDER_FOR_METHOD = ['GCASH' => 'gcash', 'MAYA' => 'maya', 'BANK_TRANSFER' => 'instapay'];
const PROVIDER_LABEL = ['gcash' => 'GCash', 'maya' => 'Maya', 'instapay' => 'InstaPay (bank transfer)'];

// Shared secret for the simulated payment-gateway webhook (api/gateway-webhook.php)
define('GATEWAY_WEBHOOK_SECRET', getenv('GATEWAY_WEBHOOK_SECRET') ?: 'dev-only-gateway-secret');
