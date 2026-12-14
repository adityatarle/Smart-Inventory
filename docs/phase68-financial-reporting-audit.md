# Phase 6.8 — Financial Reporting Audit & Design

## Existing (reuse, do not duplicate)

| Report | Source |
|--------|--------|
| Account ledger + basic TB | `GeneralLedgerService`, GL UI (checkbox TB) |
| Accounting ops dashboard | `AccountingDashboardService` |
| AR ageing + CSV | `ReceivablesAgeingService` |
| AP ageing + CSV | `PayablesAgeingService` |
| Customer / supplier statements | Existing statement services (include CN/DN) |
| Bank dashboard / reconciliation | Phase 6.3 / 6.7 |
| CSV export pattern | Ageing controllers + sales/purchase reports |

## Built in 6.8

| Report | Service / route |
|--------|-----------------|
| Full Trial Balance | `TrialBalanceReportService` → `/accounting/reports/trial-balance` |
| Profit & Loss | `ProfitLossReportService` → `/accounting/reports/profit-loss` |
| Period comparison | same P&L service → `/accounting/reports/period-comparison` |
| Balance Sheet | `BalanceSheetReportService` → `/accounting/reports/balance-sheet` |
| Cash / Bank books | `CashBookReportService` → `/accounting/reports/cash-book`, `bank-book` |
| Financial dashboard | `FinancialDashboardService` → `/accounting/reports/dashboard` |
| Reconciliation centre | `FinancialReconciliationService` → `/accounting/reports/reconciliation` |
| GL running balance | enhanced `GeneralLedgerService::accountLedger` |

## Accounting treatment

- Ledger-affecting statuses: `posted` **and** `reversed` (originals keep history; reversal entries remain `posted` and net them out). Drafts never contribute.
- `JournalEntry::ledgerStatuses()` is the shared filter for GL and Phase 6.8 reports.
- No year-end auto-close: Balance Sheet shows **Current period surplus/(deficit)** from income − expense natures as-of date, plus Capitals / OBE / RE accounts.
- Opening balance equity remains as posted; history is not rewritten.
- Classifications from `ChartOfAccount.nature`, account groups, and system mappings — never hardcoded account IDs as the classification source of truth.
- AR/AP outstanding from existing ageing / AR / AP services; GL control via system mappings; differences shown explicitly.
- Customer / supplier advances from mapped GL accounts on the dashboard; unallocated advances remain on existing statement services.
- Tax balances follow mapped tax receivable / payable accounts in the CoA.
- Inventory GL vs stock valuation: **not supported** as a verified reconciliation in 6.8 (operational stock is not a GL subledger).
- Bank reconciliation unmatched lines are countable on the dashboard / reconciliation centre.

## Permissions

`financial_reports.view|export`, `trial_balance.view`, `profit_loss.view`, `balance_sheet.view`, `cash_book.view`, `bank_book.view`, `financial_dashboard.view`, `financial_reconciliation.view`. Storekeepers excluded.

## Rollback

Reporting-only: remove Phase 6.8 routes/views/services and re-seed permissions. No operational data migration was added for 6.8.
