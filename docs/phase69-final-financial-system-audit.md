# SmartStock — Phase 6.9 Final Financial System Audit

**Audit type:** Read-only (no code, migration, balance, or production-setting changes)  
**Code baseline:** Phases 6.2–6.8 in repository  
**MariaDB inspected:** 10.4.32-MariaDB, InnoDB, database `smart-invetory` (local/staging connection via app `.env`)  
**PHPUnit context (prior delivery):** 283 tests, 894 assertions, 5 skipped (SQLite driver)  
**Date of audit:** 2026-11-25  

---

## 1. Executive summary

SmartStock has a coherent **double-entry journal core** (single CoA, single GL via `journal_entries` / `journal_entry_lines`, fiscal period gates, unique journal numbers, posted immutability, explicit reversals). **Purchase-to-pay and bank/cash** accounting are largely designed and implemented as true accrual subledgers that post through `JournalService`.

The largest integrity gap is on **sales-to-cash**: sales invoices create an **operational AR subledger** but **do not post** `Dr Accounts Receivable / Cr Sales Revenue` (or tax) journals. Customer receipts credit AR/advances and debit bank. Therefore:

- AR subledger outstanding ≠ AR GL control by design under normal invoice+receipt flows.
- Accrual revenue recognition from invoices is missing from the GL/P&L path.
- Phase 6.8’s “AR subledger vs GL” reconciliation will systematically report differences unless invoices are manually journaled outside the sales invoice service.

Separately, the inspected MariaDB database has **Phase 6.6 and 6.7 migrations not applied** (`sales_credit_notes` / `bank_statements` tables absent). Code and PHPUnit cover those phases; **this environment cannot run CN/DN or bank reconciliation**.

**Final verdict: Ready after remediation** — not safe for uncontrolled production rollout until invoice GL posting (or an explicitly redesigned cash-basis model), migration catch-up, and production hardening are addressed.

---

## 2. Module-by-module audit

### 2.1 Accounting foundation (6.2) — largely PASS

| Check | Result | Evidence |
|-------|--------|----------|
| Single Chart of Accounts | PASS | `chart_of_accounts`, `account_groups`; `ChartOfAccountsService` |
| Single General Ledger | PASS | Only `journal_entry_lines` as GL detail; no second ledger table |
| Double-entry integrity | PASS | `JournalService::assertBalanced` rejects unbalanced drafts |
| Journal numbering uniqueness | PASS | `journal_entries.entry_number` UNIQUE; sequence via FY `lockForUpdate` in `nextEntryNumber` |
| Fiscal period validation | PASS | `FiscalPeriodService` + period lock on post |
| Posted immutability | PASS | Draft-only edit/delete; posted blocked |
| Reversal integrity | PASS with note | Opposite posted reversal; original → `status=reversed`; unique `reverses_id` / `reversed_by_id` |
| Opening balance / OBE | PASS | Bank opening posts via `KEY_OPENING_BALANCE_EQUITY` |
| Retained earnings | PARTIAL | Mapping `retained_earnings` exists; **no auto year-end close**; BS computes current P&L |
| System account mappings | PASS in seed | `SystemAccountMapping::DEFINITIONS` + foundation seeder |

**Reversal / report note (6.8):** Reports and GL use `JournalEntry::ledgerStatuses()` = `posted` + `reversed` so originals and reversals **net**. Drafts excluded. Evidence: `app/Models/JournalEntry.php`, `GeneralLedgerService`, report services.

**Dashboard note:** `AccountingDashboardService` counts/`SUM` on `STATUS_POSTED` only — KPI can undercount after reversals (cosmetic; not a GL balance error).

### 2.2 Sales-to-cash (5 + 6.4 + 6.6) — FAIL on GL recognition

