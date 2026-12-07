# Test cases and results

System: MKI / Top Tokyo Grocers (PHP + MySQL). Tested on 2026-12-06 with PHP 8.3 and MariaDB, on a fresh database built from `database/metro_kitchen_db.sql` and `database/demo_data.sql`.

**Result: 56 of 56 passed** (last run after the Out of stock status and Restock button).

## How to run the tests yourself

The tests build their own database (`metro_kitchen_test`), so the demo database is not touched.

```
cd "C:\xamppwebdev\htdocs\WebDev\SAD SYSTEM FOR MKI"
C:\xamppwebdev\php\php.exe tests\run_tests.php
```

To run them again from scratch, drop the test database first: `C:\xamppwebdev\mysql\bin\mysql.exe -u root -e "DROP DATABASE metro_kitchen_test;"`

## Automated cases (`tests/run_tests.php`)

| ID | Area | Test | Input | Expected result | Actual result | Status |
|---|---|---|---|---|---|---|
| TC-01 | Login | Sign in with a valid email and password | customer@demo.mki.ph / Mki@2026! | Signed in | Signed in | Pass |
| TC-02 | Login | Sign in with a wrong password | customer@demo.mki.ph / wrong | "Incorrect email or password."; `auth.login_failed` logged | As expected | Pass |
| TC-03 | Login lockout | 5 wrong passwords, then the right one | finance@mki.ph | "Too many failed sign-in attempts. This account is locked for 15 more minutes." | As expected; `auth.login_locked` logged | Pass |
| TC-04 | Login lockout | Another account signs in while finance is locked | purchasing@mki.ph | Signed in (lock is per account) | As expected | Pass |
| TC-04b | Login lockout | Sign in again 16 minutes later | finance@mki.ph | Signed in | As expected | Pass |
| TC-05 | Session timeout | Use a session signed in 13 hours ago (`session_hours` = 12) | customer | Signed out, "Your session expired. Please sign in again." | As expected | Pass |
| TC-06 | Session timeout | Use a session signed in 11 hours ago | customer | Still signed in | As expected | Pass |
| TC-07 | Expired products | Set a product's expiration date to yesterday and open the shop | 4th product in the B2C catalog | Product hidden from list, category and detail pages | As expected | Pass |
| TC-08 | Expired products | Check out a cart holding the expired product | customer, COD | Order refused: "… has expired … cannot be ordered" | As expected; cart shows an Expired badge | Pass |
| TC-09 | VAT / delivery | B2C order below PHP 999 | 1 item, COD | Total = subtotal + 12% VAT + PHP 49 | As expected | Pass |
| TC-10 | Free delivery | B2C order of PHP 999 or more | qty to reach PHP 999 | Delivery fee PHP 0 | As expected | Pass |
| TC-11 | Rejected payment | Finance rejects a GCash payment | ref GC-1111 | Payment Rejected, order stays Pending, customer notified | As expected | Pass |
| TC-12 | Rejected payment | Customer resubmits the same reference | GC-1111 | Refused: "That reference was already rejected…" | As expected | Pass |
| TC-13 | Rejected payment | Customer resubmits a new reference and proof | GC-2222 | New payment row with status Pending; old one kept as history | As expected | Pass |
| TC-14 | Rejected payment | Another account tries to resubmit on that order | partner@demo.mki.ph | "Order not found." | As expected | Pass |
| TC-15 | Auto-cancel | Payment still Pending (waiting for Finance) after 30 h | — | Order NOT cancelled | As expected | Pass |
| TC-16 | Auto-cancel | Payment Rejected and not fixed for 25 h | Maya order | Order Cancelled, stock restored (`cancellation_restore`), payment Voided | As expected | Pass |
| TC-17 | Purchasing cancel | Reject a pending order with no reason | — | Refused: reason required | As expected | Pass |
| TC-18 | Purchasing cancel | Reject a pending order with a reason | "Customer unreachable…" | Cancelled, stock restored, COD payment Voided, customer notified | As expected | Pass |
| TC-19 | Purchasing cancel | Cancel a Preparing order, then try a Dispatched one | — | Preparing: cancelled. Dispatched: refused | As expected | Pass |
| TC-20 | Purchasing cancel | Cancel a Confirmed order whose GCash payment was verified | — | Cancelled, pending refund recorded for Finance | As expected | Pass |
| TC-21 | Failed deliveries | Dispatch and fail delivery 3 times | "Nobody home" | Attempts 1–2: Failed delivery; attempt 3: Cancelled, stock restored (`failed_delivery_restore`) | As expected | Pass |
| TC-22 | Purchasing cancel | Cancel from Failed delivery | "Customer moved away" | Cancelled | As expected | Pass |
| TC-22b | Demo data | Partner tries to order with the seeded overdue PO-2026-0001 | partner@demo.mki.ph, limit PHP 150,000 | Refused: "Your account has 1 overdue order(s)…" | As expected | Pass |
| TC-32 | Pay balance | Partner pays the overdue PO-2026-0001 by bank transfer, then tries to pay again and to order | BDO-778899 | Payment Pending (waiting for Finance); second payment refused; ordering still blocked | As expected | Pass |
| TC-33 | Pay balance | Finance verifies that payment | amount = balance | Order Completed, receipt issued, overdue cleared, partner can order again | As expected | Pass |
| TC-23 | B2B credit limit | Order within the limit | limit PHP 100,000 | Order accepted | As expected | Pass |
| TC-24 | B2B credit limit | Order that would exceed the limit | limit = outstanding + PHP 100 | Refused, shows limit, outstanding and available credit | As expected | Pass |
| TC-25 | B2B overdue | Order while an unpaid order is past its due date | — | Refused: "… overdue order(s) …" | As expected | Pass |
| TC-26 | VAT (B2B) | Check a B2B order's totals | — | Total = subtotal + 12% VAT, no delivery fee | As expected | Pass |
| TC-27 | Payment reference | Check out with a GCash reference already used on another order | GC-REF-9 (typed in lower case) | Refused: "This payment reference was already used for another order." | As expected | Pass |
| TC-28 | Payment reference | Resubmit a rejected payment with another order's reference | GC-2222 | Refused: "already used" | As expected | Pass |
| TC-29 | Auto-cancel | Prepaid order in Preparing, payment rejected 25 h ago, rule runs while a customer is signed in | — | Order cancelled; history shows System (changed_by empty), not the customer | As expected | Pass |
| TC-30 | B2B due date | Place a B2B order on 30-day terms, then deliver it | — | No due date before delivery; due date = delivery date + 30 days | As expected | Pass |
| TC-31 | Login lockout | Lock marketing@mki.ph, Super Admin clicks Unlock sign-in | — | Unlocked (audited as auth.unlocked); correct password works right away | As expected | Pass |
| TC-34 | Permission matrix | Open the matrix; try to grant a permission to the B2C role | orders.view_all → B2C | Only the 4 staff roles are listed; the change is refused and logged | As expected | Pass |
| TC-35 | Account & Security | Change the Super Admin email with a wrong password, to an email in use, then correctly | Admin2@MKI.ph | First two refused; then changed (saved in lower case) and sign-in works with the new email | As expected | Pass |
| TC-36 | Account & Security | Change the Super Admin password: mismatch, weak, then strong | Strong#Pass1 | Mismatch and weak refused; strong accepted and works for sign-in | As expected | Pass |
| TC-37 | Finished Products Inventory | Create product "Yuzu ponzu 500ml" (bottle, B2C PHP 320, B2B case of 12 at PHP 3,000, 60 pcs, expiry in 200 days) | Form values above | SKU FG-053; B2C and B2B offers; 60 pcs on hand; one Receiving movement; shows on the B2C catalog | As expected | Pass |
| TC-38 | Finished Products Inventory | Create product with a duplicate name, zero price, past expiry, B2B case without a price; then retail-only | Invalid values | First four refused with a message; retail-only product gets only a B2C offer | As expected | Pass |
| TC-39 | Adjust stock | Remove 1,000 pcs; "Receiving" with −5; then remove 6 as Manual adjustment | 60 pcs on hand | First two refused; on hand becomes 54 and the movement is logged | As expected | Pass |
| TC-40 | Edit product record | Rename to an existing product name; then deactivate and change category | Frozen wasabi 750g | Duplicate refused; product hidden from the B2C catalog; category saved | As expected | Pass |
| TC-41 | Money and quantity boxes | Read typed values with peso sign and commas | "₱12,500.50", "1,200" | 12500.50 and 1200 | As expected | Pass |
| TC-42 | Confirmation dialog | Check which buttons ask before acting | Verify, Void, Reject, Dispatch, Place order, Save, … / Search, Filter, Add to cart | All data-changing actions ask; search, filter and add to cart do not | As expected | Pass |
| TC-43 | Registration | Register with no confirmation, a different confirmation, then the same password | Password1 / Password2 / Password1 | First two refused; third creates the account | As expected | Pass |
| TC-44 | Payment reference | Leave the GCash / Maya / bank reference empty with only a screenshot; type an AUTO- reference; type GC-123 | Screenshot PNG | First two refused; the real reference is accepted | As expected | Pass |
| TC-45 | Order Receipts | Group B2B unpaid, B2C cancelled, B2C paid orders | 3 orders | B2C group first (paid, then cancelled), then B2B | As expected | Pass |
| TC-46 | Notifications | Delete one, delete read, delete all; try to delete another user's | 3 own + 1 other | Own ones deleted; the other user's stays | As expected | Pass |
| TC-47 | E-payment QR | Build the GCash QR for ₱2,007.04 and order RT-2026-0009; ask for a COD QR | GCASH / COD | QR Ph text with account, amount 2007.04, PHP, order number and a valid CRC; COD refused | As expected | Pass |
| TC-48 | Simulated e-wallet | Make a QR link for ₱512.50; change its amount; pay twice | GCASH | Changed link refused; one 13-digit reference, same on the second tap | As expected | Pass |
| TC-49 | Simulated e-wallet | Pay the exact total on the Maya screen, then place the order with that reference | MAYA | Provider status Succeeded, payment still Pending for Finance, wallet row linked to the payment | As expected | Pass |
| TC-50 | Stock limit | Add stock + 1; add all; add 1 more; change the cart line above stock; stock falls, then checkout | B2C | Each over-stock step refused ("Only N … available"); cart flags the line; checkout still says "Not enough stock" | As expected | Pass |
| TC-51 | Credit limit | Limit set just above the credit used; order by Bank transfer, then by Cash after delivery | B2B | Bank transfer accepted and uses no credit; cash after delivery refused naming the available credit and Bank transfer | As expected | Pass |
| TC-52 | B2B e-payments | B2B order by GCash; balance of a cheque order paid by Maya | B2B | GCash, Maya and cheque offered to partners; both payments Pending for Finance | As expected | Pass |
| TC-53 | Inventory status | Set one product to 0 on hand, then to fewer pieces than one B2B case; filter Out of stock, Low stock, needs restock | Purchasing | Both cases listed under Out of stock (B2B catalog also shows 0 cases); status rule out / B2B out / low / OK | As expected | Pass |
| TC-54 | One inventory | B2B order of cases for a product also sold to B2C | B2B | Stock drops by cases × pieces per case; B2C availability equals the same remaining pieces; only one inventory table | As expected | Pass |
| TC-55 | Add stock with expiration | Receive into an empty shelf, then an earlier batch, then a later batch; a past date; an invalid date | Purchasing | Empty shelf takes the new date; the earliest date on hand is kept (first to expire, first out); past and invalid dates are refused | As expected | Pass |
| TC-56 | Soft delete | Delete a notification, remove a cart line, place an order, revoke a role permission | Customer, Super Admin | Rows stay in the database (deleted_at / removed_at with reason / revoked_at) and disappear from normal views; the same product can be added again; re-granting restores the permission | As expected | Pass |
| TC-57 | Forgot password | Unknown email, registered email, sixth try within 15 minutes | Guest | "No account uses …"; request sent for a real account; sixth try refused ("Too many password requests") | As expected | Pass |

