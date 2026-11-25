<?php

namespace App\Services\Accounting;

use App\Models\SupplierBill;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class PayablesAgeingService
{
    /**
     * @return array{
     *   as_of: string,
     *   buckets: array<string, string>,
     *   suppliers: Collection<int, array>,
     *   bills: Collection<int, object>,
     *   totals: array<string, string>
     * }
     */
    public function report(?string $asOf = null, ?int $supplierId = null): array
    {
        $asOfDate = Carbon::parse($asOf ?? now()->toDateString())->startOfDay();
        $asOfStr = $asOfDate->toDateString();

        $bills = SupplierBill::query()
            ->with('supplier')
            ->whereIn('status', [
                SupplierBill::STATUS_POSTED,
                SupplierBill::STATUS_PARTIALLY_PAID,
            ])
            ->whereRaw('total_amount > (amount_paid + COALESCE(amount_debited, 0))')
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->orderBy('supplier_id')
            ->orderBy('due_date')
            ->get();

        $bucketKeys = ['current', '1_30', '31_60', '61_90', 'over_90'];
        $totals = array_fill_keys($bucketKeys, '0.00');
        $supplierBuckets = [];
        $billRows = collect();

        foreach ($bills as $bill) {
            $outstanding = $bill->outstandingAmount();
            if (! Money::isPositive($outstanding)) {
                continue;
            }

            $due = $bill->due_date
                ? Carbon::parse($bill->due_date)->startOfDay()
                : Carbon::parse($bill->bill_date)->startOfDay();
            $daysOverdue = $due->gt($asOfDate) ? 0 : $due->diffInDays($asOfDate);
            $bucket = $this->bucketForDays($daysOverdue, $due->gt($asOfDate));

            $totals[$bucket] = Money::format(Money::add($totals[$bucket], $outstanding, Money::SCALE));

            $sid = (int) $bill->supplier_id;
            if (! isset($supplierBuckets[$sid])) {
                $supplierBuckets[$sid] = [
                    'supplier_id' => $sid,
                    'supplier_name' => $bill->supplier?->name ?? '—',
                    'supplier_code' => $bill->supplier?->code ?? '',
                    'current' => '0.00',
                    '1_30' => '0.00',
                    '31_60' => '0.00',
                    '61_90' => '0.00',
                    'over_90' => '0.00',
                    'total' => '0.00',
                ];
            }
            $supplierBuckets[$sid][$bucket] = Money::format(Money::add($supplierBuckets[$sid][$bucket], $outstanding, Money::SCALE));
            $supplierBuckets[$sid]['total'] = Money::format(Money::add($supplierBuckets[$sid]['total'], $outstanding, Money::SCALE));

            $billRows->push((object) [
                'bill_id' => $bill->id,
                'bill_number' => $bill->bill_number,
                'supplier_invoice_number' => $bill->supplier_invoice_number,
                'supplier_id' => $sid,
                'supplier_name' => $bill->supplier?->name,
                'bill_date' => $bill->bill_date?->toDateString(),
                'due_date' => $bill->due_date?->toDateString(),
                'total' => Money::format($bill->total_amount),
                'amount_paid' => Money::format($bill->amount_paid),
                'outstanding' => $outstanding,
                'days_overdue' => $daysOverdue,
                'bucket' => $bucket,
            ]);
        }

        $grand = '0.00';
        foreach ($totals as $v) {
            $grand = Money::format(Money::add($grand, $v, Money::SCALE));
        }
        $totals['grand'] = $grand;

        return [
            'as_of' => $asOfStr,
            'buckets' => [
                'current' => 'Current / not due',
                '1_30' => '1–30 days',
                '31_60' => '31–60 days',
                '61_90' => '61–90 days',
                'over_90' => 'Over 90 days',
            ],
            'suppliers' => collect($supplierBuckets)->values(),
            'bills' => $billRows,
            'totals' => $totals,
        ];
    }

    private function bucketForDays(int $daysOverdue, bool $notDue): string
    {
        if ($notDue || $daysOverdue <= 0) {
            return 'current';
        }
        if ($daysOverdue <= 30) {
            return '1_30';
        }
        if ($daysOverdue <= 60) {
            return '31_60';
        }
        if ($daysOverdue <= 90) {
            return '61_90';
        }

        return 'over_90';
    }
}
