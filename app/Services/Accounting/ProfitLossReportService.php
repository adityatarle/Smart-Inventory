<?php

namespace App\Services\Accounting;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\SystemAccountMapping;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProfitLossReportService
{
    /**
     * @return array{
     *   from: ?string,
     *   to: ?string,
     *   sections: array<string, Collection>,
     *   totals: array<string, string>,
     *   net_profit: string,
     *   comparison: ?array
     * }
     */
    public function report(
        ?string $from = null,
        ?string $to = null,
        bool $withAccountBreakdown = true,
        ?string $compareFrom = null,
        ?string $compareTo = null
    ): array {
        $mapped = $this->mappedAccountIds();
        $current = $this->buildPeriod($from, $to, $withAccountBreakdown, $mapped);
        $comparison = null;

        if ($compareFrom || $compareTo) {
            $prior = $this->buildPeriod($compareFrom, $compareTo, false, $mapped);
            $comparison = $this->diffTotals($current['totals'], $prior['totals'], $current['net_profit'], $prior['net_profit']);
            $comparison['prior_totals'] = $prior['totals'];
            $comparison['prior_net_profit'] = $prior['net_profit'];
            $comparison['compare_from'] = $compareFrom;
            $comparison['compare_to'] = $compareTo;
        }

        return array_merge($current, ['comparison' => $comparison]);
    }

