<?php

use App\Http\Controllers\Accounting\AccountGroupController;
use App\Http\Controllers\Accounting\AccountingDashboardController;
use App\Http\Controllers\Accounting\AccountingPeriodController;
use App\Http\Controllers\Accounting\AccountingSettingsController;
use App\Http\Controllers\Accounting\BankAccountController;
use App\Http\Controllers\Accounting\BankDashboardController;
use App\Http\Controllers\Accounting\BankReconciliationController;
use App\Http\Controllers\Accounting\BankReconciliationDashboardController;
use App\Http\Controllers\Accounting\BankStatementController;
use App\Http\Controllers\Accounting\BankTransactionController;
use App\Http\Controllers\Accounting\BankTransferController;
use App\Http\Controllers\Accounting\ChartOfAccountController;
use App\Http\Controllers\Accounting\CustomerReceiptController;
use App\Http\Controllers\Accounting\CustomerStatementController;
use App\Http\Controllers\Accounting\PurchaseDebitNoteController;
use App\Http\Controllers\Accounting\ReceivablesAgeingController;
use App\Http\Controllers\Accounting\ReceivablesDashboardController;
use App\Http\Controllers\Accounting\PayablesAgeingController;
use App\Http\Controllers\Accounting\PayablesDashboardController;
use App\Http\Controllers\Accounting\SalesCreditNoteController;
use App\Http\Controllers\Accounting\SupplierBillController;
use App\Http\Controllers\Accounting\SupplierPaymentController;
use App\Http\Controllers\Accounting\SupplierStatementController as SupplierApStatementController;
use App\Http\Controllers\Accounting\BalanceSheetController;
use App\Http\Controllers\Accounting\CashBookController;
use App\Http\Controllers\Accounting\FinancialDashboardController as AccountingFinancialDashboardController;
use App\Http\Controllers\Accounting\FinancialReconciliationController;
use App\Http\Controllers\Accounting\FinancialReportsHubController;
use App\Http\Controllers\Accounting\FiscalYearController;
use App\Http\Controllers\Accounting\GeneralLedgerController;
use App\Http\Controllers\Accounting\JournalEntryController;
use App\Http\Controllers\Accounting\ProfitLossController;
use App\Http\Controllers\Accounting\TrialBalanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\ModulePlaceholderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\GoodsReceiptController;
use App\Http\Controllers\PurchaseDashboardController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\PurchaseReportController;
use App\Http\Controllers\Sales\BlanketOrderController;
use App\Http\Controllers\Sales\CustomerController;
use App\Http\Controllers\Sales\QuotationController;
use App\Http\Controllers\Sales\SalesHubController;
use App\Http\Controllers\SalesDashboardController;
use App\Http\Controllers\SalesReportController;
use App\Http\Controllers\Sales\SalesInvoiceController;
use App\Http\Controllers\Sales\SalesPartnerController;
use App\Http\Controllers\Sales\SalesPersonController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\DispatchController;
use App\Http\Controllers\PickListController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\SalesReturnController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StockAlertController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StockIssueController;
use App\Http\Controllers\StockReceiptController;
use App\Http\Controllers\StockReportController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\StockValuationController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/profile/password', [ProfileController::class, 'passwordForm'])->name('profile.password');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');

    // Inventory – Phase 3 ledger + overview + stock in/out
    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::get('/stock-movements', [InventoryController::class, 'ledger'])->name('stock-movements.index');
    Route::get('/stock-movements/{movement}', [InventoryController::class, 'showMovement'])->name('stock-movements.show');

    Route::get('/stock-receipts', [StockReceiptController::class, 'index'])->name('stock-receipts.index');
    Route::get('/stock-receipts/create', [StockReceiptController::class, 'create'])->name('stock-receipts.create');
    Route::post('/stock-receipts', [StockReceiptController::class, 'store'])->name('stock-receipts.store');
    Route::get('/stock-receipts/{stockReceipt}', [StockReceiptController::class, 'show'])->name('stock-receipts.show');
    Route::get('/stock-receipts/{stockReceipt}/edit', [StockReceiptController::class, 'edit'])->name('stock-receipts.edit');
    Route::put('/stock-receipts/{stockReceipt}', [StockReceiptController::class, 'update'])->name('stock-receipts.update');
    Route::post('/stock-receipts/{stockReceipt}/submit', [StockReceiptController::class, 'submit'])->name('stock-receipts.submit');
    Route::post('/stock-receipts/{stockReceipt}/cancel', [StockReceiptController::class, 'cancel'])->name('stock-receipts.cancel');
    Route::delete('/stock-receipts/{stockReceipt}', [StockReceiptController::class, 'destroy'])->name('stock-receipts.destroy');

    Route::get('/stock-issues/availability', [StockIssueController::class, 'availability'])->name('stock-issues.availability');
    Route::get('/stock-issues', [StockIssueController::class, 'index'])->name('stock-issues.index');
    Route::get('/stock-issues/create', [StockIssueController::class, 'create'])->name('stock-issues.create');
    Route::post('/stock-issues', [StockIssueController::class, 'store'])->name('stock-issues.store');
    Route::get('/stock-issues/{stockIssue}', [StockIssueController::class, 'show'])->name('stock-issues.show');
    Route::get('/stock-issues/{stockIssue}/edit', [StockIssueController::class, 'edit'])->name('stock-issues.edit');
    Route::put('/stock-issues/{stockIssue}', [StockIssueController::class, 'update'])->name('stock-issues.update');
    Route::post('/stock-issues/{stockIssue}/submit', [StockIssueController::class, 'submit'])->name('stock-issues.submit');
    Route::post('/stock-issues/{stockIssue}/cancel', [StockIssueController::class, 'cancel'])->name('stock-issues.cancel');
    Route::delete('/stock-issues/{stockIssue}', [StockIssueController::class, 'destroy'])->name('stock-issues.destroy');

    Route::get('/stock-adjustments/system-quantity', [StockAdjustmentController::class, 'systemQuantity'])->name('stock-adjustments.system-quantity');
    Route::get('/stock-adjustments', [StockAdjustmentController::class, 'index'])->name('stock-adjustments.index');
    Route::get('/stock-adjustments/create', [StockAdjustmentController::class, 'create'])->name('stock-adjustments.create');
    Route::post('/stock-adjustments', [StockAdjustmentController::class, 'store'])->name('stock-adjustments.store');
    Route::get('/stock-adjustments/{stockAdjustment}', [StockAdjustmentController::class, 'show'])->name('stock-adjustments.show');
    Route::get('/stock-adjustments/{stockAdjustment}/edit', [StockAdjustmentController::class, 'edit'])->name('stock-adjustments.edit');
    Route::put('/stock-adjustments/{stockAdjustment}', [StockAdjustmentController::class, 'update'])->name('stock-adjustments.update');
    Route::post('/stock-adjustments/{stockAdjustment}/submit', [StockAdjustmentController::class, 'submit'])->name('stock-adjustments.submit');
    Route::post('/stock-adjustments/{stockAdjustment}/cancel', [StockAdjustmentController::class, 'cancel'])->name('stock-adjustments.cancel');
    Route::delete('/stock-adjustments/{stockAdjustment}', [StockAdjustmentController::class, 'destroy'])->name('stock-adjustments.destroy');

    Route::get('/stock-transfers/availability', [StockTransferController::class, 'availability'])->name('stock-transfers.availability');
    Route::get('/stock-transfers', [StockTransferController::class, 'index'])->name('stock-transfers.index');
    Route::get('/stock-transfers/create', [StockTransferController::class, 'create'])->name('stock-transfers.create');
    Route::post('/stock-transfers', [StockTransferController::class, 'store'])->name('stock-transfers.store');
    Route::get('/stock-transfers/{stockTransfer}', [StockTransferController::class, 'show'])->name('stock-transfers.show');
    Route::get('/stock-transfers/{stockTransfer}/edit', [StockTransferController::class, 'edit'])->name('stock-transfers.edit');
    Route::put('/stock-transfers/{stockTransfer}', [StockTransferController::class, 'update'])->name('stock-transfers.update');
    Route::post('/stock-transfers/{stockTransfer}/submit', [StockTransferController::class, 'submit'])->name('stock-transfers.submit');
    Route::get('/stock-transfers/{stockTransfer}/receive', [StockTransferController::class, 'receiveForm'])->name('stock-transfers.receive');
    Route::post('/stock-transfers/{stockTransfer}/receive', [StockTransferController::class, 'receive'])->name('stock-transfers.receive.store');
    Route::post('/stock-transfers/{stockTransfer}/cancel', [StockTransferController::class, 'cancel'])->name('stock-transfers.cancel');
    Route::delete('/stock-transfers/{stockTransfer}', [StockTransferController::class, 'destroy'])->name('stock-transfers.destroy');

    Route::get('/inventory/valuation', [StockValuationController::class, 'index'])->name('inventory.valuation');
    Route::get('/inventory/alerts', [StockAlertController::class, 'index'])->name('inventory.alerts');
    Route::post('/inventory/alerts/scan', [StockAlertController::class, 'scan'])->name('inventory.alerts.scan');
    Route::post('/inventory/alerts/{stockAlert}/resolve', [StockAlertController::class, 'resolve'])->name('inventory.alerts.resolve');
    Route::get('/inventory/low-stock', [StockAlertController::class, 'lowStock'])->name('inventory.low-stock');

    // Phase placeholders for modules not yet built
    Route::get('/payments', [ModulePlaceholderController::class, 'show'])
        ->defaults('module', 'payments')
        ->name('payments.index');

    // Phase 6.2 — Accounting foundation
    Route::get('/accounting', [AccountingDashboardController::class, 'index'])->name('accounting.dashboard');
    Route::get('/accounting/account-groups', [AccountGroupController::class, 'index'])->name('accounting.account-groups.index');
    Route::get('/accounting/account-groups/create', [AccountGroupController::class, 'create'])->name('accounting.account-groups.create');
    Route::post('/accounting/account-groups', [AccountGroupController::class, 'store'])->name('accounting.account-groups.store');
    Route::get('/accounting/account-groups/{account_group}/edit', [AccountGroupController::class, 'edit'])->name('accounting.account-groups.edit');
    Route::put('/accounting/account-groups/{account_group}', [AccountGroupController::class, 'update'])->name('accounting.account-groups.update');
    Route::delete('/accounting/account-groups/{account_group}', [AccountGroupController::class, 'destroy'])->name('accounting.account-groups.destroy');

    Route::get('/accounting/accounts', [ChartOfAccountController::class, 'index'])->name('accounting.accounts.index');
    Route::get('/accounting/accounts/create', [ChartOfAccountController::class, 'create'])->name('accounting.accounts.create');
    Route::post('/accounting/accounts', [ChartOfAccountController::class, 'store'])->name('accounting.accounts.store');
    Route::get('/accounting/accounts/{chart_of_account}', [ChartOfAccountController::class, 'show'])->name('accounting.accounts.show');
    Route::get('/accounting/accounts/{chart_of_account}/edit', [ChartOfAccountController::class, 'edit'])->name('accounting.accounts.edit');
    Route::put('/accounting/accounts/{chart_of_account}', [ChartOfAccountController::class, 'update'])->name('accounting.accounts.update');
    Route::delete('/accounting/accounts/{chart_of_account}', [ChartOfAccountController::class, 'destroy'])->name('accounting.accounts.destroy');

    Route::get('/accounting/fiscal-years', [FiscalYearController::class, 'index'])->name('accounting.fiscal-years.index');
    Route::get('/accounting/fiscal-years/create', [FiscalYearController::class, 'create'])->name('accounting.fiscal-years.create');
    Route::post('/accounting/fiscal-years', [FiscalYearController::class, 'store'])->name('accounting.fiscal-years.store');
    Route::get('/accounting/fiscal-years/{fiscal_year}', [FiscalYearController::class, 'show'])->name('accounting.fiscal-years.show');
    Route::post('/accounting/fiscal-years/{fiscal_year}/close', [FiscalYearController::class, 'close'])->name('accounting.fiscal-years.close');
    Route::post('/accounting/fiscal-years/{fiscal_year}/reopen', [FiscalYearController::class, 'reopen'])->name('accounting.fiscal-years.reopen');

    Route::get('/accounting/periods', [AccountingPeriodController::class, 'index'])->name('accounting.periods.index');
    Route::post('/accounting/periods/{accounting_period}/close', [AccountingPeriodController::class, 'close'])->name('accounting.periods.close');
    Route::post('/accounting/periods/{accounting_period}/reopen', [AccountingPeriodController::class, 'reopen'])->name('accounting.periods.reopen');

    Route::get('/accounting/journals', [JournalEntryController::class, 'index'])->name('accounting.journals.index');
    Route::get('/accounting/journals/create', [JournalEntryController::class, 'create'])->name('accounting.journals.create');
    Route::post('/accounting/journals', [JournalEntryController::class, 'store'])->name('accounting.journals.store');
    Route::get('/accounting/journals/{journal_entry}', [JournalEntryController::class, 'show'])->name('accounting.journals.show');
    Route::get('/accounting/journals/{journal_entry}/print', [JournalEntryController::class, 'print'])->name('accounting.journals.print');
    Route::get('/accounting/journals/{journal_entry}/edit', [JournalEntryController::class, 'edit'])->name('accounting.journals.edit');
    Route::put('/accounting/journals/{journal_entry}', [JournalEntryController::class, 'update'])->name('accounting.journals.update');
    Route::delete('/accounting/journals/{journal_entry}', [JournalEntryController::class, 'destroy'])->name('accounting.journals.destroy');
    Route::post('/accounting/journals/{journal_entry}/post', [JournalEntryController::class, 'post'])->name('accounting.journals.post');
    Route::post('/accounting/journals/{journal_entry}/reverse', [JournalEntryController::class, 'reverse'])->name('accounting.journals.reverse');

    Route::get('/accounting/general-ledger', [GeneralLedgerController::class, 'index'])->name('accounting.general-ledger.index');
    Route::get('/accounting/settings', [AccountingSettingsController::class, 'edit'])->name('accounting.settings.edit');
    Route::put('/accounting/settings', [AccountingSettingsController::class, 'update'])->name('accounting.settings.update');

    // Phase 6.8 — Financial reporting
    Route::get('/accounting/reports', [FinancialReportsHubController::class, 'index'])->name('accounting.reports.index');
    Route::get('/accounting/reports/dashboard', [AccountingFinancialDashboardController::class, 'index'])->name('accounting.reports.dashboard');
    Route::get('/accounting/reports/trial-balance', [TrialBalanceController::class, 'index'])->name('accounting.reports.trial-balance');
    Route::get('/accounting/reports/trial-balance/export', [TrialBalanceController::class, 'export'])->name('accounting.reports.trial-balance.export');
    Route::get('/accounting/reports/trial-balance/print', [TrialBalanceController::class, 'print'])->name('accounting.reports.trial-balance.print');
    Route::get('/accounting/reports/profit-loss', [ProfitLossController::class, 'index'])->name('accounting.reports.profit-loss');
    Route::get('/accounting/reports/profit-loss/export', [ProfitLossController::class, 'export'])->name('accounting.reports.profit-loss.export');
    Route::get('/accounting/reports/profit-loss/print', [ProfitLossController::class, 'print'])->name('accounting.reports.profit-loss.print');
    Route::get('/accounting/reports/period-comparison', [ProfitLossController::class, 'comparison'])->name('accounting.reports.period-comparison');
    Route::get('/accounting/reports/balance-sheet', [BalanceSheetController::class, 'index'])->name('accounting.reports.balance-sheet');
    Route::get('/accounting/reports/balance-sheet/export', [BalanceSheetController::class, 'export'])->name('accounting.reports.balance-sheet.export');
    Route::get('/accounting/reports/balance-sheet/print', [BalanceSheetController::class, 'print'])->name('accounting.reports.balance-sheet.print');
    Route::get('/accounting/reports/cash-book', [CashBookController::class, 'cash'])->name('accounting.reports.cash-book');
    Route::get('/accounting/reports/cash-book/export', [CashBookController::class, 'exportCash'])->name('accounting.reports.cash-book.export');
    Route::get('/accounting/reports/cash-book/print', [CashBookController::class, 'printCash'])->name('accounting.reports.cash-book.print');
    Route::get('/accounting/reports/bank-book', [CashBookController::class, 'bank'])->name('accounting.reports.bank-book');
    Route::get('/accounting/reports/bank-book/export', [CashBookController::class, 'exportBank'])->name('accounting.reports.bank-book.export');
    Route::get('/accounting/reports/bank-book/print', [CashBookController::class, 'printBank'])->name('accounting.reports.bank-book.print');
    Route::get('/accounting/reports/reconciliation', [FinancialReconciliationController::class, 'index'])->name('accounting.reports.reconciliation');

    // Phase 6.3 — Bank & cash
    Route::get('/accounting/banking', [BankDashboardController::class, 'index'])->name('accounting.banking.dashboard');
    Route::get('/accounting/banking/accounts', [BankAccountController::class, 'index'])->name('accounting.banking.accounts.index');
    Route::get('/accounting/banking/accounts/create', [BankAccountController::class, 'create'])->name('accounting.banking.accounts.create');
    Route::post('/accounting/banking/accounts', [BankAccountController::class, 'store'])->name('accounting.banking.accounts.store');
    Route::get('/accounting/banking/accounts/{bank_account}', [BankAccountController::class, 'show'])->name('accounting.banking.accounts.show');
    Route::get('/accounting/banking/accounts/{bank_account}/edit', [BankAccountController::class, 'edit'])->name('accounting.banking.accounts.edit');
    Route::put('/accounting/banking/accounts/{bank_account}', [BankAccountController::class, 'update'])->name('accounting.banking.accounts.update');
    Route::delete('/accounting/banking/accounts/{bank_account}', [BankAccountController::class, 'destroy'])->name('accounting.banking.accounts.destroy');

    Route::get('/accounting/banking/transactions', [BankTransactionController::class, 'index'])->name('accounting.banking.transactions.index');
    Route::get('/accounting/banking/transactions/create', [BankTransactionController::class, 'create'])->name('accounting.banking.transactions.create');
    Route::post('/accounting/banking/transactions', [BankTransactionController::class, 'store'])->name('accounting.banking.transactions.store');
    Route::get('/accounting/banking/transactions/{bank_transaction}', [BankTransactionController::class, 'show'])->name('accounting.banking.transactions.show');
    Route::post('/accounting/banking/transactions/{bank_transaction}/post', [BankTransactionController::class, 'post'])->name('accounting.banking.transactions.post');
    Route::post('/accounting/banking/transactions/{bank_transaction}/reverse', [BankTransactionController::class, 'reverse'])->name('accounting.banking.transactions.reverse');
    Route::delete('/accounting/banking/transactions/{bank_transaction}', [BankTransactionController::class, 'destroy'])->name('accounting.banking.transactions.destroy');

    Route::get('/accounting/banking/transfers', [BankTransferController::class, 'index'])->name('accounting.banking.transfers.index');
    Route::get('/accounting/banking/transfers/create', [BankTransferController::class, 'create'])->name('accounting.banking.transfers.create');
    Route::post('/accounting/banking/transfers', [BankTransferController::class, 'store'])->name('accounting.banking.transfers.store');
    Route::get('/accounting/banking/transfers/{transferGroupId}', [BankTransferController::class, 'show'])->name('accounting.banking.transfers.show');
    Route::post('/accounting/banking/transfers/{transferGroupId}/post', [BankTransferController::class, 'post'])->name('accounting.banking.transfers.post');
    Route::post('/accounting/banking/transfers/{transferGroupId}/reverse', [BankTransferController::class, 'reverse'])->name('accounting.banking.transfers.reverse');

    // Phase 6.7 — Bank reconciliation
    Route::get('/accounting/banking/reconciliation', [BankReconciliationDashboardController::class, 'index'])->name('accounting.banking.reconciliation.dashboard');
    Route::get('/accounting/banking/statements', [BankStatementController::class, 'index'])->name('accounting.banking.statements.index');
    Route::get('/accounting/banking/statements/import', [BankStatementController::class, 'create'])->name('accounting.banking.statements.create');
    Route::post('/accounting/banking/statements/preview', [BankStatementController::class, 'preview'])->name('accounting.banking.statements.preview');
    Route::post('/accounting/banking/statements', [BankStatementController::class, 'store'])->name('accounting.banking.statements.store');
    Route::get('/accounting/banking/statements/{bankStatement}', [BankStatementController::class, 'show'])->name('accounting.banking.statements.show');
    Route::post('/accounting/banking/statements/{bankStatement}/reconcile', [BankStatementController::class, 'startReconciliation'])->name('accounting.banking.statements.reconcile');
    Route::post('/accounting/banking/statements/{bankStatement}/cancel', [BankStatementController::class, 'cancel'])->name('accounting.banking.statements.cancel');
    Route::get('/accounting/banking/reconciliation/register', [BankReconciliationController::class, 'index'])->name('accounting.banking.reconciliation.index');
    Route::get('/accounting/banking/reconciliation/{bankReconciliation}', [BankReconciliationController::class, 'show'])->name('accounting.banking.reconciliation.show');
    Route::post('/accounting/banking/reconciliation/{bankReconciliation}/auto-match', [BankReconciliationController::class, 'autoMatch'])->name('accounting.banking.reconciliation.auto-match');
    Route::post('/accounting/banking/reconciliation/{bankReconciliation}/match', [BankReconciliationController::class, 'match'])->name('accounting.banking.reconciliation.match');
    Route::post('/accounting/banking/reconciliation/{bankReconciliation}/lines/{bankStatementLine}/unmatch', [BankReconciliationController::class, 'unmatch'])->name('accounting.banking.reconciliation.unmatch');
    Route::post('/accounting/banking/reconciliation/{bankReconciliation}/lines/{bankStatementLine}/exclude', [BankReconciliationController::class, 'exclude'])->name('accounting.banking.reconciliation.exclude');
    Route::post('/accounting/banking/reconciliation/{bankReconciliation}/lines/{bankStatementLine}/include', [BankReconciliationController::class, 'include'])->name('accounting.banking.reconciliation.include');
    Route::post('/accounting/banking/reconciliation/{bankReconciliation}/lines/{bankStatementLine}/adjust', [BankReconciliationController::class, 'adjust'])->name('accounting.banking.reconciliation.adjust');
    Route::post('/accounting/banking/reconciliation/{bankReconciliation}/complete', [BankReconciliationController::class, 'complete'])->name('accounting.banking.reconciliation.complete');
    Route::post('/accounting/banking/reconciliation/{bankReconciliation}/reverse', [BankReconciliationController::class, 'reverse'])->name('accounting.banking.reconciliation.reverse');

    // Phase 6.4 — Accounts receivable
    Route::get('/accounting/receivables', [ReceivablesDashboardController::class, 'index'])->name('accounting.receivables.dashboard');
    Route::get('/accounting/receivables/receipts', [CustomerReceiptController::class, 'index'])->name('accounting.receivables.receipts.index');
    Route::get('/accounting/receivables/receipts/create', [CustomerReceiptController::class, 'create'])->name('accounting.receivables.receipts.create');
    Route::post('/accounting/receivables/receipts', [CustomerReceiptController::class, 'store'])->name('accounting.receivables.receipts.store');
    Route::get('/accounting/receivables/receipts/{customerReceipt}', [CustomerReceiptController::class, 'show'])->name('accounting.receivables.receipts.show');
    Route::post('/accounting/receivables/receipts/{customerReceipt}/post', [CustomerReceiptController::class, 'post'])->name('accounting.receivables.receipts.post');
    Route::post('/accounting/receivables/receipts/{customerReceipt}/allocate', [CustomerReceiptController::class, 'allocate'])->name('accounting.receivables.receipts.allocate');
    Route::post('/accounting/receivables/receipts/{customerReceipt}/reverse', [CustomerReceiptController::class, 'reverse'])->name('accounting.receivables.receipts.reverse');
    Route::delete('/accounting/receivables/receipts/{customerReceipt}', [CustomerReceiptController::class, 'destroy'])->name('accounting.receivables.receipts.destroy');
    Route::get('/accounting/receivables/ageing', [ReceivablesAgeingController::class, 'index'])->name('accounting.receivables.ageing.index');
    Route::get('/accounting/receivables/ageing/export', [ReceivablesAgeingController::class, 'export'])->name('accounting.receivables.ageing.export');
    Route::get('/accounting/receivables/statements', [CustomerStatementController::class, 'index'])->name('accounting.receivables.statements.index');
    Route::get('/accounting/receivables/statements/{customer}', [CustomerStatementController::class, 'show'])->name('accounting.receivables.statements.show');
    Route::get('/accounting/receivables/credit-notes', [SalesCreditNoteController::class, 'index'])->name('accounting.receivables.credit-notes.index');
    Route::get('/accounting/receivables/credit-notes/create', [SalesCreditNoteController::class, 'create'])->name('accounting.receivables.credit-notes.create');
    Route::post('/accounting/receivables/credit-notes', [SalesCreditNoteController::class, 'store'])->name('accounting.receivables.credit-notes.store');
    Route::get('/accounting/receivables/credit-notes/customer/{customer}', [SalesCreditNoteController::class, 'customerHistory'])->name('accounting.receivables.credit-notes.history');
    Route::get('/accounting/receivables/credit-notes/{salesCreditNote}', [SalesCreditNoteController::class, 'show'])->name('accounting.receivables.credit-notes.show');
    Route::post('/accounting/receivables/credit-notes/{salesCreditNote}/post', [SalesCreditNoteController::class, 'post'])->name('accounting.receivables.credit-notes.post');
    Route::post('/accounting/receivables/credit-notes/{salesCreditNote}/apply', [SalesCreditNoteController::class, 'apply'])->name('accounting.receivables.credit-notes.apply');
    Route::post('/accounting/receivables/credit-notes/{salesCreditNote}/reverse', [SalesCreditNoteController::class, 'reverse'])->name('accounting.receivables.credit-notes.reverse');
    Route::delete('/accounting/receivables/credit-notes/{salesCreditNote}', [SalesCreditNoteController::class, 'destroy'])->name('accounting.receivables.credit-notes.destroy');

    // Phase 6.5 — Accounts payable
    Route::get('/accounting/payables', [PayablesDashboardController::class, 'index'])->name('accounting.payables.dashboard');
    Route::get('/accounting/payables/bills', [SupplierBillController::class, 'index'])->name('accounting.payables.bills.index');
    Route::get('/accounting/payables/bills/create', [SupplierBillController::class, 'create'])->name('accounting.payables.bills.create');
    Route::post('/accounting/payables/bills', [SupplierBillController::class, 'store'])->name('accounting.payables.bills.store');
    Route::get('/accounting/payables/bills/{supplierBill}', [SupplierBillController::class, 'show'])->name('accounting.payables.bills.show');
    Route::post('/accounting/payables/bills/{supplierBill}/post', [SupplierBillController::class, 'post'])->name('accounting.payables.bills.post');
    Route::post('/accounting/payables/bills/{supplierBill}/reverse', [SupplierBillController::class, 'reverse'])->name('accounting.payables.bills.reverse');
    Route::delete('/accounting/payables/bills/{supplierBill}', [SupplierBillController::class, 'destroy'])->name('accounting.payables.bills.destroy');
    Route::get('/accounting/payables/payments', [SupplierPaymentController::class, 'index'])->name('accounting.payables.payments.index');
    Route::get('/accounting/payables/payments/create', [SupplierPaymentController::class, 'create'])->name('accounting.payables.payments.create');
    Route::post('/accounting/payables/payments', [SupplierPaymentController::class, 'store'])->name('accounting.payables.payments.store');
    Route::get('/accounting/payables/payments/{supplierPayment}', [SupplierPaymentController::class, 'show'])->name('accounting.payables.payments.show');
    Route::post('/accounting/payables/payments/{supplierPayment}/post', [SupplierPaymentController::class, 'post'])->name('accounting.payables.payments.post');
    Route::post('/accounting/payables/payments/{supplierPayment}/allocate', [SupplierPaymentController::class, 'allocate'])->name('accounting.payables.payments.allocate');
    Route::post('/accounting/payables/payments/{supplierPayment}/reverse', [SupplierPaymentController::class, 'reverse'])->name('accounting.payables.payments.reverse');
    Route::delete('/accounting/payables/payments/{supplierPayment}', [SupplierPaymentController::class, 'destroy'])->name('accounting.payables.payments.destroy');
    Route::get('/accounting/payables/ageing', [PayablesAgeingController::class, 'index'])->name('accounting.payables.ageing.index');
    Route::get('/accounting/payables/ageing/export', [PayablesAgeingController::class, 'export'])->name('accounting.payables.ageing.export');
    Route::get('/accounting/payables/statements', [SupplierApStatementController::class, 'index'])->name('accounting.payables.statements.index');
    Route::get('/accounting/payables/statements/{supplier}', [SupplierApStatementController::class, 'show'])->name('accounting.payables.statements.show');
    Route::get('/accounting/payables/debit-notes', [PurchaseDebitNoteController::class, 'index'])->name('accounting.payables.debit-notes.index');
    Route::get('/accounting/payables/debit-notes/create', [PurchaseDebitNoteController::class, 'create'])->name('accounting.payables.debit-notes.create');
    Route::post('/accounting/payables/debit-notes', [PurchaseDebitNoteController::class, 'store'])->name('accounting.payables.debit-notes.store');
    Route::get('/accounting/payables/debit-notes/supplier/{supplier}', [PurchaseDebitNoteController::class, 'supplierHistory'])->name('accounting.payables.debit-notes.history');
    Route::get('/accounting/payables/debit-notes/{purchaseDebitNote}', [PurchaseDebitNoteController::class, 'show'])->name('accounting.payables.debit-notes.show');
    Route::post('/accounting/payables/debit-notes/{purchaseDebitNote}/post', [PurchaseDebitNoteController::class, 'post'])->name('accounting.payables.debit-notes.post');
    Route::post('/accounting/payables/debit-notes/{purchaseDebitNote}/apply', [PurchaseDebitNoteController::class, 'apply'])->name('accounting.payables.debit-notes.apply');
    Route::post('/accounting/payables/debit-notes/{purchaseDebitNote}/reverse', [PurchaseDebitNoteController::class, 'reverse'])->name('accounting.payables.debit-notes.reverse');
    Route::delete('/accounting/payables/debit-notes/{purchaseDebitNote}', [PurchaseDebitNoteController::class, 'destroy'])->name('accounting.payables.debit-notes.destroy');

    Route::get('/reports', [StockReportController::class, 'index'])->name('reports.index');
    Route::get('/notifications', [ModulePlaceholderController::class, 'show'])
        ->defaults('module', 'notifications')
        ->name('notifications.index');
    Route::get('/settings', [ModulePlaceholderController::class, 'show'])
        ->defaults('module', 'settings')
        ->name('settings.index');
    Route::get('/roles', [ModulePlaceholderController::class, 'show'])
        ->defaults('module', 'roles')
        ->name('roles.index');

    Route::get('/sales', [SalesHubController::class, 'index'])->name('sales.hub');
    Route::get('/sales/dashboard', [SalesDashboardController::class, 'index'])->name('sales.dashboard');
    Route::get('/sales/reports', [SalesReportController::class, 'index'])->name('sales.reports');
    Route::get('/sales/reports/orders', [SalesReportController::class, 'orderRegister'])->name('sales.reports.orders');
    Route::get('/sales/reports/quotations', [SalesReportController::class, 'quotationRegister'])->name('sales.reports.quotations');
    Route::get('/sales/reports/customer-wise', [SalesReportController::class, 'customerWise'])->name('sales.reports.customer');
    Route::get('/sales/reports/product-wise', [SalesReportController::class, 'productWise'])->name('sales.reports.product');
    Route::get('/sales/reports/dispatches', [SalesReportController::class, 'dispatchRegister'])->name('sales.reports.dispatch');
    Route::get('/sales/reports/deliveries', [SalesReportController::class, 'deliveryPerformance'])->name('sales.reports.delivery');
    Route::get('/sales/reports/returns', [SalesReportController::class, 'returns'])->name('sales.reports.returns');
    Route::get('/sales/reports/summary', [SalesReportController::class, 'summary'])->name('sales.reports.summary');

    // Customers – Phase 2 master data
    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
    Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
    Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
    Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');

    // Suppliers – Phase 2 master data
    Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
    Route::get('/suppliers/create', [SupplierController::class, 'create'])->name('suppliers.create');
    Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
    Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show');
    Route::get('/suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
    Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
    Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');

    // Warehouses – Phase 2 master data
    Route::get('/warehouses', [WarehouseController::class, 'index'])->name('warehouses.index');
    Route::get('/warehouses/create', [WarehouseController::class, 'create'])->name('warehouses.create');
    Route::post('/warehouses', [WarehouseController::class, 'store'])->name('warehouses.store');
    Route::get('/warehouses/{warehouse}', [WarehouseController::class, 'show'])->name('warehouses.show');
    Route::get('/warehouses/{warehouse}/edit', [WarehouseController::class, 'edit'])->name('warehouses.edit');
    Route::put('/warehouses/{warehouse}', [WarehouseController::class, 'update'])->name('warehouses.update');
    Route::delete('/warehouses/{warehouse}', [WarehouseController::class, 'destroy'])->name('warehouses.destroy');
    Route::post('/warehouses/{warehouse}/deactivate', [WarehouseController::class, 'deactivate'])->name('warehouses.deactivate');

    // Quotations
    Route::get('/quotations', [QuotationController::class, 'index'])->name('quotations.index');
    Route::get('/quotations/create', [QuotationController::class, 'create'])->name('quotations.create');
    Route::post('/quotations', [QuotationController::class, 'store'])->name('quotations.store');
    Route::get('/quotations/{quotation}', [QuotationController::class, 'show'])->name('quotations.show');
    Route::get('/quotations/{quotation}/edit', [QuotationController::class, 'edit'])->name('quotations.edit');
    Route::put('/quotations/{quotation}', [QuotationController::class, 'update'])->name('quotations.update');
    Route::get('/quotations/{quotation}/print', [QuotationController::class, 'print'])->name('quotations.print');
    Route::post('/quotations/{quotation}/send', [QuotationController::class, 'send'])->name('quotations.send');
    Route::post('/quotations/{quotation}/accept', [QuotationController::class, 'accept'])->name('quotations.accept');
    Route::post('/quotations/{quotation}/reject', [QuotationController::class, 'reject'])->name('quotations.reject');
    Route::post('/quotations/{quotation}/expire', [QuotationController::class, 'expire'])->name('quotations.expire');
    Route::post('/quotations/{quotation}/convert', [QuotationController::class, 'convert'])->name('quotations.convert');
    Route::post('/quotations/{quotation}/duplicate', [QuotationController::class, 'duplicate'])->name('quotations.duplicate');

    // Sales Orders
    Route::get('/sales-orders', [SalesOrderController::class, 'index'])->name('sales-orders.index');
    Route::get('/sales-orders/approvals', [SalesOrderController::class, 'approvals'])->name('sales-orders.approvals');
    Route::get('/sales-orders/create', [SalesOrderController::class, 'create'])->name('sales-orders.create');
    Route::post('/sales-orders', [SalesOrderController::class, 'store'])->name('sales-orders.store');
    Route::get('/sales-orders/{salesOrder}', [SalesOrderController::class, 'show'])->name('sales-orders.show');
    Route::get('/sales-orders/{salesOrder}/edit', [SalesOrderController::class, 'edit'])->name('sales-orders.edit');
    Route::put('/sales-orders/{salesOrder}', [SalesOrderController::class, 'update'])->name('sales-orders.update');
    Route::get('/sales-orders/{salesOrder}/print', [SalesOrderController::class, 'print'])->name('sales-orders.print');
    Route::post('/sales-orders/{salesOrder}/submit', [SalesOrderController::class, 'submit'])->name('sales-orders.submit');
    Route::post('/sales-orders/{salesOrder}/approve', [SalesOrderController::class, 'approve'])->name('sales-orders.approve');
    Route::post('/sales-orders/{salesOrder}/reject', [SalesOrderController::class, 'reject'])->name('sales-orders.reject');
    Route::post('/sales-orders/{salesOrder}/reserve', [SalesOrderController::class, 'reserve'])->name('sales-orders.reserve');
    Route::get('/sales-orders/{salesOrder}/reservation', [SalesOrderController::class, 'reservation'])->name('sales-orders.reservation');
    Route::post('/sales-orders/{salesOrder}/cancel', [SalesOrderController::class, 'cancel'])->name('sales-orders.cancel');
    Route::post('/sales-orders/{salesOrder}/fulfill', [SalesOrderController::class, 'fulfill'])->name('sales-orders.fulfill');
    Route::post('/sales-orders/{salesOrder}/invoice', [SalesOrderController::class, 'createInvoice'])->name('sales-orders.invoice');

    // Pick & Pack
    Route::get('/pick-lists', [PickListController::class, 'index'])->name('pick-lists.index');
    Route::post('/pick-lists', [PickListController::class, 'store'])->name('pick-lists.store');
    Route::get('/pick-lists/{pickList}', [PickListController::class, 'show'])->name('pick-lists.show');
    Route::post('/pick-lists/{pickList}/start', [PickListController::class, 'start'])->name('pick-lists.start');
    Route::post('/pick-lists/{pickList}/picking', [PickListController::class, 'updatePicking'])->name('pick-lists.picking');
    Route::post('/pick-lists/{pickList}/complete-picking', [PickListController::class, 'completePicking'])->name('pick-lists.complete-picking');
    Route::post('/pick-lists/{pickList}/start-packing', [PickListController::class, 'startPacking'])->name('pick-lists.start-packing');
    Route::post('/pick-lists/{pickList}/packing', [PickListController::class, 'updatePacking'])->name('pick-lists.packing');
    Route::post('/pick-lists/{pickList}/complete-packing', [PickListController::class, 'completePacking'])->name('pick-lists.complete-packing');

    // Dispatches
    Route::get('/dispatches', [DispatchController::class, 'index'])->name('dispatches.index');
    Route::get('/dispatches/create', [DispatchController::class, 'create'])->name('dispatches.create');
    Route::post('/dispatches', [DispatchController::class, 'store'])->name('dispatches.store');
    Route::get('/dispatches/{dispatch}', [DispatchController::class, 'show'])->name('dispatches.show');
    Route::post('/dispatches/{dispatch}/post', [DispatchController::class, 'post'])->name('dispatches.post');

    Route::get('/deliveries', [DeliveryController::class, 'index'])->name('deliveries.index');
    Route::get('/deliveries/create', [DeliveryController::class, 'create'])->name('deliveries.create');
    Route::post('/deliveries', [DeliveryController::class, 'store'])->name('deliveries.store');
    Route::get('/deliveries/{delivery}', [DeliveryController::class, 'show'])->name('deliveries.show');
    Route::post('/deliveries/{delivery}/status', [DeliveryController::class, 'updateStatus'])->name('deliveries.update-status');

    Route::get('/sales-returns', [SalesReturnController::class, 'index'])->name('sales-returns.index');
    Route::get('/sales-returns/create', [SalesReturnController::class, 'create'])->name('sales-returns.create');
    Route::post('/sales-returns', [SalesReturnController::class, 'store'])->name('sales-returns.store');
    Route::get('/sales-returns/{salesReturn}', [SalesReturnController::class, 'show'])->name('sales-returns.show');
    Route::post('/sales-returns/{salesReturn}/post', [SalesReturnController::class, 'post'])->name('sales-returns.post');

    // Sales Invoices
    Route::get('/sales-invoices', [SalesInvoiceController::class, 'index'])->name('sales-invoices.index');
    Route::middleware('role:admin,manager,staff')->group(function () {
        Route::get('/sales-invoices/create', [SalesInvoiceController::class, 'create'])->name('sales-invoices.create');
        Route::post('/sales-invoices', [SalesInvoiceController::class, 'store'])->name('sales-invoices.store');
        Route::post('/sales-invoices/{salesInvoice}/pay', [SalesInvoiceController::class, 'markPaid'])->name('sales-invoices.pay');
        Route::post('/sales-invoices/{salesInvoice}/cancel', [SalesInvoiceController::class, 'cancel'])->name('sales-invoices.cancel');
    });
    Route::get('/sales-invoices/{salesInvoice}', [SalesInvoiceController::class, 'show'])->name('sales-invoices.show');

    // Blanket Orders
    Route::get('/blanket-orders', [BlanketOrderController::class, 'index'])->name('blanket-orders.index');
    Route::middleware('role:admin,manager,staff')->group(function () {
        Route::get('/blanket-orders/create', [BlanketOrderController::class, 'create'])->name('blanket-orders.create');
        Route::post('/blanket-orders', [BlanketOrderController::class, 'store'])->name('blanket-orders.store');
        Route::post('/blanket-orders/{blanketOrder}/cancel', [BlanketOrderController::class, 'cancel'])->name('blanket-orders.cancel');
    });
    Route::get('/blanket-orders/{blanketOrder}', [BlanketOrderController::class, 'show'])->name('blanket-orders.show');

    Route::middleware('role:admin,manager,staff')->group(function () {
        Route::resource('sales-partners', SalesPartnerController::class)->except(['show']);
        Route::resource('sales-persons', SalesPersonController::class)->except(['show']);

        Route::get('/stock', function () {
            return redirect()->route('inventory.index', request()->query());
        })->name('stock.index');
        Route::get('/stock/live', [StockController::class, 'live'])->name('stock.live');
    });

    // Products – Phase 2 master data (auth + controller-level permission checks)
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/import', [ProductController::class, 'importForm'])->name('products.import');
    Route::post('/products/import', [ProductController::class, 'import'])->name('products.import.store');
    Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
    Route::post('/products', [ProductController::class, 'store'])->name('products.store');
    Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
    Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
    Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
    Route::post('/products/{product}/deactivate', [ProductController::class, 'deactivate'])->name('products.deactivate');

    // Categories – Phase 2 master data
    Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::get('/categories/create', [CategoryController::class, 'create'])->name('categories.create');
    Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::get('/categories/{category}', [CategoryController::class, 'show'])->name('categories.show');
    Route::get('/categories/{category}/edit', [CategoryController::class, 'edit'])->name('categories.edit');
    Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

    Route::get('/purchase', [PurchaseDashboardController::class, 'index'])->name('purchase.dashboard');
    Route::get('/purchase/reports', [PurchaseReportController::class, 'index'])->name('purchase.reports');
    Route::get('/purchase/reports/register', [PurchaseReportController::class, 'register'])->name('purchase.reports.register');
    Route::get('/purchase/reports/pending', [PurchaseReportController::class, 'pending'])->name('purchase.reports.pending');
    Route::get('/purchase/reports/grn', [PurchaseReportController::class, 'grnRegister'])->name('purchase.reports.grn');
    Route::get('/purchase/reports/supplier-wise', [PurchaseReportController::class, 'supplierWise'])->name('purchase.reports.supplier');
    Route::get('/purchase/reports/product-wise', [PurchaseReportController::class, 'productWise'])->name('purchase.reports.product');
    Route::get('/purchase/reports/summary', [PurchaseReportController::class, 'summary'])->name('purchase.reports.summary');

    Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
    Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('purchase-orders.create');
    Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
    Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
    Route::get('/purchase-orders/{purchaseOrder}/edit', [PurchaseOrderController::class, 'edit'])->name('purchase-orders.edit');
    Route::put('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update'])->name('purchase-orders.update');
    Route::post('/purchase-orders/{purchaseOrder}/submit', [PurchaseOrderController::class, 'submit'])->name('purchase-orders.submit');
    Route::post('/purchase-orders/{purchaseOrder}/approve', [PurchaseOrderController::class, 'approve'])->name('purchase-orders.approve');
    Route::post('/purchase-orders/{purchaseOrder}/reject', [PurchaseOrderController::class, 'reject'])->name('purchase-orders.reject');
    Route::post('/purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive'])->name('purchase-orders.receive');
    Route::post('/purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');
    Route::get('/purchase-orders/{purchaseOrder}/print', [PurchaseOrderController::class, 'print'])->name('purchase-orders.print');
    Route::delete('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'destroy'])->name('purchase-orders.destroy');

    Route::get('/goods-receipts', [GoodsReceiptController::class, 'index'])->name('goods-receipts.index');
    Route::get('/goods-receipts/create', [GoodsReceiptController::class, 'create'])->name('goods-receipts.create');
    Route::post('/goods-receipts', [GoodsReceiptController::class, 'store'])->name('goods-receipts.store');
    Route::get('/goods-receipts/{goodsReceipt}', [GoodsReceiptController::class, 'show'])->name('goods-receipts.show');
    Route::post('/goods-receipts/{goodsReceipt}/submit', [GoodsReceiptController::class, 'submit'])->name('goods-receipts.submit');
    Route::post('/goods-receipts/{goodsReceipt}/cancel', [GoodsReceiptController::class, 'cancel'])->name('goods-receipts.cancel');
    Route::delete('/goods-receipts/{goodsReceipt}', [GoodsReceiptController::class, 'destroy'])->name('goods-receipts.destroy');

    Route::middleware('role:admin,manager')->group(function () {
        Route::get('/stock/adjust', fn () => redirect()->route('stock-adjustments.create'))->name('stock.adjust');
        Route::post('/stock/adjust', fn () => redirect()->route('stock-adjustments.create'))->name('stock.adjust.store');
    });

    Route::middleware('role:admin')->group(function () {
        Route::resource('users', UserController::class)->except(['show']);
    });
});
