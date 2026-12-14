<?php

namespace App\Services\Accounting;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TrialBalanceReportService
{
    /**
     * @return array{
     *   from: ?string,
     *   to: ?string,
     *   rows: Collection<int, object>,
     *   totals: array<string, string>,
     *   is_balanced: bool,
     *   imbalance: string
     * }
     */
    public function report(?string $from = null, ?string $to = null, ?int $groupId = null): array
    {
        $accounts = ChartOfAccount::query()
            ->with('group')
            ->postable()
            ->when($groupId, fn ($q) => $q->where('account_group_id', $groupId))
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'nature', 'account_group_id']);

        $opening = $from ? $this->movementMap(null, null, $from) : [];
        $period = $this->movementMap($from, $to, null);

        $rows = collect();
        $totOd = $totOc = $totPd = $totPc = $totCd = $totCc = '0.00';

        foreach ($accounts as $account) {
            $o = $opening[$account->id] ?? ['debit' => '0.00', 'credit' => '0.00'];
            $p = $period[$account->id] ?? ['debit' => '0.00', 'credit' => '0.00'];

            $od = $o['debit'];
            $oc = $o['credit'];
            $pd = $p['debit'];
            $pc = $p['credit'];

            if (Money::isZero($od) && Money::isZero($oc) && Money::isZero($pd) && Money::isZero($pc)) {
                continue;
            }

            [$cd, $cc] = $this->netSide(
                Money::format(Money::add($od, $pd, Money::SCALE)),
                Money::format(Money::add($oc, $pc, Money::SCALE))
            );

            $rows->push((object) [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'group' => $account->group?->name,
                'nature' => $account->nature,
                'opening_debit' => $od,
                'opening_credit' => $oc,
                'period_debit' => $pd,
                'period_credit' => $pc,
                'closing_debit' => $cd,
                'closing_credit' => $cc,
            ]);

            $totOd = Money::format(Money::add($totOd, $od, Money::SCALE));
            $totOc = Money::format(Money::add($totOc, $oc, Money::SCALE));
            $totPd = Money::format(Money::add($totPd, $pd, Money::SCALE));
            $totPc = Money::format(Money::add($totPc, $pc, Money::SCALE));
            $totCd = Money::format(Money::add($totCd, $cd, Money::SCALE));
            $totCc = Money::format(Money::add($totCc, $cc, Money::SCALE));
        }

        $imbalance = Money::format(Money::sub($totCd, $totCc, Money::SCALE));

        return [
            'from' => $from,
            'to' => $to,
            'rows' => $rows,
            'totals' => [
                'opening_debit' => $totOd,
                'opening_credit' => $totOc,
                'period_debit' => $totPd,
                'period_credit' => $totPc,
                'closing_debit' => $totCd,
                'closing_credit' => $totCc,
            ],
            'is_balanced' => Money::isZero($imbalance),
            'imbalance' => $imbalance,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function netSide(string $debit, string $credit): array
    {
        $net = Money::format(Money::sub($debit, $credit, Money::SCALE));
        if (Money::isNegative($net)) {
            return [Money::format(0), Money::format(Money::mul($net, '-1', Money::SCALE))];
        }
        if (Money::isZero($net)) {
            return [Money::format(0), Money::format(0)];
        }

        return [$net, Money::format(0)];
    }

    /**
     * @return array<int, array{debit: string, credit: string}>
     */
    private function movementMap(?string $from, ?string $to, ?string $beforeDate): array
    {
        $query = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->whereIn('je.status', JournalEntry::ledgerStatuses());

        if ($beforeDate) {
            $query->whereDate('je.entry_date', '<', $beforeDate);
        } else {
            if ($from) {
                $query->whereDate('je.entry_date', '>=', $from);
            }
            if ($to) {
                $query->whereDate('je.entry_date', '<=', $to);
            }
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
}
