/**
 * Rebuilds the database from schema.sql and loads demo data:
 * roles & permissions, staff accounts, customers, partners, catalog, inventory,
 * and a year of orders (with payments and status history) for the dashboards.
 *
 * Usage: npm run db:reset
 */
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import bcrypt from "bcryptjs";
import { pool, q, one, tx, DB_SCHEMA } from "../data/db.js";
import { placeOrder, setOrderStatus, maybeComplete, restoreStock } from "../services/orderService.js";
import * as gateway from "../repositories/gatewayRepository.js";

const here = path.dirname(fileURLToPath(import.meta.url));
export const DEMO_PASSWORD = "Mki@2026!";

// Deterministic random numbers so every reset produces the same demo data.
let seed = 20261204;
const rand = () => ((seed = (seed * 1664525 + 1013904223) % 4294967296) / 4294967296);
const pick = <T,>(a: T[]) => a[Math.floor(rand() * a.length)];
const between = (a: number, b: number) => a + Math.floor(rand() * (b - a + 1));
const addH = (d: Date, h: number) => new Date(d.getTime() + h * 3600_000);

const ROLES = [
  ["SUPER_ADMIN", "Super Admin"], ["PURCHASING", "Purchasing Department"], ["FINANCE", "Finance Department"],
  ["MARKETING", "Marketing Department"], ["B2C_CUSTOMER", "B2C Retail Customer"], ["B2B_PARTNER", "B2B Business Partner"],
];

const PERMISSIONS: [string, string, string[]][] = [
  ["shop.b2c", "Browse the retail catalog, use the retail cart and place retail orders", ["B2C_CUSTOMER"]],
  ["shop.b2b", "Browse the wholesale catalog, use the bulk cart and place purchase orders", ["B2B_PARTNER"]],
  ["orders.view_all", "View all B2C and B2B orders and order details", ["PURCHASING"]],
  ["orders.process", "Confirm orders and update fulfillment status", ["PURCHASING"]],
  ["cancellations.review", "Approve or reject cancellation requests", ["PURCHASING"]],
  ["inventory.view", "View finished-product and raw-material inventory", ["PURCHASING"]],
  ["inventory.manage", "Adjust stock, restore stock and set low-stock thresholds", ["PURCHASING"]],
  ["catalog.manage", "Update channel prices and product availability", ["PURCHASING"]],
  ["payments.view", "View payment records and payment-relevant order details", ["FINANCE"]],
  ["payments.verify", "Verify, confirm or reject submitted payments", ["FINANCE"]],
  ["payments.void", "Void or reverse a verified payment (reason required)", ["FINANCE"]],
  ["finance.reports", "Generate payment and collection reports", ["FINANCE"]],
  ["analytics.view", "View aggregated sales, order and product analytics", ["MARKETING"]],
  ["analytics.reports", "Generate analytical reports", ["MARKETING"]],
  ["users.view", "View user accounts", ["SUPER_ADMIN"]],
  ["admins.manage", "Create, edit and deactivate administrator accounts", ["SUPER_ADMIN"]],
  ["roles.manage", "Assign roles and configure role permissions", ["SUPER_ADMIN"]],
  ["b2b.approve", "Review and approve business partner registrations", ["SUPER_ADMIN"]],
  ["audit.view", "View the audit trail", ["SUPER_ADMIN"]],
  ["settings.manage", "Manage system-wide settings (VAT, delivery fees, security)", ["SUPER_ADMIN"]],
  ["oversight.view", "Read-only oversight of all portals", ["SUPER_ADMIN"]],
];

