# Metro Kitchen Innovations Inc. (Top Tokyo Grocers) System

Web-based dual-channel ordering and distribution platform for Metro Kitchen Innovations Inc. (MKI).
Retail customers shop on **Top Tokyo Grocers** (B2C), approved **business partners** order wholesale (B2B),
and the **Super Admin, Purchasing, Finance and Marketing** departments each have their own workspace.

**Stack:** native PHP 8 (no framework), MySQL / MariaDB through PDO, HTML, CSS and JavaScript, served by Apache in XAMPP.
No Composer, no Node.js, no internet connection needed. Charts are drawn by the server, so everything works offline.
E-payment QR codes (QR Ph format) are drawn in the browser by `assets/js/vendor/qrcode.js` (QR Code Generator by Kazuhiko Arase, MIT license), included in the project.

---

## Run it on Windows with XAMPP (about 5 minutes)

You only need **XAMPP**. There is nothing else to install and no database to import by hand.

1. **Install XAMPP** (PHP 8.1 or newer) from <https://www.apachefriends.org>. Keep the default options.
2. **Put the project folder in `htdocs`.**
   The folder must contain `index.php` directly inside it (not inside another folder). For example:

   `C:\xamppwebdev\htdocs\WebDev\SAD SYSTEM FOR MKI\index.php`

   Any folder name works, spaces included. On a normal XAMPP install the path is `C:\xampp\htdocs\...`.
