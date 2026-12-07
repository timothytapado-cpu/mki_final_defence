"""Use case diagram, order and payment state diagrams (Graphviz) and the checkout sequence diagram (SVG).

Writes src/08-use-case.dot, src/09-order-state.dot, src/10-payment-state.dot, src/11-checkout-sequence.svg
and the stick-figure icon src/actor.png. build.py renders them. """
from pathlib import Path

from PIL import Image, ImageDraw

HERE = Path(__file__).parent
SRC = HERE / "src"
FONT = "Helvetica"


def actor_icon() -> None:
    s = 4
    img = Image.new("RGBA", (40 * s, 64 * s), (255, 255, 255, 0))
    d = ImageDraw.Draw(img)
    c, w = (31, 59, 112, 255), 3 * s
    d.ellipse([12 * s, 2 * s, 28 * s, 18 * s], outline=c, width=w)
    d.line([20 * s, 18 * s, 20 * s, 42 * s], fill=c, width=w)
    d.line([6 * s, 26 * s, 34 * s, 26 * s], fill=c, width=w)
    d.line([20 * s, 42 * s, 8 * s, 60 * s], fill=c, width=w)
    d.line([20 * s, 42 * s, 32 * s, 60 * s], fill=c, width=w)
    img.resize((40, 64), Image.LANCZOS).save(SRC / "actor.png")


