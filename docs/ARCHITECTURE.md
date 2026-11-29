# Architecture

## The idea

An ERP is business modules that share one database and one set of rules. When something happens in
one module (goods are delivered), the other modules react (stock goes down, cost of goods sold is
booked). Here that is done with plain service classes inside one Laravel app (a modular monolith).

```
Browser -> Route -> Middleware (auth + role check) -> Controller -> Service -> Models -> PostgreSQL
                                                         |             |
                                                    validation     business rules + DB transaction
```

## Layers and where to find them

| Layer | Folder | Job |
|---|---|---|
| Routes | `routes/web.php` | URL to controller, wrapped in `auth` and `RequireModule:<module>` |
| Middleware | `app/Http/Middleware/RequireModule.php` | Blocks users whose role cannot open a module |
| Controllers | `app/Http/Controllers` | Validate input, call a service, return a view. No business rules. |
| Services | `app/Services` | All business rules, each action in one DB transaction |
| Models | `app/Models` | Tables, relations, casts. `Auditable` trait logs changes. |
| Views | `resources/views` | Plain Blade, no build step |
| Config | `config/erp.php` | Roles and which modules each role can open |

## Services

- `Numbering`: gap-free document numbers (SO-000001) using a row lock on `sequences`.
- `StockService`: writes to the stock ledger, refuses to go below zero.
- `AccountingService`: posts balanced journal entries, builds the trial balance.
- `SalesService`: confirm, deliver, invoice, cancel.
- `PurchaseService`: confirm, receive, bill, cancel.
- `InvoiceService`: payments for invoices and vendor bills.

## Document workflows

```
Sales order     draft -> confirmed -> delivered -> invoiced          (or cancelled before delivery)
Purchase order  draft -> confirmed -> received  -> billed            (or cancelled before receipt)
Invoice / bill  posted -> paid                                       (partial payments keep it posted)
```

An action is only allowed from the right status, so a draft cannot be delivered and a delivered
order cannot be cancelled. The service re-reads the order with a row lock first, so two users
clicking at once cannot both succeed.

## What each step writes

| Action | Stock ledger | Journal entry (debit / credit) |
|---|---|---|
| Purchase: receive goods | + quantity, product cost becomes weighted average | none |
| Purchase: create vendor bill | none | 1200 Inventory / 2000 Accounts Payable |
| Pay vendor bill | none | 2000 Accounts Payable / 1000 Cash or 1010 Bank |
| Sales: deliver goods | - quantity at current cost | 5000 Cost of Goods Sold / 1200 Inventory |
| Sales: create invoice | none | 1100 Accounts Receivable / 4000 Sales Revenue |
| Customer payment | none | 1000 Cash or 1010 Bank / 1100 Accounts Receivable |
| Stock adjustment (+) | + quantity | 1200 Inventory / 5100 Inventory Adjustments |
| Stock adjustment (-) | - quantity | 5100 Inventory Adjustments / 1200 Inventory |

## Four ideas worth understanding

1. **Stock is a ledger.** `stock_moves` only ever gets new rows. On hand is `SUM(quantity)`. There is no
   quantity column to drift out of sync, and every number can be traced to a document.
2. **Double entry.** Every journal entry must have debits equal to credits or `AccountingService` throws.
   The trial balance page proves the whole ledger still adds up.
3. **Transactions.** Each service action runs in `DB::transaction`. If delivery fails halfway (not enough
   stock on line 3), nothing is saved: no stock moves, no journal entry, status unchanged.
4. **Concurrency.** `lockForUpdate()` on the order, product and sequence rows stops two requests from
   double-delivering the same order, overselling the same stock, or reusing a document number.

## Database

```
users --< audit_logs                       partners --< sales_orders --< sales_order_lines >-- products
warehouses --< stock_moves >-- products    partners --< purchase_orders --< purchase_order_lines >-- products
accounts --< journal_lines >-- journal_entries     sales_orders / purchase_orders --< invoices --< payments
sequences (document numbering)             stock_moves.reference and journal_entries.source point back to the document
```

## Known simplifications (good next exercises)

- One average cost per product across warehouses (no FIFO or per-warehouse valuation).
- No taxes, discounts, currencies or partial deliveries and receipts.
- Orders cannot be edited after creation; delete a draft and create it again.
- Roles are checked per module, not per action (a warehouse user can also confirm an order).
- Purchase receipts are not posted to accounting until the bill (no goods-received-not-invoiced account).
- No period closing, so journal entries can be posted to any date.
- Search uses `ilike`, which is PostgreSQL only.
- Ideas: spatie/laravel-permission for fine-grained permissions, queued PDF invoices, a REST API with
  Sanctum, returns and credit notes, Livewire or Inertia for a richer UI.