3. **Open the XAMPP Control Panel** and click **Start** next to **Apache** and next to **MySQL**. Both should turn green.
4. **Open the site in your browser**, using the same folders you used under `htdocs`:

   <http://localhost/WebDev/SAD%20SYSTEM%20FOR%20MKI/>

   (On a normal XAMPP install with the folder at `C:\xampp\htdocs\mki`, the address is <http://localhost/mki/>.)

The **first time** the page opens, the system creates the database `metro_kitchen_db` and loads the demo data by itself: the demo accounts below, the product catalog and stock. It starts with one order only: an overdue B2B purchase order (PO-2026-0001) for Sakura Kitchen, which shows the credit rule blocking new orders (credit limit ₱150,000).
This takes a few seconds. After that it opens instantly.

### Demo accounts

Every demo account uses the password **`Mki@2026!`**. The login page lists them, and clicking one fills in the form.

| Role | Email | Lands on |
|---|---|---|
| Super Admin | `superadmin@mki.ph` | Super Admin workspace |
| Purchasing | `purchasing@mki.ph` | Purchasing workspace |
| Finance | `finance@mki.ph` | Finance workspace |
| Marketing | `marketing@mki.ph` | Marketing workspace |
| Retail customer (B2C) | `customer@demo.mki.ph` | Top Tokyo Grocers store |
| Business partner (B2B) | `partner@demo.mki.ph` | Business partner workspace |
| Pending business application | `hello@umamiexpress.ph` | Application status page |

### Start over with fresh demo data

Delete the database, then reload the site: it rebuilds `metro_kitchen_db` with the demo accounts, catalog and stock, and the one overdue demo B2B order.
If phpMyAdmin won't drop databases, run this in a terminal (use the `mysql.exe` inside your XAMPP folder):

```
C:\xampp\mysql\bin\mysql.exe -u root -e "DROP DATABASE metro_kitchen_db;"
```

### Product catalog and photos

The catalog is the Top Tokyo Grocers product list (52 products) with each product's photo, description and an
**expiration date** (Purchasing can change it on the item page; items expiring within 60 days are listed under Low Stock Alerts).
Photos load from the store's image server, so they need internet. To keep copies on your PC so they also show offline, run once
from the project folder (use the `php.exe` inside your XAMPP folder):

```
C:\xampp\php\php.exe tools\download_product_images.php
```

### If something goes wrong

| What you see | What to do |
|---|---|
| "Start MySQL in XAMPP" page | MySQL is not running. Click **Start** next to MySQL in the XAMPP Control Panel and reload. If it will not start, another MySQL may be using port 3306: stop it, or change the port in XAMPP. |
| "Not Found" in the browser | The address does not match the folder. The part after `localhost/` must be the folder path under `htdocs`, with `%20` for each space. |
| A list of files instead of the site | `index.php` is one folder deeper than you think. Move the files up so `index.php` sits directly in the folder you open. |
| Your MySQL has a password | Copy `config/local.example.php` to `config/local.php` and set `DB_PASS`. |
| Apache will not start | Port 80 is busy (often Skype or IIS). In XAMPP, click **Config → httpd.conf** and change `Listen 80` to `Listen 8080`, then open `http://localhost:8080/...`. |

---

## What is inside

- **One login** for every role. Each account lands on its own portal, and every page checks the role and permission on the server.
- **Public site:** landing page, product browsing with search, categories, sorting and pages, product pages, **Register your business**, customer sign-up.
- **B2C store (Top Tokyo Grocers):** catalog, cart, checkout with GCash, Maya, bank transfer or cash on delivery (reference number and proof of payment upload), saved addresses, order tracking, cancellation requests, reorder, official receipts, payment history, notifications.
- **B2B workspace:** dashboard with spend chart, bulk catalog with minimum order quantities, Quick Order, wholesale prices before VAT, payment terms, outstanding balances, purchase orders and receipts, account and documents. New partners wait on an application status page and can resubmit after a rejection.
- **Super Admin:** dashboard with charts, user management (activate / deactivate), admin accounts, B2B application review with documents, roles, permission matrix, per-user overrides, audit trail, system / VAT settings, Account & Security (own email and password, sign-in rules), permission matrix for staff roles only, read-only portal oversight.
- **Purchasing:** incoming, B2C, B2B and fulfillment order queues, order processing (confirm → prepare → dispatch → delivered, failed delivery and retry), cancellation approvals, Finished Products Inventory (create products, adjust stock, expiration dates), stock adjustments, catalog prices, low stock alerts, inventory history.
- **Finance:** verification queue, verify / reject payments, void a verified payment with a logged reason, official receipts, COD collections, outstanding balances, voided and refunded payments, simulated gateway sync, payment methods, printable financial report.
- **Marketing:** sales overview, B2C and B2B analytics, revenue comparison, product performance, trends, customer and order statistics, printable analytical report. Aggregated data only.

### Role rules

- The **Super Admin** approves B2B partners and manages accounts, but cannot process orders, payments or stock.
- **Purchasing** confirms orders and approves cancellations. Payment information is read-only for them.
- **Finance** verifies every payment and may void a verified payment only with a logged reason. Orders are read-only for them.
- **Marketing** is read-only and only ever sees aggregated figures, never customer names or contact details.
- **GCash, Maya and bank transfers are simulated.** A provider confirmation (signed webhook) never verifies a payment by itself; Finance always verifies.
- Prepaid orders cannot be dispatched until Finance verifies the payment.

### Business rules (settings under Super Admin > System Settings)

- **Sign-in lockout:** 5 wrong passwords lock that account for 15 minutes. **Sessions** end after 12 hours.
- **VAT:** 12%, added on top of the prices (as on the Top Tokyo Grocers store). B2B prices are always before VAT.
- **Delivery:** flat PHP 49 for retail; free for retail orders of PHP 999 or more; B2B delivery is free.
- **Expired products** are hidden from the shop and refused at checkout.
- **Rejected payment:** the customer can send a new reference and proof from the order page. If a prepaid order's payment stays rejected or missing for 24 hours, the order is cancelled automatically and its stock returns.
- **Purchasing** can reject or cancel an order that is Pending, Confirmed, Preparing or Failed delivery (reason required; stock returns, unpaid payment voided, verified payment refunded by Finance).
- **3 failed deliveries** cancel the order automatically and return its stock.
- **Paying a B2B balance:** on Outstanding Balances the partner clicks **Pay**, picks GCash, Maya, bank transfer (each with a scannable QR) or cheque, and enters the reference or cheque number; a screenshot or slip photo is optional. Finance verifies it, the order becomes Completed and the balance (and any overdue block) clears.
- **B2B credit limit:** set by the Super Admin per partner. A partner with an overdue order, or whose unpaid balance plus the new order would exceed the limit, cannot order.
- Tests: `php tests/run_tests.php` (38 automated cases). Results are in `documentation/test-cases.md`.
- These separation rules are enforced in code (`includes/permissions.php`): even the Super Admin cannot grant a forbidden permission, and every blocked attempt is written to the audit trail.

## Folder layout

```
index.php, login.php, register-*.php, product.php   Public pages and sign-in
modules/b2c, modules/b2b                             Customer portals
modules/admin, purchasing, finance, marketing        Department portals
api/gateway-webhook.php                              Signed payment-provider webhook (simulated)
includes/services/                                   Business rules (one file per area)
includes/ui.php, layout.php, charts.php              Presentation helpers
config/                                              Settings, database connection, auto-install
database/                                            metro_kitchen_db.sql (42 tables), demo_data.sql, triggers.sql
storage/                                             Uploaded documents and proofs (never served directly)
documentation/                                       Architecture and database notes
```

See [documentation/README.md](documentation/README.md) for the architecture and database notes.