## Evidence to capture for the defence

Take these screenshots on your PC (Windows: Win+Shift+S) after resetting the database.

1. **Login lockout**
   - Log out. On the login page, type `finance@mki.ph` with a wrong password 6 times.
   - Screenshot the red message "Too many failed sign-in attempts. This account is locked for 15 more minutes."
   - Log in as `superadmin@mki.ph`, open User Management, then finance@mki.ph. Screenshot the red lock notice and the **Unlock sign-in** button.
   - Click it, then show that Finance can log in again. Also screenshot Audit Trail with the `auth.login_failed`, `auth.login_locked` and `auth.unlocked` rows.
2. **Credit limit / overdue block**
   - Log in as `partner@demo.mki.ph`. Screenshot Outstanding Balances: PO-2026-0001 overdue, available credit ₱39,703.99.
   - Add any product to the cart and check out. Screenshot the refusal "Your account has 1 overdue order(s)…".
3. **Auto-cancel**
   - As `customer@demo.mki.ph`, place a GCash order with any reference. As Finance, open Payment Verification and reject it.
   - The window is 24 hours. For the demo, go to Super Admin > System Settings > Order rules, set "Hours to fix a rejected or missing payment" to **1**, and save. Then run this in Command Prompt (it ages the rejected payment by 2 hours):
     `C:\xamppwebdev\mysql\bin\mysql.exe -u root metro_kitchen_db -e "UPDATE payments SET updated_at = NOW() - INTERVAL 2 HOUR WHERE status = 'rejected';"`
   - Wait one minute and reload any page. Screenshot the customer's order showing **Cancelled**, the status history "Cancelled automatically: payment was rejected and not resubmitted…", and Inventory History showing the stock coming back. Set the setting back to 24 afterwards.
