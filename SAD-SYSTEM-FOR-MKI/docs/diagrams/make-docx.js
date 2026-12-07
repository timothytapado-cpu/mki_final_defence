// Build the Word document with every diagram and the data dictionary.
// Usage: node make-docx.js out.docx   (run build.sh first so png/ and data-dictionary.json exist)
const fs = require('fs');
const path = require('path');
const {
  Document, Packer, Paragraph, TextRun, ImageRun, Table, TableRow, TableCell, WidthType, ShadingType,
  HeadingLevel, AlignmentType, PageOrientation, PageBreak, BorderStyle, TableOfContents, Footer, PageNumber,
} = require('docx');

const HERE = __dirname;
const PNG = (f) => path.join(HERE, 'png', f);
const dict = JSON.parse(fs.readFileSync(path.join(HERE, 'data-dictionary.json'), 'utf8'));
const FONT = 'Arial';

const PORTRAIT = { width: 12240, height: 15840, orientation: PageOrientation.PORTRAIT };
const LANDSCAPE = { width: 12240, height: 15840, orientation: PageOrientation.LANDSCAPE };
const MARGIN = { top: 1440, bottom: 1440, left: 1440, right: 1440 };

let fig = 0;
let tab = 0;

function pngSize(file) {
  const b = fs.readFileSync(file);
  return { w: b.readUInt32BE(16), h: b.readUInt32BE(20) };
}

function p(text, opts = {}) {
  return new Paragraph({ spacing: { after: 120 }, ...opts, children: [new TextRun({ text, font: FONT, size: 22, ...(opts.run || {}) })] });
}

function h1(text) { return new Paragraph({ heading: HeadingLevel.HEADING_1, children: [new TextRun(text)] }); }
function h2(text) { return new Paragraph({ heading: HeadingLevel.HEADING_2, children: [new TextRun(text)] }); }
function h3(text) { return new Paragraph({ heading: HeadingLevel.HEADING_3, children: [new TextRun(text)] }); }

// maxW/maxH in pixels at 96 dpi (6.5 in = 624 px)
function figure(file, caption, maxW = 624, maxH = 790) {
  const { w, h } = pngSize(PNG(file));
  const scale = Math.min(maxW / w, maxH / h);
  fig += 1;
  return [
    new Paragraph({
      alignment: AlignmentType.CENTER, spacing: { before: 120, after: 60 }, keepNext: true,
      children: [new ImageRun({ type: 'png', data: fs.readFileSync(PNG(file)), transformation: { width: Math.round(w * scale), height: Math.round(h * scale) } })],
    }),
    new Paragraph({
      alignment: AlignmentType.CENTER, spacing: { after: 240 },
      children: [new TextRun({ text: `Figure ${fig}. `, bold: true, font: FONT, size: 20 }), new TextRun({ text: caption, italics: true, font: FONT, size: 20 })],
    }),
  ];
}

function tableCaption(caption) {
  tab += 1;
  return new Paragraph({
    spacing: { before: 120, after: 60 }, keepNext: true,
    children: [new TextRun({ text: `Table ${tab}. `, bold: true, font: FONT, size: 20 }), new TextRun({ text: caption, italics: true, font: FONT, size: 20 })],
  });
}

const border = { style: BorderStyle.SINGLE, size: 4, color: '999999' };
const borders = { top: border, bottom: border, left: border, right: border };

function cell(text, width, { header = false, fill, bold = false, color } = {}) {
  return new TableCell({
    borders, width: { size: width, type: WidthType.DXA },
    shading: header ? { fill: '7A1F1F', type: ShadingType.CLEAR, color: 'auto' } : (fill ? { fill, type: ShadingType.CLEAR, color: 'auto' } : undefined),
    margins: { top: 40, bottom: 40, left: 80, right: 80 },
    children: [new Paragraph({ children: [new TextRun({ text: String(text ?? ''), font: FONT, size: header ? 17 : 16, bold: header || bold, color: header ? 'FFFFFF' : color })] })],
  });
}

function grid(headers, widths, rows, rowStyle = () => ({})) {
  const total = widths.reduce((a, b) => a + b, 0);
  return new Table({
    width: { size: total, type: WidthType.DXA }, columnWidths: widths,
    rows: [
      new TableRow({ tableHeader: true, children: headers.map((h, i) => cell(h, widths[i], { header: true })) }),
      ...rows.map((r, ri) => new TableRow({ cantSplit: true, children: r.map((v, i) => cell(v, widths[i], { fill: ri % 2 ? 'F7F7F7' : undefined, ...rowStyle(r, i) })) })),
    ],
  });
}

