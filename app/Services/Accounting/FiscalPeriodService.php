<?php

namespace App\Services\Accounting;

use App\Models\AccountingPeriod;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FiscalPeriodService
{
    public function __construct(private readonly ActivityLogger $logger)
    {
    }

    /**
     * Create a fiscal year and generate monthly accounting periods.
     * Default Indian FY convention: 1 April – 31 March.
     */
    public function createFiscalYear(array $data, ?User $actor = null): FiscalYear
    {
        $startsOn = Carbon::parse($data['starts_on'])->startOfDay();
        $endsOn = Carbon::parse($data['ends_on'])->startOfDay();

        if ($endsOn->lt($startsOn)) {
            throw ValidationException::withMessages([
                'ends_on' => 'Fiscal year end date must be on or after the start date.',
            ]);
        }

        $this->assertNoOverlappingFiscalYear($startsOn, $endsOn);

        return DB::transaction(function () use ($data, $startsOn, $endsOn, $actor) {
            $year = FiscalYear::query()->create([
                'name' => $data['name'],
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn->toDateString(),
                'status' => FiscalYear::STATUS_OPEN,
                'is_closed' => false,
                'journal_sequence' => 0,
            ]);

            $this->generateMonthlyPeriods($year);

            $this->logger->log(
                'created',
                "Created fiscal year {$year->name}",
                'accounting',
                $year,
                ['actor_id' => $actor?->id]
            );

            return $year->load('periods');
        });
    }

    public function suggestIndianFiscalYear(?Carbon $around = null): array
    {
        $around = $around ?? now();
        // Indian FY: April–March. If month >= April, FY starts this year; else previous year.
        $startYear = $around->month >= 4 ? $around->year : $around->year - 1;
        $starts = Carbon::create($startYear, 4, 1)->startOfDay();
        $ends = Carbon::create($startYear + 1, 3, 31)->startOfDay();

        return [
            'name' => 'FY '.$starts->format('Y').'-'.$ends->format('y'),
            'starts_on' => $starts->toDateString(),
            'ends_on' => $ends->toDateString(),
        ];
    }

    public function closeFiscalYear(FiscalYear $year, User $actor): FiscalYear
    {
        return DB::transaction(function () use ($year, $actor) {
            $year = FiscalYear::query()->whereKey($year->id)->lockForUpdate()->firstOrFail();

            if ($year->is_closed) {
                throw ValidationException::withMessages([
                    'fiscal_year' => 'Fiscal year is already closed.',
                ]);
            }

            $openPeriods = $year->periods()->where('is_closed', false)->count();
            if ($openPeriods > 0) {
                throw ValidationException::withMessages([
                    'fiscal_year' => 'Close all accounting periods before closing the fiscal year.',
                ]);
            }

            $drafts = JournalEntry::query()
                ->where('fiscal_year_id', $year->id)
                ->where('status', JournalEntry::STATUS_DRAFT)
                ->count();
            if ($drafts > 0) {
                throw ValidationException::withMessages([
                    'fiscal_year' => "Cannot close fiscal year while {$drafts} draft journal(s) exist.",
                ]);
            }

            $year->update([
                'status' => FiscalYear::STATUS_CLOSED,
                'is_closed' => true,
                'closed_at' => now(),
                'closed_by' => $actor->id,
            ]);

            $this->logger->log('closed', "Closed fiscal year {$year->name}", 'accounting', $year);

            return $year->refresh();
        });
    }

    public function reopenFiscalYear(FiscalYear $year, User $actor): FiscalYear
    {
        return DB::transaction(function () use ($year, $actor) {
            $year = FiscalYear::query()->whereKey($year->id)->lockForUpdate()->firstOrFail();

            if (! $year->is_closed) {
                throw ValidationException::withMessages([
                    'fiscal_year' => 'Fiscal year is not closed.',
                ]);
            }

            $year->update([
                'status' => FiscalYear::STATUS_OPEN,
                'is_closed' => false,
                'closed_at' => null,
                'closed_by' => null,
            ]);

            $this->logger->log(
                'reopened',
                "Reopened fiscal year {$year->name}",
                'accounting',
                $year,
                ['actor_id' => $actor->id]
            );

            return $year->refresh();
        });
    }

    public function closePeriod(AccountingPeriod $period, User $actor): AccountingPeriod
    {
        return DB::transaction(function () use ($period, $actor) {
            $period = AccountingPeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();

            if ($period->is_closed) {
                throw ValidationException::withMessages([
                    'period' => 'Period is already closed.',
                ]);
            }

            $drafts = JournalEntry::query()
                ->where('accounting_period_id', $period->id)
                ->where('status', JournalEntry::STATUS_DRAFT)
                ->count();
            if ($drafts > 0) {
                throw ValidationException::withMessages([
                    'period' => "Cannot close period while {$drafts} draft journal(s) exist.",
                ]);
            }

            $period->update([
                'status' => AccountingPeriod::STATUS_CLOSED,
                'is_closed' => true,
                'closed_at' => now(),
                'closed_by' => $actor->id,
            ]);

            $this->logger->log('closed', "Closed accounting period {$period->name}", 'accounting', $period);

            return $period->refresh();
        });
    }

    public function reopenPeriod(AccountingPeriod $period, User $actor): AccountingPeriod
    {
        return DB::transaction(function () use ($period, $actor) {
            $period = AccountingPeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();
            $year = FiscalYear::query()->whereKey($period->fiscal_year_id)->lockForUpdate()->firstOrFail();

            if (! $period->is_closed) {
                throw ValidationException::withMessages([
                    'period' => 'Period is not closed.',
                ]);
            }
            if ($year->is_closed) {
                throw ValidationException::withMessages([
                    'period' => 'Reopen the fiscal year before reopening its periods.',
                ]);
            }

            $period->update([
                'status' => AccountingPeriod::STATUS_OPEN,
                'is_closed' => false,
                'closed_at' => null,
                'closed_by' => null,
            ]);

            $this->logger->log(
                'reopened',
                "Reopened accounting period {$period->name}",
                'accounting',
                $period,
                ['actor_id' => $actor->id]
            );

            return $period->refresh();
        });
    }

    public function resolvePeriodForDate(string $date): AccountingPeriod
    {
        $day = Carbon::parse($date)->toDateString();

        $period = AccountingPeriod::query()
            ->whereDate('starts_on', '<=', $day)
            ->whereDate('ends_on', '>=', $day)
            ->with('fiscalYear')
            ->first();

        if (! $period) {
            throw ValidationException::withMessages([
                'entry_date' => 'No accounting period covers the selected date.',
            ]);
        }

        return $period;
    }

    public function assertPeriodOpenForPosting(AccountingPeriod $period): void
    {
        $period->loadMissing('fiscalYear');

        if ($period->fiscalYear?->is_closed || ! $period->fiscalYear?->isOpen()) {
            throw ValidationException::withMessages([
                'entry_date' => 'Cannot post into a closed fiscal year.',
            ]);
        }
        if ($period->is_closed || ! $period->isOpen()) {
            throw ValidationException::withMessages([
                'entry_date' => 'Cannot post into a closed accounting period.',
            ]);
        }
    }

    private function generateMonthlyPeriods(FiscalYear $year): void
    {
        $cursor = Carbon::parse($year->starts_on)->startOfDay();
        $end = Carbon::parse($year->ends_on)->startOfDay();
        $number = 1;

        while ($cursor->lte($end)) {
            $periodStart = $cursor->copy();
            $periodEnd = $cursor->copy()->endOfMonth()->startOfDay();
            if ($periodEnd->gt($end)) {
                $periodEnd = $end->copy();
            }

            // Guard overlap within year (should not happen with monthly generation)
            $overlap = AccountingPeriod::query()
                ->where('fiscal_year_id', $year->id)
                ->whereDate('starts_on', '<=', $periodEnd->toDateString())
                ->whereDate('ends_on', '>=', $periodStart->toDateString())
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages([
                    'starts_on' => 'Generated periods would overlap.',
                ]);
            }

            AccountingPeriod::query()->create([
                'fiscal_year_id' => $year->id,
                'name' => $periodStart->format('M Y'),
                'period_number' => $number,
                'starts_on' => $periodStart->toDateString(),
                'ends_on' => $periodEnd->toDateString(),
                'status' => AccountingPeriod::STATUS_OPEN,
                'is_closed' => false,
            ]);

            $number++;
            $cursor = $periodEnd->copy()->addDay()->startOfDay();
        }
    }

    private function assertNoOverlappingFiscalYear(Carbon $startsOn, Carbon $endsOn, ?int $ignoreId = null): void
    {
        $query = FiscalYear::query()
            ->whereDate('starts_on', '<=', $endsOn->toDateString())
            ->whereDate('ends_on', '>=', $startsOn->toDateString());

        if ($ignoreId) {
            $query->whereKeyNot($ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'starts_on' => 'Fiscal year dates overlap an existing fiscal year.',
            ]);
        }
    }
}