4. **Test run**
   - Screenshot the output of `C:\xamppwebdev\php\php.exe tests\run_tests.php` (it should end with "56 of 56 passed").

## Manual checks in the browser

| ID | Page | Steps | Expected result | Status |
|---|---|---|---|---|
| M-01 | Every page, every role | Sign in as each demo account and open every sidebar page | No errors; pages load | Pass |
| M-02 | Login | Type a wrong password 5 times | Lockout message on the 6th try | Pass |
| M-03 | B2C order details | Open an order whose payment was rejected | Red notice with Finance's reason and the deadline; "Resubmit payment" form | Pass |
| M-04 | Purchasing order details | Open a pending order, click Reject order | Modal asks for a reason; order cancels and stock returns | Pass |
| M-05 | Purchasing dashboard | Open the dashboard | Delivery success rate, Items expiring soon, Order status funnel charts | Pass |
| M-06 | Finance dashboard | Open the dashboard | Receivables aging chart (Current, 1–30, 31–60, 60+ days) | Pass |
| M-07 | Super Admin dashboard | Open the dashboard | Order status funnel and delivery success rate | Pass |
| M-08 | Super Admin > B2B application (approved) | Change the credit limit | Saved and audited; partner's Outstanding Balances page shows available credit | Pass |
| M-09 | Super Admin > System Settings | Change free-delivery threshold, payment window, delivery attempts | Saved and used at checkout / by the rules | Pass |
| M-11 | Super Admin > User Management > a locked user | Open the user | Red "Sign-in is locked" notice and an Unlock sign-in button; after unlocking, the user signs in | Pass |
| M-12 | B2B > Outstanding Balances (partner@demo.mki.ph) | Open the page | PO-2026-0001 overdue, available credit PHP 139,703.99 of PHP 150,000 | Pass |
| M-13 | B2B > Outstanding Balances | Click Pay, choose Bank transfer, enter a reference, attach a slip, Send payment | Row shows Pending verification / Waiting for Finance; Finance sees it in Payment Verification | Pass |
| M-10 | Cart | Add items worth less than PHP 999 | "Add PHP X more for free delivery" hint | Pass |
| M-14 | Purchasing > Finished Products Inventory | Click the green Create product button, fill the form, Create product | Opens the new product page with "Product created with SKU FG-0NN"; a mistake (e.g. duplicate name) reopens the dialog with the error and the typed values | Pass |
| M-15 | Purchasing > a finished product > Adjust stock | Choose Remove stock and type a quantity | Type switches to Manual adjustment; "On hand after saving" updates as you type; more than on hand is blocked | Pass |
| M-16 | Purchasing > a finished product > Edit product record | Untick Active and save | Asks "Hide … from the B2C and B2B catalogs?"; after saving, an amber "inactive" notice shows | Pass |
| M-17 | Purchasing sidebar and dashboard | Sign in as Purchasing | No "Raw Materials Inventory" link; Low stock items counts finished products only; an older database loses `raw_material_inventory` on the next page load | Pass |
| M-18 | Finance > a payment > Verify payment | Open the dialog | Amount box shows "₱ 10,296.01" with the peso sign inside and commas | Pass |
| M-19 | Any money box (Create product, offer price, credit limit, delivery fee) | Type 12500 | Shows 12,500 while typing and 12,500.00 after leaving the box; saved as 12500.00 | Pass |
| M-20 | Any action button (Verify, Void, Reject, Dispatch, Place order, Save, Remove) | Click it | The system's own "…?" dialog asks first, with Go back and a "Yes, …" button in the action's color; Go back changes nothing | Pass |
| M-21 | Login, registration, Change password | Type a password and click the eye at the right of the box | Password shows as text; click again to hide it | Pass |
| M-22 | Create account / Register your business / Change password | Type different passwords in Password and Confirm password | "✗ The passwords do not match" under the box and the form will not submit; same passwords show "✓ Passwords match" | Pass |
| M-23 | B2B > Previous Orders (home) | Sign in as partner@demo.mki.ph | Only the list of past purchase orders with Order again; overdue warning when a balance is overdue | Pass |
| M-24 | B2C Shop / B2B Bulk Catalog | Open the product list | Every card has the same square photo box, names on two lines, buttons lined up at the bottom | Pass |
| M-25 | Checkout (GCash) | Leave the reference empty, attach only a screenshot, Place order | The browser asks for the reference; the server also refuses it; with the reference typed the order is placed | Pass |
| M-26 | Finance / Purchasing / Super Admin > Order Receipts | Open the page, then Print all | Receipts in "B2C retail receipts" and "B2B business receipts" groups with type (Official / Not yet paid / Cancelled); printed with a cover page per group; items on each receipt under category headings | Pass |
| M-27 | Any long list (inventory, orders, payments) | Open a list with more than 10 rows | "Showing 1–10 of N" with page numbers and previous / next arrows | Pass |
| M-28 | Product cards, cart, Quick Order | Click − and + | Quantity goes down / up, never below the minimum | Pass |
| M-29 | B2C / B2B > Notifications | Click the trash icon on one, then Delete read, then Delete all | Each asks for confirmation first, then the notifications are removed | Pass |
| M-30 | Checkout | Choose GCash, then Maya, then Bank transfer, then Cash on delivery | A QR with the exact total appears for the chosen e-payment and changes with the method; none for COD. Scanning it (checked with a QR reader) gives the payment details | Pass |
| M-31 | B2B > Outstanding Balances > Pay | Open the dialog; switch to GCash, Maya, Cheque | QR for the chosen e-payment with the balance and PO number; none for Cheque | Pass |
| M-32 | Super Admin > System Settings > E-payment accounts | Change the bank to BDO and save | Saved and audited; the QR and account shown to customers use the new details | Pass |
| M-33 | Checkout (phone) | Choose GCash, scan the QR with a phone camera, tap Pay | The GCash (simulation) screen shows the amount and a reference; within 3 seconds the checkout shows "Payment received" and fills in the reference | Pass |
| M-34 | Checkout | Click "Can't scan? Open the payment screen on this computer" and pay there | Same result without a phone | Pass |
| M-35 | Product page / cart / Quick Order | Type 20 when only 19 are available | Red "Only 19 available. Please lower the quantity." under the box at once; + stops at 19; Add to cart / Update quantities does nothing until lowered | Pass |
| M-36 | Cart and checkout | Stock drops below a quantity already in the cart | Line shows "Only N available"; Proceed to checkout and Place order are disabled with a red note | Pass |
| M-37 | B2B checkout above available credit | Cart above the ₱139,703.99 credit left (limit ₱150,000) | Amber note with the available credit; Cash/Cheque after delivery disabled; Bank transfer selected | Pass |
| M-38 | B2B > Outstanding Balances | Open "Why do I have an outstanding balance?" | Explains pay-after-delivery credit, the limit and that bank transfer uses none; Available credit shows used of limit | Pass |
| M-39 | B2B checkout | Open Payment method | GCash, Maya, Bank transfer, Cash after delivery, Cheque after delivery; GCash/Maya show the scannable QR like retail | Pass |
| M-40 | Purchasing > Finished Products Inventory | Open the page; click the Out of stock card; click Restock on a row | Out of stock and Low stock counts; red Out of stock / amber Low stock badges; Restock opens the product with Adjust stock (Add stock, Receiving) ready | Pass |
| M-41 | Purchasing > Low Stock Alerts | Open the page | Separate Out of stock and Low stock lists, each with Restock | Pass |
| M-42 | B2B product page / Inventory | Compare B2B and B2C availability of one product | B2B "19 cases available (117 pcs in stock)" = B2C "117 available"; inventory On hand shows "= 19 B2B cases of 6" | Pass |
| M-43 | Inventory vs B2B catalog | Frozen wasabi with 3 pcs left | B2B card: "Out of stock: only 3 pcs left, not enough for a case of 6"; inventory Out of stock filter lists it with "Out of stock for B2B" and Restock | Pass |
| M-44 | Adjust stock dialog | Restock Frozen wasabi (5 pc): Add stock 24, expiration date, DR #1234 | Only Add fields show (quantity, where from, expiration date, DR no., notes); preview "5 pc → 29 pc" in green; saved message shows the new count and expiration date; Remove 8 shows "-3 pc, not allowed" in red and disables Save | Pass |