// [name, category, baseUnit, description, image, B2C [unit, baseQty, price], B2B [unit, baseQty, price, moq], stock, threshold]
type P = [string, string, string, string, string | null, [string, number, number], [string, number, number, number], number, number];
const PRODUCTS: P[] = [
  ["Chicken Karaage", "Commissary items", "kg", "Japanese-style fried chicken marinated in soy, ginger and garlic. Ready to cook.", "/products/karaage.png", ["500 g pack", 0.5, 325], ["1 kg pack", 1, 520, 10], 180, 40],
  ["Pork Gyoza", "Commissary items", "kg", "Pan-fry dumplings filled with seasoned pork and cabbage. About 20 pieces per 500 g.", "/products/gyoza.png", ["500 g pack", 0.5, 280], ["1 kg pack", 1, 460, 10], 150, 40],
  ["Tonkatsu Cutlet", "Commissary items", "kg", "Breaded pork loin cutlets, panko-coated and ready to fry.", "/products/tonkatsu.png", ["500 g pack", 0.5, 360], ["1 kg pack", 1, 600, 10], 32, 40],
  ["Ebi Tempura", "Commissary items", "kg", "Stretched tiger prawns in light tempura batter. Frozen.", null, ["300 g pack", 0.3, 390], ["1 kg pack", 1, 1150, 5], 60, 15],
  ["Beef Gyudon Topping", "Commissary items", "kg", "Thinly sliced beef simmered with onions in sweet soy broth.", null, ["500 g pack", 0.5, 380], ["1 kg pack", 1, 640, 10], 95, 25],
  ["Chicken Teriyaki", "Commissary items", "kg", "Grilled boneless chicken thigh with house teriyaki glaze.", null, ["500 g pack", 0.5, 310], ["1 kg pack", 1, 500, 10], 110, 25],
  ["Tamagoyaki", "Commissary items", "pc", "Sweet rolled Japanese omelette, sliced and chilled.", null, ["1 roll", 1, 180], ["Pack of 10 rolls", 10, 1500, 2], 140, 40],
  ["Japanese Rice", "Grocery", "kg", "Premium short-grain rice for sushi, donburi and everyday meals.", "/products/rice.png", ["2 kg bag", 2, 420], ["25 kg sack", 25, 2400, 2], 900, 200],
  ["Ramen Noodles", "Grocery", "kg", "Fresh wavy ramen noodles. Five portions per 750 g pack.", null, ["750 g pack", 0.75, 240], ["5 kg box", 5, 1350, 2], 120, 30],
  ["Shiro Miso Paste", "Grocery", "kg", "Mild white miso for soups, dressings and marinades.", null, ["500 g tub", 0.5, 260], ["5 kg tub", 5, 2100, 1], 18, 20],
  ["Japanese Soy Sauce", "Grocery", "L", "Naturally brewed koikuchi soy sauce.", null, ["1 L bottle", 1, 290], ["18 L can", 18, 3900, 1], 260, 50],
  ["Tonkatsu Sauce", "Grocery", "L", "Thick, fruity sauce for cutlets and croquettes.", null, ["500 ml bottle", 0.5, 210], ["5 L jug", 5, 1650, 1], 75, 20],
  ["Panko Breadcrumbs", "Grocery", "kg", "Light, crisp Japanese-style breadcrumbs.", null, ["500 g bag", 0.5, 150], ["10 kg bag", 10, 2200, 1], 140, 30],
  ["Hokkaido Milk", "Dairy", "L", "Rich, creamy fresh milk. Keep chilled.", null, ["1 L carton", 1, 245], ["Case of 12 L", 12, 2650, 2], 160, 48],
  ["Matcha Ice Cream", "Dairy", "L", "Uji matcha ice cream, lightly sweet.", null, ["500 ml tub", 0.5, 320], ["4 L tub", 4, 2100, 1], 42, 16],
  ["Japanese Cheesecake", "Dairy", "pc", "Soft, jiggly soufflé cheesecake. Whole 7-inch cake.", null, ["Whole cake", 1, 480], ["Box of 6 cakes", 6, 2500, 1], 36, 12],
  ["Napa Cabbage", "Fruits and vegetables", "kg", "Crisp napa cabbage for gyoza, nabe and kimchi.", null, ["1 kg head", 1, 120], ["10 kg crate", 10, 950, 1], 220, 60],
  ["Shiitake Mushrooms", "Fruits and vegetables", "kg", "Fresh shiitake, firm caps.", null, ["200 g pack", 0.2, 165], ["2 kg box", 2, 1450, 1], 9, 10],
  ["Japanese Cucumber", "Fruits and vegetables", "kg", "Slim, seedless cucumbers for sunomono and salads.", null, ["500 g pack", 0.5, 110], ["5 kg box", 5, 900, 1], 85, 25],
  ["Edamame", "Fruits and vegetables", "kg", "Blanched salted soybeans in the pod. Frozen.", null, ["500 g pack", 0.5, 190], ["5 kg box", 5, 1600, 1], 130, 30],
];

const RAW: [string, string, number, number][] = [
  ["Chicken Thigh, Boneless", "kg", 420, 150], ["Pork Shoulder", "kg", 260, 100], ["Pork Loin", "kg", 75, 80],
  ["All-purpose Flour", "kg", 500, 120], ["Potato Starch", "kg", 90, 40], ["Cooking Oil", "L", 300, 100],
  ["Gyoza Wrappers", "pc", 9000, 3000], ["Eggs", "pc", 1800, 600], ["Sugar", "kg", 140, 50], ["Mirin", "L", 22, 30],
  ["Vacuum Bags", "pc", 6500, 2000], ["Packaging Trays", "pc", 1400, 1500],
];