def use_case() -> None:
    left = {"b2c": "B2C Customer", "b2b": "B2B Partner", "gw": "Payment Provider\n(GCash / Maya / InstaPay)"}
    right = {"admin": "Super Admin", "pur": "Purchasing", "fin": "Finance", "mkt": "Marketing"}
    uc = {
        "login": "Sign in (lockout after 5 failed\ntries, session timeout)",
        "regr": "Register retail account",
        "regb": "Apply as business partner\n(upload documents)",
        "browse": "Browse catalog (own channel\nprices, expired items hidden)",
        "cart": "Manage cart",
        "checkout": "Check out / place order",
        "credit": "Check B2B credit limit\nand overdue balance",
        "pay": "Submit payment\nreference and proof",
        "resub": "Resubmit rejected payment",
        "track": "Track order status\nand notifications",
        "reqcan": "Request cancellation",
        "receipt": "Download receipt / invoice",
        "bal": "View balances, due dates\nand pay outstanding balance",
        "webhook": "Confirm payment (webhook)",
        "approve": "Review B2B application\n(payment terms, credit limit)",
        "users": "Manage users, roles and\npermissions, unlock sign-in",
        "settings": "Configure system settings (VAT,\ndelivery fee, security, payment accounts)",
        "audit": "View audit trail",
        "process": "Process order\n(confirm, prepare, dispatch)",
        "deliver": "Record delivery outcome\n(max 3 attempts)",
        "cancel": "Cancel order with reason\n(restore stock)",
        "revcan": "Review cancellation request",
        "inv": "Manage inventory\n(adjust stock, expiry dates)",
        "prices": "Create products, edit\nproduct records and prices",
        "verify": "Verify or reject payment",
        "void": "Void payment with reason",
        "refund": "Complete refund",
        "aging": "View receivables aging\nand collection reports",
        "analytics": "View aggregated sales\nand channel analytics",
    }
    links_left = {
        "gw": ["webhook"],
    }
    links_right = {
        "admin": ["login", "approve", "users", "settings", "audit"],
        "pur": ["login", "process", "deliver", "cancel", "revcan", "inv", "prices"],
        "fin": ["login", "verify", "void", "refund", "aging"],
        "mkt": ["login", "analytics"],
    }
    def diagram(fname: str, title: str, actors: dict, links: dict, rel: list) -> None:
        used = [u for a in actors for u in links[a]]
        order = list(dict.fromkeys(used))
        L = ["digraph usecase {",
             f'  graph [rankdir=LR, fontname="{FONT}", nodesep=0.15, ranksep=1.8, pad=0.3, imagepath="{SRC.as_posix()}"];',
             f'  node [fontname="{FONT}", fontsize=11];', '  edge [arrowhead=none, color="#555555"];']
        for k in actors:
            name = actors[k].replace("\n", "<BR/>")
            L.append(f'  {k} [shape=plain, label=<<TABLE BORDER="0" CELLSPACING="0"><TR><TD><IMG SRC="actor.png"/></TD></TR><TR><TD>{name}</TD></TR></TABLE>>];')
        L.append(f'  subgraph cluster_sys {{ label=<<B>{title}</B>>; fontsize=15; style=rounded; color="#7A1F1F"; penwidth=1.6;')
        for k in order:
            L.append(f'    uc_{k} [shape=ellipse, style=filled, fillcolor="#FFF7F5", color="#7A1F1F", label="{uc[k]}"];')
        L.append("  }")
        for a in actors:
            for u in links[a]:
                L.append(f"  {a} -> uc_{u};")
        for a, b, lab, rev in rel:
            # rev: draw b -> a with the arrow pointing back at b, so a is laid out to the right of b
            if rev:
                L.append(f'  uc_{b} -> uc_{a} [style=dashed, dir=back, arrowtail=vee, label="{lab}", fontsize=9, fontname="{FONT}"];')
            else:
                # rev None: keep both use cases in the same column
                extra = ", constraint=false" if rev is None else ""
                L.append(f'  uc_{a} -> uc_{b} [style=dashed, arrowhead=vee, label="{lab}", fontsize=9, fontname="{FONT}"{extra}];')
        L.append("}")
        (SRC / f"{fname}.dot").write_text("\n".join(L) + "\n", encoding="utf-8")

    cust_links = {
        "b2c": ["regr", "login", "browse", "cart", "checkout", "resub", "track", "reqcan", "receipt"],
        "b2b": ["regb", "login", "browse", "cart", "checkout", "resub", "track", "reqcan", "receipt", "bal"],
        "gw": ["webhook"],
    }
    diagram("08-use-case-customers", "MKI Platform: customer and partner use cases", left, cust_links,
            [("checkout", "pay", "«include»", False), ("credit", "checkout", "«extend»\\n(B2B only)", True), ("resub", "pay", "«extend»", False)])
    # credit check is not started by an actor: add it inside the boundary next to checkout
    p = SRC / "08-use-case-customers.dot"
    t = p.read_text()
    t = t.replace('  }\n', f'    uc_credit [shape=ellipse, style=filled, fillcolor="#FFF7F5", color="#7A1F1F", label="{uc["credit"]}"];\n    uc_pay [shape=ellipse, style=filled, fillcolor="#FFF7F5", color="#7A1F1F", label="{uc["pay"]}"];\n  }}\n', 1)
    p.write_text(t)
    diagram("08-use-case-staff", "MKI Platform: staff use cases", right, links_right, [("revcan", "cancel", "«include»", None)])


def state_header(name: str) -> list[str]:
    return [f"digraph {name} {{",
            f'  graph [rankdir=TB, fontname="{FONT}", nodesep=0.7, ranksep=0.7, pad=0.3];',
            f'  node [fontname="{FONT}", fontsize=12, shape=box, style="rounded,filled", fillcolor="#FFF7F5", color="#7A1F1F", penwidth=1.4, margin="0.25,0.12"];',
            f'  edge [fontname="{FONT}", fontsize=9.5, color="#333333", arrowsize=0.8];',
            '  start [shape=circle, style=filled, fillcolor=black, width=0.25, label=""];',
            '  end [shape=doublecircle, style=filled, fillcolor=black, width=0.18, label=""];']