| Step | Operational | GL posting | Result |
|------|-------------|------------|--------|
| Quotation → SO → Invoice | Implemented (`SalesInvoiceService`) | **None** — no `JournalService` in invoice service | FAIL (accrual) |
| Customer receipt post | Implemented | Dr Bank · Cr AR (allocated) · Cr Advances (unalloc) | PASS (settlement side) |
| Allocation / partial / multi-invoice | Implemented + `lockForUpdate` | Advance→AR allocation journal | PASS |
| Customer advances | Derived unallocated | Mapped `customer_advances` | PASS |
| Credit note | Service exists | Dr Returns (+ tax) · Cr AR | PASS in code; **DB migration missing on inspected MariaDB** |
| Customer statement / ageing | Subledger from invoices | N/A | PASS operationally |
| AR control reconciliation | Ageing vs GL AR | Structurally inconsistent without invoice Dr AR | FAIL |

Evidence:

- `app/Services/SalesInvoiceService.php` — creates invoice; no journal.
- `docs/phase64-accounts-receivable-audit.md` — receipt posts Cr AR; no invoice journal design.
- `app/Services/Accounting/CustomerReceiptService.php` (~183–204) — receipt journal lines.
- `app/Services/Accounting/FinancialReconciliationService.php` — compares ageing grand total to GL AR.

### 2.3 Purchase-to-pay (4 + 6.5 + 6.6) — PASS with documented limits

| Check | Result | Evidence |
|-------|--------|----------|
| GRN creates AP? | PASS (does not) | `GoodsReceiptService` has no journal/AP; `docs/phase65` |
| Supplier bill creates AP | PASS | Dr Inventory/Expense (+ tax recv) · Cr AP |
| Three-way match | PASS (strict) | `SupplierBillMatchingService::assertValid` — price/qty/caps; PO without GRN = two-way |
| Inventory vs expense | PASS | Line type inventory/expense |
| Tax on bills | PASS | Dr tax receivable when tax &gt; 0 |
| Partial payments / advances | PASS | Dr AP / advances · Cr bank |
| Debit notes | PASS in code | Dr AP · Cr inv/expense; **migration missing on DB** |
| Bill reverse vs debit notes | **FAIL** | `SupplierBillService::reverse` blocks only `amount_paid > 0`; **does not** check `amount_debited` — DN-settled bills can reverse while debit-note applications remain |
| Supplier returns workflow | UNSUPPORTED | No formal supplier return module; free-text reference only (`docs/phase66`) |
| AP vs GL reconciliation | PASS (when bills posted) | Bill posts AP; payments reduce AP |
| Inventory timing | RISK | Qty on GRN; inventory $ on bill — recon centre inventory check can diverge by design |

### 2.4 Bank & cash (6.3) — PASS with operational RISKs

Opening balances, deposits/withdrawals, transfers, external inbound/outbound for receipts/payments, reversals with `reverses_id`, book balance excludes reversed + reversal legs (`BankAccountService::calculateBalanceAsOf`). GL link via CoA. Account numbers encrypted + `maskedAccountNumber()` (`BankAccount` model).

Concurrency: service-level `lockForUpdate`; MariaDB scripts `scripts/verify_phase64_concurrency.php` (and later phases) exist — **SQLite tests skip row-lock cases**.

**Additional risks (supplemental review):**
- Draft bank transfers: no cancel/delete path for transfer groups (`deleteDraft` rejects transfer legs).
- Transfers lack an idempotency key — double-submit can create two valid transfers if balance allows.
- `BankAccountService::glBalance()` is current-balance only; as-of compares rely on report/recon services.

### 2.5 Bank reconciliation (6.7) — PASS in code / FAIL on inspected DB

Code covers CSV import, duplicate detection, auto/manual match, 1:1 only, zero-diff complete, reopen. Evidence: `docs/phase67`, services under `BankStatement*` / `BankReconciliation*`.

Inspected MariaDB: `TABLE_bank_statements=no`, migration `2026_11_25_100000_phase67_bank_reconciliation=MISSING`.  
Also `bank_charges` / `interest_income` mappings **not present** in DB mapping dump (seeded only after 6.7 foundation updates).

