"""ERD (crow's foot) and data dictionary generated from database/metro_kitchen_db.sql.

Writes:
  src/06-erd-overview.dot          all 42 tables, keys only, grouped by module
  src/07-erd-<module>.dot          one detailed ERD per module (all columns)
  data-dictionary.json             tables, columns, types, keys, descriptions (used by build.py)
  data-dictionary.md               the same, as Markdown tables
"""
import json
import re
from pathlib import Path

HERE = Path(__file__).parent
SQL = HERE.parent.parent / "database" / "metro_kitchen_db.sql"
SRC = HERE / "src"
FONT = "Helvetica"

# Columns added by the December 2026 revision; marked with * in the ERD and data dictionary.
REVISED = {"business_profiles.credit_limit"}

MODULE_ORDER = ["Access", "Business", "Catalog", "Inventory", "Orders", "Finance", "Governance"]
MODULE_COLOR = {
    "Access": "#EAF1FB", "Business": "#EEF7EC", "Catalog": "#FFF6E5", "Inventory": "#F3EEFA",
    "Orders": "#FDEDEC", "Finance": "#E9F6F6", "Governance": "#F2F2F2",
}

TABLE_DESC = {
    "roles": "The six system roles (Super Admin, Purchasing, Finance, Marketing, B2C Customer, B2B Partner).",
    "permissions": "Every permission code the system checks (e.g. orders.process, payments.verify).",
    "users": "One sign-in account per person, for every role.",
    "role_permissions": "Permissions granted to each role.",
    "user_permissions": "Per-user allow/deny overrides on top of the role grants.",
    "customer_profiles": "Name and phone of a B2C customer.",
    "customer_addresses": "Saved delivery addresses of a customer or partner.",
    "business_profiles": "Company details of a B2B partner.",
    "business_applications": "B2B registration applications reviewed by the Super Admin (resubmissions get a new application_no).",
    "business_documents": "Files uploaded with a B2B application (permit, BIR, DTI/SEC, ID).",
    "business_payment_terms": "Credit terms (days after delivery) granted to a B2B partner.",
    "item_categories": "Product categories shown in the shop.",
    "units_of_measure": "Units used for stock and selling (piece, pack, kg, box).",
    "items": "Products sold in the shop (all finished products).",
    "item_variants": "Sellable variants (SKU) of an item.",
    "variant_attributes": "Attribute names that distinguish variants (e.g. Size, Flavor).",
    "variant_attribute_values": "Allowed values of each variant attribute.",
    "item_variant_attribute_values": "Attribute values assigned to each variant.",
    "item_selling_units": "Units a variant is sold in and how many base units each contains.",
    "catalog_offers": "Price of a selling unit per channel. B2B and B2C never share an offer.",
    "finished_product_inventory": "Stock of finished products in pieces: ONE stock shared by B2C and B2B (a B2B case offer takes base_quantity pieces from it); a trigger only accepts finished products.",
    "carts": "One shopping cart per customer or partner.",
    "cart_items": "Offers and quantities in a cart.",
    "sales_orders": "Customer and partner orders (header).",
    "sales_order_items": "Order lines with price and name snapshots taken at checkout.",
    "stock_movements": "Every stock change: order deductions, restores, adjustments, receiving.",
    "order_status_history": "Every status change of an order, who made it and why.",
    "cancellation_requests": "Customer requests to cancel an order, reviewed by Purchasing.",
    "order_fulfillments": "Delivery details of an order.",
    "fulfillment_attempts": "Each delivery attempt and its outcome (at most 3).",
    "payment_methods": "Payment options and the channel that may use each.",
    "payments": "Payment records of an order; a rejected or voided payment is kept and a new one is opened.",
    "gateway_transactions": "Simulated e-wallet / bank transaction opened for a prepaid payment.",
    "wallet_simulations": "Simulated e-wallet payment made on the phone screen (pay.php) after scanning the checkout QR code; its reference is later linked to the payment.",
    "gateway_events": "Signed webhook events received from a payment provider (stored once).",
    "payment_status_history": "Every status change of a payment, who made it and why.",
    "receipts": "Official receipts issued when Finance verifies a payment.",
    "invoices": "Delivery receipts / invoices issued when an order is delivered.",
    "refunds": "Refunds owed after a paid order is cancelled; completed by Finance.",
    "audit_logs": "Append-only audit trail of user and system actions (triggers block UPDATE/DELETE).",
    "system_settings": "JSON settings: VAT, delivery fee, security, order rules, payment receiving accounts shown on the e-wallet screen.",
    "notifications": "In-app notifications shown to customers and partners.",
}

