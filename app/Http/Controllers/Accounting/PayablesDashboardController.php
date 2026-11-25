<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Services\Accounting\PayablesAgeingService;
use App\Support\Money;

class PayablesDashboardController extends Controller
{
    public function __construct(private readonly PayablesAgeingService $ageing)
    {
    }

    public function index()
    {
        abort_unless(auth()->user()?->hasPermission('payables.view'), 403);

        $openBills = SupplierBill::query()
            ->whereIn('status', [SupplierBill::STATUS_POSTED, SupplierBill::STATUS_PARTIALLY_PAID])
            ->whereRaw('total_amount > (amount_paid + COALESCE(amount_debited, 0))')
            ->count();

        $outstanding = SupplierBill::query()
            ->whereIn('status', [SupplierBill::STATUS_POSTED, SupplierBill::STATUS_PARTIALLY_PAID])
            ->selectRaw('COALESCE(SUM(total_amount - amount_paid - COALESCE(amount_debited, 0)), 0) as due')
            ->value('due');

        $draftPayments = SupplierPayment::query()->where('status', SupplierPayment::STATUS_DRAFT)->count();
        $postedPayments = SupplierPayment::query()
            ->where('status', SupplierPayment::STATUS_POSTED)
            ->whereNull('reverses_id')
            ->count();
        $ageing = $this->ageing->report();

        return view('accounting.payables.dashboard', [
            'openBills' => $openBills,
            'outstanding' => Money::format($outstanding ?? 0),
            'draftPayments' => $draftPayments,
            'postedPayments' => $postedPayments,
            'ageingTotals' => $ageing['totals'],
            'recentBills' => SupplierBill::query()->with('supplier')->whereNull('reverses_id')->latest('id')->limit(8)->get(),
            'recentPayments' => SupplierPayment::query()->with('supplier')->whereNull('reverses_id')->latest('id')->limit(8)->get(),
        ]);
    }
}