const FIRST = ["Juan", "Maria", "Jose", "Ana", "Mark", "Kristine", "Paolo", "Bea", "Carlo", "Angela", "Miguel", "Patricia", "Rafael", "Camille", "Gabriel", "Nicole", "Daniel", "Andrea", "Luis", "Sofia", "Joshua", "Isabel", "Kevin", "Trisha", "Ramon"];
const LAST = ["Santos", "Reyes", "Cruz", "Bautista", "Ocampo", "Garcia", "Mendoza", "Torres", "Villanueva", "Ramos", "Aquino", "Navarro", "Castillo", "Flores", "Dela Cruz", "Lim", "Tan", "Gonzales"];
const CITIES = ["San Juan City", "Quezon City", "Makati City", "Pasig City", "Mandaluyong City", "Manila", "Taguig City", "Marikina City"];

const PARTNERS = [
  { email: "partner@demo.mki.ph", name: "Sakura Kitchen", contact: "Hana Villanueva", city: "Quezon City", terms: 30, weight: 5 },
  { email: "sanjuan.branch@mki.ph", name: "MKI Branch — San Juan", contact: "Leo Bautista", city: "San Juan City", terms: 15, weight: 6 },
  { email: "makati.branch@mki.ph", name: "MKI Branch — Makati", contact: "Rina Castillo", city: "Makati City", terms: 15, weight: 5 },
  { email: "orders@hanamibento.ph", name: "Hanami Bento Co.", contact: "Carlo Aquino", city: "Pasig City", terms: 30, weight: 3 },
  { email: "purchasing@tokyobites.ph", name: "Tokyo Bites Café", contact: "Mae Tan", city: "Mandaluyong City", terms: 30, weight: 3 },
  { email: "supply@ramenrepublic.ph", name: "Ramen Republic", contact: "Jun Lim", city: "Taguig City", terms: 45, weight: 2 },
];

