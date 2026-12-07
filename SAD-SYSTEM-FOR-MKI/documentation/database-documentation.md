# Database documentation

## Files

| File | Purpose |
|---|---|
| `database/metro_kitchen_db.sql` | Schema: 42 tables in 7 modules plus the `order_totals` view (InnoDB, utf8mb4) |
| `database/demo_data.sql` | Demo data: the 7 demo accounts, the 52 Top Tokyo Grocers products with stock and expiration dates, settings, and one overdue B2B order (PO-2026-0001, Sakura Kitchen) to demonstrate the credit rule. |
| `database/triggers.sql` | Append-only audit log, and inventory ledger checks |
| `tools/convert_demo_data.php` | Regenerates `demo_data.sql` from the original PostgreSQL snapshot (command line only) |

## Automatic setup

On the first page load, `config/database.php` connects to MySQL. If the `metro_kitchen_db` database or its tables are missing it:

1. creates the database,
2. runs `metro_kitchen_db.sql`, then `demo_data.sql`,
3. moves every demo date forward by the days since the snapshot (so dashboards show recent activity),
4. runs `triggers.sql`.

If anything fails, the half-built database is dropped and a page explains what to do. To start over, drop the database and reload.

Every later page load also runs `upgrade_database()`, which adds newer columns and settings to an existing database (for example `business_profiles.credit_limit` and the `orders` setting) so small updates do not need a reset.
Connection settings default to XAMPP (`127.0.0.1:3306`, user `root`, no password) and can be changed with environment variables or `config/local.php`.
The connection uses the Philippine time zone (+08:00).

## Modules (from the Commerce Modular ERDs)

| Module | Tables |
|---|---|
| Access | `roles`, `permissions`, `role_permissions`, `users`, `user_permissions`, `customer_profiles`, `customer_addresses` |
| Business | `business_profiles`, `business_applications`, `business_documents`, `business_payment_terms` |
| Catalog | `item_categories`, `units_of_measure`, `items`, `item_variants`, `variant_attributes`, `variant_attribute_values`, `item_variant_attribute_values`, `item_selling_units`, `catalog_offers` |
| Inventory | `finished_product_inventory`, `stock_movements` |
| Orders | `carts`, `cart_items`, `sales_orders`, `sales_order_items`, `order_status_history`, `order_fulfillments`, `fulfillment_attempts`, `cancellation_requests` |
| Finance | `payment_methods`, `payments`, `payment_status_history`, `receipts`, `invoices`, `refunds`, `gateway_transactions`, `gateway_events` |
| Governance | `audit_logs`, `system_settings`, `notifications` |

## Rules kept in the database

- CHECK constraints for statuses, channels, movement types and non-negative amounts.
- Unique order, payment and receipt numbers; one cart per user; one offer per selling unit and channel.
- `order_totals` computes subtotal, VAT and total. Each order stores `prices_include_vat` at checkout:
  - `0` (the default, and what the demo uses): VAT is added on top of the subtotal. This follows the Top Tokyo Grocers store, whose prices are shown before VAT. B2B orders are always `0`.
  - `1`: VAT is already inside the B2C prices and is only shown as the included part.
  The B2C choice comes from the `vat` setting `retail_prices_include_vat` (currently `false`). The VAT rate is the `vat.rate` setting (12%).
- Delivery fee: flat per channel (`delivery_fee` setting: B2C PHP 49, B2B free). B2C orders whose subtotal reaches `orders.free_delivery_threshold` (PHP 999) ship free. Lowered from PHP 80 / PHP 1,500 on 2026-12-07; older databases are updated once, automatically, if the Super Admin never changed the old values.
- One inventory for both channels: `finished_product_inventory` holds one stock per product variant, in pieces. The B2C offer sells pieces and the B2B offer sells cases (`item_selling_units.base_quantity`, e.g. 6) from the same stock, so a sale in either channel lowers the same count. Status: Out of stock at 0 or when fewer pieces are left than one B2B case (the B2B catalog then shows 0 cases), Low stock at or below `low_stock_threshold`, otherwise OK.
- Order lines keep snapshots of the SKU, name, unit and price, so later price changes never alter past orders.
- Triggers keep `audit_logs` append-only and keep only finished products in `finished_product_inventory`. (Raw materials were removed from the scope on 2026-12-07; older databases drop `raw_material_inventory` automatically.)

## Business-rule settings (`system_settings`)

