# Phase 6.5 — Accounts Payable Audit & Design

## Preliminary findings

| Area | Finding |
|------|---------|
| Supplier | `code`, `payment_terms`, POs; no AP balance fields. |
| PurchaseOrder / Items | Statuses through receive; `unit_cost`, qty, discount/tax percents, `received_quantity`. Totals via DocumentPricing. |
| GoodsReceipt / Items | Inventory receive only (`accepted_quantity`). **No AP / GL posting on GRN** — preserve this. |
| Phase 6.4 AR | Draft→post→allocate→reverse; derived advances; Dr Bank Cr AR/Advances; bank via `recordExternalInboundDeposit`; invoice `amount_paid` from allocations. |
| Mappings | `accounts_payable` (2100), `supplier_advances` (2110), `inventory` (1300), `purchase_expense` (5200), `tax_receivable` (1400). |
| Bank | Inbound external helper exists; **outbound external withdrawal must be added** for supplier payments (same journal, no double post). |
| Tolerances | None in system — **strict** qty/price match; mismatches rejected with explicit errors. |

## Design decisions

### Advances

Derived: `payment.amount − allocated_amount` on posted, non-reversal payments. No advance table.

### Bill posting journal

- Dr Inventory (lines with `line_type=inventory`) and/or Purchase Expense (`line_type=expense`) for net-of-tax line amounts.
- Dr Tax Receivable for bill `tax_amount` when positive.
- Cr Accounts Payable for `total_amount`.

Line type defaults: `inventory` when `product_id` set, else `expense`. Override allowed on draft lines.

### Payment posting journal

- Dr AP (allocated) · Dr Supplier Advances (unallocated) · Cr Bank/Cash.
- Later allocate: Dr AP · Cr Supplier Advances.
- Bank book: `recordExternalOutboundWithdrawal` on the same journal.

### Supplier invoice uniqueness

Unique `(supplier_id, supplier_invoice_number)` among bills whose status is **not** `cancelled` or `reversed`. Enforced in service with row lock; no silent overwrite.

### Three-way matching

When PO and/or GRN linked:

| Check | Rule |
|-------|------|
| Price | Bill unit price must equal PO item `unit_cost` (Money). |
| Quantity | Cumulative billed qty for a PO/GRN item ≤ GRN `accepted_quantity` (if GRN) else ≤ PO ordered qty. |
| Excess / duplicate qty | Rejected. |
| Missing GRN | Warning when PO linked without GRN (two-way still runs); does not auto-approve price/qty errors. |
| Cross-supplier | PO/GRN supplier must match bill supplier. |

Matching never mutates PO/GRN rows.

### Bill status after post

`posted` → `partially_paid` / `paid` from allocations; `reversed` / `cancelled` terminal.

## Explore-audit reconciliation

A parallel codebase audit ([AP prerequisites](5bfcb027-9b9e-4fd1-a940-da8117dd7511)) listed blocking gaps (no AP models/services/outbound bank helper/UI). Those were closed in the Phase 6.5 delivery: bills/payments/allocations, matching, ageing/statements, `recordExternalOutboundWithdrawal`, routes/views/permissions, and tests.

Still-valid notes from that audit (accepted limitations, not regressions):

- Liability is recognized **on supplier bill post**, never on GRN.
- `PurchaseOrderService` still uses float rounding; **bills** use `DocumentPricing`/`Money`, and matching compares Money-normalized PO `unit_cost`.
- Supplier `payment_terms` remains free text; bill **due_date** drives ageing.
- Seeded `supplier_advances` (2110) is used as mapped: unallocated payments **debit** advances / credit bank; later allocate **debit** AP / credit advances (debit-balance prepayment behaviour on the mapped account).
- Submitted GRN reversal remains out of Phase 6.5 scope.

## Limitations

- SQLite PHPUnit does not prove InnoDB locking; use `scripts/verify_phase65_concurrency.php`.
- Bill line quantities use integer DocumentPricing rules (aligned with PO/GRN integer qty).
- Allocation journal date uses `now()` (same pattern as AR).
- No AP credit notes / debit adjustments yet (later phase).
- Re-seed `RolePermissionSeeder` so existing roles receive new AP permissions.

## Rollback

1. Reverse posted payments then bills.
2. `migrate:rollback` for Phase 6.5 migration.
3. Re-seed role permissions optional.
