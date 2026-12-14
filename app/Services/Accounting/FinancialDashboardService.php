<?php

namespace App\Services\Accounting;

use App\Models\BankAccount;
use App\Models\BankStatementLine;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\SystemAccountMapping;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class FinancialDashboardService
{
    public function __construct(
        private readonly ProfitLossReportService $profitLoss,
        private readonly BalanceSheetReportService $balanceSheet,
        private readonly ReceivablesAgeingService $arAgeing,
        private readonly PayablesAgeingService $apAgeing,
        private readonly BankAccountService $bankAccounts,
        private readonly GeneralLedgerService $ledger,
        private readonly SystemAccountMappingService $mappings,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboard(?string $from = null, ?string $to = null): array
    {
        $to = $to ?: now()->toDateString();
        $from = $from ?: Carbon::parse($to)->startOfMonth()->toDateString();

        $pl = $this->profitLoss->report($from, $to, false);
        $bs = $this->balanceSheet->report($to);
        $ar = $this->arAgeing->report($to);
        $ap = $this->apAgeing->report($to);

        $bank = '0.00';
        $cash = '0.00';
        foreach (BankAccount::query()->where('is_active', true)->get() as $account) {
            $bal = $this->bankAccounts->calculateBalanceAsOf($account, $to);
            if ($account->account_type === BankAccount::TYPE_BANK) {
                $bank = Money::format(Money::add($bank, $bal, Money::SCALE));
            } else {
                $cash = Money::format(Money::add($cash, $bal, Money::SCALE));
            }
        }

        $customerAdvances = $this->mappedBalance(SystemAccountMapping::KEY_CUSTOMER_ADVANCES, $to);
        $supplierAdvances = $this->mappedBalance(SystemAccountMapping::KEY_SUPPLIER_ADVANCES, $to);

        $unreconciled = BankStatementLine::query()
            ->where('match_status', BankStatementLine::MATCH_UNMATCHED)
            ->count();

        return [
            'from' => $from,
            'to' => $to,
            'kpis' => [
                ['key' => 'revenue', 'label' => 'Total revenue', 'value' => $pl['totals']['total_income'], 'basis' => 'period'],
                ['key' => 'expenses', 'label' => 'Total expenses', 'value' => $pl['totals']['total_expenses'], 'basis' => 'period'],
                ['key' => 'net_profit', 'label' => 'Net profit/loss', 'value' => $pl['net_profit'], 'basis' => 'period'],
                ['key' => 'assets', 'label' => 'Total assets', 'value' => $bs['totals']['assets'], 'basis' => 'as_of'],
                ['key' => 'liabilities', 'label' => 'Total liabilities', 'value' => $bs['totals']['liabilities'], 'basis' => 'as_of'],
                ['key' => 'ar', 'label' => 'Accounts receivable', 'value' => $ar['totals']['grand'], 'basis' => 'as_of'],
                ['key' => 'ap', 'label' => 'Accounts payable', 'value' => $ap['totals']['grand'], 'basis' => 'as_of'],
                ['key' => 'bank', 'label' => 'Bank balance', 'value' => $bank, 'basis' => 'as_of'],
                ['key' => 'cash', 'label' => 'Cash balance', 'value' => $cash, 'basis' => 'as_of'],
                ['key' => 'customer_advances', 'label' => 'Customer advances (GL)', 'value' => $customerAdvances, 'basis' => 'as_of'],
                ['key' => 'supplier_advances', 'label' => 'Supplier advances (GL)', 'value' => $supplierAdvances, 'basis' => 'as_of'],
                ['key' => 'unreconciled', 'label' => 'Unreconciled statement lines', 'value' => (string) $unreconciled, 'basis' => 'as_of'],
            ],
            'charts' => [
                'revenue_vs_expenses' => $this->monthlyIncomeExpense($from, $to),
                'monthly_profit' => $this->monthlyProfit($from, $to),
                'ar_vs_ap' => [
                    'receivables' => $ar['totals']['grand'],
                    'payables' => $ap['totals']['grand'],
                ],
                'cash_bank_trend' => $this->cashBankTrend($to),
                'ar_ageing' => $ar['totals'],
                'ap_ageing' => $ap['totals'],
            ],
            'balance_sheet_ok' => $bs['is_balanced'],
            'balance_sheet_imbalance' => $bs['imbalance'],
        ];
    }

    private function mappedBalance(string $key, string $asOf): string
    {
        try {
            $coa = $this->mappings->resolve($key);

            return $this->ledger->accountBalance((int) $coa->id, $asOf);
        } catch (\Throwable $e) {
            return '0.00';
        }
    }

    /**
     * @return list<array{month: string, income: string, expense: string}>
     */
    private function monthlyIncomeExpense(string $from, string $to): array
    {
        $monthExpr = DB::getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', je.entry_date)"
            : "DATE_FORMAT(je.entry_date, '%Y-%m')";

        $rows = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->join('chart_of_accounts as coa', 'coa.id', '=', 'jel.account_id')
            ->whereIn('je.status', JournalEntry::ledgerStatuses())
            ->whereDate('je.entry_date', '>=', $from)
            ->whereDate('je.entry_date', '<=', $to)
            ->whereIn('coa.nature', [ChartOfAccount::NATURE_INCOME, ChartOfAccount::NATURE_EXPENSE])
            ->groupBy(DB::raw($monthExpr), 'coa.nature')
            ->selectRaw("{$monthExpr} as ym, coa.nature, COALESCE(SUM(jel.debit),0) as debit_total, COALESCE(SUM(jel.credit),0) as credit_total")
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $ym = $row->ym;
            if (! isset($map[$ym])) {
                $map[$ym] = ['month' => $ym, 'income' => '0.00', 'expense' => '0.00'];
            }
            if ($row->nature === ChartOfAccount::NATURE_INCOME) {
                $amt = Money::format(Money::sub($row->credit_total, $row->debit_total, Money::SCALE));
                $map[$ym]['income'] = Money::format(Money::add($map[$ym]['income'], $amt, Money::SCALE));
            } else {
                $amt = Money::format(Money::sub($row->debit_total, $row->credit_total, Money::SCALE));
                $map[$ym]['expense'] = Money::format(Money::add($map[$ym]['expense'], $amt, Money::SCALE));
            }
        }
        ksort($map);

        return array_values($map);
    }

    /**
     * @return list<array{month: string, profit: string}>
     */
    private function monthlyProfit(string $from, string $to): array
    {
        return array_map(function (array $row) {
            return [
                'month' => $row['month'],
                'profit' => Money::format(Money::sub($row['income'], $row['expense'], Money::SCALE)),
            ];
        }, $this->monthlyIncomeExpense($from, $to));
    }

    /**
     * Last 6 month-end book balances for cash + bank (as-of snapshots).
     *
     * @return list<array{month: string, bank: string, cash: string}>
     */
    private function cashBankTrend(string $asOf): array
    {
        $end = Carbon::parse($asOf)->endOfMonth();
        $points = [];
        for ($i = 5; $i >= 0; $i--) {
            $point = $end->copy()->subMonths($i)->endOfMonth()->toDateString();
            $bank = '0.00';
            $cash = '0.00';
            foreach (BankAccount::query()->where('is_active', true)->get() as $account) {
                $bal = $this->bankAccounts->calculateBalanceAsOf($account, $point);
                if ($account->account_type === BankAccount::TYPE_BANK) {
                    $bank = Money::format(Money::add($bank, $bal, Money::SCALE));
                } else {
                    $cash = Money::format(Money::add($cash, $bal, Money::SCALE));
                }
            }
            $points[] = [
                'month' => Carbon::parse($point)->format('Y-m'),
                'bank' => $bank,
                'cash' => $cash,
            ];
        }

        return $points;
    }
}
