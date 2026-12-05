# Database documentation

## Files

| File | Purpose |
|---|---|
| `database/metro_kitchen_db.sql` | Schema: 42 tables in 7 modules plus the `order_totals` view (InnoDB, utf8mb4) |
| `database/demo_data.sql` | Demo data: accounts, catalog, about 1,480 orders with payments, receipts, stock movements and audit entries |
| `database/triggers.sql` | Append-only audit log, and inventory ledger checks |
| `tools/convert_demo_data.php` | Regenerates `demo_data.sql` from the original PostgreSQL snapshot (command line only) |

## Automatic setup

On the first page load, `config/database.php` connects to MySQL. If the `metro_kitchen_db` database or its tables are missing it:

1. creates the database,
2. runs `metro_kitchen_db.sql`, then `demo_data.sql`,
3. moves every demo date forward by the days since the snapshot (so dashboards show recent activity),
4. runs `triggers.sql`.

If anything fails, the half-built database is dropped and a page explains what to do. To start over, drop the database in phpMyAdmin and reload.
Connection settings default to XAMPP (`127.0.0.1:3306`, user `root`, no password) and can be changed with environment variables or `config/local.php`.
The connection uses the Philippine time zone (+08:00).

## Modules (from the Commerce Modular ERDs)

| Module | Tables |
|---|---|
| Access | `roles`, `permissions`, `role_permissions`, `users`, `user_permissions`, `customer_profiles`, `customer_addresses` |
| Business | `business_profiles`, `business_applications`, `business_documents`, `business_payment_terms` |
| Catalog | `item_categories`, `units_of_measure`, `items`, `item_variants`, `variant_attributes`, `variant_attribute_values`, `item_variant_attribute_values`, `item_selling_units`, `catalog_offers` |
| Inventory | `finished_product_inventory`, `raw_material_inventory`, `stock_movements` |
| Orders | `carts`, `cart_items`, `sales_orders`, `sales_order_items`, `order_status_history`, `order_fulfillments`, `fulfillment_attempts`, `cancellation_requests` |
| Finance | `payment_methods`, `payments`, `payment_status_history`, `receipts`, `invoices`, `refunds`, `gateway_transactions`, `gateway_events` |
| Governance | `audit_logs`, `system_settings`, `notifications` |

## Rules kept in the database

- CHECK constraints for statuses, channels, movement types and non-negative amounts.
- Unique order, payment and receipt numbers; one cart per user; one offer per selling unit and channel.
- `order_totals` computes subtotal, VAT and total: B2C prices include VAT, B2B adds VAT on top, plus the delivery fee.
- Order lines keep snapshots of the SKU, name, unit and price, so later price changes never alter past orders.
- Triggers keep `audit_logs` append-only and keep raw materials and finished products in their own ledgers.

## Compatibility

Written for MariaDB 10.4+ (XAMPP) and MySQL 8. It avoids `RETURNING` and `LATERAL` joins, which older MariaDB versions do not support.
