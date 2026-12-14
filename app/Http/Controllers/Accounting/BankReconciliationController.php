<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\MatchBankReconciliationRequest;
use App\Models\BankReconciliation;
use App\Models\BankStatementLine;
use App\Models\BankTransaction;
use App\Services\Accounting\BankReconciliationService;
use App\Services\Accounting\BankStatementMatchingService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BankReconciliationController extends Controller
{
    public function __construct(
        private readonly BankReconciliationService $reconciliations,
        private readonly BankStatementMatchingService $matching,
    ) {
    }

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('bank_reconciliation.view'), 403);

        $entries = BankReconciliation::query()
            ->with(['bankAccount', 'statement'])
            ->search($request->get('search'))
            ->status($request->get('status'))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('accounting.banking.reconciliation.index', [
            'entries' => $entries,
        ]);
    }

    public function show(BankReconciliation $bankReconciliation)
    {
        abort_unless(auth()->user()?->hasPermission('bank_reconciliation.view'), 403);

        $summary = $this->reconciliations->summary($bankReconciliation);
        $suggestions = $bankReconciliation->isDraft()
            ? $this->matching->suggest($bankReconciliation->fresh()->load(['statement.lines', 'bankAccount']))
            : [];

        $unmatchedBook = BankTransaction::query()
            ->where('bank_account_id', $bankReconciliation->bank_account_id)
            ->where('status', BankTransaction::STATUS_POSTED)
            ->whereNull('reverses_id')
            ->whereDate('transaction_date', '>=', $bankReconciliation->period_start->toDateString())
            ->whereDate('transaction_date', '<=', $bankReconciliation->period_end->toDateString())
            ->whereNotIn('id', $bankReconciliation->matches()->pluck('bank_transaction_id')->filter()->all() ?: [0])
            ->orderBy('transaction_date')
            ->get();

        return view('accounting.banking.reconciliation.show', [
            'recon' => $summary['reconciliation']->load(['statement.lines', 'matches.bankTransaction', 'matches.statementLine', 'bankAccount']),
            'summary' => $summary,
            'suggestions' => $suggestions,
            'unmatchedBook' => $unmatchedBook,
        ]);
    }

    public function autoMatch(BankReconciliation $bankReconciliation)
    {
        abort_unless(auth()->user()?->hasPermission('bank_reconciliation.match'), 403);

        try {
            $count = $this->matching->autoMatch($bankReconciliation, request()->user());
            $this->reconciliations->recalculate($bankReconciliation->fresh());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', "Auto-matched {$count} unique high-confidence line(s).");
    }

    public function match(MatchBankReconciliationRequest $request, BankReconciliation $bankReconciliation)
    {
        $line = BankStatementLine::query()->findOrFail($request->integer('bank_statement_line_id'));
        $txn = BankTransaction::query()->findOrFail($request->integer('bank_transaction_id'));

        try {
            $this->matching->matchManual($bankReconciliation, $line, $txn, $request->user());
            $this->reconciliations->recalculate($bankReconciliation->fresh());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Match saved.');
    }

    public function unmatch(BankReconciliation $bankReconciliation, BankStatementLine $bankStatementLine)
    {
        abort_unless(auth()->user()?->hasPermission('bank_reconciliation.match'), 403);

        try {
            $this->matching->unmatch($bankReconciliation, $bankStatementLine, request()->user());
            $this->reconciliations->recalculate($bankReconciliation->fresh());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Match removed.');
    }

    public function exclude(BankReconciliation $bankReconciliation, BankStatementLine $bankStatementLine)
    {
        abort_unless(auth()->user()?->hasPermission('bank_reconciliation.match'), 403);

        try {
            $this->matching->excludeLine($bankReconciliation, $bankStatementLine, request()->user());
            $this->reconciliations->recalculate($bankReconciliation->fresh());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Line excluded.');
    }

    public function include(BankReconciliation $bankReconciliation, BankStatementLine $bankStatementLine)
    {
        abort_unless(auth()->user()?->hasPermission('bank_reconciliation.match'), 403);

        try {
            $this->matching->includeLine($bankReconciliation, $bankStatementLine, request()->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Line re-included.');
    }

    public function adjust(Request $request, BankReconciliation $bankReconciliation, BankStatementLine $bankStatementLine)
    {
        abort_unless(auth()->user()?->hasPermission('bank_reconciliation.match'), 403);

        $kind = $request->input('kind');
        try {
            $this->reconciliations->postAdjustmentFromLine($bankReconciliation, $bankStatementLine, (string) $kind, $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Adjustment posted and matched.');
    }

    public function complete(BankReconciliation $bankReconciliation)
    {
        abort_unless(auth()->user()?->hasPermission('bank_reconciliation.complete'), 403);

        try {
            $recon = $this->reconciliations->complete($bankReconciliation, request()->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.banking.reconciliation.show', $recon)
            ->with('success', 'Reconciliation completed.');
    }

    public function reverse(BankReconciliation $bankReconciliation)
    {
        abort_unless(auth()->user()?->hasPermission('bank_reconciliation.reverse'), 403);

        try {
            $recon = $this->reconciliations->reverse($bankReconciliation, request()->user(), request('memo'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.banking.reconciliation.show', $recon)
            ->with('success', 'Reconciliation reopened.');
    }
}
