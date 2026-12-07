"""Context diagram and DFD Levels 0, 1 and 2 (Gane-Sarson notation) for the MKI PHP/MySQL system.

Writes Graphviz sources to src/*.dot. build.py renders them.
Processes = rounded boxes with a number band, external entities = shaded squares,
data stores = open-ended boxes with a D-number.
"""
from pathlib import Path

SRC = Path(__file__).parent / "src"

FONT = "Helvetica"

ENTITIES = {
    "b2c": "B2C Customer\n(Top Tokyo Grocers)",
    "b2b": "B2B Partner",
    "admin": "Super Admin",
    "purch": "Purchasing",
    "fin": "Finance",
    "mkt": "Marketing",
    "gw": "Payment Provider\n(GCash / Maya / InstaPay)",
}

STORES = {
    "D1": ("Users & Access", "users, roles, permissions,\nrole_permissions, user_permissions"),
    "D2": ("Customer & Business Profiles", "customer_profiles, customer_addresses, business_profiles,\nbusiness_applications, business_documents, business_payment_terms"),
    "D3": ("Catalog", "items, item_variants, item_selling_units,\ncatalog_offers, item_categories, units_of_measure"),
    "D4": ("Inventory", "finished_product_inventory (pieces,\none stock for B2C and B2B), stock_movements"),
    "D5": ("Carts", "carts, cart_items"),
    "D6": ("Sales Orders", "sales_orders, sales_order_items,\norder_status_history, cancellation_requests"),
    "D7": ("Fulfillment", "order_fulfillments, fulfillment_attempts"),
    "D8": ("Payments", "payments, payment_methods, payment_status_history,\ngateway_transactions, gateway_events,\nwallet_simulations, receipts, invoices, refunds"),
    "D9": ("Audit Log", "audit_logs"),
    "D10": ("Notifications", "notifications"),
    "D11": ("System Settings", "system_settings"),
}


def esc(s: str) -> str:
    return s.replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;").replace("\n", "<BR/>")


def header(name: str, rankdir: str = "LR", extra: str = "") -> list[str]:
    return [
        f"digraph {name} {{",
        f'  graph [rankdir={rankdir}, fontname="{FONT}", nodesep=0.45, ranksep=1.1, splines=true, pad=0.3, {extra}];',
        f'  node [fontname="{FONT}", fontsize=11];',
        f'  edge [fontname="{FONT}", fontsize=9, color="#333333", arrowsize=0.7];',
    ]


def entity(nid: str, label: str | None = None) -> str:
    label = label or ENTITIES[nid]
    return f'  {nid} [shape=box, style="filled", fillcolor="#E8EEF7", color="#1F3B70", penwidth=1.6, margin="0.2,0.15", label="{label}"];'


def process(nid: str, number: str, label: str, wide: int = 150) -> str:
    html = (
        f'<<TABLE BORDER="1" CELLBORDER="0" CELLSPACING="0" CELLPADDING="5" STYLE="ROUNDED" COLOR="#7A1F1F" BGCOLOR="#FFF7F5">'
        f'<TR><TD BGCOLOR="#B22222"><FONT COLOR="white"><B>{esc(number)}</B></FONT></TD></TR>'
        f'<HR/><TR><TD WIDTH="{wide}">{esc(label)}</TD></TR></TABLE>>'
    )
    return f"  {nid} [shape=plain, label={html}];"


def store(nid: str, show_tables: bool = False) -> str:
    title, tables = STORES[nid]
    body = esc(title)
    if show_tables:
        body += f'<BR/><FONT POINT-SIZE="8" COLOR="#555555">{esc(tables)}</FONT>'
    html = (
        f'<<TABLE BORDER="0" CELLBORDER="1" CELLSPACING="0" CELLPADDING="4" COLOR="#2E5E2E" BGCOLOR="#F2F8F0" SIDES="TB">'
        f'<TR><TD SIDES="TBR" BGCOLOR="#DCEBD7"><B>{nid}</B></TD><TD SIDES="TB" ALIGN="LEFT">{body}</TD></TR></TABLE>>'
    )
    return f'  {nid} [shape=plain, label={html}];'


# Column of each node for the current diagram: 0 = external entities, 1 = processes, 2 = data stores.
# Flows that run right-to-left are written reversed with dir=back so Graphviz keeps the columns.
RANK: dict[str, int] = {}