## Raw output of the last run

```
TC-01  PASS Valid email and password signs in
TC-02  PASS Wrong password is refused
TC-03  PASS Account locks after max_login_attempts (5) failures, even with the right password
TC-04  PASS Lock is per account: other accounts still sign in
TC-04b PASS Lock lifts after 15 minutes (database clock moved forward 16 minutes)
TC-05  PASS Session older than session_hours (12) is signed out
TC-06  PASS Session within session_hours stays signed in
TC-07  PASS Expired product is hidden from the shop
TC-08  PASS Checkout refuses an expired product already in the cart
TC-09  PASS B2C order below PHP 999: VAT 12% added on top + PHP 49 delivery
TC-10  PASS B2C order of PHP 999 or more ships free
TC-11  PASS Finance rejects a GCash payment; the order stays open with payment Rejected
TC-12  PASS Customer cannot resubmit the same rejected reference
TC-13  PASS Customer resubmits a new reference; a new payment goes back to Pending
TC-14  PASS Another customer cannot resubmit on this order
TC-15  PASS Pending payment older than 24 h is NOT auto-cancelled (waiting for Finance)
TC-16  PASS Rejected payment not fixed within 24 h: order auto-cancelled, stock restored, payment voided
TC-17  PASS Purchasing cannot cancel without a reason
TC-18  PASS Purchasing rejects a pending order: cancelled, stock restored, COD payment voided
TC-19  PASS Purchasing can cancel an order that is being prepared, but not one already dispatched
TC-20  PASS Cancelling after Finance verified the payment records a pending refund
TC-21  PASS Third failed delivery cancels the order and restores stock (failed_delivery_restore)
TC-22  PASS Purchasing can cancel from Failed delivery
TC-22b PASS Demo data: partner@demo.mki.ph has a PHP 150,000 limit and one overdue order, so ordering is blocked
TC-32  PASS Partner pays the overdue balance by bank transfer: payment goes to Finance as Pending, order still blocked until verified
TC-33  PASS Finance verifies the balance payment: order Completed, overdue cleared, partner can order again
TC-23  PASS B2B order within the credit limit is accepted
TC-24  PASS B2B order that would exceed the credit limit is refused
TC-25  PASS B2B partner with an overdue order cannot order
TC-26  PASS B2B prices never include VAT: VAT 12% is added, no delivery fee
TC-27  PASS A GCash reference already used on another order is refused at checkout
TC-28  PASS A reference already used on another order is refused on resubmit
TC-29  PASS Auto-cancel also covers Preparing orders and is recorded as System, not the signed-in customer
TC-30  PASS B2B due date is set at delivery: delivery date + payment-term days
TC-31  PASS Super Admin can unlock a locked account; the user can sign in right away
TC-34  PASS Permission matrix lists staff roles only and refuses changes to customer / partner roles
TC-35  PASS Super Admin changes email: wrong password refused, duplicate refused, then changed and can sign in with it
TC-36  PASS Super Admin changes password: mismatch and weak passwords refused, strong one accepted
TC-37  PASS Purchasing creates a product: next FG SKU, B2C bottle + B2B case of 12 offers, opening stock as a Receiving movement
TC-38  PASS Create product refuses a duplicate name, a zero price, a past expiration date and a B2B case without a price
TC-39  PASS Adjust stock: removing more than on hand and "Receiving" with a negative quantity are refused; a valid removal is logged
TC-40  PASS Edit product record: renaming to an existing product name is refused; deactivating hides it from the B2C catalog
TC-41  PASS Money typed with a peso sign and commas is read correctly ("₱12,500.50" = 12500.5; "1,200" pieces = 1200)
TC-42  PASS Every action that changes data asks for confirmation; search, filter and add to cart do not
TC-43  PASS Registration needs the password typed twice: a missing or different confirmation is refused
TC-44  PASS GCash / Maya / bank transfer need the real reference: a screenshot alone or an AUTO- reference is refused
TC-45  PASS Order receipts are grouped by channel (B2C, then B2B) and by receipt type (official, not yet paid, cancelled)
TC-46  PASS Notifications: delete one, delete read, delete all; nobody can delete another user's notification
TC-47  PASS E-payment QR (QR Ph format) carries the receiving account, the exact amount and the order number, with a valid CRC
TC-48  PASS Simulated e-wallet: the QR link is signed (a changed amount is refused) and paying twice gives the same reference
TC-49  PASS Order paid on the simulated wallet: the provider confirms it automatically, but the payment still waits for Finance
TC-50  PASS Cart refuses more than the available stock (adding, adding again, and changing the quantity); checkout still refuses it too
TC-51  PASS Credit limit caps only pay-after-delivery orders: above the available credit, Bank transfer (pay now) is accepted and uses no credit, cash after delivery is refused
TC-52  PASS Business partners can pay by GCash and Maya too: a B2B order by GCash and an outstanding balance paid by Maya are accepted
TC-53  PASS Inventory shows Out of stock (none left, or less than one B2B case) separately from Low stock, matching what the B2B catalog shows
TC-54  PASS One inventory for both channels: a B2B case order lowers the same stock the B2C shop sells from
TC-55  PASS Add stock saves the batch expiration date: empty shelf takes the new date, a later batch keeps the earlier date, a past date is refused
TC-56  PASS Soft delete: deleted notifications, removed and ordered cart lines, and revoked permissions stay in the database, hidden from normal views
TC-57  PASS Forgot password: an email with no account is told so; a real account gets the request; 5 tries per 15 minutes per computer

59 of 59 passed (database: mki_t62, 2026-12-07 15:54)
```
