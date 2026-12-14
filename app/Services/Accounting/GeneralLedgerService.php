<?php

namespace App\Services\Accounting;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class GeneralLedgerService
{
    /**
     * Ledger lines for an account between optional dates (posted only).
     *
     * @return array{
     *   account: ChartOfAccount,
     *   opening_balance: string,
     *   period_debit: string,
     *   period_credit: string,
     *   closing_balance: string,
     *   lines: LengthAwarePaginator
     * }
     */
    public function accountLedger(
        ChartOfAccount $account,
        ?string $from = null,
        ?string $to = null,
        int $perPage = 25
    ): array {
        $opening = $this->openingBalance($account, $from);

        $linesQuery = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->where('jel.account_id', $account->id)
            ->whereIn('je.status', JournalEntry::ledgerStatuses())
            ->when($from, fn ($q) => $q->whereDate('je.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('je.entry_date', '<=', $to))
            ->orderBy('je.entry_date')
            ->orderBy('je.id')
            ->orderBy('jel.line_no')
            ->select([
                'jel.id',
                'jel.debit',
                'jel.credit',
                'jel.memo as line_memo',
                'je.entry_number',
                'je.entry_date',
                'je.memo as entry_memo',
                'je.id as journal_entry_id',
                'je.status as journal_status',
            ]);

        $totals = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->where('jel.account_id', $account->id)
            ->whereIn('je.status', JournalEntry::ledgerStatuses())
            ->when($from, fn ($q) => $q->whereDate('je.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('je.entry_date', '<=', $to))
            ->selectRaw('COALESCE(SUM(jel.debit), 0) as period_debit, COALESCE(SUM(jel.credit), 0) as period_credit')
            ->first();

        $periodDebit = Money::format($totals->period_debit ?? 0);
        $periodCredit = Money::format($totals->period_credit ?? 0);
        $closing = $this->applyNatureBalance($account->nature, $opening, $periodDebit, $periodCredit);

        $page = max(1, (int) request()->integer('page', 1));
        $running = $opening;
        if ($page > 1) {
            $prior = (clone $linesQuery)
                ->limit(($page - 1) * $perPage)
                ->get(['jel.debit', 'jel.credit']);
            foreach ($prior as $priorLine) {
                $running = $this->applyNatureBalance(
                    $account->nature,
                    $running,
                    Money::format($priorLine->debit),
                    Money::format($priorLine->credit)
                );
            }
        }

        $paginator = $linesQuery->paginate($perPage)->withQueryString();
        $paginator->getCollection()->transform(function ($line) use (&$running, $account) {
            $running = $this->applyNatureBalance(
                $account->nature,
                $running,
                Money::format($line->debit),
                Money::format($line->credit)
            );
            $line->running_balance = $running;

            return $line;
        });

        return [
            'account' => $account,
            'opening_balance' => $opening,
            'period_debit' => $periodDebit,
            'period_credit' => $periodCredit,
            'closing_balance' => $closing,
            'lines' => $paginator,
        ];
    }

    /**
     * Signed CoA balance as of an optional date (posted journals only).
     */
    public function accountBalance(int $accountId, ?string $asOf = null): string
    {
        $account = ChartOfAccount::query()->findOrFail($accountId);

        $row = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->where('jel.account_id', $accountId)
            ->whereIn('je.status', JournalEntry::ledgerStatuses())
            ->when($asOf, fn ($q) => $q->whereDate('je.entry_date', '<=', $asOf))
            ->selectRaw('COALESCE(SUM(jel.debit), 0) as debit_total, COALESCE(SUM(jel.credit), 0) as credit_total')
            ->first();

        return $this->applyNatureBalance(
            $account->nature,
            Money::format(0),
            Money::format($row->debit_total ?? 0),
            Money::format($row->credit_total ?? 0)
        );
    }

    public function openingBalance(ChartOfAccount $account, ?string $from): string
    {
        if (! $from) {
            return Money::format(0);
        }

        $row = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->where('jel.account_id', $account->id)
            ->whereIn('je.status', JournalEntry::ledgerStatuses())
            ->whereDate('je.entry_date', '<', $from)
            ->selectRaw('COALESCE(SUM(jel.debit), 0) as debit_total, COALESCE(SUM(jel.credit), 0) as credit_total')
            ->first();

        return $this->applyNatureBalance(
            $account->nature,
            Money::format(0),
            Money::format($row->debit_total ?? 0),
            Money::format($row->credit_total ?? 0)
        );
    }

    /**
     * Signed balance: assets/expenses increase with debit; liability/equity/income with credit.
     */
    public function applyNatureBalance(string $nature, string $opening, string $debit, string $credit): string
    {
        $net = Money::sub($debit, $credit, Money::SCALE);

        return match ($nature) {
            'liability', 'equity', 'income' => Money::format(Money::sub($opening, $net, Money::SCALE)),
            default => Money::format(Money::add($opening, $net, Money::SCALE)),
        };
    }

    /**
     * Trial-balance style summary across postable accounts (posted + reversed originals; drafts excluded).
     *
     * @return Collection<int, object>
     */
    public function trialBalance(?string $from = null, ?string $to = null): Collection
    {
        $rows = DB::table('chart_of_accounts as coa')
            ->leftJoin('journal_entry_lines as jel', 'jel.account_id', '=', 'coa.id')
            ->leftJoin('journal_entries as je', function ($join) use ($from, $to) {
                $join->on('je.id', '=', 'jel.journal_entry_id')
                    ->whereIn('je.status', JournalEntry::ledgerStatuses());
                if ($from) {
                    $join->whereDate('je.entry_date', '>=', $from);
                }
                if ($to) {
                    $join->whereDate('je.entry_date', '<=', $to);
                }
            })
            ->where('coa.is_postable', true)
            ->where('coa.is_group', false)
            ->groupBy('coa.id', 'coa.code', 'coa.name', 'coa.nature')
            ->orderBy('coa.code')
            ->selectRaw('coa.id, coa.code, coa.name, coa.nature, COALESCE(SUM(jel.debit), 0) as debit_total, COALESCE(SUM(jel.credit), 0) as credit_total')
            ->get();

        return $rows->map(function ($row) {
            $row->debit_total = Money::format($row->debit_total);
            $row->credit_total = Money::format($row->credit_total);
            $row->balance = $this->applyNatureBalance(
                $row->nature,
                Money::format(0),
                $row->debit_total,
                $row->credit_total
            );

            return $row;
        });
    }
}