def col(n: str) -> int:
    if n in RANK:
        return RANK[n]
    if n.startswith("D") and n[1:].isdigit():
        return 2
    if n.startswith("p") or len(n) == 1:
        return 1
    return 0


def flow(a: str, b: str, label: str, **kw) -> str:
    attrs = [f'label="{label}"'] + [f"{k}={v}" for k, v in kw.items()]
    if RANK is not None and USE_COLUMNS[0]:
        ca, cb = col(a), col(b)
        if ca > cb:
            return f"  {b} -> {a} [{', '.join(attrs + ['dir=back'])}];"
        if ca == cb:
            attrs.append("constraint=false")
    return f"  {a} -> {b} [{', '.join(attrs)}];"


USE_COLUMNS = [False]


def stack(ids: list[str]) -> str:
    """Keep processes in one column, top to bottom in numeric order."""
    return "  { rank=same; " + " -> ".join(ids) + " [style=invis]; }"


def write(name: str, lines: list[str]) -> None:
    SRC.mkdir(parents=True, exist_ok=True)
    (SRC / f"{name}.dot").write_text("\n".join(lines + ["}"]) + "\n", encoding="utf-8")


# ---------------------------------------------------------------- Context diagram
def context() -> None:
    USE_COLUMNS[0] = False
    L = header("context", "LR", 'ranksep=2.2, nodesep=0.6')
    L.append(process("p0", "0", "Metro Kitchen Innovations\nDual-Channel Ordering and\nDistribution Platform", 210))
    for e in ["b2c", "b2b", "gw"]:
        L.append(entity(e))
    for e in ["admin", "purch", "fin", "mkt"]:
        L.append(entity(e))
    L.append("  { rank=same; b2c; b2b; gw; }")
    L.append("  { rank=same; admin; purch; fin; mkt; }")
    # customers on the left -> p0 -> staff on the right
    L += [
        flow("b2c", "p0", "registration details, login credentials,\ncart items, checkout details,\npayment reference and proof,\ncancellation request"),
        flow("b2b", "p0", "business application and documents,\npurchase orders, payment reference and proof,\ncancellation request"),
        flow("gw", "p0", "signed payment confirmation\n(webhook)"),
    ]
    # outbound flows to customers (drawn from p0 back to the left using constraint=false)
    L += [
        f'  b2c -> p0 [label="retail catalog and prices,\\norder confirmation and status,\\nofficial receipt, notifications", dir=back];',
        f'  b2b -> p0 [label="application decision and payment terms,\\nwholesale catalog, order status,\\ninvoice, receipt, balances due", dir=back];',
    ]
    L += [
        flow("p0", "admin", "pending B2B applications,\naudit trail, oversight dashboard"),
        flow("p0", "admin", "application decisions, user and role\nchanges, permissions, system settings", dir="back"),
        flow("p0", "purch", "order queue, cancellation requests,\nout-of-stock, low-stock and expiring alerts,\ndelivery and funnel charts"),
        flow("p0", "purch", "order status updates, cancellation decisions,\nstock adjustments, expiry dates,\ncatalog prices, delivery outcomes", dir="back"),
        flow("p0", "fin", "payment verification queue,\nreceivables aging, collection reports"),
        flow("p0", "fin", "payment verification or rejection,\nvoids with reason, refund completion,\npayment method settings", dir="back"),
        flow("p0", "mkt", "aggregated sales, channel,\nproduct and customer analytics"),
        flow("p0", "mkt", "report period and filters", dir="back"),
    ]
    write("01-context-diagram", [l for l in L if l])


