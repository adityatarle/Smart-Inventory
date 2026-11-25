<?php

namespace App\Services\Accounting;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\DocumentSequence;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BankTransferService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly JournalService $journals,
        private readonly BankAccountService $bankAccounts,
        private readonly FiscalPeriodService $periods,
    ) {
    }

    /**
     * Create and optionally post an atomic transfer between two bank/cash books.
     *
     * Creates transfer_out + transfer_in legs sharing transfer_group_id and one balanced journal:
     * Debit destination GL, Credit source GL.
     *
     * @return array{group_id: string, out: BankTransaction, in: BankTransaction, journal: ?JournalEntry}
     */
    public function transfer(array $data, User $actor, bool $postImmediately = true): array
    {
        $amount = Money::format($data['amount'] ?? 0);
        if (! Money::isPositive($amount)) {
            throw ValidationException::withMessages(['amount' => 'Amount must be greater than zero.']);
        }

        $fromId = (int) $data['from_bank_account_id'];
        $toId = (int) $data['to_bank_account_id'];
        if ($fromId === $toId) {
            throw ValidationException::withMessages([
                'to_bank_account_id' => 'Source and destination accounts must differ.',
            ]);
        }

        $date = $data['transaction_date'] ?? now()->toDateString();
        $period = $this->periods->resolvePeriodForDate($date);
        if ($period->is_closed || $period->fiscalYear?->is_closed) {
            throw ValidationException::withMessages([
                'transaction_date' => 'Cannot transfer in a closed accounting period.',
            ]);
        }

        return DB::transaction(function () use ($data, $actor, $postImmediately, $amount, $fromId, $toId, $date) {
            $ids = [$fromId, $toId];
            sort($ids);
            $first = BankAccount::query()->whereKey($ids[0])->lockForUpdate()->firstOrFail();
            $second = BankAccount::query()->whereKey($ids[1])->lockForUpdate()->firstOrFail();
            $from = $fromId === $first->id ? $first : $second;
            $to = $toId === $first->id ? $first : $second;

            if (! $from->is_active || ! $to->is_active) {
                throw ValidationException::withMessages([
                    'from_bank_account_id' => 'Both accounts must be active.',
                ]);
            }

            $this->bankAccounts->assertSufficientBalance($from, $amount);

            $groupId = (string) Str::uuid();
            $description = $data['description'] ?? ('Transfer '.$from->name.' → '.$to->name);
            $reference = $data['reference_number'] ?? null;

            $out = BankTransaction::query()->create([
                'bank_account_id' => $from->id,
                'transaction_number' => DocumentSequence::nextFormatted('bank_transaction', 'BT'),
                'transaction_date' => $date,
                'transaction_type' => BankTransaction::TYPE_TRANSFER_OUT,
                'direction' => BankTransaction::DIRECTION_OUT,
                'amount' => Money::round($amount),
                'contra_bank_account_id' => $to->id,
                'reference_number' => $reference,
                'description' => $description,
                'status' => BankTransaction::STATUS_DRAFT,
                'transfer_group_id' => $groupId,
                'created_by' => $actor->id,
            ]);

            $in = BankTransaction::query()->create([
                'bank_account_id' => $to->id,
                'transaction_number' => DocumentSequence::nextFormatted('bank_transaction', 'BT'),
                'transaction_date' => $date,
                'transaction_type' => BankTransaction::TYPE_TRANSFER_IN,
                'direction' => BankTransaction::DIRECTION_IN,
                'amount' => Money::round($amount),
                'contra_bank_account_id' => $from->id,
                'reference_number' => $reference,
                'description' => $description,
                'status' => BankTransaction::STATUS_DRAFT,
                'transfer_group_id' => $groupId,
                'created_by' => $actor->id,
            ]);

            $journal = null;
            if ($postImmediately) {
                $journal = $this->postTransferGroup($groupId, $actor);
                $out = $out->fresh();
                $in = $in->fresh();
            }

            $this->logger->log('created', "Created transfer {$groupId}", 'banking', $out, [
                'transfer_group_id' => $groupId,
                'in_id' => $in->id,
            ]);

            return [
                'group_id' => $groupId,
                'out' => $out,
                'in' => $in,
                'journal' => $journal,
            ];
        });
    }

    public function postTransferGroup(string $groupId, User $actor): JournalEntry
    {
        return DB::transaction(function () use ($groupId, $actor) {
            $legs = BankTransaction::query()
                ->where('transfer_group_id', $groupId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($legs->count() !== 2) {
                throw ValidationException::withMessages([
                    'transfer' => 'Transfer group must contain exactly two legs.',
                ]);
            }

            $out = $legs->firstWhere('transaction_type', BankTransaction::TYPE_TRANSFER_OUT);
            $in = $legs->firstWhere('transaction_type', BankTransaction::TYPE_TRANSFER_IN);
            if (! $out || ! $in) {
                throw ValidationException::withMessages([
                    'transfer' => 'Transfer group is incomplete.',
                ]);
            }

            if ($out->isPosted() || $in->isPosted()) {
                throw ValidationException::withMessages([
                    'transfer' => 'Transfer is already posted.',
                ]);
            }

            $from = BankAccount::query()->whereKey($out->bank_account_id)->lockForUpdate()->firstOrFail();
            $to = BankAccount::query()->whereKey($in->bank_account_id)->lockForUpdate()->firstOrFail();

            $this->bankAccounts->assertSufficientBalance($from, Money::format($out->amount));
            $this->periods->assertPeriodOpenForPosting(
                $this->periods->resolvePeriodForDate($out->transaction_date->toDateString())
            );

            $amount = Money::format($out->amount);
            $lines = [
                ['account_id' => (int) $to->chart_of_account_id, 'debit' => $amount, 'credit' => '0', 'memo' => $out->description],
                ['account_id' => (int) $from->chart_of_account_id, 'debit' => '0', 'credit' => $amount, 'memo' => $out->description],
            ];

            $draft = $this->journals->createDraft([
                'entry_date' => $out->transaction_date->toDateString(),
                'memo' => $out->description ?: 'Bank transfer '.$groupId,
                'source_type' => BankTransaction::class,
                'source_id' => $out->id,
                'lines' => $lines,
            ], $actor);
            $journal = $this->journals->post($draft, $actor);

            foreach ([$out, $in] as $leg) {
                $leg->update([
                    'status' => BankTransaction::STATUS_POSTED,
                    'journal_entry_id' => $journal->id,
                    'posted_by' => $actor->id,
                    'posted_at' => now(),
                ]);
            }

            $this->logger->log('posted', "Posted transfer {$groupId}", 'banking', $out, [
                'journal_entry_id' => $journal->id,
            ]);

            return $journal;
        });
    }

    /**
     * Reverse a posted transfer atomically (both legs + journal).
     *
     * @return array{group_id: string, source_reversal: BankTransaction, destination_reversal: BankTransaction}
     */
    public function reverseTransfer(string $groupId, User $actor, ?string $memo = null): array
    {
        return DB::transaction(function () use ($groupId, $actor, $memo) {
            $legs = BankTransaction::query()
                ->where('transfer_group_id', $groupId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $out = $legs->firstWhere('transaction_type', BankTransaction::TYPE_TRANSFER_OUT);
            $in = $legs->firstWhere('transaction_type', BankTransaction::TYPE_TRANSFER_IN);

            if (! $out || ! $in || ! $out->isPosted() || ! $in->isPosted()) {
                throw ValidationException::withMessages([
                    'transfer' => 'Only posted transfers can be reversed.',
                ]);
            }
            if ($out->reversed_by_id || $in->reversed_by_id) {
                throw ValidationException::withMessages([
                    'transfer' => 'Transfer already reversed.',
                ]);
            }

            $ids = [(int) $out->bank_account_id, (int) $in->bank_account_id];
            sort($ids);
            BankAccount::query()->whereKey($ids[0])->lockForUpdate()->firstOrFail();
            $dest = BankAccount::query()->whereKey($in->bank_account_id)->lockForUpdate()->firstOrFail();

            // Destination must still hold the transferred funds (no overdraft policy).
            $this->bankAccounts->assertSufficientBalance($dest, Money::format($in->amount));

            $journal = JournalEntry::query()->whereKey($out->journal_entry_id)->lockForUpdate()->firstOrFail();
            $reversalJournal = $this->journals->reverse($journal, $actor, $memo ?: 'Reversal of transfer '.$groupId);

            $newGroup = (string) Str::uuid();
            $desc = $memo ?: 'Reversal of transfer '.$groupId;

            // Source book: money returns (inflow). Destination book: money leaves (outflow).
            $sourceReversal = BankTransaction::query()->create([
                'bank_account_id' => $out->bank_account_id,
                'transaction_number' => DocumentSequence::nextFormatted('bank_transaction', 'BT'),
                'transaction_date' => $reversalJournal->entry_date->toDateString(),
                'transaction_type' => BankTransaction::TYPE_TRANSFER_IN,
                'direction' => BankTransaction::DIRECTION_IN,
                'amount' => $out->amount,
                'contra_bank_account_id' => $in->bank_account_id,
                'reference_number' => $out->reference_number,
                'description' => $desc,
                'status' => BankTransaction::STATUS_POSTED,
                'journal_entry_id' => $reversalJournal->id,
                'transfer_group_id' => $newGroup,
                'reverses_id' => $out->id,
                'created_by' => $actor->id,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            $destinationReversal = BankTransaction::query()->create([
                'bank_account_id' => $in->bank_account_id,
                'transaction_number' => DocumentSequence::nextFormatted('bank_transaction', 'BT'),
                'transaction_date' => $reversalJournal->entry_date->toDateString(),
                'transaction_type' => BankTransaction::TYPE_TRANSFER_OUT,
                'direction' => BankTransaction::DIRECTION_OUT,
                'amount' => $in->amount,
                'contra_bank_account_id' => $out->bank_account_id,
                'reference_number' => $in->reference_number,
                'description' => $desc,
                'status' => BankTransaction::STATUS_POSTED,
                'journal_entry_id' => $reversalJournal->id,
                'transfer_group_id' => $newGroup,
                'reverses_id' => $in->id,
                'created_by' => $actor->id,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            $out->update([
                'status' => BankTransaction::STATUS_REVERSED,
                'reversed_by_id' => $sourceReversal->id,
            ]);
            $in->update([
                'status' => BankTransaction::STATUS_REVERSED,
                'reversed_by_id' => $destinationReversal->id,
            ]);

            $this->logger->log('reversed', "Reversed transfer {$groupId}", 'banking', $out, [
                'new_group_id' => $newGroup,
            ]);

            return [
                'group_id' => $newGroup,
                'source_reversal' => $sourceReversal,
                'destination_reversal' => $destinationReversal,
            ];
        });
    }
}
