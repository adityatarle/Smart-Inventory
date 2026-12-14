<?php

namespace App\Services\Accounting;

use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BankReconciliationMatch;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\BankTransaction;
use App\Models\SystemAccountMapping;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\DocumentSequence;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BankReconciliationService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly BankAccountService $bankAccounts,
        private readonly BankTransactionService $bankTransactions,
        private readonly SystemAccountMappingService $mappings,
        private readonly BankStatementMatchingService $matching,
        private readonly FiscalPeriodService $periods,
    ) {
    }

    public function start(BankStatement $statement, User $actor): BankReconciliation
    {
        return DB::transaction(function () use ($statement, $actor) {
            $statement = BankStatement::query()->whereKey($statement->id)->lockForUpdate()->firstOrFail();
            if (! $statement->canStartReconciliation()) {
                throw ValidationException::withMessages(['statement' => 'Statement cannot start reconciliation.']);
            }

            $existing = BankReconciliation::query()
                ->where('bank_statement_id', $statement->id)
                ->whereIn('status', [BankReconciliation::STATUS_DRAFT, BankReconciliation::STATUS_COMPLETED])
                ->first();
            if ($existing) {
                if ($existing->isDraft()) {
                    return $existing->load(['statement.lines', 'bankAccount', 'matches']);
                }
                throw ValidationException::withMessages(['statement' => 'Statement already has a completed reconciliation.']);
            }

            $account = BankAccount::query()->whereKey($statement->bank_account_id)->lockForUpdate()->firstOrFail();
            $start = $statement->statement_start_date->toDateString();
            $end = $statement->statement_end_date->toDateString();

            $openingBook = $this->bankAccounts->calculateBalanceAsOf($account, $start, false);
            $closingBook = $this->bankAccounts->calculateBalanceAsOf($account, $end, true);

            $recon = BankReconciliation::query()->create([
                'bank_account_id' => $account->id,
                'bank_statement_id' => $statement->id,
                'reconciliation_number' => DocumentSequence::nextFormatted('bank_reconciliation', 'BRC'),
                'period_start' => $start,
                'period_end' => $end,
                'opening_book_balance' => Money::round($openingBook),
                'closing_book_balance' => Money::round($closingBook),
                'statement_closing_balance' => Money::round($statement->closing_balance),
                'status' => BankReconciliation::STATUS_DRAFT,
                'created_by' => $actor->id,
            ]);

            $statement->update(['status' => BankStatement::STATUS_RECONCILING]);
            $this->recalculate($recon->fresh());

            $this->logger->log('created', "Started reconciliation {$recon->reconciliation_number}", 'banking', $recon);

            return $recon->fresh()->load(['statement.lines', 'bankAccount', 'matches']);
        });
    }

    public function recalculate(BankReconciliation $recon): BankReconciliation
    {
        $recon = $recon->fresh(['statement.lines', 'matches']);
        $account = BankAccount::query()->findOrFail($recon->bank_account_id);

        $openingBook = $this->bankAccounts->calculateBalanceAsOf($account, $recon->period_start->toDateString(), false);
        $closingBook = $this->bankAccounts->calculateBalanceAsOf($account, $recon->period_end->toDateString(), true);

        $matchedTxnIds = $recon->matches->pluck('bank_transaction_id')->filter()->all();

        $bookTxns = BankTransaction::query()
            ->where('bank_account_id', $account->id)
            ->where('status', BankTransaction::STATUS_POSTED)
            ->whereNull('reverses_id')
            ->whereDate('transaction_date', '>=', $recon->period_start->toDateString())
            ->whereDate('transaction_date', '<=', $recon->period_end->toDateString())
            ->get();

        $outstandingDeposits = '0.00';
        $outstandingWithdrawals = '0.00';
        foreach ($bookTxns as $txn) {
            if (in_array($txn->id, $matchedTxnIds, true)) {
                continue;
            }
            if ($txn->direction === BankTransaction::DIRECTION_IN) {
                $outstandingDeposits = Money::format(Money::add($outstandingDeposits, $txn->amount, Money::SCALE));
            } else {
                $outstandingWithdrawals = Money::format(Money::add($outstandingWithdrawals, $txn->amount, Money::SCALE));
            }
        }

        // adjusted_book = closing_book − deposits in transit + outstanding withdrawals
        $adjusted = Money::format(Money::sub($closingBook, $outstandingDeposits, Money::SCALE));
        $adjusted = Money::format(Money::add($adjusted, $outstandingWithdrawals, Money::SCALE));
        $difference = Money::format(Money::sub($recon->statement_closing_balance, $adjusted, Money::SCALE));

        $recon->update([
            'opening_book_balance' => Money::round($openingBook),
            'closing_book_balance' => Money::round($closingBook),
            'outstanding_deposits' => Money::round($outstandingDeposits),
            'outstanding_withdrawals' => Money::round($outstandingWithdrawals),
            'adjusted_book_balance' => Money::round($adjusted),
            'difference' => Money::round($difference),
        ]);

        return $recon->fresh();
    }

    public function complete(BankReconciliation $recon, User $actor): BankReconciliation
    {
        return DB::transaction(function () use ($recon, $actor) {
            $recon = BankReconciliation::query()->whereKey($recon->id)->lockForUpdate()->firstOrFail();
            if (! $recon->canBeCompleted()) {
                throw ValidationException::withMessages(['reconciliation' => 'Reconciliation cannot be completed.']);
            }

            $recon = $this->recalculate($recon);

            $openLines = BankStatementLine::query()
                ->where('bank_statement_id', $recon->bank_statement_id)
                ->where('match_status', BankStatementLine::MATCH_UNMATCHED)
                ->count();
            if ($openLines > 0) {
                throw ValidationException::withMessages([
                    'reconciliation' => "{$openLines} statement line(s) remain unmatched. Match or exclude them first.",
                ]);
            }

            if (! Money::isZero($recon->difference)) {
                throw ValidationException::withMessages([
                    'difference' => "Unexplained difference remains ({$recon->difference}). Complete is blocked until difference is zero.",
                ]);
            }

            $recon->update([
                'status' => BankReconciliation::STATUS_COMPLETED,
                'completed_by' => $actor->id,
                'completed_at' => now(),
            ]);
            BankStatement::query()->whereKey($recon->bank_statement_id)->update([
                'status' => BankStatement::STATUS_RECONCILED,
            ]);

            $this->logger->log('completed', "Completed reconciliation {$recon->reconciliation_number}", 'banking', $recon);

            return $recon->fresh()->load(['statement', 'matches', 'bankAccount']);
        });
    }

    /**
     * Controlled reopen: completed → draft. Clears matches so work can be redone.
     * History preserved via ActivityLogger (one recon row per statement).
     */
    public function reverse(BankReconciliation $recon, User $actor, ?string $memo = null): BankReconciliation
    {
        return DB::transaction(function () use ($recon, $actor, $memo) {
            $recon = BankReconciliation::query()->whereKey($recon->id)->lockForUpdate()->firstOrFail();
            if (! $recon->canBeReversed()) {
                throw ValidationException::withMessages(['reconciliation' => 'Reconciliation cannot be reversed.']);
            }

            foreach ($recon->matches as $match) {
                BankStatementLine::query()->whereKey($match->bank_statement_line_id)->update([
                    'match_status' => BankStatementLine::MATCH_UNMATCHED,
                ]);
            }
            BankStatementLine::query()
                ->where('bank_statement_id', $recon->bank_statement_id)
                ->where('match_status', BankStatementLine::MATCH_EXCLUDED)
                ->update(['match_status' => BankStatementLine::MATCH_UNMATCHED]);

            $recon->matches()->delete();

            $recon->update([
                'status' => BankReconciliation::STATUS_DRAFT,
                'completed_by' => null,
                'completed_at' => null,
            ]);

            BankStatement::query()->whereKey($recon->bank_statement_id)->update([
                'status' => BankStatement::STATUS_RECONCILING,
            ]);

            $this->recalculate($recon->fresh());
            $this->logger->log('reopened', "Reopened reconciliation {$recon->reconciliation_number}".($memo ? ": {$memo}" : ''), 'banking', $recon, [
                'actor_id' => $actor->id,
            ]);

            return $recon->fresh()->load(['statement.lines', 'matches', 'bankAccount']);
        });
    }

    /**
     * Post a bank charge or interest adjustment from an unmatched statement line, then match it.
     *
     * @param  'bank_charge'|'interest'  $kind
     */
    public function postAdjustmentFromLine(
        BankReconciliation $recon,
        BankStatementLine $line,
        string $kind,
        User $actor,
    ): BankReconciliationMatch {
        return DB::transaction(function () use ($recon, $line, $kind, $actor) {
            $recon = BankReconciliation::query()->whereKey($recon->id)->lockForUpdate()->firstOrFail();
            if (! $recon->isDraft()) {
                throw ValidationException::withMessages(['reconciliation' => 'Only draft reconciliations accept adjustments.']);
            }
            $line = BankStatementLine::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
            if (! $line->isUnmatched()) {
                throw ValidationException::withMessages(['line' => 'Line must be unmatched.']);
            }
            if ((int) $line->bank_statement_id !== (int) $recon->bank_statement_id) {
                throw ValidationException::withMessages(['line' => 'Line mismatch.']);
            }

            $date = $line->transaction_date->toDateString();
            $this->assertOpenPeriod($date);
            $amount = $line->amount();

            if ($kind === 'bank_charge') {
                if ($line->bookDirection() !== BankTransaction::DIRECTION_OUT) {
                    throw ValidationException::withMessages(['line' => 'Bank charges must be statement debits (outflows).']);
                }
                $contra = $this->mappings->resolve(SystemAccountMapping::KEY_BANK_CHARGES);
                $draft = $this->bankTransactions->createWithdrawal([
                    'bank_account_id' => $recon->bank_account_id,
                    'transaction_date' => $date,
                    'amount' => $amount,
                    'contra_account_id' => $contra->id,
                    'reference_number' => $line->reference_number,
                    'description' => $line->description ?: 'Bank charges '.$recon->reconciliation_number,
                ], $actor);
            } elseif ($kind === 'interest') {
                if ($line->bookDirection() !== BankTransaction::DIRECTION_IN) {
                    throw ValidationException::withMessages(['line' => 'Interest must be statement credits (inflows).']);
                }
                $contra = $this->mappings->resolve(SystemAccountMapping::KEY_INTEREST_INCOME);
                $draft = $this->bankTransactions->createDeposit([
                    'bank_account_id' => $recon->bank_account_id,
                    'transaction_date' => $date,
                    'amount' => $amount,
                    'contra_account_id' => $contra->id,
                    'reference_number' => $line->reference_number,
                    'description' => $line->description ?: 'Interest income '.$recon->reconciliation_number,
                ], $actor);
            } else {
                throw ValidationException::withMessages(['kind' => 'Unknown adjustment kind.']);
            }

            $posted = $this->bankTransactions->post($draft, $actor);
            $match = $this->matching->matchManual($recon, $line->fresh(), $posted, $actor);
            $match->update([
                'match_type' => BankReconciliationMatch::TYPE_ADJUSTMENT,
                'match_reason' => $kind === 'bank_charge' ? 'Bank charge adjustment' : 'Interest income adjustment',
            ]);

            $this->recalculate($recon->fresh());

            return $match->fresh(['bankTransaction', 'statementLine']);
        });
    }

    public function summary(BankReconciliation $recon): array
    {
        $recon = $this->recalculate($recon->fresh());
        $statement = $recon->statement()->with('lines')->first();
        $matched = $statement->lines->where('match_status', BankStatementLine::MATCH_MATCHED)->count();
        $unmatchedStmt = $statement->lines->where('match_status', BankStatementLine::MATCH_UNMATCHED)->count();
        $excluded = $statement->lines->where('match_status', BankStatementLine::MATCH_EXCLUDED)->count();

        $matchedTxnIds = $recon->matches()->pluck('bank_transaction_id')->filter()->all();
        $unmatchedBook = BankTransaction::query()
            ->where('bank_account_id', $recon->bank_account_id)
            ->where('status', BankTransaction::STATUS_POSTED)
            ->whereNull('reverses_id')
            ->whereDate('transaction_date', '>=', $recon->period_start->toDateString())
            ->whereDate('transaction_date', '<=', $recon->period_end->toDateString())
            ->when($matchedTxnIds !== [], fn ($q) => $q->whereNotIn('id', $matchedTxnIds))
            ->count();

        return [
            'reconciliation' => $recon,
            'statement_closing' => Money::format($recon->statement_closing_balance),
            'book_closing' => Money::format($recon->closing_book_balance),
            'opening_book' => Money::format($recon->opening_book_balance),
            'outstanding_deposits' => Money::format($recon->outstanding_deposits),
            'outstanding_withdrawals' => Money::format($recon->outstanding_withdrawals),
            'adjusted_book' => Money::format($recon->adjusted_book_balance),
            'difference' => Money::format($recon->difference),
            'matched_count' => $matched,
            'unmatched_statement_count' => $unmatchedStmt,
            'excluded_count' => $excluded,
            'unmatched_book_count' => $unmatchedBook,
        ];
    }

    private function assertOpenPeriod(string $date): void
    {
        $period = $this->periods->resolvePeriodForDate($date);
        if ($period->is_closed || $period->fiscalYear?->is_closed) {
            throw ValidationException::withMessages([
                'transaction_date' => 'Cannot post into a closed accounting period.',
            ]);
        }
    }
}
