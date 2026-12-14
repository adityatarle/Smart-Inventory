<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Services\Accounting\FinancialReconciliationService;
use Illuminate\Http\Request;

class FinancialReconciliationController extends Controller
{
    public function __construct(private readonly FinancialReconciliationService $reconciliation)
    {
    }

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('financial_reconciliation.view'), 403);

        $report = $this->reconciliation->centre($request->get('as_of'));

        return view('accounting.reports.reconciliation', compact('report'));
    }
}