def order_state() -> None:
    L = state_header("order_state")
    st = {
        "pending": "Pending", "confirmed": "Confirmed", "preparing": "Preparing",
        "dispatched": "Out for delivery\n(dispatched)", "delivered": "Delivered",
        "failed_delivery": "Failed delivery", "completed": "Paid / Completed\n(completed)",
    }
    for k, v in st.items():
        L.append(f'  {k} [label="{v}"];')
    L.append('  cancelled [label=<<B>Cancelled</B><BR/><FONT POINT-SIZE="9">entry / restore stock<BR/>entry / void payment or record refund</FONT>>, fillcolor="#EEEEEE", color="#555555"];')
    E = [
        ("start", "pending", "customer places order\n/ stock deducted"),
        ("pending", "confirmed", "Purchasing confirms"),
        ("confirmed", "preparing", "Purchasing starts preparing"),
        ("preparing", "dispatched", "Purchasing dispatches\n[prepaid: payment verified]\n/ open delivery attempt n"),
        ("dispatched", "delivered", "delivery succeeded\n/ issue invoice,\nset B2B due date"),
        ("dispatched", "failed_delivery", "delivery failed\n[reason recorded]"),
        ("delivered", "completed", "[payment verified\nby Finance]"),
        ("completed", "end", ""),
        ("cancelled", "end", ""),
    ]
    for a, b, lab in E:
        L.append(f'  {a} -> {b} [label="{lab}"];')
    L += [
        '  failed_delivery -> dispatched [label="retry\\n[attempts < 3]", constraint=false];',
        '  completed -> delivered [label="Finance voids payment\\n[reason >= 10 chars]\\n/ open new payment", constraint=false, style=dashed];',
        '  pending -> cancelled [label="Purchasing cancels [reason],\\napproves customer request, or\\nprepaid payment rejected and not\\nresubmitted, or never received,\\nwithin 24 h (automatic)", color="#B22222", fontcolor="#B22222"];',
        '  confirmed -> cancelled [label="Purchasing cancels [reason],\\napproves request, or\\npayment window\\nexpired (automatic)", color="#B22222", fontcolor="#B22222"];',
        '  preparing -> cancelled [label="Purchasing cancels [reason],\\napproves request, or\\npayment window expired\\n(automatic)", color="#B22222", fontcolor="#B22222"];',
        '  failed_delivery -> cancelled [label="Purchasing cancels [reason]\\nor 3rd failed attempt\\n(automatic)", color="#B22222", fontcolor="#B22222"];',
        "  { rank=same; failed_delivery; delivered; }",
        "}",
    ]
    (SRC / "09-order-state.dot").write_text("\n".join(L) + "\n", encoding="utf-8")


def payment_state() -> None:
    L = state_header("payment_state")
    L = [l.replace("#FFF7F5", "#E9F6F6").replace("#7A1F1F", "#1F5E5E") for l in L]
    for k, v in {"pending": "Pending verification\n(pending)", "awaiting": "Awaiting collection\n(awaiting)",
                 "verified": "Verified", "rejected": "Rejected", "voided": "Voided"}.items():
        L.append(f'  {k} [label="{v}"];')
    L += [
        '  start -> pending [label="prepaid order (GCash, Maya, bank):\\nreference + proof submitted,\\nor resubmitted after rejection"];',
        '  start -> awaiting [label="COD, cash or cheque\\nafter delivery"];',
        '  pending -> verified [label="Finance verifies\\n[amount matches]\\n/ issue official receipt"];',
        '  awaiting -> verified [label="Finance verifies\\n[order delivered]\\n/ issue official receipt"];',
        '  pending -> rejected [label="Finance rejects [reason]\\n/ notify customer"];',
        '  awaiting -> pending [label="B2B partner pays balance\\n(GCash, Maya, bank transfer\\nor cheque, reference + proof)", constraint=false];',
        '  rejected -> end [label="row kept as history;\\ncustomer resubmits on a new\\npayment row (starts as pending)"];',
        '  verified -> voided [label="Finance voids [reason >= 10 chars]\\n/ void receipt, open new\\nawaiting payment"];',
        '  pending -> voided [label="order cancelled", color="#B22222", fontcolor="#B22222"];',
        '  awaiting -> voided [label="order cancelled", color="#B22222", fontcolor="#B22222"];',
        "  verified -> end; voided -> end;",
        "}",
    ]
    (SRC / "10-payment-state.dot").write_text("\n".join(L) + "\n", encoding="utf-8")


