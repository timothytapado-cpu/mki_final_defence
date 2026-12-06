# System diagrams, ERD and data dictionary

Diagrams for the PHP/MySQL system in `SAD-SYSTEM-FOR-MKI/`, drawn from `database/metro_kitchen_db.sql` and `includes/services/*.php`
(including the December 2026 revisions: Purchasing cancel, 3-attempt delivery limit, 24-hour auto-cancel, payment resubmission,
expired-product block, B2B credit limit, login lockout and session timeout).

| File | What it is |
|---|---|
| `png/12-architecture.png` | System architecture (layers on XAMPP) |
| `png/01-context-diagram.png` | Context diagram |
| `png/00-dfd-legend.png` | DFD legend (Gane-Sarson) |
| `png/02-dfd-level-0.png` | DFD Level 0 |
| `png/03-dfd-level-1-orders.png` | DFD Level 1 of 3.0 Process Orders and Fulfillment |
| `png/04-dfd-level-1-payments.png` | DFD Level 1 of 4.0 Manage Payments and Receivables |
| `png/05-dfd-level-2-checkout.png` | DFD Level 2 of 3.2 Place Order (Checkout) |
| `png/06-erd-overview.png` | ERD overview, all 42 tables (keys only) |
| `png/07-erd-*.png` | Detailed ERD per module (all columns) |
| `png/08-use-case-customers.png`, `png/08-use-case-staff.png` | Use case diagrams |
| `png/09-order-state.png` | Order status state diagram |
| `png/10-payment-state.png` | Payment status state diagram |
| `png/11-checkout-sequence.png` | Checkout sequence diagram |
| `data-dictionary.md` / `.json` | Data dictionary of every table and column |
| `MKI-System-Diagrams-and-ERD.docx` | Everything above in one Word document, with captions |

## Regenerating

Sources are Python scripts that write Graphviz (`src/*.dot`) and SVG files: `dfd.py` (context and DFDs), `erd.py` (ERD and data
dictionary, parsed from the SQL schema, so a schema change shows up on the next run), `uml.py` (use case, state, sequence and architecture).
`make-docx.js` builds the Word file.

```bash
./build.sh MKI-System-Diagrams-and-ERD.docx
```

Needs Python 3 with Pillow, Graphviz (`dot`), and Node.js with the `docx` and `playwright` packages.
