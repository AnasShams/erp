# Try-out guide: the whole app

Follow the parts in order, because later steps and numbers depend on earlier ones.
Write OK, or what felt wrong, in the Result column. The numbers assume freshly loaded demo data. Parts 3 to 5 were re-checked by script after the VAT and money changes (cash 7,000.00, bank 25,345.00, inventory 14,900.00, profit 1,695.00); Part 13 is new and has not been walked by a person yet.

This guide covers the business screens. For signup, invitations, roles, the platform portal, plans, accounting-firm access and support access, see `docs/SAAS_WALKTHROUGH.md`. To do all of this on the Render site instead of your own machine, read `docs/TRY_ON_RENDER.md` first.

## Start

```bash
php artisan serve
```

Open http://127.0.0.1:8000. Password for every demo account is `password`.
(On a new machine, run `./bin/setup-local.sh` once first.)

Sign out and back in to change role. To keep two roles open at once, use a normal and a private window.

| Account | Name | Does |
|---|---|---|
| admin@erp.test | Admin | companies, users, partners, products, audit log. Cannot run transactions |
| sales@erp.test | Sam Sales | sales orders and customer invoices |
| purchasing@erp.test | Paula Purchasing | purchase orders and vendor bills |
| warehouse@erp.test | Wally Warehouse | receive, deliver, reverse, adjust stock |
| accountant@erp.test | Alex Accountant | payments, voids, journal, accounts |

Demo data: Demo Company with warehouses MAIN and SEC, 4 partners, 3 products (20 laptops, 100 mice,
50 keyboards in MAIN), cash 5,000 and bank 25,000.

To start over (**erases everything in `erp_saas`**):

```bash
php artisan migrate:fresh --seed --force
```

## Part 1: first look

| # | Sign in as | Do | Expect | Result |
|---|---|---|---|---|
| 1 | admin | Sign in with a wrong password first, then the right one | "Wrong email or password", then the dashboard | |
| 2 | admin | Read the dashboard | 3 products, 4 customers & suppliers, no open orders | |
| 3 | each role | Sign in as each of the five and compare the left menu | each sees only its own screens | |

## Part 2: customers, suppliers, products

| # | Sign in as | Do | Expect | Result |
|---|---|---|---|---|
| 4 | admin | Customers & suppliers > New partner: "Riyadh Mart", Customer | Partner created | |
| 5 | admin | New partner: "Gulf Parts", Supplier. Then Edit it and add a phone | saved | |
| 6 | admin | Search "Gulf", then filter by type Supplier | list narrows | |
| 7 | admin | New partner "Delete Me", then Delete it | removed | |
| 8 | admin | Products > New product: SKU MON-001, "Monitor", sale price 450, reorder level 3 | created, 0 on hand | |
| 9 | admin | New product with SKU LAP-001 | refused: SKU already taken | |
| 10 | admin | New product SKU TMP-1, then Delete it | removed | |
| 11 | admin | Delete LAP-001 | refused: it has stock history | |
| 12 | admin | Edit "Northwind Traders", untick Active. Start a sales order as sales | Northwind is not offered. Tick Active again as admin | |

## Part 3: buy

| # | Sign in as | Do | Expect | Result |
|---|---|---|---|---|
| 13 | purchasing | Purchase orders > New: Globex, MAIN, 50 x Wireless Mouse at 10.00, + Add line, 10 x Monitor at 300 > Save as draft | PO-000001, total 3,500.00 | |
| 14 | purchasing | Confirm | status confirmed | |
| 15 | warehouse | Open PO-000001 > Receive goods | received | |
| 16 | warehouse | Products, then Stock ledger | mouse 150 at avg cost 8.67, monitor 10 at 300; two receipt rows | |
| 17 | purchasing | Open PO-000001 > Create vendor bill | BILL-000001, 3,500.00 | |
| 18 | accountant | Invoices & bills > BILL-000001: pay 500 by bank | status partial, balance 3,000.00 | |
| 19 | accountant | Pay the remaining 3,000 by bank | status paid, payment form disappears | |

## Part 4: sell

| # | Sign in as | Do | Expect | Result |
|---|---|---|---|---|
| 20 | sales | Sales orders > New: Acme, MAIN, 5 x Laptop at 899 and 3 x Monitor at 450 > Save as draft, Confirm | SO-000001, total 5,845.00 | |
| 21 | warehouse | Open SO-000001 > Deliver goods | laptop 15, monitor 7 | |
| 22 | sales | Open SO-000001 > Create invoice | INV-000001, 5,845.00 | |
| 23 | accountant | Pay 2,000 by cash, reference "R-1" | status partial, balance 3,845.00 | |
| 24 | admin | Dashboard | customers owe us 3,845.00 | |
| 25 | accountant | Pay the remaining 3,845 by bank | status paid | |
| 26 | admin | Customers & suppliers > Delete Acme | refused: it has orders | |