# ---------------------------------------------------------------- sequence diagram (SVG)
PARTS = [
    ("C", "B2C Customer /\nB2B Partner", "actor"),
    ("P", "checkout.php\n(Presentation)", "box"),
    ("H", "handle_post()\n(CSRF + transaction)", "box"),
    ("O", "Order service\ncheckout() / place_order()", "box"),
    ("I", "Inventory service\nchange_stock()", "box"),
    ("G", "Payment and\ngateway services", "box"),
    ("DB", "MySQL\nmetro_kitchen_db", "db"),
]
# ("msg", from, to, text, dashed) | ("frame", kind, guard) | ("else", guard) | ("end",)
STEPS = [
    ("msg", "C", "P", "choose GCash / Maya / bank transfer", False),
    ("msg", "P", "C", "QR code: signed pay.php link (method, exact total, bill reference)", True),
    ("frame", "opt", "customer scans the QR code with a phone"),
    ("msg", "C", "G", "pay.php: tap Pay on simulated wallet", False),
    ("msg", "G", "DB", "INSERT wallet_simulations (new reference)", False),
    ("msg", "P", "G", "poll api/wallet-status.php every 3 s", False),
    ("msg", "G", "P", "paid, reference (filled into the form)", True),
    ("end",),
    ("msg", "C", "P", "Place order (address, payment method, reference no., proof)", False),
    ("msg", "P", "P", "require_role(B2C or B2B), channel_of(user)", False),
    ("msg", "P", "H", "submit form", False),
    ("msg", "H", "H", "check CSRF token, BEGIN transaction", False),
    ("msg", "H", "O", "checkout(user, channel, input)", False),
    ("msg", "O", "DB", "check saved address belongs to user", False),
    ("msg", "O", "DB", "SELECT cart lines, offers, variants, expiry dates", False),
    ("msg", "DB", "O", "cart lines", True),
    ("frame", "loop", "each cart line"),
    ("msg", "O", "O", "same channel? active offer? >= minimum? not expired?", False),
    ("end",),
    ("msg", "O", "DB", "SELECT active payment method; is the reference on another payment?", False),
    ("frame", "alt", "prepaid method and no reference, or reference already used"),
    ("msg", "O", "H", "AppError: enter a (new) reference number", True),
    ("end",),
    ("frame", "opt", "channel = B2B"),
    ("msg", "O", "DB", "payment terms, credit_limit, unverified pay-later orders, overdue orders", False),
    ("frame", "alt", "pay-later method and unverified pay-later total + new total > credit_limit, or overdue order"),
    ("msg", "O", "H", "AppError: above available credit (pay now instead) / overdue", True),
    ("end",),
    ("end",),
    ("msg", "O", "DB", "INSERT sales_orders (pending, VAT rate, delivery fee)", False),
    ("frame", "loop", "each cart line"),
    ("msg", "O", "DB", "INSERT sales_order_items (price and name snapshot)", False),
    ("msg", "O", "DB", "SELECT stock_quantity ... FOR UPDATE", False),
    ("frame", "alt", "stock < quantity needed"),
    ("msg", "O", "H", "AppError: Not enough stock", True),
    ("else", "enough stock"),
    ("msg", "O", "I", "change_stock(-qty)", False),
    ("msg", "I", "DB", "UPDATE finished_product_inventory", False),
    ("msg", "O", "DB", "INSERT stock_movements (order_deduction)", False),
    ("end",),
    ("end",),
    ("msg", "O", "DB", "INSERT order_fulfillments (pending); SELECT order_totals", False),
    ("msg", "O", "G", "record payment", False),
    ("msg", "G", "DB", "INSERT payments (pending / awaiting), status history", False),
    ("frame", "opt", "prepaid method"),
    ("msg", "G", "DB", "INSERT gateway_transactions", False),
    ("msg", "G", "DB", "wallet reference: link it, gateway succeeded", False),
    ("end",),
    ("msg", "O", "DB", "INSERT order_status_history; DELETE cart_items", False),
    ("msg", "O", "DB", "INSERT audit_logs (order.submitted), notifications", False),
    ("msg", "O", "H", "order number, total", True),
    ("frame", "alt", "any AppError"),
    ("msg", "H", "DB", "ROLLBACK (nothing saved, stock unchanged)", False),
    ("msg", "H", "P", "error message, form values kept", True),
    ("msg", "P", "C", "show error", True),
    ("else", "success"),
    ("msg", "H", "DB", "COMMIT", False),
    ("msg", "H", "P", "redirect (Post/Redirect/Get)", True),
    ("msg", "P", "C", "Order RT-/PO-... received, order page", True),
    ("end",),
]


