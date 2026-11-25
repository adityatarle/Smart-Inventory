<?php

namespace App\Services\Accounting;

use App\Models\AccountingPeriod;
use App\Models\ChartOfAccount;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class AccountingDashboardService
{
    public function summary(): array
    {
        $openYear = FiscalYear::query()->open()->orderByDesc('starts_on')->first();
        $openPeriods = AccountingPeriod::query()->open()->count();
        $draftJournals = JournalEntry::query()->where('status', JournalEntry::STATUS_DRAFT)->count();
        $postedJournals = JournalEntry::query()->where('status', JournalEntry::STATUS_POSTED)->count();
        $accounts = ChartOfAccount::query()->where('is_active', true)->count();
        $postable = ChartOfAccount::query()->postable()->count();

        $postedTotals = DB::table('journal_entries')
            ->where('status', JournalEntry::STATUS_POSTED)
            ->selectRaw('COALESCE(SUM(total_debit), 0) as debit_total, COALESCE(SUM(total_credit), 0) as credit_total')
            ->first();

        return [
            'open_fiscal_year' => $openYear,
            'open_periods' => $openPeriods,
            'draft_journals' => $draftJournals,
            'posted_journals' => $postedJournals,
            'active_accounts' => $accounts,
            'postable_accounts' => $postable,
            'posted_debit_total' => Money::format($postedTotals->debit_total ?? 0),
            'posted_credit_total' => Money::format($postedTotals->credit_total ?? 0),
            'recent_journals' => JournalEntry::query()
                ->with(['period', 'creator'])
                ->latest('id')
                ->limit(8)
                ->get(),
        ];
    }
}
