<?php

namespace App\Services\Accounting;

use App\Models\PurchaseDebitNote;
use App\Models\PurchaseDebitNoteApplication;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\SupplierPaymentAllocation;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SupplierStatementService
{
    /**
     * @return array{supplier: Supplier, from: string, to: string, opening: string, closing: string, lines: Collection}
     */
    public function statement(Supplier $supplier, ?string $from = null, ?string $to = null): array
    {
        $fromDate = Carbon::parse($from ?? now()->startOfMonth()->toDateString())->toDateString();
        $toDate = Carbon::parse($to ?? now()->toDateString())->toDateString();

        $bills = SupplierBill::query()
            ->where('supplier_id', $supplier->id)
            ->whereIn('status', [
                SupplierBill::STATUS_POSTED,
                SupplierBill::STATUS_PARTIALLY_PAID,
                SupplierBill::STATUS_PAID,
                SupplierBill::STATUS_REVERSED,
            ])
            ->whereNull('reverses_id')
            ->whereDate('bill_date', '<=', $toDate)
            ->orderBy('bill_date')
            ->orderBy('id')
            ->get();

        $allocations = SupplierPaymentAllocation::query()
            ->with(['payment', 'bill'])
            ->whereHas('payment', fn ($q) => $q
                ->where('supplier_id', $supplier->id)
                ->where('status', SupplierPayment::STATUS_POSTED)
                ->whereNull('reverses_id')
                ->whereDate('payment_date', '<=', $toDate))
            ->get();

        $events = collect();

        foreach ($bills as $bill) {
            if ($bill->status === SupplierBill::STATUS_REVERSED) {
                continue;
            }
            $events->push([
                'date' => $bill->bill_date->toDateString(),
                'sort' => $bill->id,
                'type' => 'bill',
                'document' => $bill->bill_number,
                'reference' => $bill->supplier_invoice_number,
                'debit' => '0.00',
                'credit' => Money::format($bill->total_amount),
                'memo' => 'Supplier bill',
                'bill_id' => $bill->id,
            ]);
        }

        foreach ($allocations as $alloc) {
            $events->push([
                'date' => $alloc->payment->payment_date->toDateString(),
                'sort' => $alloc->id,
                'type' => 'payment',
                'document' => $alloc->payment->payment_number,
                'reference' => $alloc->bill?->bill_number,
                'debit' => Money::format($alloc->allocated_amount),
                'credit' => '0.00',
                'memo' => 'Allocation to '.($alloc->bill?->bill_number ?? 'bill'),
                'bill_id' => $alloc->supplier_bill_id,
                'payment_id' => $alloc->supplier_payment_id,
            ]);
        }

        $advances = SupplierPayment::query()
            ->where('supplier_id', $supplier->id)
            ->where('status', SupplierPayment::STATUS_POSTED)
            ->whereNull('reverses_id')
            ->whereDate('payment_date', '<=', $toDate)
            ->get();

        foreach ($advances as $payment) {
            $unalloc = $payment->unallocatedAmount();
            if (Money::isPositive($unalloc)) {
                $events->push([
                    'date' => $payment->payment_date->toDateString(),
                    'sort' => $payment->id,
                    'type' => 'advance',
                    'document' => $payment->payment_number,
                    'reference' => null,
                    'debit' => $unalloc,
                    'credit' => '0.00',
                    'memo' => 'Unallocated advance',
                    'payment_id' => $payment->id,
                ]);
            }
        }

        $debitApps = PurchaseDebitNoteApplication::query()
            ->with(['debitNote', 'bill'])
            ->whereHas('debitNote', fn ($q) => $q
                ->where('supplier_id', $supplier->id)
                ->where('status', PurchaseDebitNote::STATUS_POSTED)
                ->whereNull('reverses_id')
                ->whereDate('debit_note_date', '<=', $toDate))
            ->get();

        foreach ($debitApps as $app) {
            $events->push([
                'date' => $app->debitNote->debit_note_date->toDateString(),
                'sort' => $app->id,
                'type' => 'debit_note',
                'document' => $app->debitNote->debit_note_number,
                'reference' => $app->bill?->bill_number,
                'debit' => Money::format($app->applied_amount),
                'credit' => '0.00',
                'memo' => 'Debit note to '.($app->bill?->bill_number ?? 'bill'),
                'bill_id' => $app->supplier_bill_id,
                'debit_note_id' => $app->purchase_debit_note_id,
            ]);
        }

        $debitNotes = PurchaseDebitNote::query()
            ->where('supplier_id', $supplier->id)
            ->where('status', PurchaseDebitNote::STATUS_POSTED)
            ->whereNull('reverses_id')
            ->whereDate('debit_note_date', '<=', $toDate)
            ->get();

        foreach ($debitNotes as $note) {
            $unalloc = $note->unallocatedAmount();
            if (Money::isPositive($unalloc)) {
                $events->push([
                    'date' => $note->debit_note_date->toDateString(),
                    'sort' => $note->id,
                    'type' => 'debit_balance',
                    'document' => $note->debit_note_number,
                    'reference' => null,
                    'debit' => $unalloc,
                    'credit' => '0.00',
                    'memo' => 'Unallocated debit note',
                    'debit_note_id' => $note->id,
                ]);
            }
        }

        $events = $events->sortBy([['date', 'asc'], ['type', 'asc'], ['sort', 'asc']])->values();

        $running = '0.00';
        $opening = '0.00';
        $lines = collect();

        foreach ($events as $event) {
            // Supplier statement balance: credit increases payable, debit decreases.
            $running = Money::format(Money::add($running, $event['credit'], Money::SCALE));
            $running = Money::format(Money::sub($running, $event['debit'], Money::SCALE));

            if ($event['date'] < $fromDate) {
                $opening = $running;
                continue;
            }
            if ($event['date'] > $toDate) {
                continue;
            }

            $lines->push((object) array_merge($event, ['balance' => $running]));
        }

        return [
            'supplier' => $supplier,
            'from' => $fromDate,
            'to' => $toDate,
            'opening' => Money::format($opening),
            'closing' => Money::format($running),
            'lines' => $lines,
        ];
    }
}