# ---------------------------------------------------------------- Level 0
def level0() -> None:
    USE_COLUMNS[0] = True
    L = header("dfd0", "LR", 'ranksep=1.6, nodesep=0.35, newrank=true')
    procs = [
        ("p1", "1.0", "Manage Accounts\nand Access"),
        ("p2", "2.0", "Manage Catalog\nand Inventory"),
        ("p3", "3.0", "Process Orders\nand Fulfillment"),
        ("p4", "4.0", "Manage Payments\nand Receivables"),
        ("p5", "5.0", "Generate Reports\nand Analytics"),
        ("p6", "6.0", "Administer Settings,\nAudit and Notifications"),
    ]
    for p in procs:
        L.append(process(*p))
    L.append(stack([p[0] for p in procs]))
    for e in ENTITIES:
        L.append(entity(e))
    for d in STORES:
        L.append(store(d))
    L += [
        # 1.0 accounts
        flow("b2c", "p1", "registration, credentials"),
        flow("b2b", "p1", "business application,\ndocuments, credentials"),
        flow("admin", "p1", "application decision,\nroles, permissions"),
        flow("p1", "D1", "user account,\npermission overrides"),
        flow("p1", "D2", "profile, application,\npayment terms, credit limit"),
        flow("D1", "p1", "account, failed-login count", style="dashed"),
        # 2.0 catalog / inventory
        flow("purch", "p2", "new products, photos, prices,\nstock adjustments, expiry dates"),
        flow("p2", "D3", "items, variants, selling\nunits, catalog offers"),
        flow("p2", "D4", "opening stock, adjustments,\nmovements"),
        flow("p2", "purch", "out-of-stock, low-stock\nand expiring items"),
        # 3.0 orders
        flow("b2c", "p3", "cart items, checkout,\ncancellation request"),
        flow("b2b", "p3", "purchase order,\ncancellation request"),
        flow("purch", "p3", "status updates, delivery\noutcomes, cancellations"),
        flow("D3", "p3", "offers, prices", style="dashed"),
        flow("p3", "D4", "deduct / restore stock"),
        flow("p3", "D5", "cart lines"),
        flow("p3", "D6", "order, items, status history"),
        flow("p3", "D7", "fulfillment, attempts"),
        flow("D2", "p3", "addresses, terms,\ncredit limit", style="dashed"),
        flow("p3", "p4", "", xlabel="\"payment due\\nrecord\""),
        flow("p3", "b2c", "order status"),
        flow("p3", "b2b", "order status, invoice"),
        # 4.0 payments
        flow("b2c", "p4", "reference, proof"),
        flow("b2b", "p4", "reference, proof"),
        flow("gw", "p4", "signed confirmation"),
        flow("fin", "p4", "verify, reject, void,\nrefund"),
        flow("p4", "D8", "payment status, receipt,\nrefund"),
        flow("p4", "p3", "payment verified\n(complete order)"),
        flow("p4", "fin", "verification queue,\nreceivables aging"),
        flow("p4", "b2c", "official receipt"),
        flow("p4", "b2b", "receipt, balance due"),
        # 5.0 reports
        flow("D6", "p5", "orders", style="dashed"),
        flow("D8", "p5", "collections", style="dashed"),
        flow("D4", "p5", "stock", style="dashed"),
        flow("mkt", "p5", "period, filters"),
        flow("p5", "mkt", "aggregated analytics"),
        flow("p5", "fin", "collection reports"),
        flow("p5", "purch", "delivery rate,\nstatus funnel"),
        # 6.0 admin
        flow("admin", "p6", "settings"),
        flow("p6", "D11", "VAT, delivery fee, security,\npayment accounts"),
        flow("D9", "p6", "audit entries", style="dashed"),
        flow("p6", "admin", "audit trail,\noversight"),
        flow("p6", "D10", "notifications"),
        flow("p1", "D9", "audit events"),
    ]
    write("02-dfd-level-0", L)


