# Phase 6.7 — Bank Reconciliation Audit & Design

## Preliminary findings

| Area | Finding |
|------|---------|
| Bank book | Posted `bank_transactions` with `reverses_id IS NULL` drive book balance. Opening equity journal is not a bank txn. |
| Receipts/payments | Create posted deposit/withdrawal rows; `reference_number` optional; description embeds doc number. |
| Transfers | Paired `transfer_out`/`transfer_in` with shared `transfer_group_id`; match each leg per account. |
| Credit/debit notes | No bank movements — out of recon until a separate cash txn exists. |
| Mappings gap | No `bank_charges` / `interest_income` system keys. CoA has `7100 Bank Charges`; add Interest Income. |
| Match signals | Amount+direction+account required; reference/date primary; description secondary. Never auto-match on amount alone. |

## Design decisions

### Schema (additive)

- `bank_statements`, `bank_statement_lines`, `bank_reconciliations`, `bank_reconciliation_matches` as specified.
- Extra: `bank_statement_lines.raw_payload` (JSON) for import audit; unique active match on line and on transaction.
- v1 matching is **1:1** (no split/partial). `matched_amount` stores the full line/txn amount.

### Import

- CSV only; preview then confirm. No journals on import.
- Reject invalid lines (both debit+credit, bad dates/amounts). Detect duplicate statement reference per account and duplicate `external_transaction_id`.

### Matching

- Auto-suggest with confidence; ambiguous → manual confirm.
- Matchable pool: posted, non-reversal, same account, compatible direction, not already matched.
- Adjustments for bank charges / interest via existing `BankTransactionService` + `JournalService`, then link as `match_type=adjustment`.

### Completion

- Unexplained difference must be zero (`Money`/BCMath).
- Completed recon immutable; corrections via reverse/reopen (status `reversed`), preserving history.

### New mappings

- `bank_charges` → `7100`
- `interest_income` → new `4520 Interest Income`

## Rollback

1. Reopen completed reconciliations if needed; cancel open statements.
2. `php artisan migrate:rollback --step=1` for `2026_11_25_100000_phase67_bank_reconciliation`.
3. Re-seed roles/permissions and accounting foundation if mappings were only in DB seed.

Do not truncate operational data.

## Delivery verification

| Check | Result |
|-------|--------|
| PHPUnit full suite | 272 tests, 856 assertions, 5 skipped |
| Phase67 feature tests | 11 tests (1 SQLite concurrency skip) |
| MariaDB staging | Migration OK; duplicate match ok=1 fail=1 |

## Limitations

- Matching is **1:1** (no split/partial).
- Reopen clears matches (audit via ActivityLogger; no separate reverse recon document).
- CSV only; bank-type accounts targeted in UI (cash books excluded from import picker).
- Amount-only candidates never auto-confirm when ambiguous.