def sequence() -> None:
    from html import escape
    colw, left, top = 205, 40, 30
    x = {p[0]: left + 90 + i * colw for i, p in enumerate(PARTS)}
    width = left * 2 + 180 + colw * (len(PARTS) - 1)
    head_h = 70
    y = top + head_h + 25
    out, frames = [], []
    n = 0
    stack = []
    for s in STEPS:
        if s[0] == "msg":
            _, a, b, text, dashed = s
            n += 1
            label = f"{n}. {escape(text)}"
            dash = ' stroke-dasharray="6,4"' if dashed else ""
            if a == b:
                xa = x[a]
                out.append(f'<path d="M{xa},{y} h40 v18 h-40" fill="none" stroke="#333"{dash} marker-end="url(#arr)"/>')
                out.append(f'<text x="{xa + 46}" y="{y + 4}" class="m">{label}</text>')
                y += 38
            else:
                xa, xb = x[a], x[b]
                out.append(f'<line x1="{xa}" y1="{y}" x2="{xb}" y2="{y}" stroke="#333"{dash} marker-end="url(#{"arro" if dashed else "arr"})"/>')
                tx = min(xa, xb) + 8
                out.append(f'<text x="{tx}" y="{y - 5}" class="m">{label}</text>')
                y += 30
        elif s[0] == "frame":
            stack.append({"kind": s[1], "guard": s[2], "y": y - 8, "depth": len(stack), "elses": []})
            y += 26
        elif s[0] == "else":
            stack[-1]["elses"].append((y - 6, s[1]))
            y += 24
        else:
            f = stack.pop()
            f["y2"] = y - 6
            frames.append(f)
            y += 12
    height = y + 30
    svg = [f'<svg xmlns="http://www.w3.org/2000/svg" width="{width}" height="{height}" viewBox="0 0 {width} {height}" font-family="Helvetica, Arial, sans-serif">',
           '<style>.m{font-size:12px;fill:#111}.h{font-size:12px;font-weight:bold;fill:#111}.g{font-size:11px;fill:#444;font-style:italic}</style>',
           '<defs><marker id="arr" markerWidth="10" markerHeight="8" refX="9" refY="4" orient="auto"><path d="M0,0 L10,4 L0,8 z" fill="#333"/></marker>'
           '<marker id="arro" markerWidth="10" markerHeight="8" refX="9" refY="4" orient="auto"><path d="M0,0 L10,4 L0,8" fill="none" stroke="#333"/></marker></defs>',
           f'<rect width="{width}" height="{height}" fill="white"/>']
    x0, x1 = left + 10, width - left + 10
    for f in sorted(frames, key=lambda f: f["depth"]):
        inset = f["depth"] * 8
        fx, fw = x0 + inset, (x1 - x0) - 2 * inset
        svg.append(f'<rect x="{fx}" y="{f["y"]}" width="{fw}" height="{f["y2"] - f["y"]}" fill="none" stroke="#7A1F1F" stroke-width="1.2"/>')
        svg.append(f'<path d="M{fx},{f["y"]} h48 v10 l-8,8 h-40 z" fill="#FDEDEC" stroke="#7A1F1F"/>')
        svg.append(f'<text x="{fx + 6}" y="{f["y"] + 13}" class="h">{f["kind"]}</text>')
        svg.append(f'<text x="{fx + 56}" y="{f["y"] + 13}" class="g">[{escape(f["guard"])}]</text>')
        for ey, guard in f["elses"]:
            svg.append(f'<line x1="{fx}" y1="{ey}" x2="{fx + fw}" y2="{ey}" stroke="#7A1F1F" stroke-dasharray="5,4"/>')
            svg.append(f'<text x="{fx + 56}" y="{ey + 14}" class="g">[{escape(guard)}]</text>')
    for pid, name, kind in PARTS:
        cx = x[pid]
        svg.append(f'<line x1="{cx}" y1="{top + head_h}" x2="{cx}" y2="{height - 15}" stroke="#999" stroke-dasharray="5,5"/>')
        lines = name.split("\n")
        if kind == "actor":
            svg.append(f'<circle cx="{cx}" cy="{top + 8}" r="8" fill="none" stroke="#1F3B70" stroke-width="2"/>'
                       f'<path d="M{cx},{top + 16} v18 M{cx - 12},{top + 22} h24 M{cx},{top + 34} l-10,14 M{cx},{top + 34} l10,14" stroke="#1F3B70" stroke-width="2" fill="none"/>')
            for i, ln in enumerate(lines):
                svg.append(f'<text x="{cx}" y="{top + 60 + i * 13}" text-anchor="middle" class="h">{escape(ln)}</text>')
        else:
            fill = "#E9F6F6" if kind == "db" else "#FFF7F5"
            stroke = "#1F5E5E" if kind == "db" else "#7A1F1F"
            if kind == "db":
                svg.append(f'<path d="M{cx - 75},{top + 8} v46 a75,8 0 0 0 150,0 v-46" fill="{fill}" stroke="{stroke}" stroke-width="1.4"/>'
                           f'<ellipse cx="{cx}" cy="{top + 8}" rx="75" ry="8" fill="{fill}" stroke="{stroke}" stroke-width="1.4"/>')
            else:
                svg.append(f'<rect x="{cx - 90}" y="{top + 4}" width="180" height="52" rx="4" fill="{fill}" stroke="{stroke}" stroke-width="1.4"/>')
            for i, ln in enumerate(lines):
                svg.append(f'<text x="{cx}" y="{top + 26 + i * 15}" text-anchor="middle" class="h">{escape(ln)}</text>')
    svg += out
    svg.append("</svg>")
    (SRC / "11-checkout-sequence.svg").write_text("\n".join(svg), encoding="utf-8")