COLUMN_DESC = {
    "business_profiles.credit_limit": "Cap on pay-after-delivery B2B orders (cash or cheque after delivery) not yet verified by Finance; NULL means no limit. Pay-now orders (GCash, Maya, bank transfer) never use credit. place_order() blocks a pay-later order above the available credit, and any order while an invoice is overdue.",
    "order_fulfillments.status": "pending, preparing, dispatched, failed_delivery, delivered or cancelled.",
    "users.status": "Account state: active, pending (B2B awaiting approval), rejected or deactivated.",
    "users.password_hash": "bcrypt hash of the password.",
    "user_permissions.effect": "allow adds the permission, deny removes it.",
    "items.item_type": "Always finished_product (raw materials are out of scope).",
    "items.is_fractional": "1 if the item can be sold in fractions.",
    "item_variants.variant_key": "Readable variant description (e.g. Size: 500 g).",
    "item_selling_units.base_quantity": "Pieces in one selling unit (1 for a B2C piece; e.g. 12 for a B2B case), deducted from the shared stock.",
    "catalog_offers.channel": "B2B or B2C.",
    "catalog_offers.min_order_qty": "Smallest quantity that may be ordered.",
    "finished_product_inventory.low_stock_threshold": "Status: Out of stock when on hand <= 0 or fewer pieces than one active B2B case (B2B catalog then shows 0 cases, badge 'Out of stock for B2B'), Low stock when above 0 and at or below this value, otherwise OK.",
    "finished_product_inventory.expiration_date": "Expiry date; expired items are hidden and blocked at checkout.",
    "sales_orders.order_number": "Human-readable number (RT-... retail, PO-... business).",
    "sales_orders.channel": "B2B or B2C, taken from the signed-in account.",
    "sales_orders.payment_policy": "prepaid (GCash, Maya, bank), cod, or post_delivery (cash/cheque after delivery).",
    "sales_orders.status": "pending, confirmed, preparing, dispatched, delivered, completed, failed_delivery or cancelled.",
    "sales_orders.vat_rate": "VAT rate snapshot at checkout (e.g. 0.12).",
    "sales_orders.prices_include_vat": "1 if VAT is inside the prices, 0 if added on top.",
    "sales_orders.payment_deadline_at": "Time by which a prepaid payment must be verified before auto-cancel.",
    "sales_orders.credit_due_on": "B2B due date: set when the order is delivered, delivery date + payment term days (empty until then).",
    "sales_orders.delivery_fee": "Delivery fee charged (from settings; B2C PHP 49, waived from PHP 999).",
    "sales_order_items.base_quantity_per_unit": "Base units per selling unit at the time of order.",
    "stock_movements.movement_type": "order_deduction, cancellation_restore, failed_delivery_restore, manual_adjustment or receiving.",
    "stock_movements.quantity_delta": "Positive adds stock, negative removes it.",
    "cancellation_requests.request_type": "full or partial.",
    "order_fulfillments.method": "delivery or pickup.",
    "fulfillment_attempts.outcome": "scheduled, in_transit, delivered or failed.",
    "fulfillment_attempts.stock_returned_at": "When stock was returned after a failed attempt.",
    "payment_methods.channel": "B2B, B2C or BOTH. GCash, Maya and bank transfer are BOTH; cash on delivery is B2C; cash and cheque after delivery are B2B.",
    "payments.status": "awaiting (collect on/after delivery), pending (to verify), verified, rejected or voided.",
    "payments.external_reference": "Reference number from GCash, Maya or the bank; cannot be reused on another non-voided payment.",
    "payments.proof_object_key": "Stored file name of the uploaded proof of payment.",
    "gateway_transactions.idempotency_key": "Unique key that stops a transaction being opened twice.",
    "wallet_simulations.bill_ref": "Signed bill reference carried by the QR link (one checkout or one order balance).",
    "wallet_simulations.method_code": "E-wallet / bank method used on the simulated screen (GCash, Maya, bank transfer).",
    "wallet_simulations.amount": "Exact amount paid; bill_ref + method + amount is unique, so paying twice returns the first receipt.",
    "wallet_simulations.reference": "Reference number generated by the simulated wallet; the checkout page fills it in by polling.",
    "wallet_simulations.payment_id": "Payment saved with this reference (NULL until linked); linking auto-confirms the gateway transaction.",
    "wallet_simulations.paid_at": "When Pay was tapped on the simulated wallet screen.",
    "gateway_events.external_event_id": "Provider's event id; with provider, prevents duplicate processing.",
    "receipts.status": "issued or voided.",
    "refunds.status": "pending or completed.",
    "audit_logs.actor_type": "user or system.",
    "audit_logs.outcome": "success, denied or failure.",
    "audit_logs.changes": "JSON details of what changed.",
    "audit_logs.action": "Action code, e.g. order.submitted, auth.login_failed.",
    "system_settings.setting_value": "JSON value of the setting.",
    "business_payment_terms.due_days": "Days after delivery the partner has to pay.",
    "business_payment_terms.status": "proposed, active, rejected or superseded.",
    "business_applications.status": "pending, approved or rejected.",
    "business_documents.object_key": "Stored file name in storage/ (never served directly).",
    "notifications.link": "Where the notification opens (e.g. order:15).",
}

