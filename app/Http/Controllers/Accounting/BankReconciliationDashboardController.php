<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\BankReconciliation;
use App\Models\BankStatement;
use App\Services\Accounting\BankReconciliationReportService;

class BankReconciliationDashboardController extends Controller
{
    public function __construct(private readonly BankReconciliationReportService $reports)
    {
    }

    public function index()
    {
        abort_unless(auth()->user()?->hasPermission('bank_reconciliation.view')
            || auth()->user()?->hasPermission('bank_statements.view'), 403);

        $stats = $this->reports->dashboardStats();

        return view('accounting.banking.reconciliation.dashboard', [
            'stats' => $stats,
            'recentStatements' => BankStatement::query()
                ->with('bankAccount')
                ->where('import_status', BankStatement::IMPORT_CONFIRMED)
                ->latest('id')
                ->limit(8)
                ->get(),
            'recentRecons' => BankReconciliation::query()
                ->with(['bankAccount', 'statement'])
                ->latest('id')
                ->limit(8)
                ->get(),
        ]);
    }
}
