<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Services\Accounting\BankDashboardService;

class BankDashboardController extends Controller
{
    public function __construct(private readonly BankDashboardService $dashboard)
    {
    }

    public function index()
    {
        abort_unless(
            auth()->user()?->hasPermission('bank_accounts.view')
            || auth()->user()?->hasPermission('bank_transactions.view'),
            403
        );

        return view('accounting.banking.dashboard', [
            'summary' => $this->dashboard->summary(),
        ]);
    }
}