GENERIC = {
    "created_at": "Date and time the record was created.",
    "updated_at": "Date and time the record was last changed.",
    "is_active": "1 if active and selectable, 0 if switched off.",
    "name": "Display name.",
    "code": "Unique code used by the program.",
    "description": "Free-text description.",
    "reason": "Reason given for the action.",
    "review_reason": "Reason given by the reviewer.",
    "reviewed_at": "When the record was reviewed.",
    "reviewed_by": "User who reviewed the record.",
    "phone": "Contact phone number.",
    "email": "Sign-in email address (unique).",
    "quantity": "Quantity in selling units.",
    "unit_price": "Price per selling unit.",
    "unit_discount": "Discount per selling unit.",
    "amount": "Amount in pesos.",
    "status": "Current status.",
    "full_name": "Full name.",
    "label": "Short label (e.g. Home, Office).",
    "tin": "Tax Identification Number.",
    "submitted_at": "When it was submitted.",
    "confirmed_at": "When it was confirmed.",
    "issued_at": "When it was issued.",
    "recorded_by": "User who recorded it.",
    "performed_by": "User who performed it.",
    "changed_by": "User who made the change.",
    "from_status": "Status before the change.",
    "to_status": "Status after the change.",
    "image_url": "Path of the product photo.",
}


def split_top(s: str) -> list[str]:
    parts, depth, cur = [], 0, ""
    for ch in s:
        if ch == "(":
            depth += 1
        elif ch == ")":
            depth -= 1
        if ch == "," and depth == 0:
            parts.append(cur)
            cur = ""
        else:
            cur += ch
    parts.append(cur)
    return [p.strip() for p in parts if p.strip()]