// ------------------------------------------------------------------ content
const intro = [
  new Paragraph({ heading: HeadingLevel.TITLE, children: [new TextRun('System Diagrams, ERD and Data Dictionary')] }),
  p('Web-Based Dual-Channel Ordering and Distribution Platform for Metro Kitchen Innovations Inc. (Top Tokyo Grocers)', { run: { bold: true, size: 24 } }),
  p('These diagrams describe the PHP 8 / MySQL system in the SAD-SYSTEM-FOR-MKI folder of the project repository. They were drawn from the actual schema (database/metro_kitchen_db.sql, 42 tables) and the service code (includes/services/*.php), including the December 2026 revisions: Purchasing may cancel an order with a reason, a delivery is attempted at most 3 times, prepaid orders whose payment was rejected and not resubmitted, or never received, are cancelled automatically after the 24-hour payment window (payments waiting for Finance are never auto-cancelled), rejected payments can be resubmitted, expired products are blocked at checkout, B2B pay-after-delivery orders are checked against the available credit (pay-now orders by GCash, Maya or bank transfer never use credit; B2B partners may use all three as well as cash or cheque after delivery), sign-in locks after 5 failed attempts (the Super Admin can unlock it), sessions expire after the configured hours, a payment reference cannot be reused on another payment, a B2B due date is counted from delivery, the B2C delivery fee is PHP 49 (free from PHP 999), and the payment QR code opens a simulated e-wallet screen whose reference is filled in automatically and confirms the gateway transaction (Finance still verifies).'),
  p('Notation: data flow diagrams use Gane-Sarson symbols (numbered rounded process boxes, shaded external entity boxes, open-ended data stores with a D-number). The ERD uses crow\'s foot notation. Use case, state and sequence diagrams follow UML 2. The editable sources and the script that regenerates every figure are in docs/diagrams/ in the repository.'),
  new TableOfContents('Contents', { hyperlink: true, headingStyleRange: '1-2' }),
  new Paragraph({ children: [new PageBreak()] }),
];

const architecture = [
  h1('1. System Architecture'),
  p('The system is a layered PHP application served by Apache on XAMPP. Pages only read the request, check the role and permission, call service functions and render HTML; they contain no SQL. Business rules live in includes/services/, and config/database.php is the only place that talks to MySQL. Uploaded files are kept in storage/, which Apache never serves directly.'),
  ...figure('12-architecture.png', 'System architecture of the MKI platform (PHP 8, MySQL, XAMPP)'),
  new Paragraph({ children: [new PageBreak()] }),
];

const dfd = [
  h1('2. Context Diagram'),
  p('The context diagram shows the whole platform as a single process (0) and the seven external entities that exchange data with it: the two customer channels, the four MKI departments and the payment providers that confirm e-wallet and bank payments through a signed webhook.'),
  ...figure('01-context-diagram.png', 'Context diagram of the MKI Dual-Channel Ordering and Distribution Platform'),
  new Paragraph({ children: [new PageBreak()] }),
  h1('3. Data Flow Diagrams'),
  p('The symbols used in the data flow diagrams are shown below. A dashed flow only reads from a data store; a solid flow writes to it or carries data between a process and an entity.'),
  ...figure('00-dfd-legend.png', 'DFD legend (Gane-Sarson notation)', 420, 120),
  p('The data stores group the 42 database tables as follows.'),
  tableCaption('Data stores and the tables they contain'),
  grid(['Store', 'Name', 'Tables'], [900, 2600, 5860], [
    ['D1', 'Users & Access', 'users, roles, permissions, role_permissions, user_permissions'],
    ['D2', 'Customer & Business Profiles', 'customer_profiles, customer_addresses, business_profiles, business_applications, business_documents, business_payment_terms'],
    ['D3', 'Catalog', 'items, item_variants, item_selling_units, catalog_offers, item_categories, units_of_measure, variant_attributes, variant_attribute_values, item_variant_attribute_values'],
    ['D4', 'Inventory', 'finished_product_inventory (stock in pieces, one stock shared by B2C and B2B; a B2B case takes base_quantity pieces), stock_movements'],
    ['D5', 'Carts', 'carts, cart_items'],
    ['D6', 'Sales Orders', 'sales_orders, sales_order_items, order_status_history, cancellation_requests'],
    ['D7', 'Fulfillment', 'order_fulfillments, fulfillment_attempts'],
    ['D8', 'Payments', 'payments, payment_methods, payment_status_history, gateway_transactions, gateway_events, wallet_simulations, receipts, invoices, refunds'],
    ['D9', 'Audit Log', 'audit_logs'],
    ['D10', 'Notifications', 'notifications'],
    ['D11', 'System Settings', 'system_settings'],
  ]),
  new Paragraph({ children: [new PageBreak()] }),
  h2('3.1 DFD Level 0'),
  p('Level 0 breaks the platform into six major processes. External entities are on the left, processes in the middle and data stores on the right.'),
  ...figure('02-dfd-level-0.png', 'DFD Level 0'),
  new Paragraph({ children: [new PageBreak()] }),
  h2('3.2 DFD Level 1: Process 3.0 Process Orders and Fulfillment'),
  p('Process 3.0 covers the order from cart to completion. Cancellation (3.5) is reached in four ways: a customer request approved by Purchasing, a direct cancellation by Purchasing with a reason, the third failed delivery attempt, and the automatic cancellation of a prepaid order whose payment was rejected and not resubmitted, or never received, within the 24-hour payment window. A payment still waiting for Finance is never auto-cancelled. Every cancellation restores stock and voids the payment or records a refund.'),
  ...figure('03-dfd-level-1-orders.png', 'DFD Level 1 of Process 3.0 Process Orders and Fulfillment'),
  new Paragraph({ children: [new PageBreak()] }),
  h2('3.3 DFD Level 1: Process 4.0 Manage Payments and Receivables'),
  p('Process 4.0 records what the customer submits, receives provider confirmations, and lets Finance verify, reject or void payments. A provider confirmation never verifies a payment by itself; Finance always does. Process 4.5 produces the receivables aging and supplies the credit check used at checkout.'),
  ...figure('04-dfd-level-1-payments.png', 'DFD Level 1 of Process 4.0 Manage Payments and Receivables'),
  new Paragraph({ children: [new PageBreak()] }),
  h2('3.4 DFD Level 2: Process 3.2 Place Order (Checkout)'),
  p('Checkout runs as one database transaction. Any failed check (red dotted flows) rolls back the whole order, so no order, stock deduction or payment is saved.'),
  ...figure('05-dfd-level-2-checkout.png', 'DFD Level 2 of Process 3.2 Place Order (Checkout)'),
];

