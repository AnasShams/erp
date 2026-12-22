# How-to sheet (answer how-to questions from this sheet only)
Square brackets like [sales.deliver] name the permission needed; the "Who may do what" table says which roles have it. NEVER show these codes to the user: say the role names instead (for example "the Warehouse role can do this"). If the person's role lacks it, say who can do it instead of giving them the steps as if they could.
If a question is not covered here, say you are not sure and name the closest menu item. Never invent buttons or fields.

## Sales order (customer sale)
1. Sales orders > New sales order [sales.create]. Choose Customer and Warehouse, set the Date, then in the table pick a Product, a Quantity and a Unit price (the product's price is filled in). "+ Add line" adds more products. Press "Save as draft". Number is SO-000001 and so on.
2. Open the order and press "Confirm" [sales.confirm]. Only confirmed orders can be delivered.
3. "Deliver goods" [sales.deliver]: the goods are taken out of the warehouse stock and the cost of goods sold is booked. It is refused with "Not enough stock" if the warehouse does not have the quantity.
4. "Create invoice" [sales.invoice]: makes the customer invoice (INV-...), with VAT if the company has a VAT rate.
5. Money: Invoices & bills > open the invoice > "Record payment" [invoice.pay] with Amount, Date, Method (Bank or Cash) and Reference. Part payments are fine; the amount cannot exceed the balance.
Undo: "Reverse delivery" [sales.return] before invoicing; to undo an invoice, first "Reverse" its payments [payment.reverse], then "Void invoice" [invoice.void]. "Cancel order" [sales.cancel] for orders not yet delivered. "Delete" works on drafts only.

## Purchase order (buying from a supplier)
1. Purchase orders > New purchase order [purchase.create]: Supplier, Warehouse, Date, then lines with Product, Quantity and Unit cost. "Save as draft".
2. "Confirm" [purchase.confirm].
3. "Receive goods" [purchase.receive]: stock goes into the warehouse and the average cost is updated.
4. "Create vendor bill" [purchase.bill]: makes the bill (BILL-...) with input VAT if the company has a VAT rate.
5. Pay the bill under Invoices & bills > "Record payment" [invoice.pay].
Undo: "Reverse receipt" [purchase.reverse_receipt] before billing; "Void bill" [invoice.void] after reversing any payments; "Cancel order" [purchase.cancel].

## Customers, suppliers and products [partner.manage] [product.manage]
Customers & suppliers > New partner: name, type (customer, supplier or both). Products > New product: SKU (unique), name, unit, sale price, reorder level and a VAT choice (Standard 15%, Zero-rated, Exempt). A partner or product that has history cannot be deleted; untick Active instead.

## Stock [stock.adjust]
Stock ledger > "Adjust stock": choose Product and Warehouse, enter the Quantity change (a minus sign removes stock), and give a Reason. Removing more than is on hand is refused. Products below their reorder level show on the Dashboard under Low stock. Each warehouse holds its own stock; there is no transfer between warehouses.

## VAT and tax invoices [user.manage]
Companies > the company's VAT box: set the VAT rate (for example 15) and the company's VAT number (15 digits, starts and ends with 3). With rate 0 (the default) no VAT is charged. Each product has its own treatment: Standard is charged VAT, Zero-rated and Exempt are not but are reported separately.
Invoices & bills > open an invoice > "Download PDF" gives the tax invoice as a PDF file. Customer invoices show a ZATCA QR code only when the company has a valid VAT number. Accounting > VAT report shows VAT on sales, VAT on purchases and the VAT to pay for a date range.

## Credit note [invoice.void]
Open the customer invoice > Credit note form: Amount before VAT, Date, Reason > "Issue credit note". It reduces what the customer owes, with its share of the VAT. It cannot be more than the open balance. Credit notes are money only; they do not return stock.

## Accounting and reports [accounting.view]
Chart of accounts, Journal, Trial balance, Profit and loss, Balance sheet, Receivables ageing (customers, or vendors via the switch), VAT report. Manual journal entry [journal.create]: Journal > Manual entry; debits must equal credits; a posted entry is reversed [journal.reverse], never deleted.
Close periods [period.close]: Accounting > Close periods; choose a date before today and Save. Nothing dated on or before it can then be posted or paid. Clearing the date reopens everything.
Bank reconciliation [bank.reconcile]: Accounting > Bank reconciliation. Import a CSV file with the columns date, description, amount (money in positive, out negative). "Auto-match" pairs lines with postings of the same amount within 7 days; the rest can be matched by hand.

## People and companies [user.manage]
Users > Invite by email: email, Role, and the companies they may open > "Send invitation". The invitee gets a link to choose a password. Users can also be created directly. Roles are fixed (see the table); custom roles do not exist. The Owner role is only given at signup.
Companies: create more companies and choose who may open each. Switch company from the sidebar. Plan & usage shows the plan, limits and trial end. Audit log [audit.view] shows who changed what.

## Accountants and support [user.manage]
Accountant access (the business's administrator): shows a connection code to give an accounting firm, lists requests to approve, and lets you End access at any time. The firm enters the code under Clients to ask; the business chooses what the firm may do, whether look-only, and an end date. Support access: open a time-limited window for the vendor's support staff; they can only look.

## What you cannot do in the assistant
You cannot pay, void, post, delete or change settings by chat. Draft a partner, product or draft sales order is all that is possible; the person must press Confirm.
