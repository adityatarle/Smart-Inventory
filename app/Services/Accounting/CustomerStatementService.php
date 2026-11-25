<?php

namespace App\Services\Accounting;

use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\CustomerReceiptAllocation;
use App\Models\SalesCreditNote;
use App\Models\SalesCreditNoteApplication;
use App\Models\SalesInvoice;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class CustomerStatementService
{
    /**
     * @return array{customer: Customer, from: string, to: string, opening: string, closing: string, lines: Collection}
     */
    public function statement(Customer $customer, ?string $from = null, ?string $to = null): array
    {
        $fromDate = Carbon::parse($from ?? now()->startOfMonth()->toDateString())->toDateString();
        $toDate = Carbon::parse($to ?? now()->toDateString())->toDateString();

        $invoices = SalesInvoice::query()
            ->where('customer_id', $customer->id)
            ->where('status', '!=', SalesInvoice::STATUS_CANCELLED)
            ->whereDate('invoice_date', '<=', $toDate)
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get();

        $allocations = CustomerReceiptAllocation::query()
            ->with(['receipt', 'invoice'])
            ->whereHas('receipt', fn ($q) => $q
                ->where('customer_id', $customer->id)
                ->where('status', CustomerReceipt::STATUS_POSTED))
            ->whereHas('receipt', fn ($q) => $q->whereDate('receipt_date', '<=', $toDate))
            ->get();

        $events = collect();

        foreach ($invoices as $invoice) {
            $events->push([
                'date' => $invoice->invoice_date->toDateString(),
                'sort' => $invoice->id,
                'type' => 'invoice',
                'document' => $invoice->invoice_number,
                'debit' => Money::format($invoice->total),
                'credit' => '0.00',
                'memo' => 'Invoice',
                'invoice_id' => $invoice->id,
            ]);
        }

        foreach ($allocations as $alloc) {
            $events->push([
                'date' => $alloc->receipt->receipt_date->toDateString(),
                'sort' => $alloc->id,
                'type' => 'receipt',
                'document' => $alloc->receipt->receipt_number,
                'debit' => '0.00',
                'credit' => Money::format($alloc->allocated_amount),
                'memo' => 'Allocation to '.($alloc->invoice?->invoice_number ?? 'invoice'),
                'invoice_id' => $alloc->sales_invoice_id,
                'receipt_id' => $alloc->customer_receipt_id,
            ]);
        }

        // Unallocated advances as credits on receipt date
        $advances = CustomerReceipt::query()
            ->where('customer_id', $customer->id)
            ->where('status', CustomerReceipt::STATUS_POSTED)
            ->whereNull('reverses_id')
            ->whereDate('receipt_date', '<=', $toDate)
            ->get();

        foreach ($advances as $receipt) {
            $unalloc = $receipt->unallocatedAmount();
            if (Money::isPositive($unalloc)) {
                $events->push([
                    'date' => $receipt->receipt_date->toDateString(),
                    'sort' => $receipt->id,
                    'type' => 'advance',
                    'document' => $receipt->receipt_number,
                    'debit' => '0.00',
                    'credit' => $unalloc,
                    'memo' => 'Unallocated advance',
                    'receipt_id' => $receipt->id,
                ]);
            }
        }

        $creditApps = SalesCreditNoteApplication::query()
            ->with(['creditNote', 'invoice'])
            ->whereHas('creditNote', fn ($q) => $q
                ->where('customer_id', $customer->id)
                ->where('status', SalesCreditNote::STATUS_POSTED)
                ->whereNull('reverses_id')
                ->whereDate('credit_note_date', '<=', $toDate))
            ->get();

        foreach ($creditApps as $app) {
            $events->push([
                'date' => $app->creditNote->credit_note_date->toDateString(),
                'sort' => $app->id,
                'type' => 'credit_note',
                'document' => $app->creditNote->credit_note_number,
                'debit' => '0.00',
                'credit' => Money::format($app->applied_amount),
                'memo' => 'Credit note to '.($app->invoice?->invoice_number ?? 'invoice'),
                'invoice_id' => $app->sales_invoice_id,
                'credit_note_id' => $app->sales_credit_note_id,
            ]);
        }

        $creditNotes = SalesCreditNote::query()
            ->where('customer_id', $customer->id)
            ->where('status', SalesCreditNote::STATUS_POSTED)
            ->whereNull('reverses_id')
            ->whereDate('credit_note_date', '<=', $toDate)
            ->get();

        foreach ($creditNotes as $note) {
            $unalloc = $note->unallocatedAmount();
            if (Money::isPositive($unalloc)) {
                $events->push([
                    'date' => $note->credit_note_date->toDateString(),
                    'sort' => $note->id,
                    'type' => 'credit_balance',
                    'document' => $note->credit_note_number,
                    'debit' => '0.00',
                    'credit' => $unalloc,
                    'memo' => 'Unallocated credit note',
                    'credit_note_id' => $note->id,
                ]);
            }
        }

        $events = $events->sortBy([['date', 'asc'], ['type', 'asc'], ['sort', 'asc']])->values();

        $running = '0.00';
        $opening = '0.00';
        $lines = collect();

        foreach ($events as $event) {
            $running = Money::format(Money::add($running, $event['debit'], Money::SCALE));
            $running = Money::format(Money::sub($running, $event['credit'], Money::SCALE));

            if ($event['date'] < $fromDate) {
                $opening = $running;

                continue;
            }
            if ($event['date'] > $toDate) {
                continue;
            }

            $lines->push((object) array_merge($event, [
                'balance' => $running,
            ]));
        }

        return [
            'customer' => $customer,
            'from' => $fromDate,
            'to' => $toDate,
            'opening' => Money::format($opening),
            'closing' => Money::format($running),
            'lines' => $lines,
        ];
    }
}
