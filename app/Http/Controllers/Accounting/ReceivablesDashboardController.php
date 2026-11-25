<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CustomerReceipt;
use App\Models\SalesInvoice;
use App\Services\Accounting\ReceivablesAgeingService;
use App\Support\Money;

class ReceivablesDashboardController extends Controller
{
    public function __construct(private readonly ReceivablesAgeingService $ageing)
    {
    }

    public function index()
    {
        abort_unless(auth()->user()?->hasPermission('receivables.view'), 403);

        $openInvoices = SalesInvoice::query()
            ->where('status', '!=', SalesInvoice::STATUS_CANCELLED)
            ->whereRaw('total > (amount_paid + COALESCE(amount_credited, 0))')
            ->count();

        $outstanding = SalesInvoice::query()
            ->where('status', '!=', SalesInvoice::STATUS_CANCELLED)
            ->selectRaw('COALESCE(SUM(total - amount_paid - COALESCE(amount_credited, 0)), 0) as due')
            ->value('due');

        $draftReceipts = CustomerReceipt::query()->where('status', CustomerReceipt::STATUS_DRAFT)->count();
        $postedReceipts = CustomerReceipt::query()
            ->where('status', CustomerReceipt::STATUS_POSTED)
            ->whereNull('reverses_id')
            ->count();
        $ageing = $this->ageing->report();

        return view('accounting.receivables.dashboard', [
            'openInvoices' => $openInvoices,
            'outstanding' => Money::format($outstanding ?? 0),
            'draftReceipts' => $draftReceipts,
            'postedReceipts' => $postedReceipts,
            'ageingTotals' => $ageing['totals'],
            'recent' => CustomerReceipt::query()
                ->with('customer')
                ->whereNull('reverses_id')
                ->latest('id')
                ->limit(8)
                ->get(),
        ]);
    }
}
