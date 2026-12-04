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

## Project layout

```
client/            React app (all portals)
  src/pages/       public, shop (B2C + B2B), purchasing, finance, marketing, admin
  src/components/  shared UI kit, icons, charts
  src/layouts/     storefront layout and sidebar workspace layout
server/            Express API
  src/db/schema.sql  full database schema from the ERDs
  src/db/reset.ts    rebuilds the schema and loads demo data
  src/routes/        auth, shop, purchasing, finance, admin, marketing
  src/lib/orders.ts  order workflow, stock, VAT and completion rules
```

## Running locally

Requirements: Node.js 20 or newer and PostgreSQL 16.

```bash
# 1. Create the database
createuser -P mki        # password: mki
createdb -O mki mki

# 2. Install and configure
npm run install:all
cp server/.env.example server/.env

# 3. Build the schema and load demo data
npm run db:reset

# 4. Start the API (port 4000) and the web app (port 5173) in two terminals
npm run dev:api
npm run dev:web
```

Open http://localhost:5173. The Vite dev server proxies `/api` to the API.

### With Docker

```bash
docker compose up -d --build
docker compose exec app npm run db:reset:prod   # first run only: schema + demo data
```

Open http://localhost:4000. Set `JWT_SECRET` (and `COOKIE_SECURE=true` when served over HTTPS) before deploying.

## Demo accounts

Every demo account uses the password **`Mki@2026!`**.

| Role | Email | Sign-in page |
|---|---|---|
| Super Admin | superadmin@mki.ph | /login/staff |
| Purchasing | purchasing@mki.ph | /login/staff |
| Finance | finance@mki.ph | /login/staff |
| Marketing | marketing@mki.ph | /login/staff |
| B2C customer | customer@demo.mki.ph | /login/retail |
| B2B partner | partner@demo.mki.ph | /login/business |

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

## Business rules

- **Order flow:** pending → confirmed → preparing → dispatched → delivered → completed. An order can also be cancelled, or marked failed delivery and re-dispatched.
- **Completion:** an order is completed only when it is delivered **and** its payment is verified.
- **Prepaid orders** (GCash, Maya, bank transfer) cannot be dispatched until Finance verifies the payment.
- **COD and B2B after-delivery payments** are verified after the order is delivered.
- **No live payment gateway:** customers enter their payment reference (and can attach a screenshot), and Finance verifies it. The amount received must match the amount due.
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
