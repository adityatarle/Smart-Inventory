<?php

namespace App\Services\Accounting;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Support\Money;

class BankDashboardService
{
    public function __construct(private readonly BankAccountService $bankAccounts)
    {
    }

    public function summary(): array
    {
        $accounts = BankAccount::query()
            ->with('chartAccount')
            ->orderBy('account_type')
            ->orderBy('name')
            ->get();

        $bankTotal = '0.00';
        $cashTotal = '0.00';
        $rows = [];

        foreach ($accounts as $account) {
            $balance = $this->bankAccounts->calculateBalance($account);
            if ($account->account_type === BankAccount::TYPE_BANK && $account->is_active) {
                $bankTotal = Money::format(Money::add($bankTotal, $balance, Money::SCALE));
            }
            if ($account->account_type === BankAccount::TYPE_CASH && $account->is_active) {
                $cashTotal = Money::format(Money::add($cashTotal, $balance, Money::SCALE));
            }
            $rows[] = [
                'account' => $account,
                'balance' => $balance,
            ];
        }

        $posted = BankTransaction::query()->where('status', BankTransaction::STATUS_POSTED);
        $deposits = (clone $posted)->where('transaction_type', BankTransaction::TYPE_DEPOSIT)->sum('amount');
        $withdrawals = (clone $posted)->where('transaction_type', BankTransaction::TYPE_WITHDRAWAL)->sum('amount');

        return [
            'bank_total' => $bankTotal,
            'cash_total' => $cashTotal,
            'combined_total' => Money::format(Money::add($bankTotal, $cashTotal, Money::SCALE)),
            'accounts' => $rows,
            'deposit_total' => Money::format($deposits),
            'withdrawal_total' => Money::format($withdrawals),
            'recent' => BankTransaction::query()
                ->with('bankAccount')
                ->latest('transaction_date')
                ->latest('id')
                ->limit(12)
                ->get(),
        ];
    }
}