# ---------------------------------------------------------------- Level 1: 3.0 Orders
def level1_orders() -> None:
    USE_COLUMNS[0] = True
    L = header("dfd1_orders", "LR", 'ranksep=1.3, nodesep=0.35')
    procs = [
        ("p31", "3.1", "Manage Cart"),
        ("p32", "3.2", "Place Order\n(Checkout)"),
        ("p33", "3.3", "Confirm and\nPrepare Order"),
        ("p34", "3.4", "Dispatch and Record\nDelivery Attempt"),
        ("p35", "3.5", "Cancel Order and\nRestore Stock"),
        ("p36", "3.6", "Complete Order"),
    ]
    for p in procs:
        L.append(process(*p))
    L.append(stack([p[0] for p in procs]))
    L.append(entity("cust", "B2C Customer /\nB2B Partner"))
    L.append(entity("purch"))
    L.append(process("p4", "4.0", "Manage Payments\nand Receivables"))
    for d in ["D2", "D3", "D4", "D5", "D6", "D7", "D8", "D10", "D11"]:
        L.append(store(d))
    L += [
        flow("cust", "p31", "product, quantity"),
        flow("D3", "p31", "channel offer, min qty", style="dashed"),
        flow("p31", "D5", "cart lines"),
        flow("cust", "p32", "address, payment method,\nreference, proof"),
        flow("D5", "p32", "cart lines", style="dashed"),
        flow("D3", "p32", "price snapshot", style="dashed"),
        flow("D2", "p32", "terms, credit limit", style="dashed"),
        flow("D11", "p32", "VAT rate, delivery fee", style="dashed"),
        flow("p32", "D4", "stock deduction"),
        flow("p32", "D6", "pending order"),
        flow("p32", "D7", "fulfillment record"),
        flow("p32", "p4", "payment record\n(pending / awaiting)"),
        flow("p32", "cust", "payment QR code (signed\nwallet link), order number, total"),
        flow("purch", "p33", "confirm, prepare"),
        flow("p33", "D6", "status: confirmed,\npreparing"),
        flow("purch", "p34", "dispatch, delivered,\nfailed + reason"),
        flow("D8", "p34", "prepaid payment\nverified?", style="dashed"),
        flow("p34", "D7", "attempt no., outcome"),
        flow("p34", "D6", "status: dispatched, delivered,\nfailed_delivery; B2B due date"),
        flow("p34", "p35", "3rd failed attempt"),
        flow("p34", "p36", "delivered"),
        flow("cust", "p35", "cancellation request"),
        flow("purch", "p35", "approve / decline,\ncancel with reason"),
        flow("p4", "p35", "prepaid payment rejected and not\nresubmitted, or never received,\nwithin 24 h"),
        flow("p35", "D6", "status: cancelled"),
        flow("p35", "D4", "stock restore movement"),
        flow("p35", "D8", "void payment /\npending refund"),
        flow("p4", "p36", "payment verified"),
        flow("p36", "D6", "status: completed"),
        flow("p35", "D10", "cancellation notice"),
        flow("p34", "D10", "status notice"),
        flow("D10", "cust", "notifications"),
    ]
    write("03-dfd-level-1-orders", L)


# ---------------------------------------------------------------- Level 1: 4.0 Payments
def level1_payments() -> None:
    USE_COLUMNS[0] = True
    L = header("dfd1_payments", "LR", 'ranksep=1.3, nodesep=0.4')
    procs = [
        ("p41", "4.1", "Record Payment\nSubmission"),
        ("p42", "4.2", "Simulate E-wallet Pay\nand Confirm Gateway"),
        ("p43", "4.3", "Verify or Reject\nPayment"),
        ("p44", "4.4", "Void Payment and\nComplete Refund"),
        ("p45", "4.5", "Track Receivables\nand B2B Credit"),
    ]
    for p in procs:
        L.append(process(*p))
    L.append(stack([p[0] for p in procs]))
    L.append(entity("cust", "B2C Customer /\nB2B Partner"))
    L.append(entity("gw"))
    L.append(entity("fin"))
    L.append(process("p3", "3.0", "Process Orders\nand Fulfillment"))
    for d in ["D2", "D6", "D8", "D9", "D10"]:
        L.append(store(d))
    L += [
        flow("p3", "p41", "new order total, method"),
        flow("cust", "p41", "reference no., proof (new,\nresubmitted, or B2B balance\npayment; must not be reused)"),
        flow("p41", "D8", "payment: pending / awaiting,\ngateway transaction"),
        flow("cust", "p42", "QR scan: Pay tapped on\nsimulated wallet (pay.php)"),
        flow("p42", "cust", "wallet reference\n(checkout polls every 3 s)"),
        flow("gw", "p42", "signed webhook event"),
        flow("p42", "D8", "wallet simulation, gateway event,\nprovider status succeeded"),
        flow("fin", "p43", "amount received,\nreference, decision"),
        flow("D8", "p43", "pending payment, proof", style="dashed"),
        flow("D6", "p43", "order status", style="dashed"),
        flow("p43", "D8", "verified + receipt /\nrejected + reason"),
        flow("p43", "p3", "payment verified"),
        flow("p43", "D10", "receipt ready /\nresubmit request"),
        flow("fin", "p44", "void reason (10+ chars),\nrefund completion"),
        flow("p44", "D8", "voided payment, voided receipt,\nreopened balance, refund"),
        flow("p44", "D9", "reversal audit entry"),
        flow("D6", "p45", "delivered B2B orders,\ndue dates (delivery + terms)", style="dashed"),
        flow("D8", "p45", "open balances", style="dashed"),
        flow("D2", "p45", "credit limit, terms", style="dashed"),
        flow("p45", "fin", "receivables aging\n(current, 1-30, 31-60, 60+)"),
        flow("p45", "p3", "credit check result"),
        flow("D10", "cust", "payment notifications"),
    ]
    write("04-dfd-level-1-payments", L)


