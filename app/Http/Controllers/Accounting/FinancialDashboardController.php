<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Services\Accounting\FinancialDashboardService;
use Illuminate\Http\Request;

class FinancialDashboardController extends Controller
{
    public function __construct(private readonly FinancialDashboardService $dashboard)
    {
    }

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('financial_dashboard.view'), 403);

        $data = $this->dashboard->dashboard($request->get('from'), $request->get('to'));

        return view('accounting.reports.dashboard', ['dashboard' => $data]);
    }
}
