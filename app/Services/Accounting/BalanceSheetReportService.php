<?php

namespace App\Services\Accounting;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BalanceSheetReportService
{
    public function __construct(private readonly ProfitLossReportService $profitLoss)
    {
    }

    /**
     * @return array{
     *   as_of: string,
     *   assets: Collection,
     *   liabilities: Collection,
     *   equity: Collection,
     *   unclassified: Collection,
     *   totals: array<string, string>,
     *   is_balanced: bool,
     *   imbalance: string,
     *   notes: array<int, string>
     * }
     */
    public function report(string $asOf): array
    {
        $balances = $this->balancesAsOf($asOf);
        $accounts = ChartOfAccount::query()
            ->with('group')
            ->postable()
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'nature', 'account_group_id']);

        $assets = collect();
        $liabilities = collect();
        $equity = collect();
        $unclassified = collect();

        $totalAssets = $totalLiab = $totalEquityAccounts = '0.00';

        foreach ($accounts as $account) {
            if (! in_array($account->nature, [
                ChartOfAccount::NATURE_ASSET,
                ChartOfAccount::NATURE_LIABILITY,
                ChartOfAccount::NATURE_EQUITY,
            ], true)) {
                continue;
            }

            $m = $balances[$account->id] ?? null;
            if (! $m) {
                continue;
            }

            $amount = $this->signedBalance($account->nature, $m['debit'], $m['credit']);
            if (Money::isZero($amount)) {
                continue;
            }

            $row = (object) [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'group' => $account->group?->name,
                'nature' => $account->nature,
                'amount' => $amount,
                'section' => $this->sectionLabel($account),
            ];

            if ($account->nature === ChartOfAccount::NATURE_ASSET) {
                $assets->push($row);
                $totalAssets = Money::format(Money::add($totalAssets, $amount, Money::SCALE));
            } elseif ($account->nature === ChartOfAccount::NATURE_LIABILITY) {
                $liabilities->push($row);
                $totalLiab = Money::format(Money::add($totalLiab, $amount, Money::SCALE));
            } elseif ($account->nature === ChartOfAccount::NATURE_EQUITY) {
                $equity->push($row);
                $totalEquityAccounts = Money::format(Money::add($totalEquityAccounts, $amount, Money::SCALE));
            } else {
                $unclassified->push($row);
            }
        }

        // Current-period P&L through as-of (no year-end close assumed).
        $pl = $this->profitLoss->report(null, $asOf, false);
        $currentPl = $pl['net_profit'];
        $equity->push((object) [
            'id' => null,
            'code' => '—',
            'name' => 'Current period surplus/(deficit)',
            'group' => 'Retained earnings (computed)',
            'nature' => ChartOfAccount::NATURE_EQUITY,
            'amount' => $currentPl,
            'section' => 'Current period result',
            'computed' => true,
        ]);

        $totalEquity = Money::format(Money::add($totalEquityAccounts, $currentPl, Money::SCALE));
        $liabPlusEquity = Money::format(Money::add($totalLiab, $totalEquity, Money::SCALE));
        $imbalance = Money::format(Money::sub($totalAssets, $liabPlusEquity, Money::SCALE));

        return [
            'as_of' => $asOf,
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'unclassified' => $unclassified,
            'totals' => [
                'assets' => $totalAssets,
                'liabilities' => $totalLiab,
                'equity' => $totalEquity,
                'liabilities_plus_equity' => $liabPlusEquity,
            ],
            'is_balanced' => Money::isZero($imbalance),
            'imbalance' => $imbalance,
            'notes' => [
                'Only posted journal entries are included.',
                'Draft journals are excluded. Reversals appear as opposite posted entries.',
                'No automatic fiscal-year closing: retained earnings accounts hold posted amounts only; current P&L is computed from income and expense natures through the as-of date.',
                'Opening balance equity remains as posted; history is not rewritten.',
            ],
        ];
    }

    private function sectionLabel(ChartOfAccount $account): string
    {
        $g = strtolower((string) ($account->group?->name ?? ''));
        $code = (string) $account->code;

        if ($account->nature === ChartOfAccount::NATURE_ASSET) {
            if (str_contains($g, 'cash') || str_starts_with($code, '11')) {
                return 'Cash';
            }
            if (str_contains($g, 'bank') || str_starts_with($code, '12')) {
                return 'Bank';
            }
            if (str_contains($g, 'receivable') || str_contains($g, 'debtor')) {
                return 'Accounts Receivable';
            }
            if (str_contains($g, 'inventor') || str_contains($g, 'stock')) {
                return 'Inventory';
            }
            if (str_contains($g, 'fixed') || str_contains($g, 'property')) {
                return 'Fixed assets';
            }

            return 'Other assets';
        }

        if ($account->nature === ChartOfAccount::NATURE_LIABILITY) {
            if (str_contains($g, 'payable') || str_contains($g, 'creditor')) {
                return 'Accounts Payable';
            }
            if (str_contains($g, 'advance') || str_contains($g, 'customer')) {
                return 'Customer advances';
            }
            if (str_contains($g, 'tax') || str_contains($g, 'gst') || str_contains($g, 'vat')) {
                return 'Tax liabilities';
            }
            if (str_contains($g, 'loan') || str_contains($g, 'borrow')) {
                return 'Loans and other liabilities';
            }

            return 'Other liabilities';
        }

        if (str_contains($g, 'opening')) {
            return 'Opening balance equity';
        }
        if (str_contains($g, 'retain')) {
            return 'Retained earnings';
        }
        if (str_contains($g, 'capital')) {
            return 'Capital';
        }

        return 'Equity';
    }

    private function signedBalance(string $nature, string $debit, string $credit): string
    {
        return match ($nature) {
            ChartOfAccount::NATURE_ASSET => Money::format(Money::sub($debit, $credit, Money::SCALE)),
            ChartOfAccount::NATURE_LIABILITY, ChartOfAccount::NATURE_EQUITY => Money::format(Money::sub($credit, $debit, Money::SCALE)),
            default => Money::format(0),
        };
    }

    /**
     * @return array<int, array{debit: string, credit: string}>
     */
    private function balancesAsOf(string $asOf): array
    {
        $rows = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->whereIn('je.status', JournalEntry::ledgerStatuses())
            ->whereDate('je.entry_date', '<=', $asOf)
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
}