**Additional risks:**
- After cancel, DB unique `(bank_account_id, statement_reference)` still blocks re-import of the same reference.
- `STATUS_REVERSED` / `reverses_id` columns on reconciliations are unused; reopen sets status back to draft in place.
- `external_transaction_id` uniqueness is per statement, not global across imports.

Unsupported by design: split/partial statement matching.

### 2.6 Financial statements (6.8) — PASS with dependency caveats

| Report | Status |
|--------|--------|
| Trial Balance | Implemented; imbalance displayed, not forced |
| P&amp;L | Implemented from income/expense natures; **sales invoice revenue absent unless journaled** |
| Balance Sheet | Implemented; current-period P&amp;L computed; imbalance not forced |
| Cash / Bank books | From bank transactions vs GL |
| General Ledger | Running balance; ledgerStatuses |
| AR/AP ageing & statements | Existing 6.4/6.5 (+ CN/DN when migrated) |
| Reconciliation centre | Implemented; inventory marked not_supported |

Permissions: storekeeper **excluded** from financial report/post perms (`RolePermissionSeeder` storekeeper block).

---

## 3. Accounting integrity findings

### Critical

1. **Sales invoice does not post AR/Revenue (and related tax) to GL**  
   - **Impact:** Accrual AR control and P&amp;L revenue from the sales invoice path are incomplete; AR subledger vs GL cannot verify clean.  
   - **Files:** `app/Services/SalesInvoiceService.php`; contrast `CustomerReceiptService.php`, `FinancialReconciliationService.php`.  
   - **Tables:** `sales_invoices` vs `journal_entries` / `journal_entry_lines`.

2. **Phase 6.6 & 6.7 schema not applied on inspected MariaDB**  
   - **Impact:** Credit notes, debit notes, bank statements/reconciliation unusable; Phase 6.8 recon centre queries `bank_statement_lines` will error if invoked.  
   - **Evidence:** `migrate:status` Pending; `TABLE_sales_credit_notes=no`; `TABLE_bank_statements=no`.

### High

3. **AR “control account reconciliation” is misleading under current posting model**  
   - Centre reports difference as accounting error; root cause is missing invoice recognition, not necessarily bad receipts.  
   - **File:** `FinancialReconciliationService::arVsGl`.

4. **Supplier bill reverse ignores debit-note settlement**  
   - Guard checks `amount_paid` only; DN-settled bills (`amount_debited > 0`) can reverse while applications remain.  
   - **File:** `SupplierBillService::reverse` (~L198–202).

5. **No automatic retained-earnings close**  
   - Acceptable if documented; users must understand BS “Current period surplus/(deficit)” forever until manual close.  
   - **Files:** `BalanceSheetReportService`, mapping `retained_earnings`.

### Medium

6. **Allocation journal date uses `now()` for later advance allocation** (closed period can block) — `docs/phase64`.  
7. **Viewer / purchase_manager hold `financial_reports.export`** — broad export of financial data; review least privilege.  
8. **P&amp;L section bucketing** uses mappings + group-name heuristics — generally OK; edge CoA setups may mis-bucket.  
9. **Draft transfer cancel gap** and lack of transfer idempotency key.  
10. **Cancelled bank statement reference** cannot be re-imported (DB unique).  
11. **Broad `$fillable` on some financial models** — mitigated by FormRequests/services, not `$guarded`.  
12. **Accounting ops dashboard** journal KPIs use posted-only filter vs `ledgerStatuses()`.

---

## 4. MariaDB verification results

| Item | Result |
|------|--------|
| Version / engine | 10.4.32-MariaDB; default InnoDB; **0 non-InnoDB** user tables |
| FK / UNIQUE | 217 FKs; journal unique on `entry_number`, `reverses_id`, `reversed_by_id` |
| Migrations 6.2–6.5 | Applied |
| Migrations 6.6–6.7 | **MISSING** |
| System mappings | Core AR/AP/bank/cash/tax/revenue present; **no `bank_charges` / `interest_income` rows** in dump |
| TB EXPLAIN (posted+reversed, as-of today) | Uses `journal_entries_status_entry_date_index`; temporary + filesort; small row estimates on this sparse DB |
| Concurrency | Not re-executed in this audit (read-only). Prior phase scripts exist; PHPUnit skips InnoDB lock tests on SQLite |
| Data volume on DB | Essentially empty ops (0 bank accounts, 0 receipts, 0 bills; 1 posted journal from earlier staging) |

