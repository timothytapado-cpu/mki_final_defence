# MKI Dual-Channel Ordering and Distribution Platform

A web-based ordering and distribution platform for **Metro Kitchen Innovations Inc.** It serves two sales channels from one system:

- **B2C retail** through the *Top Tokyo Grocers* storefront (tax-inclusive prices, e-wallet / e-bank / COD).
- **B2B wholesale** through an approved-partner workspace (prices before 12% VAT, minimum order quantities, payment after delivery by cash or cheque).

Internal staff work in four separate workspaces: **Super Admin**, **Purchasing**, **Finance** and **Marketing**. Each one is limited by role-based permissions.

## Tech stack

| Layer | Technology |
|---|---|
| Frontend | React 19, TypeScript, Tailwind CSS v4, Vite, React Router, Recharts |
| Backend | Node.js, Express 5, TypeScript, Zod validation |
| Database | PostgreSQL 16 (schema follows the modular ERDs) |
| Auth | bcrypt password hashes, JWT in an httpOnly cookie |
| Deployment | Single Docker container (API serves the built client) and a PostgreSQL container. Can sit behind Cloudflare. |

## Architecture

The API follows the layered architecture in the SAD: **Presentation → Application / Controller → Business Logic / Service → Data Access → Database**, with security applied at every layer.

| Layer | Folder | What it does |
|---|---|---|
| Presentation | `client/src/pages` | Six portals (B2C, B2B, Super Admin, Finance, Purchasing, Marketing). Hides what a role can't use, but never replaces server checks. |
| Application / Controller | `server/src/controllers` | One router per portal plus the gateway webhook. Validates input (Zod), checks the session and permission, calls a service, shapes the response. Never touches SQL. |
| Business Logic / Service | `server/src/services` | Channel separation, pricing and VAT, order lifecycle, stock rules, payment validation, partner approval, role separation rules, audit logging, report aggregation. Owns transactions. |
| Data Access | `server/src/repositories`, `server/src/data/db.ts` | The only code that runs SQL. One repository per ERD module (Access, Business, Catalog, Inventory, Orders, Finance + gateway, Governance) plus read-only analytics. Own-record filters live here. |
| Database | `server/src/db/schema.sql` | PostgreSQL tables from the modular ERDs, plus triggers that keep the audit log append-only and keep each variant in the right inventory ledger. |

Cross-cutting security: `middleware/auth.ts` (session cookie, sign-in and permission checks), `services/accessService.ts` (role separation rules), `services/auditService.ts` (audit trail).

```
client/            React app (all portals)
server/src/
  controllers/     auth, shop (B2C + B2B), purchasing, finance, admin, marketing, gateway
  services/        order, cart, catalog, inventory, payment, gateway, partner, access, admin, account, reporting, settings, audit, storage
  repositories/    access, business, catalog, inventory, order, payment, gateway, governance, analytics, documentNumbers
  data/db.ts       connection pool and transactions
  middleware/      authentication and permission checks
  db/              schema.sql and the demo-data seed (reset.ts)
```

## Running locally

Requirements: Node.js 20 or newer and PostgreSQL 16 or newer.

```bash
# 1. Create the database (once). On Windows, run these in "SQL Shell (psql)" as postgres:
#      CREATE ROLE mki LOGIN PASSWORD 'mki';
#      CREATE DATABASE mki OWNER mki;
createuser -P mki        # password: mki
createdb -O mki mki

# 2. Install and configure
npm run install:all
cp server/.env.example server/.env     # Windows: copy server\.env.example server\.env

# 3. Build the website and start the app
npm run build
npm run dev:api
```

Open http://localhost:4000. **On the first start the API loads the demo data by itself** when the database has no tables, so the demo accounts (password `Mki@2026!`) work straight away. It never touches a database that already has data. If the database can't be reached, the terminal says why (PostgreSQL not running, wrong password in `DATABASE_URL`, or the database doesn't exist).

