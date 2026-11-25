<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\StoreBankAccountRequest;
use App\Http\Requests\Accounting\UpdateBankAccountRequest;
use App\Models\BankAccount;
use App\Models\ChartOfAccount;
use App\Services\Accounting\BankAccountService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BankAccountController extends Controller
{
    public function __construct(private readonly BankAccountService $bankAccounts)
    {
    }

    public function index(Request $request)
    {
        abort_unless($this->canView(), 403);

        $accounts = BankAccount::query()
            ->with('chartAccount')
            ->search($request->get('search'))
            ->type($request->get('type'))
            ->when($request->filled('status'), fn ($q) => $q->active($request->get('status')))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $balances = [];
        foreach ($accounts as $account) {
            $balances[$account->id] = $this->bankAccounts->calculateBalance($account);
        }

        return view('accounting.banking.accounts.index', compact('accounts', 'balances'));
    }

    public function create()
    {
        abort_unless($this->canManage(), 403);

        return view('accounting.banking.accounts.create', [
            'glAccounts' => ChartOfAccount::query()
                ->postable()
                ->where('is_bank_or_cash', true)
                ->orderBy('code')
                ->get(),
        ]);
    }

    public function store(StoreBankAccountRequest $request)
    {
        try {
            $account = $this->bankAccounts->create($request->validated(), $request->user());
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('accounting.banking.accounts.show', $account)
            ->with('success', 'Bank/cash account created.');
    }

    public function show(BankAccount $bankAccount)
    {
        abort_unless($this->canView(), 403);

        $bankAccount->load(['chartAccount', 'openingJournal', 'creator']);
        $transactions = $bankAccount->transactions()
            ->latest('transaction_date')
            ->latest('id')
            ->paginate(20);

        return view('accounting.banking.accounts.show', [
            'account' => $bankAccount,
            'balance' => $this->bankAccounts->calculateBalance($bankAccount),
            'glBalance' => $this->bankAccounts->glBalance($bankAccount),
            'reconciles' => $this->bankAccounts->balancesReconcile($bankAccount),
            'transactions' => $transactions,
        ]);
    }

    public function edit(BankAccount $bankAccount)
    {
        abort_unless($this->canManage(), 403);

        return view('accounting.banking.accounts.edit', [
            'account' => $bankAccount,
        ]);
    }

    public function update(UpdateBankAccountRequest $request, BankAccount $bankAccount)
    {
        try {
            $this->bankAccounts->update($bankAccount, $request->validated());
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('accounting.banking.accounts.show', $bankAccount)
            ->with('success', 'Account updated.');
    }

    public function destroy(BankAccount $bankAccount)
    {
        abort_unless($this->canManage(), 403);

        try {
            $this->bankAccounts->delete($bankAccount);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.banking.accounts.index')
            ->with('success', 'Account deleted.');
    }

    private function canView(): bool
    {
        $u = auth()->user();

        return $u?->hasPermission('bank_accounts.view') || $u?->hasPermission('bank_accounts.manage') || false;
    }

    private function canManage(): bool
    {
        $u = auth()->user();

        return $u?->hasPermission('bank_accounts.create')
            || $u?->hasPermission('bank_accounts.update')
            || $u?->hasPermission('bank_accounts.manage')
            || false;
    }
}