## Part 5: check the books

| # | Sign in as | Do | Expect | Result |
|---|---|---|---|---|
| 27 | accountant | Chart of accounts | Cash 7,000.00; Bank 25,345.00; Receivable 0.00; Inventory 14,900.00; Payable 0.00 | |
| 28 | accountant | Trial balance | Balanced; revenue 5,845.00, expenses 4,150.00, profit 1,695.00 | |
| 29 | accountant | Journal > open any entry | debit and credit lines; no Reverse button on entries made by documents | |

## Part 6: undo a sale

| # | Sign in as | Do | Expect | Result |
|---|---|---|---|---|
| 30 | sales | New order: Northwind, MAIN, 2 x Keyboard at 79 > Save, Confirm | SO-000002, 158.00 | |
| 31 | warehouse, then sales | Deliver, then Create invoice | keyboards 48; INV-000002 | |
| 32 | accountant | On INV-000002, try to pay 9,999 | the browser stops you: more than the balance | |
| 33 | accountant | Pay 158 by bank, then look for a Void button | status paid; no Void button while money is recorded | |
| 34 | accountant | Reverse the payment | balance 158.00 again; payment marked reversed | |
| 35 | accountant | Void invoice | cancelled; SO-000002 goes back to delivered | |
| 36 | warehouse | Open SO-000002 > Reverse delivery | keyboards 50; order confirmed | |
| 37 | sales | Open SO-000002 > Cancel order | cancelled | |

## Part 7: undo a purchase

| # | Sign in as | Do | Expect | Result |
|---|---|---|---|---|
| 38 | purchasing | New order: Initech, MAIN, 10 x Keyboard at 40 > Save, Confirm | PO-000002, 400.00 | |
| 39 | warehouse, then purchasing | Receive goods, then Create vendor bill | keyboards 60 at avg 35.83; BILL-000002 | |
| 40 | accountant | Void BILL-000002 | cancelled; order back to received | |
| 41 | warehouse | Open PO-000002 > Reverse receipt | keyboards 50 at avg 35.00 | |
| 42 | purchasing | Cancel order | cancelled | |

## Part 8: things it should refuse

| # | Sign in as | Do | Expect | Result |
|---|---|---|---|---|
| 43 | sales, then warehouse | Order 500 laptops (SO-000003), confirm, deliver | "Not enough stock". Cancel the order | |
| 44 | sales, then warehouse | Order 1 laptop from warehouse SEC (SO-000004), confirm, deliver | "Not enough stock": SEC is empty. Cancel the order | |
| 45 | sales | Save a draft order (SO-000005), then Delete it | gone; the number is not reused | |
| 46 | warehouse | Type `/sales/create` after the site address | 403, not allowed | |

## Part 9: stock adjustments and journal

| # | Sign in as | Do | Expect | Result |
|---|---|---|---|---|
| 47 | warehouse | Stock ledger > Adjust stock: Keyboard, MAIN, -2, "Damaged" | keyboards 48 | |
| 48 | warehouse | Adjust: Monitor, MAIN, -5, "Stock count" | monitors 2; dashboard lists Monitor under Low stock | |
| 49 | warehouse | Adjust: Monitor, MAIN, -1000, any reason | "Not enough stock" | |
| 50 | accountant | Journal > Manual entry: 6000 debit 120, 1000 credit 120 > Post entry | posted | |
| 51 | accountant | Open that entry > Reverse this entry | an opposite entry; both stay in the journal | |
| 52 | accountant | Manual entry: 6000 debit 100, 1000 credit 90 | refused: not balanced | |
| 53 | accountant | Trial balance | still balanced | |

## Part 10: users, roles, audit

| # | Sign in as | Do | Expect | Result |
|---|---|---|---|---|
| 54 | admin | Users > New user: "Nora", nora@erp.test, role Sales, password of 8+ characters | created | |
| 55 | Nora (private window) | Sign in | sees the sales menu | |
| 56 | admin | Edit Nora, untick Active. Nora then clicks any link | Nora is signed out and cannot sign in again | |
| 57 | admin | Edit your own user: change role to Sales, untick Active, Save | ignored: you stay an active admin | |
| 58 | admin | Roles & permissions | read-only table of who may do what | |
| 59 | admin | Audit log, then filter by a record type | who changed what, with the new values | |

## Part 11: several companies

