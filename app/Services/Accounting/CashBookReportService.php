<?php

namespace App\Services\Accounting;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class CashBookReportService
{
    public function __construct(
        private readonly BankAccountService $bankAccounts,
        private readonly GeneralLedgerService $ledger,
    ) {
    }

    /**
     * @return array{
     *   type: string,
     *   accounts: Collection,
     *   opening_balance: string,
     *   closing_balance: string,
     *   deposits: string,
     *   withdrawals: string,
     *   lines: LengthAwarePaginator|Collection,
     *   gl_balance: string,
     *   gl_difference: string
     * }
     */
    public function report(
        string $type = 'bank',
        ?int $bankAccountId = null,
        ?string $from = null,
        ?string $to = null,
        ?string $transactionType = null,
        int $perPage = 50,
        bool $paginate = true
    ): array {
        $accountsQuery = BankAccount::query()
            ->with('chartAccount')
            ->where('is_active', true)
            ->where('account_type', $type === 'cash' ? BankAccount::TYPE_CASH : BankAccount::TYPE_BANK);

        if ($bankAccountId) {
            $accountsQuery->where('id', $bankAccountId);
        }

        $accounts = $accountsQuery->orderBy('name')->get();
        $ids = $accounts->pluck('id');

        $opening = '0.00';
        $closing = '0.00';
        $glBalance = '0.00';

        foreach ($accounts as $account) {
            $openPart = $from
                ? $this->bankAccounts->calculateBalanceAsOf($account, $from, false)
                : Money::format($account->opening_balance ?? 0);
            $opening = Money::format(Money::add($opening, $openPart, Money::SCALE));
            $closing = Money::format(Money::add(
                $closing,
                $this->bankAccounts->calculateBalanceAsOf($account, $to, true),
                Money::SCALE
            ));
            if ($account->chart_of_account_id) {
                $glBalance = Money::format(Money::add(
                    $glBalance,
                    $this->ledger->accountBalance((int) $account->chart_of_account_id, $to),
                    Money::SCALE
                ));
            }
        }

        $linesQuery = BankTransaction::query()
            ->with(['bankAccount', 'journalEntry'])
            ->whereIn('bank_account_id', $ids->isEmpty() ? [-1] : $ids)
            ->where('status', BankTransaction::STATUS_POSTED)
            ->when($from, fn ($q) => $q->whereDate('transaction_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('transaction_date', '<=', $to))
            ->when($transactionType, fn ($q) => $q->where('transaction_type', $transactionType))
            ->orderBy('transaction_date')
            ->orderBy('id');

        // Movement totals exclude reversal legs (same rule as BankAccountService).
        $movementBase = BankTransaction::query()
            ->whereIn('bank_account_id', $ids->isEmpty() ? [-1] : $ids)
            ->where('status', BankTransaction::STATUS_POSTED)
            ->whereNull('reverses_id')
            ->when($from, fn ($q) => $q->whereDate('transaction_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('transaction_date', '<=', $to))
            ->when($transactionType, fn ($q) => $q->where('transaction_type', $transactionType));

        $sums = (clone $movementBase)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE 0 END), 0) as deposits, COALESCE(SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END), 0) as withdrawals")
            ->first();

        $deposits = Money::format($sums->deposits ?? 0);
        $withdrawals = Money::format($sums->withdrawals ?? 0);

        $running = $opening;
        $transform = function ($tx) use (&$running) {
            $isReversalLeg = $tx->reverses_id !== null;
            $amt = Money::format($tx->amount);
            if (! $isReversalLeg) {
                if ($tx->direction === BankTransaction::DIRECTION_IN) {
                    $running = Money::format(Money::add($running, $amt, Money::SCALE));
                } else {
                    $running = Money::format(Money::sub($running, $amt, Money::SCALE));
                }
            }
            $tx->running_balance = $running;
            $tx->is_reversal_flag = $isReversalLeg || $tx->status === BankTransaction::STATUS_REVERSED;

            return $tx;
        };

        if ($paginate) {
            $page = max(1, (int) request()->integer('page', 1));
            if ($page > 1) {
                $prior = (clone $linesQuery)->limit(($page - 1) * $perPage)->get();
                foreach ($prior as $tx) {
                    $transform($tx);
                }
            }
            $lines = $linesQuery->paginate($perPage)->withQueryString();
            $lines->getCollection()->transform($transform);
        } else {
            $lines = $linesQuery->get()->map($transform);
        }

        return [
            'type' => $type,
            'accounts' => $accounts,
            'opening_balance' => $opening,
            'closing_balance' => $closing,
            'deposits' => $deposits,
            'withdrawals' => $withdrawals,
            'lines' => $lines,
            'gl_balance' => $glBalance,
            'gl_difference' => Money::format(Money::sub($closing, $glBalance, Money::SCALE)),
        ];
    }
}
