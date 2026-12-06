# Test cases and results

System: MKI / Top Tokyo Grocers (PHP + MySQL). Tested on 2026-12-06 with PHP 8.3 and MariaDB, on a fresh database built from `database/metro_kitchen_db.sql` and `database/demo_data.sql`.

**Result: 27 of 27 passed.**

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
| TC-09 | VAT / delivery | B2C order below PHP 1,500 | 1 item, COD | Total = subtotal + 12% VAT + PHP 80 | As expected | Pass |
| TC-10 | Free delivery | B2C order of PHP 1,500 or more | qty to reach PHP 1,500 | Delivery fee PHP 0 | As expected | Pass |
| TC-11 | Rejected payment | Finance rejects a GCash payment | ref GC-1111 | Payment Rejected, order stays Pending, customer notified | As expected | Pass |
| TC-12 | Rejected payment | Customer resubmits the same reference | GC-1111 | Refused: "That reference was already rejected…" | As expected | Pass |
| TC-13 | Rejected payment | Customer resubmits a new reference and proof | GC-2222 | New payment row with status Pending; old one kept as history | As expected | Pass |
| TC-14 | Rejected payment | Another account tries to resubmit on that order | partner@demo.mki.ph | "Order not found." | As expected | Pass |
| TC-15 | Auto-cancel | Payment still Pending (waiting for Finance) after 30 h | — | Order NOT cancelled | As expected | Pass |
| TC-16 | Auto-cancel | Payment Rejected and not fixed for 25 h | Maya order | Order Cancelled, stock restored (`cancellation_restore`), payment Voided | As expected | Pass |
| TC-17 | Purchasing cancel | Reject a pending order with no reason | — | Refused: reason required | As expected | Pass |
| TC-18 | Purchasing cancel | Reject a pending order with a reason | "Customer unreachable…" | Cancelled, stock restored, COD payment Voided, customer notified | As expected | Pass |
| TC-19 | Purchasing cancel | Cancel an order that is Preparing | — | Refused (only Pending, Confirmed, Failed delivery) | As expected | Pass |
| TC-20 | Purchasing cancel | Cancel a Confirmed order whose GCash payment was verified | — | Cancelled, pending refund recorded for Finance | As expected | Pass |
| TC-21 | Failed deliveries | Dispatch and fail delivery 3 times | "Nobody home" | Attempts 1–2: Failed delivery; attempt 3: Cancelled, stock restored (`failed_delivery_restore`) | As expected | Pass |
| TC-22 | Purchasing cancel | Cancel from Failed delivery | "Customer moved away" | Cancelled | As expected | Pass |
| TC-23 | B2B credit limit | Order within the limit | limit PHP 100,000 | Order accepted | As expected | Pass |
| TC-24 | B2B credit limit | Order that would exceed the limit | limit = outstanding + PHP 100 | Refused, shows limit, outstanding and available credit | As expected | Pass |
| TC-25 | B2B overdue | Order while an unpaid order is past its due date | — | Refused: "… overdue order(s) …" | As expected | Pass |
| TC-26 | VAT (B2B) | Check a B2B order's totals | — | Total = subtotal + 12% VAT, no delivery fee | As expected | Pass |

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
| M-10 | Cart | Add items worth less than PHP 1,500 | "Add PHP X more for free delivery" hint | Pass |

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
TC-09  PASS B2C order below PHP 1,500: VAT 12% added on top + PHP 80 delivery
TC-10  PASS B2C order of PHP 1,500 or more ships free
TC-11  PASS Finance rejects a GCash payment; the order stays open with payment Rejected
TC-12  PASS Customer cannot resubmit the same rejected reference
TC-13  PASS Customer resubmits a new reference; a new payment goes back to Pending
TC-14  PASS Another customer cannot resubmit on this order
TC-15  PASS Pending payment older than 24 h is NOT auto-cancelled (waiting for Finance)
TC-16  PASS Rejected payment not fixed within 24 h: order auto-cancelled, stock restored, payment voided
TC-17  PASS Purchasing cannot cancel without a reason
TC-18  PASS Purchasing rejects a pending order: cancelled, stock restored, COD payment voided
TC-19  PASS Purchasing cannot cancel an order that is being prepared
TC-20  PASS Cancelling after Finance verified the payment records a pending refund
TC-21  PASS Third failed delivery cancels the order and restores stock (failed_delivery_restore)
TC-22  PASS Purchasing can cancel from Failed delivery
TC-23  PASS B2B order within the credit limit is accepted
TC-24  PASS B2B order that would exceed the credit limit is refused
TC-25  PASS B2B partner with an overdue order cannot order
TC-26  PASS B2B prices never include VAT: VAT 12% is added, no delivery fee

27 of 27 passed (database: metro_kitchen_test, 2026-12-06 17:44)
```
