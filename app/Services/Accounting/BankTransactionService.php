<?php

namespace App\Services\Accounting;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\DocumentSequence;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BankTransactionService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly JournalService $journals,
        private readonly ChartOfAccountsService $accounts,
        private readonly BankAccountService $bankAccounts,
        private readonly FiscalPeriodService $periods,
    ) {
    }

    /**
     * Create a draft deposit into a bank/cash book.
     *
     * Contra must be a GL account (e.g. income). Inter-book cash↔bank moves use BankTransferService
     * so both operational books stay aligned with the single journal.
     */
    public function createDeposit(array $data, User $actor): BankTransaction
    {
        unset($data['contra_bank_account_id']);

        return $this->createDraftTransaction($data, BankTransaction::TYPE_DEPOSIT, BankTransaction::DIRECTION_IN, $actor);
    }

    /**
     * Create a draft withdrawal from a bank/cash book.
     *
     * Contra must be a GL account (e.g. expense). Inter-book moves use BankTransferService.
     */
    public function createWithdrawal(array $data, User $actor): BankTransaction
    {
        unset($data['contra_bank_account_id']);

        return $this->createDraftTransaction($data, BankTransaction::TYPE_WITHDRAWAL, BankTransaction::DIRECTION_OUT, $actor);
    }

    public function createAdjustment(array $data, User $actor): BankTransaction
    {
        $direction = ($data['direction'] ?? '') === BankTransaction::DIRECTION_OUT
            ? BankTransaction::DIRECTION_OUT
            : BankTransaction::DIRECTION_IN;

        return $this->createDraftTransaction($data, BankTransaction::TYPE_ADJUSTMENT, $direction, $actor);
    }

    public function updateDraft(BankTransaction $txn, array $data, User $actor): BankTransaction
    {
        return DB::transaction(function () use ($txn, $data, $actor) {
            $txn = BankTransaction::query()->whereKey($txn->id)->lockForUpdate()->firstOrFail();
            $this->assertDraftMutable($txn);

            if (in_array($txn->transaction_type, [BankTransaction::TYPE_TRANSFER_IN, BankTransaction::TYPE_TRANSFER_OUT], true)) {
                throw ValidationException::withMessages([
                    'transaction' => 'Transfer legs cannot be edited individually. Reverse the transfer instead.',
                ]);
            }

            $amount = Money::format($data['amount'] ?? $txn->amount);
            if (! Money::isPositive($amount)) {
                throw ValidationException::withMessages(['amount' => 'Amount must be greater than zero.']);
            }

            $date = $data['transaction_date'] ?? $txn->transaction_date->toDateString();
            $this->assertOpenPeriod($date);

            [$contraAccountId, $contraBankId] = $this->resolveGlContra($data);

            $txn->update([
                'transaction_date' => $date,
                'amount' => Money::round($amount),
                'contra_account_id' => $contraAccountId,
                'contra_bank_account_id' => $contraBankId,
                'reference_number' => array_key_exists('reference_number', $data) ? $data['reference_number'] : $txn->reference_number,
                'description' => array_key_exists('description', $data) ? $data['description'] : $txn->description,
                'counterparty_name' => array_key_exists('counterparty_name', $data) ? $data['counterparty_name'] : $txn->counterparty_name,
                'direction' => isset($data['direction']) && $txn->transaction_type === BankTransaction::TYPE_ADJUSTMENT
                    ? ($data['direction'] === BankTransaction::DIRECTION_OUT ? BankTransaction::DIRECTION_OUT : BankTransaction::DIRECTION_IN)
                    : $txn->direction,
            ]);

            $this->logger->log('updated', "Updated bank transaction {$txn->transaction_number}", 'banking', $txn, [
                'actor_id' => $actor->id,
            ]);

            return $txn->refresh()->load(['bankAccount', 'contraAccount', 'contraBankAccount']);
        });
    }

    public function deleteDraft(BankTransaction $txn): void
    {
        DB::transaction(function () use ($txn) {
            $txn = BankTransaction::query()->whereKey($txn->id)->lockForUpdate()->firstOrFail();
            $this->assertDraftMutable($txn);
            if ($txn->transfer_group_id) {
                throw ValidationException::withMessages([
                    'transaction' => 'Transfer drafts must be deleted as a group via transfer cancellation.',
                ]);
            }
            $number = $txn->transaction_number;
            $txn->delete();
            $this->logger->log('deleted', "Deleted bank transaction draft {$number}", 'banking');
        });
    }

    public function post(BankTransaction $txn, User $actor): BankTransaction
    {
        return DB::transaction(function () use ($txn, $actor) {
            $txn = BankTransaction::query()->whereKey($txn->id)->lockForUpdate()->firstOrFail();

            if (! $txn->canBePosted()) {
                throw ValidationException::withMessages([
                    'transaction' => $txn->isPosted()
                        ? 'Transaction is already posted.'
                        : 'This transaction cannot be posted individually.',
                ]);
            }

            $account = BankAccount::query()->whereKey($txn->bank_account_id)->lockForUpdate()->firstOrFail();
            if (! $account->is_active) {
                throw ValidationException::withMessages([
                    'bank_account_id' => 'Cannot post to an inactive bank/cash account.',
                ]);
            }

            $this->assertOpenPeriod($txn->transaction_date->toDateString());

            if ($txn->direction === BankTransaction::DIRECTION_OUT) {
                $this->bankAccounts->assertSufficientBalance($account, Money::format($txn->amount));
            }

            if ($txn->contra_bank_account_id) {
                BankAccount::query()->whereKey($txn->contra_bank_account_id)->lockForUpdate()->firstOrFail();
            }

            $lines = $this->buildJournalLines($txn);
            $journal = $this->journals->createDraft([
                'entry_date' => $txn->transaction_date->toDateString(),
                'memo' => $txn->description ?: ($txn->transaction_type.' '.$txn->transaction_number),
                'source_type' => BankTransaction::class,
                'source_id' => $txn->id,
                'lines' => $lines,
            ], $actor);
            $journal = $this->journals->post($journal, $actor);

            $txn->update([
                'status' => BankTransaction::STATUS_POSTED,
                'journal_entry_id' => $journal->id,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            $this->logger->log('posted', "Posted bank transaction {$txn->transaction_number}", 'banking', $txn);

            return $txn->refresh()->load(['bankAccount', 'journalEntry', 'contraAccount', 'contraBankAccount']);
        });
    }

    /**
     * Attach a posted inbound bank transaction to an externally created journal
     * (e.g. customer receipt Dr Bank / Cr AR+Advances). Does not create a second journal.
     */
    public function recordExternalInboundDeposit(
        BankAccount $account,
        JournalEntry $journal,
        string $amount,
        string $date,
        User $actor,
        array $meta = []
    ): BankTransaction {
        return DB::transaction(function () use ($account, $journal, $amount, $date, $actor, $meta) {
            $account = BankAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            if (! $account->is_active) {
                throw ValidationException::withMessages([
                    'bank_account_id' => 'Bank/cash account is inactive.',
                ]);
            }

            $amount = Money::format($amount);
            if (! Money::isPositive($amount)) {
                throw ValidationException::withMessages(['amount' => 'Amount must be greater than zero.']);
            }

            $this->assertOpenPeriod($date);

            $debitOnBank = '0.00';
            foreach ($journal->lines as $line) {
                if ((int) $line->account_id === (int) $account->chart_of_account_id) {
                    $debitOnBank = Money::format(Money::add($debitOnBank, $line->debit, Money::SCALE));
                }
            }
            if (! Money::equal($debitOnBank, $amount)) {
                throw ValidationException::withMessages([
                    'journal' => 'External journal bank debit does not match receipt amount.',
                ]);
            }

            $txn = BankTransaction::query()->create([
                'bank_account_id' => $account->id,
                'transaction_number' => DocumentSequence::nextFormatted('bank_transaction', 'BT'),
                'transaction_date' => $date,
                'transaction_type' => BankTransaction::TYPE_DEPOSIT,
                'direction' => BankTransaction::DIRECTION_IN,
                'amount' => Money::round($amount),
                'contra_account_id' => $meta['contra_account_id'] ?? null,
                'reference_number' => $meta['reference_number'] ?? null,
                'description' => $meta['description'] ?? ('Customer receipt '.$journal->entry_number),
                'counterparty_name' => $meta['counterparty_name'] ?? null,
                'status' => BankTransaction::STATUS_POSTED,
                'journal_entry_id' => $journal->id,
                'created_by' => $actor->id,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            $this->logger->log('posted', "Recorded external deposit {$txn->transaction_number}", 'banking', $txn, [
                'journal_entry_id' => $journal->id,
            ]);

            return $txn;
        });
    }

    /**
     * Attach a posted bank withdrawal to an upstream module journal (e.g. supplier payment)
     * without creating a second journal.
     */
    public function recordExternalOutboundWithdrawal(
        BankAccount $account,
        JournalEntry $journal,
        string $amount,
        string $date,
        User $actor,
        array $meta = []
    ): BankTransaction {
        return DB::transaction(function () use ($account, $journal, $amount, $date, $actor, $meta) {
            $account = BankAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            if (! $account->is_active) {
                throw ValidationException::withMessages([
                    'bank_account_id' => 'Bank/cash account is inactive.',
                ]);
            }

            $amount = Money::format($amount);
            if (! Money::isPositive($amount)) {
                throw ValidationException::withMessages(['amount' => 'Amount must be greater than zero.']);
            }

            $this->assertOpenPeriod($date);

            $creditOnBank = '0.00';
            foreach ($journal->lines as $line) {
                if ((int) $line->account_id === (int) $account->chart_of_account_id) {
                    $creditOnBank = Money::format(Money::add($creditOnBank, $line->credit, Money::SCALE));
                }
            }
            if (! Money::equal($creditOnBank, $amount)) {
                throw ValidationException::withMessages([
                    'journal' => 'External journal bank credit does not match payment amount.',
                ]);
            }

            $txn = BankTransaction::query()->create([
                'bank_account_id' => $account->id,
                'transaction_number' => DocumentSequence::nextFormatted('bank_transaction', 'BT'),
                'transaction_date' => $date,
                'transaction_type' => BankTransaction::TYPE_WITHDRAWAL,
                'direction' => BankTransaction::DIRECTION_OUT,
                'amount' => Money::round($amount),
                'contra_account_id' => $meta['contra_account_id'] ?? null,
                'reference_number' => $meta['reference_number'] ?? null,
                'description' => $meta['description'] ?? ('Supplier payment '.$journal->entry_number),
                'counterparty_name' => $meta['counterparty_name'] ?? null,
                'status' => BankTransaction::STATUS_POSTED,
                'journal_entry_id' => $journal->id,
                'created_by' => $actor->id,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            $this->logger->log('posted', "Recorded external withdrawal {$txn->transaction_number}", 'banking', $txn, [
                'journal_entry_id' => $journal->id,
            ]);

            return $txn;
        });
    }

    /**
     * Mark bank txn reversed when its journal was already reversed by an upstream module (e.g. AR receipt).
     */
    public function markReversedFromExternalJournal(
        BankTransaction $txn,
        JournalEntry $reversalJournal,
        User $actor,
        ?string $memo = null
    ): BankTransaction {
        return DB::transaction(function () use ($txn, $reversalJournal, $actor, $memo) {
            $txn = BankTransaction::query()->whereKey($txn->id)->lockForUpdate()->firstOrFail();
            if (! $txn->canBeReversed()) {
                throw ValidationException::withMessages([
                    'transaction' => 'Bank transaction cannot be marked reversed.',
                ]);
            }

            BankAccount::query()->whereKey($txn->bank_account_id)->lockForUpdate()->firstOrFail();

            $reversalDirection = $txn->direction === BankTransaction::DIRECTION_IN
                ? BankTransaction::DIRECTION_OUT
                : BankTransaction::DIRECTION_IN;

            $reversal = BankTransaction::query()->create([
                'bank_account_id' => $txn->bank_account_id,
                'transaction_number' => DocumentSequence::nextFormatted('bank_transaction', 'BT'),
                'transaction_date' => $reversalJournal->entry_date->toDateString(),
                'transaction_type' => $txn->transaction_type,
                'direction' => $reversalDirection,
                'amount' => $txn->amount,
                'contra_account_id' => $txn->contra_account_id,
                'reference_number' => $txn->reference_number,
                'description' => $memo ?: 'Reversal of '.$txn->transaction_number,
                'counterparty_name' => $txn->counterparty_name,
                'status' => BankTransaction::STATUS_POSTED,
                'journal_entry_id' => $reversalJournal->id,
                'reverses_id' => $txn->id,
                'created_by' => $actor->id,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            $txn->update([
                'status' => BankTransaction::STATUS_REVERSED,
                'reversed_by_id' => $reversal->id,
            ]);

            $this->logger->log('reversed', "Externally reversed bank txn {$txn->transaction_number}", 'banking', $txn);

            return $reversal;
        });
    }

    /**
     * Reverse a posted non-transfer transaction via JournalService + equal/opposite bank txn.
     */
    public function reverse(BankTransaction $txn, User $actor, ?string $memo = null): BankTransaction
    {
        return DB::transaction(function () use ($txn, $actor, $memo) {
            $txn = BankTransaction::query()->whereKey($txn->id)->lockForUpdate()->firstOrFail();

            if (! $txn->canBeReversed()) {
                throw ValidationException::withMessages([
                    'transaction' => $txn->reversed_by_id
                        ? 'Transaction already reversed.'
                        : 'Only posted transactions can be reversed.',
                ]);
            }

            if ($txn->transfer_group_id) {
                throw ValidationException::withMessages([
                    'transaction' => 'Use transfer reversal for transfer transactions.',
                ]);
            }

            BankAccount::query()->whereKey($txn->bank_account_id)->lockForUpdate()->firstOrFail();

            if (! $txn->journal_entry_id) {
                throw ValidationException::withMessages([
                    'transaction' => 'Posted transaction is missing its journal reference.',
                ]);
            }

            $journal = JournalEntry::query()->whereKey($txn->journal_entry_id)->lockForUpdate()->firstOrFail();
            $reversalJournal = $this->journals->reverse($journal, $actor, $memo ?: 'Reversal of '.$txn->transaction_number);

            $reversalDirection = $txn->direction === BankTransaction::DIRECTION_IN
                ? BankTransaction::DIRECTION_OUT
                : BankTransaction::DIRECTION_IN;

            $reversal = BankTransaction::query()->create([
                'bank_account_id' => $txn->bank_account_id,
                'transaction_number' => DocumentSequence::nextFormatted('bank_transaction', 'BT'),
                'transaction_date' => $reversalJournal->entry_date->toDateString(),
                'transaction_type' => $txn->transaction_type,
                'direction' => $reversalDirection,
                'amount' => $txn->amount,
                'contra_account_id' => $txn->contra_account_id,
                'contra_bank_account_id' => $txn->contra_bank_account_id,
                'reference_number' => $txn->reference_number,
                'description' => $memo ?: 'Reversal of '.$txn->transaction_number,
                'counterparty_name' => $txn->counterparty_name,
                'status' => BankTransaction::STATUS_POSTED,
                'journal_entry_id' => $reversalJournal->id,
                'reverses_id' => $txn->id,
                'created_by' => $actor->id,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            $txn->update([
                'status' => BankTransaction::STATUS_REVERSED,
                'reversed_by_id' => $reversal->id,
            ]);

            $this->logger->log(
                'reversed',
                "Reversed bank transaction {$txn->transaction_number} via {$reversal->transaction_number}",
                'banking',
                $txn,
                ['reversal_id' => $reversal->id]
            );

            return $reversal->load(['bankAccount', 'journalEntry']);
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function buildJournalLines(BankTransaction $txn): array
    {
        $txn->loadMissing(['bankAccount.chartAccount', 'contraAccount', 'contraBankAccount.chartAccount']);
        $amount = Money::format($txn->amount);
        $bankGl = (int) $txn->bankAccount->chart_of_account_id;

        if ($txn->contra_bank_account_id) {
            $contraGl = (int) $txn->contraBankAccount->chart_of_account_id;
        } elseif ($txn->contra_account_id) {
            $contra = $txn->contraAccount ?? ChartOfAccount::query()->findOrFail($txn->contra_account_id);
            $this->accounts->assertCanPostTo($contra);
            $contraGl = (int) $contra->id;
        } else {
            throw ValidationException::withMessages([
                'contra_account_id' => 'A contra account or contra bank/cash account is required.',
            ]);
        }

        if ($bankGl === $contraGl) {
            throw ValidationException::withMessages([
                'contra_account_id' => 'Contra account must differ from the bank/cash GL account.',
            ]);
        }

        // Deposit / inflow: Debit bank, Credit contra
        // Withdrawal / outflow: Debit contra, Credit bank
        if ($txn->direction === BankTransaction::DIRECTION_IN) {
            return [
                ['account_id' => $bankGl, 'debit' => $amount, 'credit' => '0', 'memo' => $txn->description],
                ['account_id' => $contraGl, 'debit' => '0', 'credit' => $amount, 'memo' => $txn->description],
            ];
        }

        return [
            ['account_id' => $contraGl, 'debit' => $amount, 'credit' => '0', 'memo' => $txn->description],
            ['account_id' => $bankGl, 'debit' => '0', 'credit' => $amount, 'memo' => $txn->description],
        ];
    }

    private function createDraftTransaction(array $data, string $type, string $direction, User $actor): BankTransaction
    {
        $amount = Money::format($data['amount'] ?? 0);
        if (! Money::isPositive($amount)) {
            throw ValidationException::withMessages(['amount' => 'Amount must be greater than zero.']);
        }

        $date = $data['transaction_date'] ?? now()->toDateString();
        $this->assertOpenPeriod($date);

        return DB::transaction(function () use ($data, $type, $direction, $actor, $amount, $date) {
            $account = BankAccount::query()->whereKey((int) $data['bank_account_id'])->lockForUpdate()->firstOrFail();
            if (! $account->is_active) {
                throw ValidationException::withMessages([
                    'bank_account_id' => 'Bank/cash account is inactive.',
                ]);
            }

            $contraAccountId = $this->resolveGlContra($data)[0];

            $txn = BankTransaction::query()->create([
                'bank_account_id' => $account->id,
                'transaction_number' => DocumentSequence::nextFormatted('bank_transaction', 'BT'),
                'transaction_date' => $date,
                'transaction_type' => $type,
                'direction' => $direction,
                'amount' => Money::round($amount),
                'contra_account_id' => $contraAccountId,
                'contra_bank_account_id' => null,
                'reference_number' => $data['reference_number'] ?? null,
                'description' => $data['description'] ?? null,
                'counterparty_name' => $data['counterparty_name'] ?? null,
                'status' => BankTransaction::STATUS_DRAFT,
                'created_by' => $actor->id,
            ]);

            $this->logger->log('created', "Created {$type} draft {$txn->transaction_number}", 'banking', $txn);

            return $txn->load(['bankAccount', 'contraAccount', 'contraBankAccount']);
        });
    }

    /**
     * @return array{0: int, 1: null}
     */
    private function resolveGlContra(array $data): array
    {
        $contraAccountId = isset($data['contra_account_id']) && $data['contra_account_id'] !== ''
            ? (int) $data['contra_account_id']
            : 0;

        if ($contraAccountId < 1) {
            throw ValidationException::withMessages([
                'contra_account_id' => 'A GL contra account is required. Use Transfers for bank/cash-to-bank/cash moves.',
            ]);
        }

        $coa = ChartOfAccount::query()->findOrFail($contraAccountId);
        $this->accounts->assertCanPostTo($coa);

        return [$contraAccountId, null];
    }

    private function assertDraftMutable(BankTransaction $txn): void
    {
        if (! $txn->isDraft()) {
            throw ValidationException::withMessages([
                'transaction' => 'Posted transactions are immutable. Create a reversal to correct them.',
            ]);
        }
    }

    private function assertOpenPeriod(string $date): void
    {
        $period = $this->periods->resolvePeriodForDate($date);
        if ($period->is_closed || $period->fiscalYear?->is_closed) {
            throw ValidationException::withMessages([
                'transaction_date' => 'Cannot use a closed accounting period.',
            ]);
        }
    }
}