**Do not claim concurrency from SQLite alone** — project already documents this; MariaDB scripts are the intended proof path once migrations are applied.

---

## 5. Security findings

| Area | Result | Evidence |
|------|--------|----------|
| Storekeeper financial access | PASS | No journals/AR/AP/bank/report perms in seeder |
| Customer scoping | PASS (sales/AR UI) | `ScopesSalesByCustomer` on invoices, receipts, ageing, statements, CN |
| Supplier/financial auth | PASS pattern | Controller `hasPermission` gates |
| Mass assignment | PARTIAL PASS | Financial money fields often service-trusted (`TrustsServiceAssignment` on invoices); Form Requests on many writes |
| Posted immutability | PASS | Service guards |
| Audit logging | PASS | `ActivityLogger` on journal/receipt/bill/bank flows |
| CSV export auth | PASS with review | Requires `financial_reports.export` / module export perms |
| Bank account secrecy | PASS | `Crypt::encryptString` + masked display |
| Secrets in this report | Not disclosed | `HAS_KEY=yes` only |

---

## 6. Production readiness findings

Inspected app config (local `.env` via Laravel config — **not production-hardened**):

| Setting | Observed | Risk |
|---------|----------|------|
| `APP_ENV` | `local` | Expected for this host; must be `production` live |
| `APP_DEBUG` | `true` | **High** if ever exposed publicly |
| DB | mysql → MariaDB `smart-invetory` | OK for staging |
| Session secure / encrypt | `secure=null`, `encrypt=false`, `same_site=lax` | Harden for HTTPS production |
| Queue | `database` | No scheduled worker/monitor documented in `routes/console.php` (only `inspire`) |
| Logging | `stack` | OK baseline; no APM/alerting found |
| HTTPS force | Not configured in app code | RISK behind reverse proxy |
| Backup / restore | **Not found** in repo/console | High operational gap |
| Migration status | 6.6/6.7 pending | Blocks feature parity |

---

## 7. Critical issues

1. Missing sales-invoice GL recognition (AR + revenue ± tax).  
2. MariaDB missing Phase 6.6 and 6.7 migrations/tables (and related mappings).  

---

## 8. High-priority issues

1. AR subledger vs GL reconciliation semantics vs actual posting model.  
2. Supplier bill reverse does not guard `amount_debited` (debit-note settlement).  
3. Production config hardening (`APP_DEBUG`, session/HTTPS, env).  
4. Backup/restore strategy absent.  
5. Queue/scheduler operations undefined for production.  

---

## 9. Medium-priority improvements

1. Tighten export permissions by role.  
2. Advance-allocation dating vs closed periods.  
3. Report EXPLAIN/index tuning when journal volume grows (`Using temporary; Using filesort`).  
4. Document cash-basis vs accrual policy if invoice posting is deferred intentionally.  
5. Ensure `bank_charges` / `interest_income` mappings after 6.7 migrate+seed.  

---

## 10. Unsupported capabilities

| Capability | Classification |
|------------|----------------|
| Inventory valuation vs inventory GL | **Unsupported** (explicit in 6.8 recon) |
| Formal supplier returns | **Unsupported** (debit note free-text only) |
| Fixed assets & depreciation | **Unsupported** |
| Payroll accounting | **Unsupported** |
| Cash flow statement | **Unsupported** |
| Split/partial bank statement matching | **Unsupported** (1:1 only) |
| Multi-currency | **Unsupported** |
| Tax filing integrations | **Unsupported** |
| Multi-company / `organization_id` | **Unsupported** (by design) |
| Automatic fiscal year close to RE | **Unsupported** (computed current P&amp;L on BS) |
| Sales invoice → GL accrual posting | **Not implemented** (critical gap vs full accrual ERP) |