def parse():
    text = SQL.read_text(encoding="utf-8")
    module = None
    tables = []
    pos = 0
    for m in re.finditer(r"--\s*(ACCESS|BUSINESS|CATALOG|INVENTORY|ORDERS|FINANCE|GOVERNANCE)\b|CREATE TABLE (\w+) \((.*?)\n\) ENGINE", text, re.S):
        if m.group(1):
            module = m.group(1).title()
            continue
        name, body = m.group(2), m.group(3)
        # strip -- comments but keep them as hints
        hints = {}
        clean_lines = []
        for line in body.split("\n"):
            if "--" in line:
                code, comment = line.split("--", 1)
                col = code.strip().split(" ")[0] if code.strip() else ""
                if col:
                    hints[col] = comment.strip()
                line = code
            clean_lines.append(line)
        body = "\n".join(clean_lines)
        cols, pk, uniques, fks, checks = [], [], [], [], {}
        for part in split_top(body):
            up = part.upper()
            if up.startswith("PRIMARY KEY"):
                pk += [c.strip() for c in re.search(r"\((.*?)\)", part).group(1).split(",")]
            elif up.startswith("UNIQUE KEY"):
                uniques.append([c.strip() for c in re.search(r"\((.*?)\)", part).group(1).split(",")])
            elif up.startswith("KEY "):
                continue
            elif "FOREIGN KEY" in up:
                fm = re.search(r"FOREIGN KEY \((\w+)\) REFERENCES (\w+)\((\w+)\)", part)
                fks.append({"column": fm.group(1), "ref_table": fm.group(2), "ref_column": fm.group(3),
                            "on_delete": "CASCADE" if "CASCADE" in up else ""})
            elif up.startswith("CONSTRAINT") and "CHECK" in up:
                cm = re.search(r"CHECK \((.*)\)$", part, re.S)
                expr = cm.group(1)
                im = re.match(r"(\w+) IN \((.*)\)", expr)
                if im:
                    checks[im.group(1)] = "Allowed: " + im.group(2).replace("'", "")
                else:
                    for c in re.findall(r"(\w+) *[><]=?", expr):
                        checks.setdefault(c, "Rule: " + expr)
            else:
                cm = re.match(r"(\w+)\s+([A-Z]+(?:\([\d,]+\))?)(.*)", part, re.S)
                cname, ctype, rest = cm.group(1), cm.group(2), cm.group(3)
                ru = rest.upper()
                dm = re.search(r"DEFAULT ('[^']*'|[\w.()]+)", rest)
                cols.append({
                    "name": cname, "type": ctype,
                    "nullable": "NOT NULL" not in ru and "PRIMARY KEY" not in ru,
                    "default": dm.group(1).strip("'") if dm else "",
                    "pk": "PRIMARY KEY" in ru, "unique": " UNIQUE" in ru,
                    "auto": "AUTO_INCREMENT" in ru, "hint": hints.get(cname, ""),
                })
        for c in cols:
            if c["name"] in pk:
                c["pk"] = True
        for c in cols:
            if f"{name}.{c['name']}" in REVISED:
                c["revision"] = True
        tables.append({"name": name, "module": module, "columns": cols, "fks": fks, "uniques": uniques, "checks": checks})
    return tables


def describe(t, c) -> str:
    if c.get("desc"):
        return c["desc"]
    key = f"{t['name']}.{c['name']}"
    fk = next((f for f in t["fks"] if f["column"] == c["name"]), None)
    parts = []
    if key in COLUMN_DESC:
        parts.append(COLUMN_DESC[key])
    elif c["pk"] and c["auto"]:
        parts.append(f"Unique identifier of the {t['name'].rstrip('s').replace('_', ' ')} record.")
    elif fk:
        parts.append(f"References {fk['ref_table']}.{fk['ref_column']}.")
    elif c["hint"]:
        parts.append(c["hint"][0].upper() + c["hint"][1:] + ".")
    elif c["name"] in GENERIC:
        parts.append(GENERIC[c["name"]])
    elif c["name"].endswith("_snapshot"):
        parts.append(f"Copy of the {c['name'][:-9].replace('_', ' ')} at checkout.")
    elif c["name"].endswith("_at"):
        parts.append(f"When the record was {c['name'][:-3].replace('_', ' ')}.")
    elif c["name"].endswith("_address") or c["name"] == "address_text":
        parts.append("Full address.")
    elif c["name"].endswith("_name"):
        parts.append(c["name"].replace("_", " ").capitalize() + ".")
    elif c["name"].endswith("_number") or c["name"].endswith("_no"):
        parts.append("Human-readable unique number.")
    else:
        parts.append(c["name"].replace("_", " ").capitalize() + ".")
    if fk and key in COLUMN_DESC:
        parts.append(f"References {fk['ref_table']}.{fk['ref_column']}.")
    if fk and c["pk"] and not c["auto"] and f"References" not in " ".join(parts):
        parts.append(f"References {fk['ref_table']}.{fk['ref_column']}.")
    chk = t["checks"].get(c["name"])
    if chk and "Allowed" in chk and "Allowed" not in " ".join(parts) and " or " not in parts[0]:
        parts.append(chk + ".")
    elif chk and chk.startswith("Rule"):
        parts.append(chk + ".")
    return " ".join(parts)


