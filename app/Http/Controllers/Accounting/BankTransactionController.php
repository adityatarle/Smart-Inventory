<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\StoreBankTransactionRequest;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\ChartOfAccount;
use App\Services\Accounting\BankTransactionService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BankTransactionController extends Controller
{
    public function __construct(private readonly BankTransactionService $transactions)
    {
    }

    public function index(Request $request)
    {
        abort_unless($this->canView(), 403);

        $entries = BankTransaction::query()
            ->with(['bankAccount', 'contraAccount'])
            ->search($request->get('search'))
            ->status($request->get('status'))
            ->when($request->filled('type'), fn ($q) => $q->where('transaction_type', $request->get('type')))
            ->when($request->filled('bank_account_id'), fn ($q) => $q->where('bank_account_id', $request->integer('bank_account_id')))
            ->latest('transaction_date')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('accounting.banking.transactions.index', [
            'entries' => $entries,
            'accounts' => BankAccount::query()->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('bank_transactions.create'), 403);

        return view('accounting.banking.transactions.create', [
            'kind' => $request->get('kind', 'deposit'),
            'accounts' => BankAccount::query()->where('is_active', true)->orderBy('name')->get(),
            'glAccounts' => ChartOfAccount::query()->postable()->orderBy('code')->get(),
        ]);
    }

    public function store(StoreBankTransactionRequest $request)
    {
        $data = $request->validated();
        $kind = $data['kind'];
        unset($data['kind']);

        try {
            $txn = match ($kind) {
                'withdrawal' => $this->transactions->createWithdrawal($data, $request->user()),
                'adjustment' => $this->transactions->createAdjustment($data, $request->user()),
                default => $this->transactions->createDeposit($data, $request->user()),
            };
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('accounting.banking.transactions.show', $txn)
            ->with('success', 'Transaction saved as draft.');
    }

    public function show(BankTransaction $bankTransaction)
    {
        abort_unless($this->canView(), 403);

        $bankTransaction->load([
            'bankAccount.chartAccount',
            'contraAccount',
            'contraBankAccount',
            'journalEntry',
            'creator',
            'poster',
            'reverses',
            'reversedBy',
        ]);

        return view('accounting.banking.transactions.show', [
            'txn' => $bankTransaction,
        ]);
    }

    public function post(BankTransaction $bankTransaction)
    {
        abort_unless(auth()->user()?->hasPermission('bank_transactions.post'), 403);

        try {
            $txn = $this->transactions->post($bankTransaction, request()->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.banking.transactions.show', $txn)
            ->with('success', 'Transaction posted.');
    }

    public function reverse(BankTransaction $bankTransaction)
    {
        abort_unless(auth()->user()?->hasPermission('bank_transactions.reverse'), 403);

        try {
            $reversal = $this->transactions->reverse($bankTransaction, request()->user(), request('memo'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.banking.transactions.show', $reversal)
            ->with('success', 'Reversal posted.');
    }

    public function destroy(BankTransaction $bankTransaction)
    {
        abort_unless(auth()->user()?->hasPermission('bank_transactions.update'), 403);

        try {
            $this->transactions->deleteDraft($bankTransaction);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.banking.transactions.index')
            ->with('success', 'Draft deleted.');
    }

    private function canView(): bool
    {
        return auth()->user()?->hasPermission('bank_transactions.view') || false;
    }
}
