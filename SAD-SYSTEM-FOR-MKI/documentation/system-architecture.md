# System architecture

## Stack

Native PHP 8 (no framework), MySQL / MariaDB through PDO with prepared statements, plain HTML, CSS and JavaScript, served by Apache in XAMPP.
There is no build step and no external dependency. Charts are inline SVG generated on the server.

## Layers

Every request goes through the same layers:

| Layer | Where | Responsibility |
|---|---|---|
| Presentation | `index.php`, `modules/*/*.php`, `includes/ui.php`, `includes/layout.php`, `includes/charts.php`, `assets/` | Read the request, check the role, call services, render HTML |
| Business rules (services) | `includes/services/*.php` | Orders, payments, gateway, inventory, catalog, cart, partners, accounts, admin, reporting, storage |
| Access control | `includes/auth.php`, `includes/permissions.php`, `includes/audit.php` | Sign-in, permissions with separation-of-duty rules, append-only audit trail |
| Data access | `config/database.php` | One PDO connection, query helpers (`q`, `one`, `scalar`, `exec_sql`), transactions (`tx`) |
| Database | MySQL `metro_kitchen_db` | 41 tables, the `order_totals` view, integrity triggers |

Pages never contain SQL; they call service functions. `includes/bootstrap.php` loads everything and starts the session.

## Request flow for an action

1. The page calls `require_role(...)` and `require_permission(...)`. A refusal is audited and sends the user to `unauthorized.php`.
2. `handle_post()` checks the CSRF token and runs the action inside a database transaction.
3. The service validates the input and enforces the business rule. A broken rule throws `AppError` with a message for the user; the transaction is rolled back and the form is shown again with the values kept.
4. On success the page redirects (Post/Redirect/Get) and shows a flash message.
5. Security events (denied access, blocked permission grants, failed logins) are written to the audit trail even when the transaction rolls back.

## Portals

| Portal | Folder | Users |
|---|---|---|
| Public | root `*.php`, `pages/` | Visitors: landing, product browsing, sign-in, registration |
| B2C (Top Tokyo Grocers) | `modules/b2c/` | Retail customers |
| B2B | `modules/b2b/` | Approved business partners (pending partners see only their application status) |
| Super Admin | `modules/admin/` | Account and access governance |
| Purchasing | `modules/purchasing/` | Order fulfillment, cancellations, inventory, catalog prices |
| Finance | `modules/finance/` | Payment verification, receipts, receivables, reports |
| Marketing | `modules/marketing/` | Read-only aggregated analytics |

The B2C and B2B pages share code in `includes/shop.php`, but every query is scoped to the signed-in customer and to their own channel's catalog,
so a retail customer never sees wholesale prices and nobody can open another customer's order.

## Roles and separation of duties

Permissions live in the database (`permissions`, `role_permissions`, `user_permissions`). The effective permissions of a user are the role grants,
plus user "allow" overrides, minus user "deny" overrides, minus anything forbidden by `SEPARATION_RULES` in `includes/permissions.php`:

- Super Admin cannot process orders, cancellations, inventory, catalog or payments.
- Purchasing cannot verify or void payments, or manage admins, roles or settings.
- Finance cannot process orders, cancellations, inventory or catalog, or manage admins, roles or settings.
- Marketing cannot do anything that writes, and cannot view users.
- B2C customers cannot use the B2B catalog and vice versa.

## Order and payment flow

`pending → confirmed → preparing → dispatched → delivered → completed`, plus `failed_delivery` (then retry) and `cancelled`.

- Placing an order deducts finished-product stock and records a stock movement.
- Prepaid orders (GCash, Maya, bank transfer) cannot be dispatched until Finance verifies the payment.
- Cash on delivery and pay-after-delivery payments are verified by Finance after delivery.
- An order completes when it is delivered and its payment is verified.
- Customers may request a cancellation until dispatch. Purchasing approves or declines. Approval restores stock and voids the payment, or creates a refund for Finance if it was already verified.
- Finance can void a verified payment only with a reason of at least 10 characters. The receipt is voided and a new payment record is opened for the balance.

## Simulated payment gateway

GCash, Maya and bank transfer payments open a `gateway_transactions` row. A provider reports results by POSTing JSON to `api/gateway-webhook.php?provider=gcash|maya|instapay`
with header `X-Signature` = HMAC-SHA256 of the body using `GATEWAY_WEBHOOK_SECRET`. Each event is stored once in `gateway_events` (duplicates are ignored).
A confirmation marks the transaction as confirmed by the provider, but **never verifies the payment**: Finance still does. For demos, Finance can press
"Simulate provider confirmation" on a pending payment, which runs the same code path.

## Security

- Passwords are bcrypt hashes (`password_hash` / `password_verify`).
- Sessions use `start_secure_session()` (HttpOnly, SameSite=Lax, strict mode) and the session id is regenerated at sign-in.
- Every form has a CSRF token. Output is escaped with `e()`.
- Uploads are checked by content type and size (5 MB) and stored in `storage/`, which Apache never serves; they are streamed only after a permission check.
- `.htaccess` blocks `config/`, `database/`, `includes/`, `storage/`, `tools/` and `.sql` / `.log` files.
- `audit_logs` is append-only: database triggers reject any UPDATE or DELETE.

## Inventory separation

Stock is kept for finished products only (`finished_product_inventory`); a trigger stops any other item type from being stored there. MKI does not track raw materials in this system.
Only finished products have catalog offers and can be ordered. `stock_movements` records every change.

## Images

`pictures and logo/` keeps the original files. Logos are in `assets/images/logos/`, banners in `assets/images/banners/`, product photos in `assets/images/products/`.