def key_of(t, c) -> str:
    k = []
    if c["pk"]:
        k.append("PK")
    if any(f["column"] == c["name"] for f in t["fks"]):
        k.append("FK")
    if c["unique"] or any(u == [c["name"]] for u in t["uniques"]):
        k.append("UQ")
    return ", ".join(k)


def esc(s):
    return s.replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;")


def table_node(t, full: bool) -> str:
    color = MODULE_COLOR[t["module"]]
    rows = [f'<TR><TD COLSPAN="3" BGCOLOR="#7A1F1F"><FONT COLOR="white"><B>{t["name"]}</B></FONT></TD></TR>']
    for c in t["columns"]:
        k = key_of(t, c)
        if not full and (not k or c["name"] in ACTOR_COLUMNS):
            continue
        name = f"<B>{c['name']}</B>" if c["pk"] else c["name"]
        if c.get("revision"):
            name = f'<FONT COLOR="#B22222">{name} *</FONT>'
        rows.append(
            f'<TR><TD ALIGN="LEFT" PORT="{c["name"]}">{name}</TD>'
            f'<TD ALIGN="LEFT"><FONT COLOR="#555555">{esc(c["type"].lower())}</FONT></TD>'
            f'<TD ALIGN="LEFT"><FONT COLOR="#1F3B70">{k or " "}</FONT></TD></TR>'
        )
    if not full:
        rows[0] = rows[0]
    html = f'<<TABLE BORDER="1" CELLBORDER="0" CELLSPACING="0" CELLPADDING="3" BGCOLOR="{color}" COLOR="#7A1F1F">' + "".join(rows) + "</TABLE>>"
    return f'  {t["name"]} [shape=plain, label={html}];'


# Columns that only record which staff user performed an action. Left out of the overview ERD
# (they would draw ~25 extra lines into users); the module ERDs show them.
ACTOR_COLUMNS = {"recorded_by", "reviewed_by", "changed_by", "performed_by", "confirmed_by", "proposed_by",
                 "updated_by", "requested_by", "actor_user_id", "acting_role_id"}


def edges(tables, names: set[str], full: bool, children: set[str] | None = None) -> list[str]:
    out = []
    by = {t["name"]: t for t in tables}
    for t in tables:
        if t["name"] not in (children or names):
            continue
        for f in t["fks"]:
            if f["ref_table"] not in names:
                continue
            if not full and f["column"] in ACTOR_COLUMNS:
                continue
            col = next(c for c in t["columns"] if c["name"] == f["column"])
            one_to_one = col["pk"] and len([c for c in t["columns"] if c["pk"]]) == 1 or col["unique"] or [f["column"]] in t["uniques"]
            child_end = "teeodot" if (one_to_one and col["nullable"]) else ("tee" if one_to_one else ("crowodot" if col["nullable"] else "crowtee"))
            parent_end = "teeodot" if col["nullable"] else "teetee"
            tp = ""
            hp = ""
            if f["ref_table"] == t["name"]:
                continue
            out.append(f'  {t["name"]}{tp} -> {f["ref_table"]}{hp} [dir=both, arrowtail={child_end}, arrowhead={parent_end}, color="#444444", penwidth=1.1];')
    return out