| # | Sign in as | Do | Expect | Result |
|---|---|---|---|---|
| 60 | admin | Companies > "Branch Co" > Create company | created with accounts and a warehouse | |
| 61 | admin | Under Branch Co, tick Sam Sales > Save access | saved | |
| 62 | admin | Sidebar: choose Branch Co > Switch company | no Demo partners, products or orders | |
| 63 | admin | Add customer "Branch Customer" and a product with SKU LAP-001, price 100 | allowed, although Demo Company has that SKU | |
| 64 | sales | Switch to Branch Co, create an order | numbered SO-000001 again | |
| 65 | sales | Copy that order's address, switch to Demo Company, paste it | "Not found" | |
| 66 | admin | In Branch Co, open the Audit log | only Branch Co changes | |

After signing in you land in the first company by name, so "Branch Co" comes before "Demo Company".
Check the sidebar before entering anything.

## Part 12: lockout

| # | Sign in as | Do | Expect | Result |
|---|---|---|---|---|
| 67 | accountant | Enter a wrong password six times quickly | "Too many attempts" with a countdown | |

## Part 13: VAT, credit notes, reports, closing, bank (added after the first version of this guide)

Start from a fresh reset, then do Parts 1 to 4 first so there is data. Sign in as admin for the first three steps, as accountant after.

| # | Sign in as | Do | Expect | Result |
|---|---|---|---|---|
| 68 | admin | Companies > VAT: rate 15, number 300000000000003 > Save VAT. Then try number 12345 | saved; the second is refused (15 digits, starts and ends with 3) | |
| 69 | admin | Products > New: SKU SVC-1, "Training", VAT: Zero-rated. Another: SKU EXM-1, "Insurance", VAT: Exempt | created | |
| 70 | sales | New sale to Acme: 2 x Keyboard at 79 and 1 x Training at 100 > Confirm. (Add stock for Training first as warehouse if delivery is refused) > Deliver > Create invoice | VAT 23.70 on the keyboards only: total 281.70 | |
| 71 | accountant | Open that invoice > Print / PDF | amount before VAT 258.00, "of which zero-rated 100.00", VAT 15%, a QR code at the bottom | |
| 72 | accountant | Same invoice > Credit note: amount 79, reason "Returned" | credit total 86.26 (79 plus 7.26, its share of the invoice's VAT in proportion to the whole 258.00); balance falls by that | |
| 73 | accountant | Try a credit note larger than the balance | refused with the open balance | |
| 74 | accountant | Accounting > VAT report for this month | sales by treatment, VAT to pay after the credit note | |
| 75 | accountant | Profit and loss, Balance sheet, Receivables ageing | figures agree with the trial balance; the balance sheet shows no "Out of balance" | |
| 76 | accountant | Accounting > Close periods: close through yesterday | saved; history row appears | |
| 77 | accountant | Journal > New entry dated before the closing date | refused: books closed through that date | |
| 78 | accountant | Close periods: leave the date empty > Save | reopened; the same entry is now accepted | |
| 79 | accountant | Bank reconciliation: import a CSV with lines "2026-01-01,Test,100.00" and a bad line | the bad file imports nothing; fix it and import; then Auto-match | |
| 80 | admin | Accountant access: copy the connection code; Support access: open for 1 hour | page shows both; closing the window works | |

## What is missing

Known gaps, so you do not spend time looking for them. Add a priority (must / later / no) from your testing.

### Needed before any customer can use it

| Gap | Priority |
|---|---|
| VAT: tax codes, tax on lines, VAT accounts, VAT return | |
| Invoices and bills without an order (services, expenses) | |
| Credit notes and debit notes (today only void) | |
| Partial delivery, receipt and invoicing; editing an order | |
| Printable / PDF invoices, company logo and details | |
| Profit and loss, balance sheet, general ledger, ageing, customer statements | |
| Opening balances and import from Excel / Zoho / Wafeq | |
| Editable chart of accounts and per-company account settings screen | |
| Adding warehouses, moving stock between them, stock per warehouse | |
| Fiscal periods and year-end close | |
| Bank reconciliation | |
| Password reset, 2FA; remove the demo logins shown on the sign-in page | |
| Tamper-proof audit log, backups, CI | |
| Customer sign-up (new organisation), subscription billing | |
| ZATCA e-invoicing (you plan this later) | |
| Arabic / RTL (planned last) | |

### Board proposal promises not started

Multi-currency, quotations, leads / CRM, price lists, RFQs, three-way match, document template editor, AI assistant, API, CSV import.

### Weaknesses in what exists

| Issue | Priority |
|---|---|
| Received goods reach the ledger only when billed, so stock and ledger differ in between | |
| Journal "Source" and the audit log show internal IDs, not document numbers | |
| Quantities (not money) are still calculated as floating point | |
| A user removed from every company sees an error page with no sign-out button | |
| No search on orders or invoices; product and partner dropdowns list everything | |

## Your notes

| Screen | What happened | What you expected |
|---|---|---|
| | | |