# ---------------------------------------------------------------- Level 2: 3.2 Place Order
def level2_checkout() -> None:
    USE_COLUMNS[0] = True
    L = header("dfd2_checkout", "LR", 'ranksep=1.2, nodesep=0.35')
    procs = [
        ("a", "3.2.1", "Validate Cart Lines\n(channel, active, min qty,\nnot expired)"),
        ("b", "3.2.2", "Validate Payment Method\nand Reference (not\nused on another payment)"),
        ("c", "3.2.3", "Check B2B Available\nCredit and Payment Terms"),
        ("d", "3.2.4", "Create Order with\nPrice and VAT Snapshot"),
        ("e", "3.2.5", "Deduct Stock and\nRecord Movement"),
        ("f", "3.2.6", "Create Fulfillment and\nPayment Records"),
        ("g", "3.2.7", "Clear Cart, Notify\nand Audit"),
    ]
    for p in procs:
        L.append(process(*p, wide=165))
    L.append(stack([p[0] for p in procs]))
    L.append(entity("cust", "B2C Customer /\nB2B Partner"))
    for d in ["D2", "D3", "D4", "D5", "D6", "D7", "D8", "D9", "D10", "D11"]:
        L.append(store(d))
    L += [
        flow("cust", "a", "checkout request"),
        flow("D5", "a", "cart lines", style="dashed"),
        flow("D3", "a", "offer, channel, min qty", style="dashed"),
        flow("D4", "a", "expiration date", style="dashed"),
        flow("a", "b", "valid lines"),
        flow("D8", "b", "active payment methods,\nreferences already used", style="dashed"),
        flow("b", "cust", "error: reference missing\nor already used", style="dotted", color='"#B22222"', fontcolor='"#B22222"'),
        flow("b", "c", "payment policy\n(prepaid / cod / post_delivery)"),
        flow("D2", "c", "active terms,\ncredit limit", style="dashed"),
        flow("D6", "c", "unverified pay-later and\noverdue B2B orders", style="dashed"),
        flow("c", "d", "approved order (B2C and pay-now\nGCash / Maya / bank orders\nskip the limit check)"),
        flow("D11", "d", "VAT rate, delivery fee,\nfree-delivery threshold", style="dashed"),
        flow("D11", "b", "payment accounts\n(wallet screen)", style="dashed"),
        flow("d", "D6", "sales order + item snapshots,\nstatus history"),
        flow("d", "e", "order items"),
        flow("D4", "e", "locked stock row", style="dashed"),
        flow("e", "D4", "stock - qty,\norder_deduction"),
        flow("e", "f", "order id, total"),
        flow("f", "D7", "order fulfillment"),
        flow("f", "D8", "payment, gateway\ntransaction"),
        flow("f", "g", "order number"),
        flow("g", "D5", "delete cart items"),
        flow("g", "D10", "order received"),
        flow("g", "D9", "order.submitted"),
        flow("g", "cust", "order number, total,\nnext steps"),
        flow("a", "cust", "error: expired, inactive,\nbelow minimum, other channel", style="dotted", color='"#B22222"', fontcolor='"#B22222"'),
        flow("c", "cust", "error: pay-later order above\navailable credit, or overdue", style="dotted", color='"#B22222"', fontcolor='"#B22222"'),
        flow("e", "cust", "error: not enough stock", style="dotted", color='"#B22222"', fontcolor='"#B22222"'),
    ]
    write("05-dfd-level-2-checkout", L)


def legend() -> None:
    L = header("legend", "LR", 'ranksep=0.4')
    L.append(entity("e", "External entity"))
    L.append(process("p", "n.n", "Process"))
    STORES["Dn"] = ("Data store", "")
    L.append(store("Dn"))
    L.append('  x [shape=point, width=0.01]; y [shape=point, width=0.01];')
    L.append('  x -> y [label="data flow  (dashed = read only)"];')
    L.append("  e -> p -> Dn [style=invis];")
    write("00-dfd-legend", L)
    del STORES["Dn"]


if __name__ == "__main__":
    context()
    level0()
    level1_orders()
    level1_payments()
    level2_checkout()
    legend()
