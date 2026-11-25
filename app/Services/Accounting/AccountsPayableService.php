<?php

namespace App\Services\Accounting;

use App\Models\PurchaseDebitNote;
use App\Models\PurchaseDebitNoteApplication;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\SupplierPaymentAllocation;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class AccountsPayableService
{
    public function applyAllocationToBill(int $supplierBillId): SupplierBill
    {
        return DB::transaction(function () use ($supplierBillId) {
            $bill = SupplierBill::query()->whereKey($supplierBillId)->lockForUpdate()->firstOrFail();

            if (in_array($bill->status, [SupplierBill::STATUS_CANCELLED, SupplierBill::STATUS_REVERSED, SupplierBill::STATUS_DRAFT], true)) {
                return $bill;
            }

            $paid = SupplierPaymentAllocation::query()
                ->where('supplier_bill_id', $bill->id)
                ->whereHas('payment', fn ($q) => $q->where('status', SupplierPayment::STATUS_POSTED)->whereNull('reverses_id'))
                ->sum('allocated_amount');

            $debited = PurchaseDebitNoteApplication::query()
                ->where('supplier_bill_id', $bill->id)
                ->whereHas('debitNote', fn ($q) => $q->where('status', PurchaseDebitNote::STATUS_POSTED)->whereNull('reverses_id'))
                ->sum('applied_amount');

            $paid = Money::format($paid);
            $debited = Money::format($debited);
            $total = Money::format($bill->total_amount);
            $settled = Money::format(Money::add($paid, $debited, Money::SCALE));

            $status = SupplierBill::STATUS_POSTED;
            if (Money::compare($settled, '0') > 0 && Money::compare($settled, $total) < 0) {
                $status = SupplierBill::STATUS_PARTIALLY_PAID;
            } elseif (Money::compare($settled, $total) >= 0) {
                $status = SupplierBill::STATUS_PAID;
                if (Money::compare($paid, $total) > 0) {
                    $paid = $total;
                    $debited = Money::format(0);
                } elseif (Money::compare($settled, $total) > 0) {
                    $debited = Money::format(Money::sub($total, $paid, Money::SCALE));
                }
            }

            $bill->update([
                'amount_paid' => Money::round($paid),
                'amount_debited' => Money::round($debited),
                'status' => $status,
            ]);

            return $bill->fresh();
        });
    }

    public function supplierOutstanding(int $supplierId): string
    {
        $rows = SupplierBill::query()
            ->where('supplier_id', $supplierId)
            ->whereIn('status', [
                SupplierBill::STATUS_POSTED,
                SupplierBill::STATUS_PARTIALLY_PAID,
                SupplierBill::STATUS_PAID,
            ])
            ->get(['total_amount', 'amount_paid', 'amount_debited']);

        $sum = '0.00';
        foreach ($rows as $row) {
            $sum = Money::format(Money::add($sum, $row->outstandingAmount(), Money::SCALE));
        }

        return $sum;
    }

    public function supplierUnallocatedAdvances(int $supplierId): string
    {
        $payments = SupplierPayment::query()
            ->where('supplier_id', $supplierId)
            ->where('status', SupplierPayment::STATUS_POSTED)
            ->whereNull('reverses_id')
            ->get(['amount', 'allocated_amount', 'status', 'reverses_id']);

        $sum = '0.00';
        foreach ($payments as $payment) {
            $unalloc = $payment->unallocatedAmount();
            if (Money::isPositive($unalloc)) {
                $sum = Money::format(Money::add($sum, $unalloc, Money::SCALE));
            }
        }

        return $sum;
    }

    public function supplierUnallocatedDebitNotes(int $supplierId): string
    {
        $notes = PurchaseDebitNote::query()
            ->where('supplier_id', $supplierId)
            ->where('status', PurchaseDebitNote::STATUS_POSTED)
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
