# SmartStock

Laravel 12 ERP for inventory, purchasing, sales fulfilment, and financial management. Stack: **PHP 8.2**, **MariaDB/MySQL**, Blade UI (dark ERP theme). PHPUnit uses SQLite by default; staging scripts verify MariaDB concurrency.

## Current status

Through **Phase 6.6** (Credit Notes & Debit Notes). Phase 6.7 is not started.

| Area | Coverage |
|------|----------|
| Phases 1–4 | RBAC, products/warehouses/suppliers/customers, stock ledger, POs & GRNs |
| Phase 5 / 5.12 | Quotations, sales orders, reservations, pick/pack, dispatch, delivery, returns, invoices |
| Phase 6.2 | Chart of accounts, fiscal years/periods, journals, GL, system account mappings |
| Phase 6.3 | Bank & cash accounts, bank transactions, transfers |
| Phase 6.4 | Customer receipts, AR outstanding/ageing/statements |
| Phase 6.5 | Supplier bills & payments, AP outstanding/ageing/statements |
| Phase 6.6 | Sales credit notes, purchase debit notes, AR/AP adjustments (no auto refunds/payments) |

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
php vendor/bin/phpunit --filter Phase66CreditDebitNotesTest

# MariaDB staging concurrency (Phase 6.6)
php scripts/verify_phase66_concurrency.php
```

Recent suite baseline: **261** tests, **832** assertions (a few SQLite concurrency skips are expected).

## Phase 6.6 notes

- Credit notes: Dr Sales Returns (+ Tax Payable) · Cr AR once; applications update `sales_invoices.amount_credited`.
- Debit notes: Dr AP · Cr Inventory/Expense (+ Tax Receivable); applications update `supplier_bills.amount_debited`.
- No automatic cash refunds, supplier payments, or bank movements from notes.
- Posted notes are immutable; corrections require reverse + replacement via `JournalService`.
- Supplier returns module is **not** present — debit notes only store an optional free-text return reference.
- Design/audit: `docs/phase66-credit-debit-notes-audit.md`

## Permissions (Phase 6.6)

- `sales_credit_notes.view|create|update|post|reverse`
- `purchase_debit_notes.view|create|update|post|reverse`

Storekeepers do not receive financial posting permissions.

## Rollback (Phase 6.6)

1. Reverse posted credit/debit notes.
2. `php artisan migrate:rollback --step=1` (migration `2026_11_24_180000_phase66_credit_debit_notes`).
3. Re-seed roles/permissions if needed.

Do not truncate operational data.

## License

Proprietary application code. Laravel framework is MIT.
