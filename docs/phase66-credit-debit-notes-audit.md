# Phase 6.6 — Credit Notes & Debit Notes Audit & Design

## Preliminary findings

| Area | Finding |
|------|---------|
| SalesReturn | Inventory restock only. `credit_note_reference` is **free-text**, not an accounting document. |
| Supplier returns | **Do not exist.** Debit notes link to supplier bills only. |
| AR | Invoice outstanding = `total − amount_paid` from receipt allocations. |
| AP | Bill outstanding = `total_amount − amount_paid` from payment allocations. |
| Mappings | `sales_returns` (4200), `tax_payable` (2200), `tax_receivable` (1400), `inventory`, `purchase_expense`, AR/AP. |
| Bank | No automatic refunds/payments from notes. |

## Design decisions

### Sales credit note journal (on post)

- Dr Sales Returns (`KEY_SALES_RETURNS`) for net-of-tax.
- Dr Tax Payable (`KEY_TAX_PAYABLE`) for tax portion (reduces output tax), when tax > 0.
- Cr Accounts Receivable for `total_amount` (once).

Applications to invoices are **allocation records only** (no second AR journal). Outstanding:

`invoice total − receipt allocations − credit note applications`.

Unallocated CN amount = customer credit balance (derived).

### Purchase debit note journal (on post)

- Dr Accounts Payable for `total_amount` (once).
- Cr Inventory and/or Purchase Expense by line type (net-of-tax).
- Cr Tax Receivable for tax portion when tax > 0.

Applications to bills are allocation records only. Outstanding:

`bill total − payment allocations − debit note applications`.

### Header fields

Additive: `sales_invoices.amount_credited`, `supplier_bills.amount_debited` — maintained from posted applications (like `amount_paid`).

### Sales return link

Optional `sales_return_id`. On post, set return’s `credit_note_reference` to the CN number if empty (does not rewrite return inventory).

### Limits

CN/DN totals cannot exceed remaining eligible invoice/bill value (total − paid − already credited/debited − other draft? only posted counts). Partial notes allowed. Duplicate qty adjustments rejected when return/item sources overlap.

## Rollback

1. Reverse all posted credit/debit notes in the UI (or via services).
2. `php artisan migrate:rollback --step=1` for `2026_11_24_180000_phase66_credit_debit_notes`.
3. Re-seed permissions if roles were updated (`RolePermissionSeeder`).

Do **not** truncate operational tables.

## Delivery verification (2026-11-24)

| Check | Result |
|-------|--------|
| PHPUnit full suite | 261 tests, 832 assertions, 4 skipped, 0 failures |
| Phase66 feature tests | 14 tests (1 skipped on SQLite concurrency) |
| MariaDB staging `scripts/verify_phase66_concurrency.php` | Migration OK; concurrent CN apply 1/1; concurrent DN post limit 1/1 |
| Supplier returns | Not present — free-text `supplier_return_reference` only |

## Remaining risks

- Draft notes are create/delete only (no in-place edit UI); corrections after post require reverse + replacement.
- Sales return item duplicate guards need a linked posted return; UI currently supports amount-level CN lines + optional return header link.
- Unallocated CN/DN balances are derived (not a separate ledger table) — statements include them.
- Storekeeper role intentionally has no CN/DN posting permissions.
