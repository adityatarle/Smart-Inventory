# Phase 6.4 — Accounts Receivable Audit & Design

## Pre-implementation findings

| Area | Finding |
|------|---------|
| SalesInvoice | Had binary `markPaid` setting `status=paid`, `amount_paid=total`. Totals live on invoice header; items unchanged. |
| SalesInvoiceService | Creates invoices / totals; no receipt ledger. |
| Customer | `payment_terms`, `credit_limit`; scoped via `ScopesSalesByCustomer`. |
| BankAccount / BankTransaction | Phase 6.3 cash books + journals; external inbound helper added for AR. |
| JournalService | Sole posting path; balanced lines; fiscal period gates. |
| SystemAccountMapping | `accounts_receivable` (1200), `customer_advances` (1210) already seeded. |
| Money / FiscalPeriodService / ActivityLogger | Reused unchanged. |
| payments.index | Placeholder only — not a duplicate AR system. |

## Design decisions

### Unallocated / advances

**Decision:** Derived balance only — `receipt.amount − allocated_amount` on posted, non-reversal receipts. No duplicate advance table.

### Allocation accounting (no double-count)

1. **Post receipt:** Dr Bank/Cash · Cr AR (allocated portion) · Cr Customer Advances (unallocated).
2. **Later allocate advance:** Dr Customer Advances · Cr AR (separate allocation journal).
3. Bank book attached to the same receipt journal via `BankTransactionService::recordExternalInboundDeposit` (no second bank journal).

### Invoice payment status

Derived exclusively from posted receipt allocations via `AccountsReceivableService::applyAllocationToInvoice`. Legacy `markPaid` redirects into receipt create — never sets `amount_paid` directly.

### Historical invoices

Existing invoices keep historical `amount_paid` / status. No auto-posting or silent mark-paid of history.

## Limitations

- SQLite PHPUnit does not prove InnoDB row-lock concurrency; use `scripts/verify_phase64_concurrency.php` on MariaDB.
- Allocation journal date uses `now()`; closed current period blocks advance allocation even if the original receipt date was open.
- Reversal documents are posted with `reverses_id` set and are excluded from unallocated-advance calculations.
- Credit notes / sales returns are not yet AR credit adjustments (Phase 6.5+).
- Re-run `RolePermissionSeeder` (or sync permissions) so existing roles receive new AR permission slugs.

## Rollback

1. Reverse any posted receipts in UI/API.
2. `php artisan migrate:rollback --step=1` drops `customer_receipt_allocations` then `customer_receipts`.
3. Permissions remain harmless if unused; re-seed roles optional.
