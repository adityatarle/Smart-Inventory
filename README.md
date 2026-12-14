# SmartStock

Laravel 12 ERP for inventory, purchasing, sales fulfilment, and financial management. Stack: **PHP 8.2**, **MariaDB/MySQL**, Blade UI (dark ERP theme). PHPUnit uses SQLite by default; staging scripts verify MariaDB concurrency.

## Current status

Through **Phase 6.8** (Financial Reporting & Accounting Dashboard).

| Area | Coverage |
|------|----------|
| Phases 1–4 | RBAC, products/warehouses/suppliers/customers, stock ledger, POs & GRNs |
| Phase 5 / 5.12 | Quotations, sales orders, reservations, pick/pack, dispatch, delivery, returns, invoices |
| Phase 6.2 | Chart of accounts, fiscal years/periods, journals, GL, system account mappings |
| Phase 6.3 | Bank & cash accounts, bank transactions, transfers |
| Phase 6.4 | Customer receipts, AR outstanding/ageing/statements |
| Phase 6.5 | Supplier bills & payments, AP outstanding/ageing/statements |
| Phase 6.6 | Sales credit notes, purchase debit notes, AR/AP adjustments (no auto refunds/payments) |
| Phase 6.7 | Bank statement CSV import, auto/manual matching, charge/interest adjustments, reconciliation completion |
| Phase 6.8 | Trial Balance, P&L, Balance Sheet, Cash/Bank books, financial dashboard, period comparison, reconciliation centre, CSV/print exports |

## Requirements

- PHP 8.2+
- Composer
- MariaDB 10.x / MySQL 8 (app) or SQLite (PHPUnit)
- Node optional (Tailwind/Vite assets if building frontend)

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
# Configure DB_* in .env for MariaDB
php artisan migrate --seed
php artisan serve
```

Default seeded users come from `RolePermissionSeeder` (e.g. `superadmin@smartstock.test`). Change passwords in non-local environments.

Accounting seed (`AccountingFoundationSeeder`) creates the chart of accounts and system account mappings used by journals, AR/AP, and credit/debit notes.

## Testing

```bash
# Full suite (SQLite via phpunit.xml)
php vendor/bin/phpunit

# Phase-focused
php vendor/bin/phpunit --filter Phase68FinancialReportingTest

# MariaDB staging (Phase 6.8 reporting)
php scripts/verify_phase68_reporting.php
```

## Phase 6.8 notes

- Reports use **posted journals only**; drafts never contribute; reversals are opposite posted entries.
- No second GL / AR / AP / bank ledger — services wrap existing foundations.
- Trial Balance imbalance and Balance Sheet equation failures are **displayed**, never silently forced.
- Current-period P&L is computed on the Balance Sheet (no automatic year-end close).
- Inventory valuation vs inventory GL is explicitly **not claimed** as reconciled.
- Print = print-friendly HTML (browser Print / Save PDF); CSV streams from the same calculations.
- Design/audit: `docs/phase68-financial-reporting-audit.md`

## Permissions (Phase 6.8)

- `financial_reports.view|export`
- `trial_balance.view`, `profit_loss.view`, `balance_sheet.view`
- `cash_book.view`, `bank_book.view`
- `financial_dashboard.view`, `financial_reconciliation.view`

Storekeepers do **not** receive financial reporting permissions.

## Rollback (Phase 6.8)

Reporting-only: remove Phase 6.8 routes/views/services and re-seed permissions. No operational data migration was added for 6.8.

## License

Proprietary application code. Laravel framework is MIT.
