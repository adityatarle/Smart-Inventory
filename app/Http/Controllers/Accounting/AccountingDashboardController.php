<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Services\Accounting\AccountingDashboardService;

class AccountingDashboardController extends Controller
{
    public function __construct(private readonly AccountingDashboardService $dashboard)
    {
    }

    public function index()
    {
        abort_unless(auth()->user()?->hasPermission('accounting.view'), 403);

        return view('accounting.dashboard', [
            'summary' => $this->dashboard->summary(),
        ]);
    }
}