def overview(tables):
    L = ["digraph erd {", f'  graph [rankdir=TB, fontname="{FONT}", nodesep=0.2, ranksep=0.7, splines=true, pad=0.3, concentrate=false];',
         f'  node [fontname="{FONT}", fontsize=10];', '  edge [arrowsize=0.8];']
    for mod in MODULE_ORDER:
        L.append(f'  subgraph cluster_{mod} {{ label=<<B>{mod.upper()}</B>>; fontsize=16; style="rounded,filled"; fillcolor="{MODULE_COLOR[mod]}80"; color="#999999";')
        for t in tables:
            if t["module"] == mod:
                L.append("  " + table_node(t, full=False))
        L.append("  }")
    L += edges(tables, {t["name"] for t in tables}, False)
    L.append("}")
    (SRC / "06-erd-overview.dot").write_text("\n".join(L) + "\n", encoding="utf-8")


def module_erds(tables):
    by = {t["name"]: t for t in tables}
    for i, mod in enumerate(MODULE_ORDER):
        own = [t for t in tables if t["module"] == mod]
        names = {t["name"] for t in own}
        # referenced tables from other modules shown as small key-only boxes
        ext = sorted({f["ref_table"] for t in own for f in t["fks"] if f["ref_table"] not in names})
        L = ["digraph erd_mod {", f'  graph [rankdir=LR, fontname="{FONT}", nodesep=0.3, ranksep=0.8, pad=0.3];',
             f'  node [fontname="{FONT}", fontsize=10];', '  edge [arrowsize=0.8];']
        for t in own:
            L.append(table_node(t, full=True))
        for e in ext:
            t = by[e]
            pkc = [c for c in t["columns"] if c["pk"]]
            rows = f'<TR><TD BGCOLOR="#BBBBBB"><B>{e}</B></TD></TR>' + "".join(f'<TR><TD ALIGN="LEFT" PORT="{c["name"]}">{c["name"]}</TD></TR>' for c in pkc)
            L.append(f'  {e} [shape=plain, label=<<TABLE BORDER="1" CELLBORDER="0" CELLSPACING="0" CELLPADDING="3" BGCOLOR="#F4F4F4" COLOR="#999999" STYLE="dashed">{rows}</TABLE>>];')
        L += edges(tables, names | set(ext), True, children=names)
        L.append("}")
        (SRC / f"07-erd-{i + 1}-{mod.lower()}.dot").write_text("\n".join(L) + "\n", encoding="utf-8")


def dictionary(tables):
    out = []
    for t in tables:
        out.append({
            "table": t["name"], "module": t["module"], "description": TABLE_DESC.get(t["name"], ""),
            "columns": [{
                "name": c["name"], "type": c["type"], "null": "Yes" if c["nullable"] else "No",
                "key": key_of(t, c), "default": c["default"], "description": describe(t, c), "revision": bool(c.get("revision")),
            } for c in t["columns"]],
        })
    (HERE / "data-dictionary.json").write_text(json.dumps(out, indent=1), encoding="utf-8")
    md = ["# Data dictionary: metro_kitchen_db", "",
          "Generated by `docs/diagrams/erd.py` from `database/metro_kitchen_db.sql`. Columns marked * are added by the December 2026 revision.", ""]
    for mod in MODULE_ORDER:
        md.append(f"## {mod}")
        md.append("")
        for t in [x for x in out if x["module"] == mod]:
            md.append(f"### {t['table']}")
            md.append("")
            md.append(t["description"])
            md.append("")
            md.append("| Column | Data type | Null | Key | Default | Description |")
            md.append("|---|---|---|---|---|---|")
            for c in t["columns"]:
                md.append(f"| {c['name']}{' *' if c['revision'] else ''} | {c['type']} | {c['null']} | {c['key']} | {c['default']} | {c['description']} |")
            md.append("")
    (HERE / "data-dictionary.md").write_text("\n".join(md), encoding="utf-8")


if __name__ == "__main__":
    SRC.mkdir(exist_ok=True)
    T = parse()
    assert len(T) == 42, len(T)
    overview(T)
    module_erds(T)
    dictionary(T)
    print(len(T), "tables,", sum(len(t["columns"]) for t in T), "columns")