async function main() {
  console.log("Rebuilding schema…");
  await pool.query(`DROP SCHEMA IF EXISTS ${DB_SCHEMA} CASCADE; CREATE SCHEMA ${DB_SCHEMA}; SET search_path TO ${DB_SCHEMA}, public;\n` +
    fs.readFileSync(path.join(here, "schema.sql"), "utf8"));
  const hash = await bcrypt.hash(DEMO_PASSWORD, 10);

  // ---------- Access ----------
  for (const [code, name] of ROLES) await q(`INSERT INTO roles (code, name) VALUES ($1,$2)`, [code, name]);
  for (const [code, desc, roles] of PERMISSIONS) {
    const p = await one(`INSERT INTO permissions (code, description) VALUES ($1,$2) RETURNING permission_id`, [code, desc]);
    for (const r of roles) await q(`INSERT INTO role_permissions (role_id, permission_id) SELECT role_id, $2 FROM roles WHERE code = $1`, [r, p.permission_id]);
  }
  const yearStart = new Date("2025-01-05T09:00:00+08:00");
  async function user(email: string, role: string, status = "active", createdAt = yearStart) {
    const u = await one(`INSERT INTO users (role_id, email, password_hash, status, created_at, updated_at)
                          VALUES ((SELECT role_id FROM roles WHERE code=$2),$1,$3,$4,$5,$5) RETURNING user_id`, [email, role, hash, status, createdAt]);
    return u.user_id as number;
  }
  const staff = {
    superadmin: await user("superadmin@mki.ph", "SUPER_ADMIN"),
    purchasing: await user("purchasing@mki.ph", "PURCHASING"),
    finance: await user("finance@mki.ph", "FINANCE"),
    marketing: await user("marketing@mki.ph", "MARKETING"),
  };
  for (const [id, name] of [[staff.superadmin, "Vincent Combalicer"], [staff.purchasing, "Joseph Dy"], [staff.finance, "Ayeen Palaca"], [staff.marketing, "Julia Secuya"]] as const) {
    await q(`INSERT INTO customer_profiles (user_id, full_name) VALUES ($1,$2)`, [id, name]);
  }

  // ---------- Settings ----------
  const settings: Record<string, unknown> = {
    general: { company_name: "Metro Kitchen Innovations Inc.", support_email: "support@mki.ph", support_phone: "+63 2 8123 4567", maintenance_mode: false },
    vat: { rate: 0.12, retail_prices_include_vat: true, tin: "009-876-543-000" },
    delivery_fee: { B2C: 80, B2B: 0 },
    security: { password_min_length: 8, session_hours: 12, max_login_attempts: 5 },
  };
  for (const [k, v] of Object.entries(settings)) await q(`INSERT INTO system_settings (setting_key, setting_value, updated_by) VALUES ($1,$2,$3)`, [k, JSON.stringify(v), staff.superadmin]);

  // ---------- Finance: payment methods ----------
  for (const [code, name, ch] of [
    ["GCASH", "GCash (e-wallet)", "B2C"], ["MAYA", "Maya (e-wallet)", "B2C"], ["BANK_TRANSFER", "Bank transfer (e-bank)", "BOTH"],
    ["COD", "Cash on delivery", "B2C"], ["CASH_AFTER_DELIVERY", "Cash after delivery", "B2B"], ["CHEQUE_AFTER_DELIVERY", "Cheque after delivery", "B2B"],
  ]) await q(`INSERT INTO payment_methods (code, name, channel) VALUES ($1,$2,$3)`, [code, name, ch]);

  // ---------- Catalog & inventory ----------
  const unit = async (code: string, name: string) =>
    (await one(`INSERT INTO units_of_measure (code, name) VALUES ($1,$2) ON CONFLICT (code) DO UPDATE SET name = units_of_measure.name RETURNING unit_id`, [code, name])).unit_id as number;
  const baseUnits: Record<string, number> = { kg: await unit("kg", "Kilogram"), L: await unit("L", "Liter"), pc: await unit("pc", "Piece") };
  const cats: Record<string, number> = {};
  for (const c of ["Commissary items", "Grocery", "Dairy", "Fruits and vegetables"]) cats[c] = (await one(`INSERT INTO item_categories (name) VALUES ($1) RETURNING category_id`, [c])).category_id;
  const sizeAttr = (await one(`INSERT INTO variant_attributes (name) VALUES ('Pack') RETURNING attribute_id`)).attribute_id;

  const offers: { b2c: number[]; b2b: { id: number; moq: number; price: number }[] } = { b2c: [], b2b: [] };
  const opening = new Date("2025-01-01T08:00:00+08:00");
  let n = 0;
  for (const [name, cat, base, desc, img, b2c, b2b, stock, threshold] of PRODUCTS) {
    n++;
    const item = await one(`INSERT INTO items (category_id, item_type, name, base_unit_id, description, image_url, is_fractional)
                             VALUES ($1,'finished_product',$2,$3,$4,$5,$6) RETURNING item_id`, [cats[cat], name, baseUnits[base], desc, img, base !== "pc"]);
    const sku = `FG-${String(n).padStart(3, "0")}`;
    const v = await one(`INSERT INTO item_variants (item_id, sku, variant_key) VALUES ($1,$2,'Standard') RETURNING variant_id`, [item.item_id, sku]);
    const val = await one(`INSERT INTO variant_attribute_values (attribute_id, value_label) VALUES ($1,'Standard') RETURNING value_id`, [sizeAttr]);
    await q(`INSERT INTO item_variant_attribute_values (variant_id, attribute_id, value_id) VALUES ($1,$2,$3)`, [v.variant_id, sizeAttr, val.value_id]);
    for (const [ch, [uName, baseQty, price, moq]] of [["B2C", [...b2c, 1]], ["B2B", b2b]] as const) {
      const u = await unit(`${uName}`.toLowerCase().replace(/[^a-z0-9]+/g, "_").slice(0, 24), uName);
      const su = await one(`INSERT INTO item_selling_units (variant_id, unit_id, base_quantity) VALUES ($1,$2,$3) RETURNING selling_unit_id`, [v.variant_id, u, baseQty]);
      const o = await one(`INSERT INTO catalog_offers (selling_unit_id, channel, unit_price, min_order_qty, updated_by) VALUES ($1,$2,$3,$4,$5) RETURNING offer_id`,
        [su.selling_unit_id, ch, price, moq, staff.purchasing]);
      if (ch === "B2C") offers.b2c.push(o.offer_id); else offers.b2b.push({ id: o.offer_id, moq, price });
    }
    // Opening stock is generous; a physical-count adjustment at the end brings it to the target level.
    await q(`INSERT INTO finished_product_inventory (variant_id, stock_quantity, low_stock_threshold) VALUES ($1,$2,$3)`, [v.variant_id, 100000, threshold]);
    await q(`INSERT INTO stock_movements (variant_id, movement_type, quantity_delta, reason, performed_by, created_at) VALUES ($1,'receiving',100000,'Opening balance',$2,$3)`,
      [v.variant_id, staff.purchasing, opening]);
    (PRODUCTS as any)[n - 1].variantId = v.variant_id;
    (PRODUCTS as any)[n - 1].target = stock;
  }
  let r = 0;
  for (const [name, base, stock, threshold] of RAW) {
    r++;
    const item = await one(`INSERT INTO items (item_type, name, base_unit_id, description) VALUES ('raw_material',$1,$2,'Production ingredient / supply') RETURNING item_id`, [name, baseUnits[base]]);
    const v = await one(`INSERT INTO item_variants (item_id, sku, variant_key) VALUES ($1,$2,'Standard') RETURNING variant_id`, [item.item_id, `RM-${String(r).padStart(3, "0")}`]);
    await q(`INSERT INTO raw_material_inventory (variant_id, stock_quantity, low_stock_threshold) VALUES ($1,$2,$3)`, [v.variant_id, stock, threshold]);
    await q(`INSERT INTO stock_movements (variant_id, movement_type, quantity_delta, reason, performed_by, created_at) VALUES ($1,'receiving',$2,'Supplier delivery',$3,$4)`,
      [v.variant_id, stock, staff.purchasing, addH(new Date("2026-11-20T08:00:00+08:00"), r * 7)]);
  }

  // ---------- Customers ----------
  const customers: number[] = [];
  const demoCustomer = await user("customer@demo.mki.ph", "B2C_CUSTOMER", "active", new Date("2025-03-02T10:00:00+08:00"));
  await q(`INSERT INTO customer_profiles (user_id, full_name, phone) VALUES ($1,'Andrea Ramos','0917 555 0123')`, [demoCustomer]);
  await q(`INSERT INTO customer_addresses (user_id, label, recipient_name, phone, address_text) VALUES ($1,'Home','Andrea Ramos','0917 555 0123','Unit 5B, 23 Wilson St., Greenhills, San Juan City, Metro Manila'),
                                                                                                    ($1,'Office','Andrea Ramos','0917 555 0123','12F Ortigas Tower, Ortigas Ave., Pasig City')`, [demoCustomer]);
  customers.push(demoCustomer);
  const used = new Set<string>();
  for (let i = 0; i < 70; i++) {
    let first: string, last: string, email: string;
    do { first = pick(FIRST); last = pick(LAST); email = `${first}.${last}`.toLowerCase().replace(/\s+/g, "") + `${between(1, 99)}@example.com`; } while (used.has(email));
    used.add(email);
    const created = new Date(yearStart.getTime() + rand() * (new Date("2026-11-25").getTime() - yearStart.getTime()));
    const id = await user(email, "B2C_CUSTOMER", "active", created);
    const phone = `09${between(15, 99)} ${between(100, 999)} ${between(1000, 9999)}`;
    await q(`INSERT INTO customer_profiles (user_id, full_name, phone) VALUES ($1,$2,$3)`, [id, `${first} ${last}`, phone]);
    await q(`INSERT INTO customer_addresses (user_id, label, recipient_name, phone, address_text) VALUES ($1,'Home',$2,$3,$4)`,
      [id, `${first} ${last}`, phone, `${between(1, 250)} ${pick(["Mabini", "Rizal", "Bonifacio", "Luna", "Del Pilar", "Kalayaan"])} St., ${pick(CITIES)}`]);
    customers.push(id);
  }

  // ---------- Partners & applications ----------
  const partnerIds: { id: number; weight: number; city: string; name: string }[] = [];
  for (const p of PARTNERS) {
    const created = new Date("2025-01-10T09:00:00+08:00");
    const id = await user(p.email, "B2B_PARTNER", "active", created);
    const b = await one(`INSERT INTO business_profiles (user_id, business_name, contact_name, phone, business_address) VALUES ($1,$2,$3,$4,$5) RETURNING business_id`,
      [id, p.name, p.contact, `02 8${between(100, 999)} ${between(1000, 9999)}`, `${between(10, 300)} ${pick(["Shaw Blvd.", "E. Rodriguez Ave.", "Ortigas Ave.", "Aurora Blvd.", "P. Zamora St."])}, ${p.city}`]);
    await q(`INSERT INTO business_applications (business_id, application_no, business_name, contact_name, contact_email, phone, business_address, status, submitted_at, reviewed_by, reviewed_at, review_reason)
             SELECT business_id, 1, business_name, contact_name, $2, phone, business_address, 'approved', $3, $4, $5, 'Documents complete' FROM business_profiles WHERE business_id = $1`,
      [b.business_id, p.email, created, staff.superadmin, addH(created, 30)]);
    await q(`INSERT INTO business_payment_terms (business_id, due_days, status, proposed_by, reviewed_by, reviewed_at, effective_at) VALUES ($1,$2,'active',$3,$3,$4,$4)`,
      [b.business_id, p.terms, staff.superadmin, addH(created, 30)]);
    partnerIds.push({ id, weight: p.weight, city: p.city, name: p.name });
  }
  for (const [email, name, contact, status, reason] of [
    ["hello@umamiexpress.ph", "Umami Express", "Kenji Navarro", "pending", null],
    ["admin@kumoteahouse.ph", "Kumo Tea House", "Lia Flores", "pending", null],
    ["owner@bentoboxph.com", "Bento Box PH", "Rico Gonzales", "rejected", "The submitted business permit is unreadable. Please upload a clear copy."],
  ] as const) {
    const submitted = new Date(Date.now() - between(1, 6) * 86400_000);
    const id = await user(email, "B2B_PARTNER", status, submitted);
    const b = await one(`INSERT INTO business_profiles (user_id, business_name, contact_name, phone, business_address) VALUES ($1,$2,$3,'02 8555 0199',$4) RETURNING business_id`,
      [id, name, contact, `${between(10, 99)} Katipunan Ave., Quezon City`]);
    const a = await one(`INSERT INTO business_applications (business_id, application_no, business_name, contact_name, contact_email, phone, business_address, status, submitted_at, reviewed_by, reviewed_at, review_reason)
                          SELECT business_id, 1, business_name, contact_name, $2, phone, business_address, $3, $4, $5, $6, $7 FROM business_profiles WHERE business_id = $1 RETURNING application_id`,
      [b.business_id, email, status, submitted, status === "rejected" ? staff.superadmin : null, status === "rejected" ? addH(submitted, 20) : null, reason]);
    await q(`INSERT INTO business_documents (application_id, document_type, object_key, original_filename, mime_type) VALUES ($1,'Business permit',$2,'business-permit.pdf','application/pdf'),
                                                                                                                          ($1,'BIR Certificate of Registration',$3,'bir-2303.pdf','application/pdf')`,
      [a.application_id, `demo-${a.application_id}-permit.pdf`, `demo-${a.application_id}-bir.pdf`]);
  }

  // ---------- A year of orders ----------
  console.log("Generating orders…");
  const now = new Date();
  const start = new Date("2025-01-06T09:00:00+08:00");
  const methodsB2C = ["GCASH", "GCASH", "MAYA", "BANK_TRANSFER", "COD", "COD"];
  const methodsB2B = ["CASH_AFTER_DELIVERY", "CHEQUE_AFTER_DELIVERY", "CHEQUE_AFTER_DELIVERY", "BANK_TRANSFER"];
  const partnerPool = partnerIds.flatMap((p) => Array(p.weight).fill(p));
  const fake = (id: number, roleId: number) => ({ user: { id, roleId }, ip: "10.0.0.5" }) as any;
  const roleIds = Object.fromEntries((await q(`SELECT code, role_id FROM roles`)).map((x) => [x.code, x.role_id]));
  const purchReq = fake(staff.purchasing, roleIds.PURCHASING);
  const finReq = fake(staff.finance, roleIds.FINANCE);

  let made = 0;
  for (let day = new Date(start); day < now; day = addH(day, 24)) {
    const growth = 1 + (day.getTime() - start.getTime()) / (365 * 86400_000) * 0.35; // ~35% yearly growth
    const season = day.getMonth() === 11 ? 1.4 : day.getMonth() >= 9 ? 1.15 : 1; // holiday lift
    const b2cCount = Math.round((rand() * 1.6 + 0.4) * growth * season);
    const b2bCount = rand() < 0.3 * growth * season ? 1 : 0;
    const plan: ("B2C" | "B2B")[] = [...Array(b2cCount).fill("B2C"), ...Array(b2bCount).fill("B2B")];
    for (const ch of plan) {
      const at = addH(day, between(0, 10) + rand());
      if (at > now) continue;
      const uid = ch === "B2C" ? (rand() < 0.08 ? demoCustomer : pick(customers)) : pick(partnerPool).id;
      const cart = await one(`INSERT INTO carts (user_id) VALUES ($1) ON CONFLICT (user_id) DO UPDATE SET updated_at = now() RETURNING cart_id`, [uid]);
      const lines = between(1, ch === "B2C" ? 4 : 5);
      const chosen = new Set<number>();
      for (let i = 0; i < lines; i++) {
        if (ch === "B2C") {
          const o = rand() < 0.45 ? pick(offers.b2c.slice(0, 4)) : pick(offers.b2c);
          if (chosen.has(o)) continue; chosen.add(o);
          await q(`INSERT INTO cart_items (cart_id, offer_id, quantity) VALUES ($1,$2,$3)`, [cart.cart_id, o, between(1, 3)]);
        } else {
          const o = rand() < 0.5 ? pick(offers.b2b.slice(0, 4)) : pick(offers.b2b);
          if (chosen.has(o.id)) continue; chosen.add(o.id);
          await q(`INSERT INTO cart_items (cart_id, offer_id, quantity) VALUES ($1,$2,$3)`, [cart.cart_id, o.id, o.moq * (rand() < 0.75 ? 1 : 2)]);
        }
      }
      await tx(async (c) => {
        const method = ch === "B2C" ? pick(methodsB2C) : pick(methodsB2B);
        const addr = ch === "B2C" ? await one(`SELECT * FROM customer_addresses WHERE user_id=$1 LIMIT 1`, [uid], c)
                                  : await one(`SELECT business_name AS recipient_name, phone, business_address AS address_text FROM business_profiles WHERE user_id=$1`, [uid], c);
        const prof = ch === "B2C" ? await one(`SELECT full_name FROM customer_profiles WHERE user_id=$1`, [uid], c) : { full_name: addr.recipient_name };
        const res = await placeOrder(c, null, uid, ch, {
          methodCode: method, externalReference: ["GCASH", "MAYA", "BANK_TRANSFER"].includes(method) ? `${method.slice(0, 2)}${between(10000000, 99999999)}` : null,
          addressId: addr.address_id ?? null, recipientName: addr.recipient_name, recipientPhone: addr.phone, deliveryAddress: addr.address_text,
          billingName: prof.full_name, submittedAt: at,
        });
        made++;
        const ageH = (now.getTime() - at.getTime()) / 3600_000;
        const prepaid = ["GCASH", "MAYA", "BANK_TRANSFER"].includes(method);
        const pay = await one(`SELECT payment_id, payment_number, status, amount, external_reference FROM payments WHERE order_id=$1`, [res.orderId], c);
        // Provider confirmations arrive minutes after checkout; a few recent ones are still waiting on the provider.
        if (prepaid && !(ageH < 2 && rand() < 0.6)) {
          const gt = await one(`SELECT gateway_transaction_id, provider FROM gateway_transactions WHERE payment_id=$1`, [pay.payment_id], c);
          const when = addH(at, 0.1);
          await gateway.insertEvent(c, { transactionId: gt.gateway_transaction_id, provider: gt.provider, externalEventId: `evt_${pay.payment_number}`, type: "payment.succeeded", status: "processed", at: when });
          await q(`UPDATE gateway_transactions SET provider_status='succeeded', updated_at=$2 WHERE gateway_transaction_id=$1`, [gt.gateway_transaction_id, when], c);
        }
        const verify = async (when: Date) => {
          await q(`UPDATE payments SET status='verified', confirmed_by=$2, confirmed_at=$3, received_at=$3, updated_at=$3 WHERE payment_id=$1`, [pay.payment_id, staff.finance, when], c);
          await q(`INSERT INTO payment_status_history (payment_id, from_status, to_status, reason, changed_by, created_at) VALUES ($1,$2,'verified','Payment verified by Finance',$3,$4)`,
            [pay.payment_id, pay.status, staff.finance, when], c);
          const rn = `OR-${when.getFullYear()}-${String(pay.payment_id).padStart(5, "0")}`;
          await q(`INSERT INTO receipts (payment_id, receipt_number, issued_at) VALUES ($1,$2,$3)`, [pay.payment_id, rn, when], c);
        };
        // Cancelled orders (~4%)
        if (rand() < 0.04 && ageH > 6) {
          const cr = await one(`INSERT INTO cancellation_requests (order_id, requested_by, reason, status, requested_at, reviewed_by, reviewed_at, review_reason)
                                VALUES ($1,$2,$3,'approved',$4,$5,$6,'Not yet prepared; stock restored') RETURNING cancellation_id`,
            [res.orderId, uid, pick(["Ordered the wrong item", "Changed my delivery plans", "Duplicate order", "Event was postponed"]), addH(at, 1), staff.purchasing, addH(at, 3)], c);
          await setOrderStatus(c, purchReq, res.orderId, "cancelled", "Cancellation approved", addH(at, 3));
          await restoreStock(c, res.orderId, "cancellation_restore", `Cancelled ${res.orderNumber}`, staff.purchasing);
          await q(`UPDATE payments SET status='voided', updated_at=$2 WHERE payment_id=$1`, [pay.payment_id, addH(at, 3)], c);
          void cr;
          return;
        }
        // Orders from the last few days are still moving through the pipeline so every queue has work in it.
        const recent = ageH < 96;
        if (prepaid && ageH > 3 && !(recent && rand() < 0.45)) await verify(addH(at, between(1, 3)));
        const steps: [string, number][] = [["confirmed", 2], ["preparing", 6], ["dispatched", 22], ["delivered", 30]];
        const cutoff = recent ? Math.min(between(0, 4), ageH < 4 ? 0 : ageH < 10 ? 1 : ageH < 24 ? 2 : ageH < 34 ? 3 : 4)
                              : 4;
        for (let s = 0; s < cutoff; s++) {
          const [to, h] = steps[s];
          if (to === "dispatched" && prepaid) {
            const p2 = await one(`SELECT status FROM payments WHERE payment_id=$1`, [pay.payment_id], c);
            if (p2.status !== "verified") break;
          }
          if (to === "dispatched") {
            const f = await one(`SELECT fulfillment_id FROM order_fulfillments WHERE order_id=$1`, [res.orderId], c);
            await q(`INSERT INTO fulfillment_attempts (fulfillment_id, attempt_no, started_at, ended_at, outcome, recorded_by) VALUES ($1,1,$2,$3,$4,$5)`,
              [f.fulfillment_id, addH(at, h), cutoff > 3 ? addH(at, 30) : null, cutoff > 3 ? "delivered" : "in_transit", staff.purchasing], c);
          }
          await setOrderStatus(c, purchReq, res.orderId, to, null, addH(at, h));
          if (to === "delivered") await q(`INSERT INTO invoices (order_id, invoice_number, issued_at) VALUES ($1,$2,$3)`, [res.orderId, `DR-${res.orderNumber}`, addH(at, h)], c);
        }
        if (cutoff === 4 && !prepaid) {
          // Collections: B2C COD verified ~1 day later; B2B paid within terms, with a few still outstanding.
          const daysOld = ageH / 24;
          const settleDays = ch === "B2B" ? between(5, 40) : 1;
          if (daysOld > settleDays + 1.5) await verify(addH(at, 30 + settleDays * 24));
        }
        await maybeComplete(c, finReq, res.orderId, addH(at, 30 + 24 * 45));
        // completion time should be the later of delivery/verification; fix the timestamp
        await q(`UPDATE order_status_history h SET created_at = GREATEST(
                   (SELECT created_at FROM order_status_history WHERE order_id=$1 AND to_status='delivered' LIMIT 1),
                   (SELECT confirmed_at FROM payments WHERE order_id=$1 AND status='verified' LIMIT 1))
                 WHERE order_id=$1 AND to_status='completed'`, [res.orderId], c);
        await q(`UPDATE sales_orders SET updated_at = (SELECT MAX(created_at) FROM order_status_history WHERE order_id=$1) WHERE order_id=$1`, [res.orderId], c);
      });
    }
  }
  // Notifications from history are noisy; keep only the latest 15 per user.
  await q(`DELETE FROM notifications n WHERE notification_id NOT IN (SELECT notification_id FROM (SELECT notification_id, row_number() OVER (PARTITION BY user_id ORDER BY created_at DESC, notification_id DESC) rn FROM notifications) x WHERE rn <= 15)`);
  await q(`UPDATE notifications SET is_read = true WHERE created_at < now() - interval '3 days'`);

  // Two pending cancellation requests for the Purchasing queue.
  for (const o of await q(`SELECT order_id, user_id FROM sales_orders WHERE status IN ('pending','confirmed') ORDER BY submitted_at DESC LIMIT 2`)) {
    await q(`INSERT INTO cancellation_requests (order_id, requested_by, reason) VALUES ($1,$2,$3)`, [o.order_id, o.user_id, pick(["I need to change the delivery address", "Ordered the wrong quantity"])]);
  }

  // Physical count: bring finished-product stock to realistic target levels (some below threshold).
  for (const p of PRODUCTS as any[]) {
    const cur = await one(`SELECT stock_quantity FROM finished_product_inventory WHERE variant_id=$1`, [p.variantId]);
    const delta = p.target - cur.stock_quantity;
    await q(`UPDATE finished_product_inventory SET stock_quantity=$2, updated_at=now() - interval '2 days' WHERE variant_id=$1`, [p.variantId, p.target]);
    await q(`INSERT INTO stock_movements (variant_id, movement_type, quantity_delta, reason, performed_by, created_at) VALUES ($1,'manual_adjustment',$2,'Physical count adjustment',$3, now() - interval '2 days')`,
      [p.variantId, delta, staff.purchasing]);
  }

  // A little audit history so the trail is not empty.
  for (const [actor, role, action, entity, key] of [
    [staff.superadmin, "SUPER_ADMIN", "auth.login", "users", staff.superadmin], [staff.superadmin, "SUPER_ADMIN", "settings.updated", "system_settings", "delivery_fee"],
    [staff.purchasing, "PURCHASING", "auth.login", "users", staff.purchasing], [staff.finance, "FINANCE", "auth.login", "users", staff.finance],
    [staff.marketing, "MARKETING", "auth.login", "users", staff.marketing], [staff.marketing, "MARKETING", "access.denied", "route", "/api/finance/payments"],
  ] as const) {
    await q(`INSERT INTO audit_logs (actor_user_id, acting_role_id, actor_type, action, entity_name, entity_key, outcome, ip_address, created_at)
             VALUES ($1,$2,'user',$3,$4,$5,$6,'10.0.0.5', now() - ($7 || ' hours')::interval)`,
      [actor, roleIds[role], action, entity, String(key), action === "access.denied" ? "denied" : "success", between(1, 40)]);
  }

  const counts = await one(`SELECT (SELECT COUNT(*) FROM sales_orders)::int AS orders, (SELECT COUNT(*) FROM users)::int AS users`);
  console.log(`Done: ${counts.orders} orders, ${counts.users} users (generated ${made}). Demo password for every account: ${DEMO_PASSWORD}`);
  await pool.end();
}

main().catch(async (e) => {
  console.error(e);
  await pool.end();
  process.exit(1);
});