const modules = ['Access', 'Business', 'Catalog', 'Inventory', 'Orders', 'Finance', 'Governance'];
const erdLandscape = [
  h1('4. Entity Relationship Diagram'),
  p('The database has 42 tables in seven modules. The overview shows every table with its primary and foreign keys. For readability it leaves out the foreign keys that only record which staff member performed an action (recorded_by, reviewed_by, changed_by and similar, all referencing users); the module diagrams that follow show every column and every relationship.'),
  ...figure('06-erd-overview.png', 'ERD overview: all 42 tables by module (keys only)', 864, 520),
];
const erdModules = [];
modules.forEach((m, i) => {
  erdModules.push(h2(`4.${i + 1} ${m} module`));
  const tables = dict.filter((t) => t.module === m).map((t) => t.table).join(', ');
  erdModules.push(p(`Tables: ${tables}. Grey dashed boxes are tables from other modules that this module references.`, { keepNext: true }));
  erdModules.push(...figure(`07-erd-${i + 1}-${m.toLowerCase()}.png`, `ERD of the ${m} module`, 624, 700));
});
erdModules.push(p('Relationship symbols: a crow\'s foot marks the "many" side, a bar marks "one", and a circle marks an optional (nullable) side. Columns shown in red with * (business_profiles.credit_limit) are added by the December 2026 revision.', { run: { size: 20 } }));

const dd = [new Paragraph({ children: [new PageBreak()] }), h1('5. Data Dictionary'),
  p('Key: PK = primary key, FK = foreign key, UQ = unique. Null = Yes means the column may be empty. All tables use the InnoDB engine and utf8mb4 encoding. Columns marked * are added by the December 2026 revision.')];
modules.forEach((m, i) => {
  dd.push(h2(`5.${i + 1} ${m} module`));
  dict.filter((t) => t.module === m).forEach((t) => {
    dd.push(h3(t.table));
    dd.push(p(t.description));
    dd.push(tableCaption(`Data dictionary of ${t.table}`));
    dd.push(grid(['Column', 'Data type', 'Null', 'Key', 'Default', 'Description'], [1750, 1300, 560, 760, 1100, 3890],
      t.columns.map((c) => [c.name + (c.revision ? ' *' : ''), c.type, c.null, c.key, c.default, c.description]),
      (r) => (r[0].endsWith(' *') ? { color: 'B22222' } : {})));
  });
});

