<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\AccountingPeriod;
use App\Models\FiscalYear;
use App\Services\Accounting\FiscalPeriodService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AccountingPeriodController extends Controller
{
    public function __construct(private readonly FiscalPeriodService $fiscal)
    {
    }

    public function index(Request $request)
    {
        abort_unless($this->canView(), 403);

        $periods = AccountingPeriod::query()
            ->with('fiscalYear')
            ->when($request->filled('fiscal_year_id'), fn ($q) => $q->where('fiscal_year_id', $request->integer('fiscal_year_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->get('status')))
            ->orderByDesc('starts_on')
            ->paginate(24)
            ->withQueryString();

        return view('accounting.periods.index', [
            'periods' => $periods,
            'years' => FiscalYear::query()->orderByDesc('starts_on')->get(),
        ]);
    }

    public function close(AccountingPeriod $accountingPeriod)
    {
        abort_unless($this->canManage(), 403);

        try {
            $this->fiscal->closePeriod($accountingPeriod, request()->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Period closed.');
    }

    public function reopen(AccountingPeriod $accountingPeriod)
    {
        abort_unless($this->canManage(), 403);

        try {
            $this->fiscal->reopenPeriod($accountingPeriod, request()->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Period reopened (audited).');
    }

    private function canView(): bool
    {
        $u = auth()->user();

        return $u?->hasPermission('accounting_periods.view') || $u?->hasPermission('accounting_periods.manage') || false;
    }

    private function canManage(): bool
    {
        return auth()->user()?->hasPermission('accounting_periods.manage') || false;
    }
}