**Partially implemented:** Accrual AP + bank; operational AR subledger; settlement-side AR/bank journals; financial statements over whatever is posted.

---

## 11. Recommended remediation roadmap

1. **Decide accounting policy:** full accrual (recommended) vs documented cash/hybrid.  
2. If accrual: implement **invoice posting** (Dr AR, Cr Revenue, tax lines) via `JournalService` only; never duplicate ledgers; handle cancel/reverse; backfill strategy for history **manual/opt-in**, not silent auto-post.  
3. Align `FinancialReconciliationService` messaging with policy; only claim AR control match when invoice recognition exists.  
4. Fix **supplier bill reverse** to refuse when `amount_debited > 0` (mirror payment guard); add regression test.  
5. Apply **6.6 + 6.7 migrations** on MariaDB staging/production; re-seed mappings/permissions; re-run `verify_phase66/67/68` scripts.  
6. Harden production env, HTTPS/session, backups, queue workers.  
7. Address bank ops gaps (draft transfer cancel, statement-ref reuse after cancel) as needed.  
8. Re-audit AR/GL, P&amp;L revenue, bill reverse, and recon centre on staging with disposable data.  

---

## 12. Final verdict

### **Ready after remediation**

**Not** ready for uncontrolled production rollout.  
**Not** “ready for controlled rollout” until at least: (a) invoice GL policy/implementation or formal hybrid documentation + recon wording changes, and (b) 6.6/6.7 schema deployed and verified on MariaDB.

Controlled pilot of **AP + bank + manual journals** could proceed on a hardened environment after migrations, with clear caveats that **sales invoice accrual and AR control reconciliation are incomplete**.

---

## Appendix A — Key evidence index

| Area | Paths |
|------|-------|
| Journal core | `app/Services/Accounting/JournalService.php`, `app/Models/JournalEntry.php`, migration `2026_11_23_230000_phase62_accounting_foundation.php` |
| Invoice (no GL) | `app/Services/SalesInvoiceService.php` |
| Receipts | `app/Services/Accounting/CustomerReceiptService.php`, `docs/phase64-accounts-receivable-audit.md` |
| Bills / match | `SupplierBillService.php`, `SupplierBillMatchingService.php`, `docs/phase65-accounts-payable-audit.md` |
| CN/DN | `SalesCreditNoteService.php`, `PurchaseDebitNoteService.php`, `docs/phase66-credit-debit-notes-audit.md` |
| Bank recon | `docs/phase67-bank-reconciliation-audit.md`, migration `2026_11_25_100000_phase67_bank_reconciliation.php` |
| Reports | `TrialBalanceReportService`, `ProfitLossReportService`, `BalanceSheetReportService`, `FinancialReconciliationService`, `docs/phase68-financial-reporting-audit.md` |
| RBAC | `database/seeders/RolePermissionSeeder.php` |
| Concurrency scripts | `scripts/verify_phase64_concurrency.php` … `verify_phase68_reporting.php` |

## Appendix B — Audit constraints honored

- No application code changes for fixes.  
- No migrations created/modified for remediation.  
- No truncate/reseed; no automatic historical posting; no balance adjustments.  
- Production secrets not printed.  
- Disposable/read-only inspection only on the connected MariaDB database.

## Appendix C — Supplemental read-only reviews

Findings above were cross-checked against focused read-only reviews:

- [Accounting architecture](9134696f-2cfd-4212-bc77-230ede40bf41) — CoA/GL/journals/periods/mappings  
- [Sales & purchase flows](bfe72a53-bf44-4fab-bb01-8510b00537d7) — invoice GL gap; bill reverse vs `amount_debited`  
- [Bank, recon, reports, security](20f5d2a1-4835-49c7-b083-a56a5a512bdb) — transfer/recon ops risks; storekeeper exclusion confirmed  

No remediation code was applied from those reviews.