| Key | Value in the demo | Used for |
|---|---|---|
| `security` | `session_hours` 12, `max_login_attempts` 5, `password_min_length` 8 | Sign-in lockout (5 failed attempts in 15 minutes, counted from `audit_logs` `auth.login_failed`), session timeout |
| `vat` | `rate` 0.12, `retail_prices_include_vat` false, company TIN | VAT on orders and receipts |
| `delivery_fee` | B2C 49, B2B 0 | Flat delivery fee |
| `orders` | `payment_window_hours` 24, `max_delivery_attempts` 3, `free_delivery_threshold` 999 | Auto-cancel of unpaid or rejected prepaid orders, failed-delivery limit, free delivery |
| `housekeeping` | `last_run` (Unix time) | When the time-based order rules last ran (at most once a minute, on page loads) |

## Order rules enforced in the service layer

- Expired products (`finished_product_inventory.expiration_date` before today) are hidden from the shop and refused by `place_order()`.
- B2B credit: `business_profiles.credit_limit` (NULL = no limit; demo Sakura Kitchen PHP 150,000, new partners PHP 100,000 by default, usual range PHP 100,000–150,000). `place_order()` refuses an order when the partner has an unpaid order past `credit_due_on`, or when a pay-after-delivery order (cash or cheque, `payment_policy` not `prepaid`) would take the partner's unverified pay-after-delivery total above the limit. Pay-now orders (GCash, Maya, bank transfer) never use credit, so they are allowed above the limit (revised 2026-12-07).
- Rejected payment: the customer sends a new reference and proof; a new `payments` row starts as `pending` and the rejected one stays as history.
- Prepaid orders (pending, confirmed or preparing) whose latest payment is `rejected` or `awaiting` for more than `payment_window_hours` are cancelled automatically, stock is restored (`cancellation_restore`) and the payment voided. Payments still `pending` (waiting for Finance) are never auto-cancelled.
- Purchasing may cancel (reject) an order that is `pending`, `confirmed`, `preparing` or `failed_delivery`, with a required reason. Stock is restored, an unpaid payment is voided, and a verified payment gets a pending refund for Finance.
- A payment reference (GCash, Maya, bank) can pay for one order only: `place_order()` and `resubmit_payment()` refuse a reference already on another order's non-voided payment.
- B2B payment terms run from delivery: `credit_due_on` is empty until the order is delivered, then set to delivery date + `business_payment_terms.due_days`.
- Sign-in lockout counts failures since the later of the last successful sign-in and the last Super Admin unlock (`auth.unlocked`). Status changes made by the automatic rules are recorded with no user (System).
- After `max_delivery_attempts` failed deliveries the order is cancelled automatically and stock restored (`failed_delivery_restore`).

## Compatibility

Written for MariaDB 10.4+ (XAMPP) and MySQL 8. It avoids `RETURNING` and `LATERAL` joins, which older MariaDB versions do not support.

## Simulated e-wallet (`wallet_simulations`, demo only)

The payment QR code at checkout, on a rejected-payment page and in the B2B Pay dialog holds a signed link to `pay.php`. Scanning it with a phone camera (same Wi-Fi as the computer) opens a pretend GCash, Maya or bank screen. Tapping **Pay** adds a row here with a reference number in the app's format (GCash 13 digits, Maya and bank 12). The checkout page checks `api/wallet-status.php` every 3 seconds and fills in the reference. When the payment is saved with that reference, `payment_id` is filled in and the simulated provider confirms the gateway transaction (same path as the webhook). Finance still verifies the payment. No real money moves.

| Column | Meaning |
|---|---|
| `bill_ref`, `method_code`, `amount` | The QR it was paid from (unique together, so paying twice returns the same receipt) |
| `reference` | Reference number shown on the wallet receipt (unique) |
| `payment_id` | The payment it was used for, once the order or payment is saved |
| `paid_at` | When Pay was tapped |

## Soft delete (nothing is erased)

No screen in the system erases a row. Records that users "delete" are only marked, so the database keeps a full history:

| Data | How it is "deleted" | Kept as |
|---|---|---|
| Users | Deactivated / rejected (`users.status`) | Account and all its orders |
| Products, variants, offers | Made inactive (`is_active = 0`) | Product record, stock movements, order lines |
| Customer addresses | `customer_addresses.is_active = 0` | Address row |
| Orders | Cancelled (status), never removed | Order, lines, status history |
| Notifications | `notifications.deleted_at` | Row hidden from the user |
| Cart lines | `cart_items.removed_at` + `removal_reason` ('removed' or 'ordered') | Row kept as shopping history |
| Role permissions | `role_permissions.revoked_at` | Row; granting again clears it |
| Per-user permission overrides | `user_permissions.revoked_at` | Row; setting it again clears it |

Every change is also written to `audit_logs`. `upgrade_database()` adds these columns to older databases on the next page load.