const transitions = [
  ['(new)', 'pending', 'B2C customer / B2B partner', 'Checkout passes all checks; stock deducted.'],
  ['pending', 'confirmed', 'Purchasing', '-'],
  ['confirmed', 'preparing', 'Purchasing', '-'],
  ['preparing', 'dispatched', 'Purchasing', 'Prepaid orders only after Finance verifies the payment. Opens delivery attempt n.'],
  ['dispatched', 'delivered', 'Purchasing', 'Closes the attempt as delivered; issues the invoice (DR-...); sets the B2B due date (delivery date + term days).'],
  ['dispatched', 'failed_delivery', 'Purchasing', 'Failure reason required.'],
  ['failed_delivery', 'dispatched', 'Purchasing', 'Retry, only while fewer than 3 attempts were made.'],
  ['delivered', 'completed', 'System (Finance action)', 'Automatic when the payment is verified.'],
  ['completed', 'delivered', 'Finance', 'Payment voided with a reason of at least 10 characters; a new payment is opened.'],
  ['pending, confirmed', 'cancelled', 'Purchasing', 'Direct cancellation with a reason, or approval of a customer request.'],
  ['preparing', 'cancelled', 'Purchasing / System', 'Cancellation with a reason, approval of a customer request, or automatic when the payment window expires.'],
  ['failed_delivery', 'cancelled', 'Purchasing / System', 'Cancellation with a reason, or automatic after the 3rd failed attempt.'],
  ['pending, confirmed, preparing', 'cancelled', 'System', 'Prepaid payment rejected and not resubmitted, or never received, within the 24-hour payment window (not while it waits for Finance).'],
];

const uml = [
  new Paragraph({ children: [new PageBreak()] }),
  h1('6. Use Case Diagrams'),
  p('The use cases are split into two diagrams for readability: what customers, partners and the payment provider do, and what the four MKI departments do. Every user signs in through the same login page.'),
  ...figure('08-use-case-customers.png', 'Use case diagram: B2C customer, B2B partner and payment provider'),
  new Paragraph({ children: [new PageBreak()] }),
  ...figure('08-use-case-staff.png', 'Use case diagram: Super Admin, Purchasing, Finance and Marketing', 624, 800),
  new Paragraph({ children: [new PageBreak()] }),
  h1('7. State Diagrams'),
  h2('7.1 Order status'),
  p('The order status is stored in sales_orders.status and every change is written to order_status_history with the user and the reason.'),
  ...figure('09-order-state.png', 'State diagram of an order (sales_orders.status)'),
  tableCaption('Order status transitions'),
  grid(['From', 'To', 'Done by', 'Condition / effect'], [1700, 1500, 1900, 4260], transitions),
  new Paragraph({ children: [new PageBreak()] }),
  h2('7.2 Payment status'),
  p('A payment row is never edited back to an earlier state. When a payment is rejected or voided the row is kept for the audit trail and a new payment row is created. A B2B partner pays an outstanding balance (GCash, Maya, bank transfer or cheque; GCash and Maya use the same QR wallet screen) from Outstanding Balances: an awaiting payment moves to pending verification, and a rejected one gets a new pending row.'),
  ...figure('10-payment-state.png', 'State diagram of a payment (payments.status)', 560, 600),
  new Paragraph({ children: [new PageBreak()] }),
  h1('8. Checkout Sequence Diagram'),
  p('The sequence follows modules/b2c/checkout.php and modules/b2b/checkout.php into checkout() and place_order() in includes/services/orders.php. The whole sequence runs inside one database transaction.'),
  ...figure('11-checkout-sequence.png', 'Sequence diagram of checkout (place order)', 624, 820),
];

const styles = {
  default: { document: { run: { font: FONT, size: 22 } } },
  paragraphStyles: [
    { id: 'Title', name: 'Title', basedOn: 'Normal', run: { font: FONT, size: 40, bold: true, color: '7A1F1F' }, paragraph: { spacing: { before: 0, after: 200 }, keepNext: true } },
    { id: 'Heading1', name: 'Heading 1', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: FONT, size: 32, bold: true, color: '7A1F1F' }, paragraph: { spacing: { before: 240, after: 160 }, keepNext: true, outlineLevel: 0 } },
    { id: 'Heading2', name: 'Heading 2', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: FONT, size: 26, bold: true, color: '333333' }, paragraph: { spacing: { before: 200, after: 120 }, keepNext: true, outlineLevel: 1 } },
    { id: 'Heading3', name: 'Heading 3', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: 'Consolas', size: 22, bold: true, color: '1F3B70' }, paragraph: { spacing: { before: 200, after: 60 }, keepNext: true, outlineLevel: 2 } },
  ],
};

const footer = new Footer({ children: [new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ children: [PageNumber.CURRENT], font: FONT, size: 18 })] })] });
const section = (children, size) => ({ properties: { page: { size, margin: MARGIN } }, footers: { default: footer }, children });

const doc = new Document({
  creator: 'MKI capstone team', title: 'MKI System Diagrams, ERD and Data Dictionary', styles, features: { updateFields: true },
  sections: [
    section([...intro, ...architecture, ...dfd], PORTRAIT),
    section(erdLandscape, LANDSCAPE),
    section([...erdModules, ...dd, ...uml], PORTRAIT),
  ],
});

Packer.toBuffer(doc).then((buf) => {
  const out = process.argv[2] || 'MKI-System-Diagrams-and-ERD.docx';
  fs.writeFileSync(out, buf);
  console.log('wrote', out, fig, 'figures', tab, 'tables');
});
