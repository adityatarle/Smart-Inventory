<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\ConfirmBankStatementImportRequest;
use App\Http\Requests\Accounting\PreviewBankStatementImportRequest;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Services\Accounting\BankReconciliationService;
use App\Services\Accounting\BankStatementImportService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BankStatementController extends Controller
{
    public function __construct(
        private readonly BankStatementImportService $imports,
        private readonly BankReconciliationService $reconciliations,
    ) {
    }

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('bank_statements.view'), 403);

        $entries = BankStatement::query()
            ->with('bankAccount')
            ->search($request->get('search'))
            ->status($request->get('status'))
            ->when($request->filled('bank_account_id'), fn ($q) => $q->where('bank_account_id', $request->integer('bank_account_id')))
            ->latest('statement_end_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('accounting.banking.statements.index', [
            'entries' => $entries,
            'accounts' => BankAccount::query()->where('is_active', true)->where('account_type', BankAccount::TYPE_BANK)->orderBy('name')->get(),
        ]);
    }

    public function create()
    {
        abort_unless(auth()->user()?->hasPermission('bank_statements.import'), 403);

        return view('accounting.banking.statements.import', [
            'accounts' => BankAccount::query()->where('is_active', true)->where('account_type', BankAccount::TYPE_BANK)->orderBy('name')->get(),
            'defaultMapping' => BankStatementImportService::DEFAULT_COLUMNS,
        ]);
    }

    public function preview(PreviewBankStatementImportRequest $request)
    {
        try {
            $preview = $this->imports->preview(
                $request->file('file'),
                $request->input('mapping', []),
                (string) $request->input('opening_balance'),
                (string) $request->input('closing_balance'),
            );
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        $request->session()->put('bank_statement_preview', [
            'preview' => $preview,
            'meta' => $request->safe()->except(['file', 'mapping']),
            'file_name' => $request->file('file')->getClientOriginalName(),
            'mapping' => $preview['column_mapping'],
        ]);

        return view('accounting.banking.statements.preview', [
            'preview' => $preview,
            'meta' => $request->safe()->except(['file']),
            'fileName' => $request->file('file')->getClientOriginalName(),
        ]);
    }

    public function store(ConfirmBankStatementImportRequest $request)
    {
        $session = $request->session()->get('bank_statement_preview');
        if (! $session) {
            return redirect()->route('accounting.banking.statements.create')
                ->withErrors(['file' => 'Preview expired. Upload the CSV again.']);
        }

        try {
            $statement = $this->imports->confirmImport(
                array_merge($session['meta'], $request->validated()),
                $session['preview'],
                $request->user(),
                $session['file_name'] ?? null,
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        $request->session()->forget('bank_statement_preview');

        return redirect()->route('accounting.banking.statements.show', $statement)
            ->with('success', 'Statement imported. No journals were posted.');
    }

    public function show(BankStatement $bankStatement)
    {
        abort_unless(auth()->user()?->hasPermission('bank_statements.view'), 403);

        $bankStatement->load(['bankAccount', 'lines', 'reconciliation', 'importer']);

        return view('accounting.banking.statements.show', [
            'statement' => $bankStatement,
        ]);
    }

    public function startReconciliation(BankStatement $bankStatement)
    {
        abort_unless(auth()->user()?->hasPermission('bank_reconciliation.create'), 403);

        try {
            $recon = $this->reconciliations->start($bankStatement, request()->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.banking.reconciliation.show', $recon)
            ->with('success', 'Reconciliation draft started.');
    }

    public function cancel(BankStatement $bankStatement)
    {
        abort_unless(auth()->user()?->hasPermission('bank_statements.manage'), 403);

        try {
            $this->imports->cancel($bankStatement, request()->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.banking.statements.index')
            ->with('success', 'Statement cancelled.');
    }
}
