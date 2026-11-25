<?php

namespace App\Services\Accounting;

use App\Models\CustomerReceipt;
use App\Models\CustomerReceiptAllocation;
use App\Models\SalesCreditNote;
use App\Models\SalesCreditNoteApplication;
use App\Models\SalesInvoice;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class AccountsReceivableService
{
    /**
     * Recalculate invoice amount_paid, amount_credited and status from posted receipts + credit notes.
     */
    public function applyAllocationToInvoice(int $salesInvoiceId): SalesInvoice
    {
        return DB::transaction(function () use ($salesInvoiceId) {
            $invoice = SalesInvoice::query()->whereKey($salesInvoiceId)->lockForUpdate()->firstOrFail();

            if ($invoice->status === SalesInvoice::STATUS_CANCELLED) {
                return $invoice;
            }

            $paid = CustomerReceiptAllocation::query()
                ->where('sales_invoice_id', $invoice->id)
                ->whereHas('receipt', fn ($q) => $q->where('status', CustomerReceipt::STATUS_POSTED)->whereNull('reverses_id'))
                ->sum('allocated_amount');

            $credited = SalesCreditNoteApplication::query()
                ->where('sales_invoice_id', $invoice->id)
                ->whereHas('creditNote', fn ($q) => $q->where('status', SalesCreditNote::STATUS_POSTED)->whereNull('reverses_id'))
                ->sum('applied_amount');

            $paid = Money::format($paid);
            $credited = Money::format($credited);
            $total = Money::format($invoice->total);
            $settled = Money::format(Money::add($paid, $credited, Money::SCALE));

            $status = SalesInvoice::STATUS_SUBMITTED;
            $paidAt = null;
            if (Money::compare($settled, '0') > 0 && Money::compare($settled, $total) < 0) {
                $status = SalesInvoice::STATUS_PARTIALLY_PAID;
            } elseif (Money::compare($settled, $total) >= 0) {
                $status = SalesInvoice::STATUS_PAID;
                $paidAt = now();
                // Cap stored components so settled does not exceed total
                if (Money::compare($paid, $total) > 0) {
                    $paid = $total;
                    $credited = Money::format(0);
                } elseif (Money::compare($settled, $total) > 0) {
                    $credited = Money::format(Money::sub($total, $paid, Money::SCALE));
                }
            }

            $invoice->updateTrusted([
                'amount_paid' => Money::round($paid),
                'amount_credited' => Money::round($credited),
                'status' => $status,
                'paid_at' => $paidAt,
            ]);

            return $invoice->fresh();
        });
    }

    public function customerOutstanding(int $customerId): string
    {
        $rows = SalesInvoice::query()
            ->where('customer_id', $customerId)
            ->where('status', '!=', SalesInvoice::STATUS_CANCELLED)
            ->get(['total', 'amount_paid', 'amount_credited']);

        $sum = '0.00';
        foreach ($rows as $row) {
            $sum = Money::format(Money::add($sum, $row->outstandingAmount(), Money::SCALE));
        }

        return $sum;
    }

    public function customerUnallocatedAdvances(int $customerId): string
    {
        $receipts = CustomerReceipt::query()
            ->where('customer_id', $customerId)
            ->where('status', CustomerReceipt::STATUS_POSTED)
            ->whereNull('reverses_id')
            ->get(['amount', 'allocated_amount', 'status', 'reverses_id']);

        $sum = '0.00';
        foreach ($receipts as $receipt) {
            $unalloc = $receipt->unallocatedAmount();
            if (Money::isPositive($unalloc)) {
                $sum = Money::format(Money::add($sum, $unalloc, Money::SCALE));
            }
        }

        return $sum;
    }

    public function customerUnallocatedCreditNotes(int $customerId): string
    {
        $notes = SalesCreditNote::query()
            ->where('customer_id', $customerId)
            ->where('status', SalesCreditNote::STATUS_POSTED)
            ->whereNull('reverses_id')
            ->get(['total_amount', 'allocated_amount', 'status', 'reverses_id']);

        $sum = '0.00';
        foreach ($notes as $note) {
            $unalloc = $note->unallocatedAmount();
            if (Money::isPositive($unalloc)) {
                $sum = Money::format(Money::add($sum, $unalloc, Money::SCALE));
            }
        }

        return $sum;
    }
}