    /**
     * @param  array<string, int>  $mapped
     * @return array{sections: array<string, Collection>, totals: array<string, string>, net_profit: string, from: ?string, to: ?string}
     */
    private function buildPeriod(?string $from, ?string $to, bool $withAccounts, array $mapped): array
    {
        $movements = $this->accountMovements($from, $to);
        $accounts = ChartOfAccount::query()
            ->with('group')
            ->postable()
            ->whereIn('nature', [ChartOfAccount::NATURE_INCOME, ChartOfAccount::NATURE_EXPENSE])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'nature', 'account_group_id']);

        $sections = [
            'revenue' => collect(),
            'sales_returns' => collect(),
            'other_income' => collect(),
            'cogs' => collect(),
            'purchase_returns' => collect(),
            'operating_expenses' => collect(),
            'other_expenses' => collect(),
        ];

        $totals = array_fill_keys(array_keys($sections), '0.00');

        foreach ($accounts as $account) {
            $m = $movements[$account->id] ?? null;
            if (! $m) {
                continue;
            }

            $amount = $this->natureAmount($account->nature, $m['debit'], $m['credit']);
            if (Money::isZero($amount)) {
                continue;
            }

            $bucket = $this->classify($account, $mapped);
            $row = (object) [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'group' => $account->group?->name,
                'amount' => $amount,
                'debit' => $m['debit'],
                'credit' => $m['credit'],
            ];

            if ($withAccounts) {
                $sections[$bucket]->push($row);
            }

            $totals[$bucket] = Money::format(Money::add($totals[$bucket], $amount, Money::SCALE));
        }

        $totalIncome = Money::format(Money::add(
            Money::add($totals['revenue'], $totals['other_income'], Money::SCALE),
            $totals['sales_returns'],
            Money::SCALE
        ));
        // sales_returns amount is already signed via nature (debit-heavy → negative income)
        $totalExpense = Money::format(Money::add(
            Money::add(
                Money::add($totals['cogs'], $totals['purchase_returns'], Money::SCALE),
                $totals['operating_expenses'],
                Money::SCALE
            ),
            $totals['other_expenses'],
            Money::SCALE
        ));
        $net = Money::format(Money::sub($totalIncome, $totalExpense, Money::SCALE));

        $totals['total_income'] = $totalIncome;
        $totals['total_expenses'] = $totalExpense;

        return [
            'from' => $from,
            'to' => $to,
            'sections' => $sections,
            'totals' => $totals,
            'net_profit' => $net,
        ];
    }

    /**
     * @param  array<string, int>  $mapped
     */
    private function classify(ChartOfAccount $account, array $mapped): string
    {
        $id = (int) $account->id;

        if (isset($mapped[SystemAccountMapping::KEY_SALES_RETURNS]) && $id === $mapped[SystemAccountMapping::KEY_SALES_RETURNS]) {
            return 'sales_returns';
        }
        if (isset($mapped[SystemAccountMapping::KEY_SALES_REVENUE]) && $id === $mapped[SystemAccountMapping::KEY_SALES_REVENUE]) {
            return 'revenue';
        }
        if (isset($mapped[SystemAccountMapping::KEY_COGS]) && $id === $mapped[SystemAccountMapping::KEY_COGS]) {
            return 'cogs';
        }
        if (isset($mapped[SystemAccountMapping::KEY_PURCHASE_EXPENSE]) && $id === $mapped[SystemAccountMapping::KEY_PURCHASE_EXPENSE]) {
            return 'operating_expenses';
        }
        if (isset($mapped[SystemAccountMapping::KEY_INTEREST_INCOME]) && $id === $mapped[SystemAccountMapping::KEY_INTEREST_INCOME]) {
            return 'other_income';
        }
        if (isset($mapped[SystemAccountMapping::KEY_BANK_CHARGES]) && $id === $mapped[SystemAccountMapping::KEY_BANK_CHARGES]) {
            return 'other_expenses';
        }

        $groupName = strtolower((string) ($account->group?->name ?? ''));

        if ($account->nature === ChartOfAccount::NATURE_INCOME) {
            if (str_contains($groupName, 'return') || str_contains($groupName, 'contra')) {
                return 'sales_returns';
            }
            if (str_contains($groupName, 'other')) {
                return 'other_income';
            }

            return 'revenue';
        }

        if (str_contains($groupName, 'cost of') || str_contains($groupName, 'cogs')) {
            return 'cogs';
        }
        if (str_contains($groupName, 'purchase') && str_contains($groupName, 'return')) {
            return 'purchase_returns';
        }
        if (str_contains($groupName, 'other')) {
            return 'other_expenses';
        }

        return 'operating_expenses';
    }

    private function natureAmount(string $nature, string $debit, string $credit): string
    {
        if ($nature === ChartOfAccount::NATURE_INCOME) {
            return Money::format(Money::sub($credit, $debit, Money::SCALE));
        }

        return Money::format(Money::sub($debit, $credit, Money::SCALE));
    }

    /**
     * @return array<string, int>
     */
    private function mappedAccountIds(): array
    {
        return SystemAccountMapping::query()
            ->whereNotNull('chart_of_account_id')
            ->pluck('chart_of_account_id', 'mapping_key')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @return array<int, array{debit: string, credit: string}>
     */
    private function accountMovements(?string $from, ?string $to): array
    {
        $query = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->join('chart_of_accounts as coa', 'coa.id', '=', 'jel.account_id')
            ->whereIn('je.status', JournalEntry::ledgerStatuses())
            ->whereIn('coa.nature', [ChartOfAccount::NATURE_INCOME, ChartOfAccount::NATURE_EXPENSE]);

        if ($from) {
            $query->whereDate('je.entry_date', '>=', $from);
        }
        if ($to) {
            $query->whereDate('je.entry_date', '<=', $to);
        }

        $rows = $query
            ->groupBy('jel.account_id')
            ->selectRaw('jel.account_id, COALESCE(SUM(jel.debit), 0) as debit_total, COALESCE(SUM(jel.credit), 0) as credit_total')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->account_id] = [
                'debit' => Money::format($row->debit_total),
                'credit' => Money::format($row->credit_total),
            ];
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $current
     * @param  array<string, string>  $prior
     * @return array<string, mixed>
     */
    private function diffTotals(array $current, array $prior, string $netCurrent, string $netPrior): array
    {
        $keys = array_unique(array_merge(array_keys($current), array_keys($prior)));
        $lines = [];
        foreach ($keys as $key) {
            $lines[$key] = $this->diffPair($current[$key] ?? '0.00', $prior[$key] ?? '0.00');
        }
        $lines['net_profit'] = $this->diffPair($netCurrent, $netPrior);

        return ['lines' => $lines];
    }

    /**
     * @return array{current: string, comparison: string, absolute: string, percent: ?string}
     */
    public function diffPair(string $current, string $comparison): array
    {
        $absolute = Money::format(Money::sub($current, $comparison, Money::SCALE));
        $percent = null;
        if (! Money::isZero($comparison)) {
            $percent = Money::format(
                Money::mul(Money::div($absolute, $comparison, 8), '100', 2),
                2
            );
        }

        return [
            'current' => Money::format($current),
            'comparison' => Money::format($comparison),
            'absolute' => $absolute,
            'percent' => $percent,
        ];
    }
}
