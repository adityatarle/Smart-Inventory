<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\StoreFiscalYearRequest;
use App\Models\FiscalYear;
use App\Services\Accounting\FiscalPeriodService;
use Illuminate\Validation\ValidationException;

class FiscalYearController extends Controller
{
    public function __construct(private readonly FiscalPeriodService $fiscal)
    {
    }

    public function index()
    {
        abort_unless($this->canView(), 403);

        $years = FiscalYear::query()
            ->withCount('periods')
            ->orderByDesc('starts_on')
            ->paginate(15);

        return view('accounting.fiscal-years.index', [
            'years' => $years,
            'suggestion' => $this->fiscal->suggestIndianFiscalYear(),
        ]);
    }

    public function create()
    {
        abort_unless($this->canManage(), 403);

        return view('accounting.fiscal-years.create', [
            'suggestion' => $this->fiscal->suggestIndianFiscalYear(),
        ]);
    }

    public function store(StoreFiscalYearRequest $request)
    {
        $year = $this->fiscal->createFiscalYear($request->validated(), $request->user());

        return redirect()->route('accounting.fiscal-years.show', $year)->with('success', 'Fiscal year created with monthly periods.');
    }

    public function show(FiscalYear $fiscalYear)
    {
        abort_unless($this->canView(), 403);

        $fiscalYear->load(['periods', 'closedByUser']);

        return view('accounting.fiscal-years.show', compact('fiscalYear'));
    }

    public function close(FiscalYear $fiscalYear)
    {
        abort_unless($this->canManage(), 403);

        try {
            $this->fiscal->closeFiscalYear($fiscalYear, request()->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Fiscal year closed.');
    }

    public function reopen(FiscalYear $fiscalYear)
    {
        abort_unless($this->canManage(), 403);

        try {
            $this->fiscal->reopenFiscalYear($fiscalYear, request()->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Fiscal year reopened (audited).');
    }

    private function canView(): bool
    {
        $u = auth()->user();

        return $u?->hasPermission('fiscal_years.view') || $u?->hasPermission('fiscal_years.manage') || false;
    }

    private function canManage(): bool
    {
        return auth()->user()?->hasPermission('fiscal_years.manage') || false;
    }
}
