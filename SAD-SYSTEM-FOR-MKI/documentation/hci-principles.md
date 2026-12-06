# HCI principles applied in the system

Based on Nielsen's 10 usability heuristics, Shneiderman's 8 golden rules and WCAG 2.1 (contrast).

| # | Principle | Where it shows in the system |
|---|---|---|
| 1 | **Visibility of system status** (Nielsen 1) / **Informative feedback** (Shneiderman 3) | Green "added to your cart" toast and the live cart count without a page reload. Button changes to "Adding…" then "Added ✓". Status badges on every order and payment (Pending, Preparing, Pending verification, Overdue). Status history timeline on order pages. Success and error banners after every save. |
| 2 | **Match with the real world** (Nielsen 2) | Store words customers know: "Best before", "Case of 6", "Proof of payment", "Deposit slip", "Official receipt". Receipts follow the Top Tokyo Grocers order-confirmation layout. Peso amounts with ₱ and 2 decimals. |
| 3 | **User control and freedom** (Nielsen 3) / **Easy reversal** (Shneiderman 6) | Every dialog has a Close button. Remove from cart, Update quantities, Order again. Customers can request a cancellation. Rejected payments can be resubmitted. Super Admin can unlock a locked account. |
| 4 | **Consistency and standards** (Nielsen 4, Shneiderman 1) | One button color per meaning on every page: blue = main action, green = approve / confirm / pay, red = reject / cancel / delete, amber = warning (delivery failed), teal = print / info, white = secondary. The same icon always means the same action (trash = remove, pencil = edit, eye = view, printer = print, check = approve, X = reject, truck = dispatch, cart = add to cart). Same sidebar layout in every department workspace. |
| 5 | **Error prevention** (Nielsen 5, Shneiderman 5) | Confirmation before risky actions (remove address, void, reject, cancel, unlock). A reason is required to reject, cancel or void. Checkout refuses expired products, quantities below the minimum, reused payment references, orders over the credit limit or with overdue balances. Dispatch is disabled until Finance verifies a prepaid payment (greyed-out button with a tooltip). |
| 6 | **Recognition rather than recall** (Nielsen 6) | Icons next to button text. Demo account list on the login page. Saved addresses at checkout. "Order again" fills the cart from a past order. Breadcrumbs at the top of each page. Category tiles with pictures. |
| 7 | **Flexibility and efficiency** (Nielsen 7) / **Shortcuts for frequent users** (Shneiderman 2) | B2B Quick Order (many products on one screen). Search and filters on every list. Clickable table rows. Print all receipts in one go. |
| 8 | **Aesthetic and minimalist design** (Nielsen 8) | White cards, one accent color, a short label plus one number per stat card, with a small trend line under the number instead of a full table. Charts only where they answer a question (receivables aging, delivery success, expiring items, order funnel). Marketing sees totals only. |
| 9 | **Help users recognize and recover from errors** (Nielsen 9) | Plain-language errors that say what to do: "This account is locked for 12 more minutes", "Add ₱300.00 more for free delivery", "This order would exceed your credit limit… available credit ₱39,703.99", "That reference was already rejected. Enter the reference of a new or corrected payment." Form values are kept after an error. |
| 10 | **Help and documentation** (Nielsen 10) | "How to pay" note on Outstanding Balances, hints under form fields, payment instructions per method at checkout, tooltips on icon-only buttons, README and user-facing notes. |
| 11 | **Closure / dialogs that yield closure** (Shneiderman 4) | Clear end points: "Order RT-2026-0005 placed. Total ₱…", "Payment TXN-… sent to Finance", printable official receipts. |
| 12 | **Internal locus of control** (Shneiderman 7) | Users start every action. Automatic rules (auto-cancel, lockout) are announced ahead of time with their deadline, for example "Send a corrected reference by Dec 7, 5:43 PM, or the order is cancelled automatically." |
| 13 | **Reduce short-term memory load** (Shneiderman 8) | Order summary always visible beside the cart and checkout. Amount due shown inside the Pay dialog. Totals, VAT and delivery fee broken down on every order. |
| 14 | **Accessibility (WCAG 2.1 AA)** | Every button color passes a 4.5:1 contrast ratio against its text. Visible keyboard focus ring. Icon-only buttons have `aria-label` and a tooltip. Charts include text values. The layout works on phones (sidebar collapses). |

## Where to point during the demo

1. **Store, product list:** Add to cart → toast and cart count (feedback). Trash icon in the cart (recognition, consistency).
2. **Purchasing, order details:** green Confirm, red Reject order with a required reason (color meaning, error prevention).
3. **Dashboards:** numbers with trend lines and the four operations charts (minimalist design, visibility).
4. **Login:** 5 wrong passwords → lock message with minutes left (error recovery). Then Super Admin → Unlock sign-in (user control).
5. **B2B, Outstanding Balances:** "How to pay" note and the Pay dialog showing the amount due (help, memory load).
