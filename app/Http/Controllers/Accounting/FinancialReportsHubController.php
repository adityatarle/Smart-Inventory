<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;

class FinancialReportsHubController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->hasPermission('financial_reports.view'), 403);

        $links = [
            ['route' => 'accounting.reports.dashboard', 'label' => 'Financial Dashboard', 'permission' => 'financial_dashboard.view'],
            ['route' => 'accounting.reports.trial-balance', 'label' => 'Trial Balance', 'permission' => 'trial_balance.view'],
            ['route' => 'accounting.reports.profit-loss', 'label' => 'Profit & Loss', 'permission' => 'profit_loss.view'],
            ['route' => 'accounting.reports.balance-sheet', 'label' => 'Balance Sheet', 'permission' => 'balance_sheet.view'],
            ['route' => 'accounting.reports.cash-book', 'label' => 'Cash Book', 'permission' => 'cash_book.view'],
            ['route' => 'accounting.reports.bank-book', 'label' => 'Bank Book', 'permission' => 'bank_book.view'],
            ['route' => 'accounting.reports.period-comparison', 'label' => 'Period Comparison', 'permission' => 'profit_loss.view'],
            ['route' => 'accounting.reports.reconciliation', 'label' => 'Reconciliation Centre', 'permission' => 'financial_reconciliation.view'],
            ['route' => 'accounting.general-ledger.index', 'label' => 'General Ledger', 'permission' => 'general_ledger.view'],
            ['route' => 'accounting.receivables.ageing.index', 'label' => 'AR Ageing', 'permission' => 'receivables.ageing'],
            ['route' => 'accounting.payables.ageing.index', 'label' => 'AP Ageing', 'permission' => 'payables.ageing'],
            ['route' => 'accounting.receivables.statements.index', 'label' => 'Customer Statements', 'permission' => 'customer_statements.view'],
            ['route' => 'accounting.payables.statements.index', 'label' => 'Supplier Statements', 'permission' => 'supplier_statements.view'],
        ];

        return view('accounting.reports.hub', compact('links'));
    }
}
