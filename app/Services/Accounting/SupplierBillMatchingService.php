<?php

namespace App\Services\Accounting;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\SupplierBill;
use App\Models\SupplierBillItem;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Three-way / two-way matching for supplier bills.
 * Strict price and quantity rules — no silent approval of mismatches.
 */
class SupplierBillMatchingService
{
    /**
     * @param  Collection<int, array<string, mixed>>|iterable  $lines
     * @return array{errors: list<string>, warnings: list<string>}
     */
    public function validate(SupplierBill $bill, iterable $lines, ?int $excludeBillId = null): array
    {
        $errors = [];
        $warnings = [];

        $po = $bill->purchase_order_id
            ? PurchaseOrder::query()->with('items')->find($bill->purchase_order_id)
            : null;
        $grn = $bill->goods_receipt_id
            ? GoodsReceipt::query()->with('items')->find($bill->goods_receipt_id)
            : null;

        if ($po && (int) $po->supplier_id !== (int) $bill->supplier_id) {
            $errors[] = 'Purchase order belongs to a different supplier.';
        }
        if ($grn && (int) $grn->supplier_id !== (int) $bill->supplier_id) {
            $errors[] = 'Goods receipt belongs to a different supplier.';
        }
        if ($po && $grn && (int) $grn->purchase_order_id !== (int) $po->id) {
            $errors[] = 'Goods receipt is not linked to the selected purchase order.';
        }
        if ($po && ! $grn) {
            $warnings[] = 'Missing GRN: only two-way PO matching will run.';
        }
        if ($grn && $grn->status !== GoodsReceipt::STATUS_SUBMITTED) {
            $errors[] = 'Only submitted goods receipts can be billed.';
        }
        if ($po && ! $po->isApproved()) {
            $errors[] = 'Purchase order is not in an approved/receivable state.';
        }

        foreach ($lines as $index => $line) {
            $label = 'Line '.((int) $index + 1);
            $qty = Money::format($line['quantity'] ?? 0, 4);
            $price = Money::format($line['unit_price'] ?? 0, 4);
            $poItemId = isset($line['purchase_order_item_id']) ? (int) $line['purchase_order_item_id'] : null;
            $grnItemId = isset($line['goods_receipt_item_id']) ? (int) $line['goods_receipt_item_id'] : null;

            if (! Money::isPositive($qty)) {
                $errors[] = "{$label}: quantity must be greater than zero.";
                continue;
            }

            $poItem = $poItemId ? PurchaseOrderItem::query()->find($poItemId) : null;
            $grnItem = $grnItemId ? GoodsReceiptItem::query()->find($grnItemId) : null;

            if ($poItemId && ! $poItem) {
                $errors[] = "{$label}: purchase order item not found.";
                continue;
            }
            if ($grnItemId && ! $grnItem) {
                $errors[] = "{$label}: goods receipt item not found.";
                continue;
            }
            if ($poItem && $po && (int) $poItem->purchase_order_id !== (int) $po->id) {
                $errors[] = "{$label}: PO item does not belong to the linked purchase order.";
            }
            if ($grnItem && $grn && (int) $grnItem->goods_receipt_id !== (int) $grn->id) {
                $errors[] = "{$label}: GRN item does not belong to the linked goods receipt.";
            }
            if ($poItem && $grnItem && (int) $grnItem->purchase_order_item_id !== (int) $poItem->id) {
                $errors[] = "{$label}: GRN item does not match the selected PO item.";
            }

            if ($poItem) {
                $poPrice = Money::format($poItem->unit_cost, 4);
                if (! Money::equal($price, $poPrice)) {
                    $errors[] = "{$label}: price mismatch — bill {$price} vs PO {$poPrice}.";
                }
            }

            $cap = null;
            if ($grnItem) {
                $cap = Money::format($grnItem->accepted_quantity, 4);
            } elseif ($poItem) {
                $cap = Money::format($poItem->quantity, 4);
            }

            if ($cap !== null) {
                $already = $this->billedQuantityForSource($poItemId, $grnItemId, $excludeBillId ?? $bill->id);
                $remaining = Money::format(Money::sub($cap, $already, 8), 4);
                if (Money::compare($qty, $remaining) > 0) {
                    $errors[] = "{$label}: excess billed quantity {$qty}; remaining billable {$remaining} (already billed {$already}).";
                }
            }
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    public function assertValid(SupplierBill $bill, iterable $lines, ?int $excludeBillId = null): void
    {
        $result = $this->validate($bill, $lines, $excludeBillId);
        if ($result['errors'] !== []) {
            throw ValidationException::withMessages([
                'matching' => $result['errors'],
            ]);
        }
    }

    public function billedQuantityForSource(?int $poItemId, ?int $grnItemId, ?int $excludeBillId = null): string
    {
        $query = SupplierBillItem::query()
            ->whereHas('bill', function ($q) use ($excludeBillId) {
                $q->whereNotIn('status', [
                    SupplierBill::STATUS_DRAFT,
                    SupplierBill::STATUS_CANCELLED,
                    SupplierBill::STATUS_REVERSED,
                ]);
                if ($excludeBillId) {
                    $q->where('supplier_bills.id', '!=', $excludeBillId);
                }
            });

        if ($grnItemId) {
            $query->where('goods_receipt_item_id', $grnItemId);
        } elseif ($poItemId) {
            $query->where('purchase_order_item_id', $poItemId);
        } else {
            return Money::format(0, 4);
        }

        return Money::format($query->sum('quantity'), 4);
    }
}
