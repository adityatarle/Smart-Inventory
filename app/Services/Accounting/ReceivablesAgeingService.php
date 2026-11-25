<?php

namespace App\Services\Accounting;

use App\Models\SalesInvoice;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ReceivablesAgeingService
{
    /**
     * @return array{
     *   as_of: string,
     *   buckets: array<string, string>,
     *   customers: Collection<int, object>,
     *   invoices: Collection<int, object>,
     *   totals: array<string, string>
     * }
     */
    public function report(?string $asOf = null, ?int $customerId = null): array
    {
        $asOfDate = Carbon::parse($asOf ?? now()->toDateString())->startOfDay();
        $asOfStr = $asOfDate->toDateString();

        $invoices = SalesInvoice::query()
            ->with('customer')
            ->where('status', '!=', SalesInvoice::STATUS_CANCELLED)
            ->whereRaw('total > (amount_paid + COALESCE(amount_credited, 0))')
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->orderBy('customer_id')
            ->orderBy('due_date')
            ->get();

        $bucketKeys = ['current', '1_30', '31_60', '61_90', 'over_90'];
        $totals = array_fill_keys($bucketKeys, '0.00');
        $customerBuckets = [];
        $invoiceRows = collect();

        foreach ($invoices as $invoice) {
            $outstanding = $invoice->outstandingAmount();
            if (! Money::isPositive($outstanding)) {
                continue;
            }

            $due = $invoice->due_date ? Carbon::parse($invoice->due_date)->startOfDay() : Carbon::parse($invoice->invoice_date)->startOfDay();
            $daysOverdue = $due->gt($asOfDate) ? 0 : $due->diffInDays($asOfDate);
            $bucket = $this->bucketForDays($daysOverdue, $due->gt($asOfDate));

            $totals[$bucket] = Money::format(Money::add($totals[$bucket], $outstanding, Money::SCALE));

            $cid = (int) $invoice->customer_id;
            if (! isset($customerBuckets[$cid])) {
                $customerBuckets[$cid] = [
                    'customer_id' => $cid,
                    'customer_name' => $invoice->customer?->name ?? '—',
                    'customer_code' => $invoice->customer?->code ?? '',
                    'current' => '0.00',
                    '1_30' => '0.00',
                    '31_60' => '0.00',
                    '61_90' => '0.00',
                    'over_90' => '0.00',
                    'total' => '0.00',
                ];
            }
            $customerBuckets[$cid][$bucket] = Money::format(Money::add($customerBuckets[$cid][$bucket], $outstanding, Money::SCALE));
            $customerBuckets[$cid]['total'] = Money::format(Money::add($customerBuckets[$cid]['total'], $outstanding, Money::SCALE));

            $invoiceRows->push((object) [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'customer_id' => $cid,
                'customer_name' => $invoice->customer?->name,
                'invoice_date' => $invoice->invoice_date?->toDateString(),
                'due_date' => $invoice->due_date?->toDateString(),
                'total' => Money::format($invoice->total),
                'amount_paid' => Money::format($invoice->amount_paid),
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
            'customers' => collect($customerBuckets)->values(),
            'invoices' => $invoiceRows,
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