To start over with fresh demo data at any time: `npm run db:load` (replaces everything in the app's schema). `npm run db:reset` regenerates the demo data from scratch instead.

For front-end work with live reload, also run `npm run dev:web` and open http://localhost:5173 (it proxies `/api` to port 4000).

### With Supabase

1. In the Supabase dashboard, open the project, click **Connect**, and copy the **Session pooler** connection string (port 5432). Put your database password in it.
2. In `server/.env` set `DATABASE_URL` to that string and add `DB_SCHEMA=mki`. SSL is turned on automatically for Supabase hosts.
3. Load the schema and demo data in one step: `npm run db:load`. It replaces schema `mki` only and leaves Supabase's own schemas alone. (`npm run db:reset` with `DB_SCHEMA=mki` also works but is much slower over the internet.)
4. Start the app as usual.

### With Docker

```bash
docker compose up -d --build
docker compose exec app npm run db:reset:prod   # first run only: schema + demo data
```

Open http://localhost:4000. Set `JWT_SECRET` (and `COOKIE_SECURE=true` when served over HTTPS) before deploying.

## Demo accounts

Every demo account uses the password **`Mki@2026!`**.

Everyone signs in on the same page, **/login**, and is sent to their own portal based on their role.

| Role | Email |
|---|---|
| Super Admin | superadmin@mki.ph |
| Purchasing | purchasing@mki.ph |
| Finance | finance@mki.ph |
| Marketing | marketing@mki.ph |
| B2C customer | customer@demo.mki.ph |

Business partners (each is a different business with its own orders, balances and payment terms):

| Business | Email | Status |
|---|---|---|
| Sakura Kitchen | partner@demo.mki.ph | Approved |
| MKI Branch — San Juan | sanjuan.branch@mki.ph | Approved |
| MKI Branch — Makati | makati.branch@mki.ph | Approved |
| Hanami Bento Co. | orders@hanamibento.ph | Approved |
| Tokyo Bites Café | purchasing@tokyobites.ph | Approved |
| Ramen Republic | supply@ramenrepublic.ph | Approved |
| Umami Express | hello@umamiexpress.ph | Pending approval |
| Kumo Tea House | admin@kumoteahouse.ph | Pending approval |
| Bento Box PH | owner@bentoboxph.com | Rejected (can resubmit) |

The `/demo` page has one-click sign-in for each role. The seed also creates 70 retail customers, 6 business partners, 3 business applications (2 pending, 1 rejected) and about 1,480 orders from January 2025 to today.

## Roles and what they can do

| Role | Can | Cannot |
|---|---|---|
| Super Admin | Manage users and admin accounts, approve B2B applications, edit roles and permissions, view the audit trail, change system settings (VAT, delivery fees, security), view oversight dashboards | Process orders or verify payments (separation of duties) |
| Purchasing | Confirm, prepare, dispatch and deliver orders; review cancellations; manage finished-product and raw-material inventory and catalog offers | Verify or void payments (payment data is read-only) |
| Finance | Verify or reject payment references, record COD and after-delivery collections, void payments with a logged reason, track balances and refunds, run financial reports | Change order status, inventory or users |
| Marketing | View aggregated sales, channel, product, customer and order analytics; print analytical reports | See customer personal data or change anything |
| B2C customer | Browse the retail catalog, check out, track and cancel orders, print receipts | See wholesale prices |
| B2B partner | Register with documents, then after approval use the bulk catalog, quick order, purchase orders, balances and payment history | See retail prices; order before approval |

Effective permissions are the role's permissions plus any per-user *allow* overrides minus any *deny* overrides. Denied requests are recorded in the audit log.

**Separation of duties** (`services/accessService.ts`): some role/permission pairs can never be granted, either in the permission matrix or as a per-user override. For example, Purchasing and Marketing can never verify or void payments, Finance can never process orders or change inventory, and Super Admin can never process orders, payments or stock. Attempts are refused and logged, and these pairs are also stripped whenever permissions are loaded.

## Business rules

- **Order flow:** pending → confirmed → preparing → dispatched → delivered → completed. An order can also be cancelled, or marked failed delivery and re-dispatched.
- **Completion:** an order is completed only when it is delivered **and** its payment is verified.
- **Prepaid orders** (GCash, Maya, bank transfer) cannot be dispatched until Finance verifies the payment.
- **COD and B2B after-delivery payments** are verified after the order is delivered.
- **Payment gateway sync:** GCash, Maya and bank-transfer payments get a `gateway_transactions` record at checkout. Providers report results to `POST /api/gateway/webhooks/{gcash|maya|instapay}`, signed with HMAC-SHA256 of the raw body in `X-Gateway-Signature` (secret: `GATEWAY_WEBHOOK_SECRET`). Each event is stored once in `gateway_events` (re-sent events are ignored), and an amount that doesn't match is flagged. A provider confirmation never verifies a payment by itself: Finance reviews it on the Gateway Sync page and verifies it. The amount received must match the amount due.
- **Payment methods** are managed by Finance (turn a method on or off). **Product records** (name, description, active) are managed by Purchasing.
- **Stock** is deducted when an order is submitted and restored when a cancellation is approved. Stock for a failed delivery stays reserved for that order.
- **VAT:** retail prices include VAT; wholesale prices add 12% VAT. The rate is saved on each order, so later rate changes don't alter old orders.
- **Cancellations** are requested by the customer and approved or rejected by Purchasing. Approval voids an unpaid payment or opens a refund for a verified one.
- **Voiding a payment** requires a reason of at least 10 characters, voids the receipt, and reopens the balance.
- **Audit log** is append-only: a database trigger blocks any update or delete.

## Document numbers

| Prefix | Document |
|---|---|
| RT- | Retail (B2C) order |
| PO- | Purchase (B2B) order |
| TXN- | Payment transaction |
| OR- | Official receipt |
| DR- | Delivery receipt |
| BPA- | Business partner application |
