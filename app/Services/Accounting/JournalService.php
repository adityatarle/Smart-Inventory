<?php

namespace App\Services\Accounting;

use App\Models\ChartOfAccount;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JournalService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly FiscalPeriodService $periods,
        private readonly ChartOfAccountsService $accounts,
    ) {
    }

    public function createDraft(array $data, User $actor): JournalEntry
    {
        $lines = $this->normalizeAndValidateLines($data['lines'] ?? []);
        $totals = $this->assertBalanced($lines);

        $period = $this->periods->resolvePeriodForDate($data['entry_date']);
        // Drafts may be saved into a period that is still open; posting re-checks.
        if ($period->is_closed || $period->fiscalYear?->is_closed) {
            throw ValidationException::withMessages([
                'entry_date' => 'Cannot create a journal in a closed period or fiscal year.',
            ]);
        }

        return DB::transaction(function () use ($data, $lines, $totals, $period, $actor) {
            $entry = JournalEntry::query()->create([
                'entry_number' => $this->nextEntryNumber($period->fiscal_year_id),
                'entry_date' => $data['entry_date'],
                'fiscal_year_id' => $period->fiscal_year_id,
                'accounting_period_id' => $period->id,
                'memo' => $data['memo'] ?? null,
                'status' => JournalEntry::STATUS_DRAFT,
                'source_type' => $data['source_type'] ?? null,
                'source_id' => $data['source_id'] ?? null,
                'created_by' => $actor->id,
                'total_debit' => Money::round($totals['debit']),
                'total_credit' => Money::round($totals['credit']),
            ]);

            $this->syncLines($entry, $lines);

            $this->logger->log('created', "Created journal draft {$entry->entry_number}", 'accounting', $entry);

            return $entry->load(['lines.account', 'period', 'fiscalYear']);
        });
    }

    public function updateDraft(JournalEntry $entry, array $data, User $actor): JournalEntry
    {
        return DB::transaction(function () use ($entry, $data, $actor) {
            $entry = JournalEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $this->assertMutable($entry);

            $lines = $this->normalizeAndValidateLines($data['lines'] ?? []);
            $totals = $this->assertBalanced($lines);

            $period = $this->periods->resolvePeriodForDate($data['entry_date'] ?? $entry->entry_date->toDateString());
            if ($period->is_closed || $period->fiscalYear?->is_closed) {
                throw ValidationException::withMessages([
                    'entry_date' => 'Cannot move a journal into a closed period or fiscal year.',
                ]);
            }

            $entry->update([
                'entry_date' => $data['entry_date'] ?? $entry->entry_date->toDateString(),
                'fiscal_year_id' => $period->fiscal_year_id,
                'accounting_period_id' => $period->id,
                'memo' => array_key_exists('memo', $data) ? $data['memo'] : $entry->memo,
                'total_debit' => Money::round($totals['debit']),
                'total_credit' => Money::round($totals['credit']),
            ]);

            $entry->lines()->delete();
            $this->syncLines($entry, $lines);

            $this->logger->log('updated', "Updated journal draft {$entry->entry_number}", 'accounting', $entry, [
                'actor_id' => $actor->id,
            ]);

            return $entry->refresh()->load(['lines.account', 'period', 'fiscalYear']);
        });
    }

    public function deleteDraft(JournalEntry $entry): void
    {
        DB::transaction(function () use ($entry) {
            $entry = JournalEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $this->assertMutable($entry);
            $number = $entry->entry_number;
            $entry->lines()->delete();
            $entry->delete();
            $this->logger->log('deleted', "Deleted journal draft {$number}", 'accounting');
        });
    }

    public function post(JournalEntry $entry, User $actor): JournalEntry
    {
        return DB::transaction(function () use ($entry, $actor) {
            $entry = JournalEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $entry->load(['lines.account', 'period', 'fiscalYear']);

            if (! $entry->canBePosted()) {
                throw ValidationException::withMessages([
                    'journal' => 'Only draft journals can be posted.',
                ]);
            }

            $period = \App\Models\AccountingPeriod::query()->whereKey($entry->accounting_period_id)->lockForUpdate()->firstOrFail();
            $year = FiscalYear::query()->whereKey($period->fiscal_year_id)->lockForUpdate()->firstOrFail();
            $period->setRelation('fiscalYear', $year);

            $this->periods->assertPeriodOpenForPosting($period);

            $lines = $entry->lines->map(fn (JournalEntryLine $line) => [
                'account_id' => $line->account_id,
                'debit' => Money::format($line->debit),
                'credit' => Money::format($line->credit),
                'memo' => $line->memo,
                'party_type' => $line->party_type,
                'party_id' => $line->party_id,
            ])->all();

            $normalized = $this->normalizeAndValidateLines($lines);
            $this->assertBalanced($normalized);

            $entry->update([
                'status' => JournalEntry::STATUS_POSTED,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            $this->logger->log('posted', "Posted journal {$entry->entry_number}", 'accounting', $entry);

            return $entry->refresh()->load(['lines.account', 'period', 'fiscalYear', 'poster']);
        });
    }

    public function reverse(JournalEntry $original, User $actor, ?string $memo = null): JournalEntry
    {
        return DB::transaction(function () use ($original, $actor, $memo) {
            $original = JournalEntry::query()->whereKey($original->id)->lockForUpdate()->firstOrFail();
            $original->load(['lines', 'period', 'fiscalYear']);

            if (! $original->canBeReversed()) {
                throw ValidationException::withMessages([
                    'journal' => $original->reversed_by_id
                        ? 'This journal has already been reversed.'
                        : 'Only posted journals can be reversed.',
                ]);
            }

            // Reversal posts into the current open period for today if original period closed;
            // prefer same date when period still open.
            $reversalDate = now()->toDateString();
            try {
                $period = $this->periods->resolvePeriodForDate($original->entry_date->toDateString());
                $this->periods->assertPeriodOpenForPosting($period);
                $reversalDate = $original->entry_date->toDateString();
            } catch (ValidationException) {
                $period = $this->periods->resolvePeriodForDate($reversalDate);
                $this->periods->assertPeriodOpenForPosting($period);
            }

            \App\Models\AccountingPeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();
            FiscalYear::query()->whereKey($period->fiscal_year_id)->lockForUpdate()->firstOrFail();

            $lines = [];
            foreach ($original->lines as $line) {
                $lines[] = [
                    'account_id' => $line->account_id,
                    'debit' => Money::format($line->credit),
                    'credit' => Money::format($line->debit),
                    'memo' => $line->memo,
                    'party_type' => $line->party_type,
                    'party_id' => $line->party_id,
                ];
            }

            $normalized = $this->normalizeAndValidateLines($lines);
            $totals = $this->assertBalanced($normalized);

            $reversal = JournalEntry::query()->create([
                'entry_number' => $this->nextEntryNumber($period->fiscal_year_id),
                'entry_date' => $reversalDate,
                'fiscal_year_id' => $period->fiscal_year_id,
                'accounting_period_id' => $period->id,
                'memo' => $memo ?: 'Reversal of '.$original->entry_number,
                'status' => JournalEntry::STATUS_POSTED,
                'source_type' => JournalEntry::class,
                'source_id' => $original->id,
                'created_by' => $actor->id,
                'posted_by' => $actor->id,
                'posted_at' => now(),
                'reverses_id' => $original->id,
                'total_debit' => Money::round($totals['debit']),
                'total_credit' => Money::round($totals['credit']),
            ]);

            $this->syncLines($reversal, $normalized);

            $original->update([
                'status' => JournalEntry::STATUS_REVERSED,
                'reversed_by_id' => $reversal->id,
            ]);

            $this->logger->log(
                'reversed',
                "Reversed journal {$original->entry_number} via {$reversal->entry_number}",
                'accounting',
                $original,
                ['reversal_id' => $reversal->id]
            );

            return $reversal->load(['lines.account', 'period', 'fiscalYear', 'reverses']);
        });
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    public function normalizeAndValidateLines(array $lines): array
    {
        if (count($lines) < 2) {
            throw ValidationException::withMessages([
                'lines' => 'A journal must contain at least two lines.',
            ]);
        }

        $normalized = [];
        foreach (array_values($lines) as $index => $line) {
            $row = $index + 1;
            $accountId = (int) ($line['account_id'] ?? 0);
            if ($accountId < 1) {
                throw ValidationException::withMessages([
                    "lines.{$index}.account_id" => "Line {$row}: account is required.",
                ]);
            }

            $account = ChartOfAccount::query()->find($accountId);
            if (! $account) {
                throw ValidationException::withMessages([
                    "lines.{$index}.account_id" => "Line {$row}: account not found.",
                ]);
            }
            $this->accounts->assertCanPostTo($account);

            $debit = Money::format($line['debit'] ?? 0);
            $credit = Money::format($line['credit'] ?? 0);

            if (Money::isNegative($debit) || Money::isNegative($credit)) {
                throw ValidationException::withMessages([
                    "lines.{$index}.debit" => "Line {$row}: amounts must be non-negative.",
                ]);
            }

            $hasDebit = Money::isPositive($debit);
            $hasCredit = Money::isPositive($credit);

            if ($hasDebit && $hasCredit) {
                throw ValidationException::withMessages([
                    "lines.{$index}.debit" => "Line {$row}: enter either debit or credit, not both.",
                ]);
            }
            if (! $hasDebit && ! $hasCredit) {
                throw ValidationException::withMessages([
                    "lines.{$index}.debit" => "Line {$row}: zero-value lines are not allowed.",
                ]);
            }

            $normalized[] = [
                'account_id' => $account->id,
                'debit' => $hasDebit ? $debit : Money::format(0),
                'credit' => $hasCredit ? $credit : Money::format(0),
                'memo' => $line['memo'] ?? null,
                'party_type' => $line['party_type'] ?? null,
                'party_id' => $line['party_id'] ?? null,
                'line_no' => $row,
            ];
        }

        return $normalized;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{debit: string, credit: string}
     */
    public function assertBalanced(array $lines): array
    {
        $debit = '0.00';
        $credit = '0.00';
        foreach ($lines as $line) {
            $debit = Money::add($debit, $line['debit'], Money::SCALE);
            $credit = Money::add($credit, $line['credit'], Money::SCALE);
        }

        $debit = Money::format($debit);
        $credit = Money::format($credit);

        if (! Money::equal($debit, $credit)) {
            throw ValidationException::withMessages([
                'lines' => 'Journal is unbalanced. Debits ('.$debit.') must equal credits ('.$credit.').',
            ]);
        }

        return ['debit' => $debit, 'credit' => $credit];
    }

    private function nextEntryNumber(int $fiscalYearId): string
    {
        $year = FiscalYear::query()->whereKey($fiscalYearId)->lockForUpdate()->firstOrFail();
        $next = ((int) $year->journal_sequence) + 1;
        $year->update(['journal_sequence' => $next]);

        $label = Carbon::parse($year->starts_on)->format('Y').Carbon::parse($year->ends_on)->format('y');

        return sprintf('JE-%s-%05d', $label, $next);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function syncLines(JournalEntry $entry, array $lines): void
    {
        foreach ($lines as $line) {
            JournalEntryLine::query()->create([
                'journal_entry_id' => $entry->id,
                'account_id' => $line['account_id'],
                'debit' => Money::round($line['debit']),
                'credit' => Money::round($line['credit']),
                'memo' => $line['memo'] ?? null,
                'party_type' => $line['party_type'] ?? null,
                'party_id' => $line['party_id'] ?? null,
                'line_no' => $line['line_no'],
            ]);
        }
    }

    private function assertMutable(JournalEntry $entry): void
    {
        if (! $entry->canBeEdited()) {
            throw ValidationException::withMessages([
                'journal' => 'Posted journals are immutable. Create a reversal to correct them.',
            ]);
        }
    }
}