def architecture() -> None:
    def box(nid, title, body, fill, color="#7A1F1F"):
        b = "<BR/>".join(body)
        return (f'  {nid} [shape=plain, label=<<TABLE BORDER="1" CELLBORDER="0" CELLSPACING="0" CELLPADDING="6" COLOR="{color}" BGCOLOR="{fill}" STYLE="ROUNDED">'
                f'<TR><TD><B>{title}</B></TD></TR><TR><TD><FONT POINT-SIZE="10">{b}</FONT></TD></TR></TABLE>>];')
    L = ["digraph architecture {",
         f'  graph [rankdir=TB, fontname="{FONT}", nodesep=0.5, ranksep=0.55, pad=0.3, compound=true];',
         f'  node [fontname="{FONT}", fontsize=12];', f'  edge [fontname="{FONT}", fontsize=10, color="#333333"];']
    L.append(box("browser", "Web browser (HTML, CSS, JavaScript)",
                 ["B2C customers (Top Tokyo Grocers), B2B partners,", "Super Admin, Purchasing, Finance, Marketing"], "#E8EEF7", "#1F3B70"))
    L.append(box("provider", "Payment providers (simulated)", ["GCash, Maya, InstaPay"], "#E8EEF7", "#1F3B70"))
    L.append('  subgraph cluster_xampp { label=<<B>XAMPP server: Apache + PHP 8</B>>; fontsize=14; style="rounded"; color="#555555";')
    L.append(box("apache", "Apache web server", [".htaccess blocks config/, database/, includes/, storage/, tools/, *.sql"], "#FFFFFF", "#555555"))
    L.append(box("pres", "Presentation layer", [
        "index.php, login.php, register-retail.php, register-business.php, pages/",
        "pay.php (simulated e-wallet screen opened by the QR code), api/wallet-status.php",
        "modules/b2c, b2b, admin, purchasing, finance, marketing",
        "includes/layout.php, ui.php, shop.php, charts.php (inline SVG charts)",
        "handle_post(): CSRF check, one transaction per action, Post/Redirect/Get"], "#FFF7F5"))
    L.append(box("webhook", "api/gateway-webhook.php", ["HMAC-SHA256 signed events,", "stored once in gateway_events"], "#FFF7F5"))
    L.append(box("access", "Access control", [
        "auth.php: sign-in, lockout after 5 failed tries in 15 min",
        "(Super Admin can unlock an account)",
        "session.php: secure session, timeout after session_hours",
        "permissions.php: role grants, user allow/deny, separation-of-duty rules",
        "audit.php: append-only audit trail"], "#FDF3E7", "#8A5A00"))
    L.append(box("svc", "Business rules: includes/services/", [
        "orders.php (checkout, status flow, cancel, auto-cancel, credit check)",
        "payments.php, gateway.php, wallet.php, inventory.php, catalog.php, cart.php",
        "partners.php, accounts.php, admin.php, reporting.php, storage.php",
        "run_order_housekeeping(): time-based rules on page load"], "#FFF7F5"))
    L.append(box("dal", "Data access: config/database.php", [
        "one PDO connection, prepared statements",
        "q(), one(), scalar(), exec_sql(), tx()",
        "creates the database and demo data on first load, upgrade_database()"], "#E9F6F6", "#1F5E5E"))
    L.append("  { rank=same; access; svc; }")
    L.append("  { rank=same; pres; webhook; }")
    L.append("  }")
    L.append(box("db", "MySQL / MariaDB: metro_kitchen_db", [
        "42 tables in 7 modules: Access, Business, Catalog,", "Inventory, Orders, Finance, Governance",
        "order_totals view; triggers keep audit_logs append-only", "and the inventory ledger to finished products"], "#E9F6F6", "#1F5E5E"))
    L.append(box("storage", "storage/ (file system)", ["business documents and payment proofs,", "streamed only after a permission check"], "#F2F2F2", "#555555"))
    L += [
        '  browser -> apache [label="HTTP requests (forms, pages)", dir=both];',
        '  provider -> apache [label="signed webhook POST"];',
        '  apache -> pres; apache -> webhook;',
        '  pres -> access [label="require_role(), require_permission()"];',
        '  pres -> svc [label="calls service functions (pages hold no SQL)"];',
        '  webhook -> svc;',
        '  access -> dal [label="users, permissions, audit_logs"]; svc -> dal [weight=4];',
        '  svc -> storage [label="uploads (5 MB, type-checked)"];',
        '  dal -> db [label="PDO / SQL"];',
        "  { rank=same; db; storage; }",
        "}",
    ]
    (SRC / "12-architecture.dot").write_text("\n".join(L) + "\n", encoding="utf-8")


if __name__ == "__main__":
    SRC.mkdir(exist_ok=True)
    actor_icon()
    use_case()
    order_state()
    payment_state()
    sequence()
    architecture()
