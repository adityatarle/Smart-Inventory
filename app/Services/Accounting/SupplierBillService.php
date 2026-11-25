<?php

namespace App\Services\Accounting;

use App\Models\JournalEntry;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierBillItem;
use App\Models\SystemAccountMapping;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\DocumentPricing;
use App\Support\DocumentSequence;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplierBillService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly JournalService $journals,
        private readonly SystemAccountMappingService $mappings,
        private readonly FiscalPeriodService $periods,
        private readonly SupplierBillMatchingService $matching,
        private readonly AccountsPayableService $payables,
    ) {
    }

    public function createDraft(array $data, User $actor): SupplierBill
    {
        return DB::transaction(function () use ($data, $actor) {
            $supplier = Supplier::query()->findOrFail((int) $data['supplier_id']);
            $date = $data['bill_date'] ?? now()->toDateString();
            $this->assertOpenPeriod($date);

            $bill = SupplierBill::query()->create([
                'bill_number' => DocumentSequence::nextFormatted('supplier_bill', 'SB'),
                'supplier_id' => $supplier->id,
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? null,
                'supplier_invoice_date' => $data['supplier_invoice_date'] ?? null,
                'bill_date' => $date,
                'due_date' => $data['due_date'] ?? null,
                'purchase_order_id' => $data['purchase_order_id'] ?? null,
                'goods_receipt_id' => $data['goods_receipt_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => SupplierBill::STATUS_DRAFT,
                'created_by' => $actor->id,
            ]);

            $this->syncLines($bill, $data['items'] ?? []);
            $this->matching->assertValid($bill->fresh(), $bill->items);

            $this->logger->log('created', "Created supplier bill draft {$bill->bill_number}", 'payables', $bill);

            return $bill->fresh()->load(['supplier', 'items', 'purchaseOrder', 'goodsReceipt']);
        });
    }

    public function updateDraft(SupplierBill $bill, array $data, User $actor): SupplierBill
    {
        return DB::transaction(function () use ($bill, $data, $actor) {
            $bill = SupplierBill::query()->whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if (! $bill->isDraft()) {
                throw ValidationException::withMessages(['bill' => 'Posted bills are immutable. Reverse and replace.']);
            }

            $date = $data['bill_date'] ?? $bill->bill_date->toDateString();
            $this->assertOpenPeriod($date);

            $bill->update([
                'supplier_id' => $data['supplier_id'] ?? $bill->supplier_id,
                'supplier_invoice_number' => array_key_exists('supplier_invoice_number', $data)
                    ? $data['supplier_invoice_number']
                    : $bill->supplier_invoice_number,
                'supplier_invoice_date' => array_key_exists('supplier_invoice_date', $data)
                    ? $data['supplier_invoice_date']
                    : $bill->supplier_invoice_date,
                'bill_date' => $date,
                'due_date' => array_key_exists('due_date', $data) ? $data['due_date'] : $bill->due_date,
                'purchase_order_id' => array_key_exists('purchase_order_id', $data) ? $data['purchase_order_id'] : $bill->purchase_order_id,
                'goods_receipt_id' => array_key_exists('goods_receipt_id', $data) ? $data['goods_receipt_id'] : $bill->goods_receipt_id,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $bill->notes,
            ]);

            if (array_key_exists('items', $data)) {
                $bill->items()->delete();
                $this->syncLines($bill->fresh(), $data['items'] ?? []);
            }

            $this->matching->assertValid($bill->fresh(), $bill->fresh()->items);
            $this->logger->log('updated', "Updated supplier bill draft {$bill->bill_number}", 'payables', $bill, [
                'actor_id' => $actor->id,
            ]);

            return $bill->fresh()->load(['supplier', 'items']);
        });
    }

    public function deleteDraft(SupplierBill $bill): void
    {
        DB::transaction(function () use ($bill) {
            $bill = SupplierBill::query()->whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if (! $bill->isDraft()) {
                throw ValidationException::withMessages(['bill' => 'Only draft bills can be deleted.']);
            }
            $number = $bill->bill_number;
            $bill->items()->delete();
            $bill->delete();
            $this->logger->log('deleted', "Deleted supplier bill draft {$number}", 'payables');
        });
    }

    public function post(SupplierBill $bill, User $actor): SupplierBill
    {
        return DB::transaction(function () use ($bill, $actor) {
            $bill = SupplierBill::query()->whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if (! $bill->canBePosted()) {
                throw ValidationException::withMessages([
                    'bill' => $bill->status === SupplierBill::STATUS_POSTED ? 'Bill already posted.' : 'Bill cannot be posted.',
                ]);
            }

            $this->assertOpenPeriod($bill->bill_date->toDateString());
            if (! filled($bill->supplier_invoice_number)) {
                throw ValidationException::withMessages([
                    'supplier_invoice_number' => 'Supplier invoice number is required before posting.',
                ]);
            }
            $this->assertUniqueSupplierInvoice($bill);

            $bill->load('items');
            if ($bill->items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Bill must have at least one line.']);
            }
            if (! Money::isPositive($bill->total_amount)) {
                throw ValidationException::withMessages(['total_amount' => 'Bill total must be greater than zero.']);
            }

            $this->matching->assertValid($bill, $bill->items);

            $inventory = $this->mappings->resolve(SystemAccountMapping::KEY_INVENTORY);
            $expense = $this->mappings->resolve(SystemAccountMapping::KEY_PURCHASE_EXPENSE);
            $taxRecv = $this->mappings->resolve(SystemAccountMapping::KEY_TAX_RECEIVABLE);
            $ap = $this->mappings->resolve(SystemAccountMapping::KEY_ACCOUNTS_PAYABLE);

            $inventoryAmt = '0.00';
            $expenseAmt = '0.00';
            foreach ($bill->items as $item) {
                if ($item->line_type === SupplierBillItem::TYPE_INVENTORY) {
                    $inventoryAmt = Money::format(Money::add($inventoryAmt, $item->line_subtotal, Money::SCALE));
                } else {
                    $expenseAmt = Money::format(Money::add($expenseAmt, $item->line_subtotal, Money::SCALE));
                }
            }

            $lines = [];
            if (Money::isPositive($inventoryAmt)) {
                $lines[] = ['account_id' => $inventory->id, 'debit' => $inventoryAmt, 'credit' => '0', 'memo' => 'Inventory '.$bill->bill_number];
            }
            if (Money::isPositive($expenseAmt)) {
                $lines[] = ['account_id' => $expense->id, 'debit' => $expenseAmt, 'credit' => '0', 'memo' => 'Expense '.$bill->bill_number];
            }
            if (Money::isPositive($bill->tax_amount)) {
                $lines[] = ['account_id' => $taxRecv->id, 'debit' => Money::format($bill->tax_amount), 'credit' => '0', 'memo' => 'Input tax '.$bill->bill_number];
            }
            $lines[] = ['account_id' => $ap->id, 'debit' => '0', 'credit' => Money::format($bill->total_amount), 'memo' => 'AP '.$bill->bill_number];

            $draft = $this->journals->createDraft([
                'entry_date' => $bill->bill_date->toDateString(),
                'memo' => $bill->notes ?: 'Supplier bill '.$bill->bill_number,
                'source_type' => SupplierBill::class,
                'source_id' => $bill->id,
                'lines' => $lines,
            ], $actor);
            $journal = $this->journals->post($draft, $actor);

            $bill->update([
                'status' => SupplierBill::STATUS_POSTED,
                'journal_entry_id' => $journal->id,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            $this->logger->log('posted', "Posted supplier bill {$bill->bill_number}", 'payables', $bill);

            return $bill->fresh()->load(['supplier', 'items', 'journalEntry']);
        });
    }

    public function reverse(SupplierBill $bill, User $actor, ?string $memo = null): SupplierBill
    {
        return DB::transaction(function () use ($bill, $actor, $memo) {
            $bill = SupplierBill::query()->whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if (! $bill->canBeReversed()) {
                throw ValidationException::withMessages(['bill' => 'Bill cannot be reversed.']);
            }
            if (Money::isPositive($bill->amount_paid)) {
                throw ValidationException::withMessages([
                    'bill' => 'Reverse supplier payments allocated to this bill before reversing the bill.',
                ]);
            }

            $mainJournal = JournalEntry::query()->whereKey($bill->journal_entry_id)->lockForUpdate()->firstOrFail();
            $reversalJournal = $this->journals->reverse($mainJournal, $actor, $memo ?: 'Reversal of '.$bill->bill_number);

            $reversal = SupplierBill::query()->create([
                'bill_number' => DocumentSequence::nextFormatted('supplier_bill', 'SB'),
                'supplier_id' => $bill->supplier_id,
                'supplier_invoice_number' => $bill->supplier_invoice_number.'-REV',
                'supplier_invoice_date' => $bill->supplier_invoice_date,
                'bill_date' => $reversalJournal->entry_date->toDateString(),
                'due_date' => $bill->due_date,
                'purchase_order_id' => $bill->purchase_order_id,
                'goods_receipt_id' => $bill->goods_receipt_id,
                'subtotal' => $bill->subtotal,
                'tax_amount' => $bill->tax_amount,
                'discount_amount' => $bill->discount_amount,
                'total_amount' => $bill->total_amount,
                'amount_paid' => 0,
                'status' => SupplierBill::STATUS_REVERSED,
                'journal_entry_id' => $reversalJournal->id,
                'notes' => $memo ?: 'Reversal of '.$bill->bill_number,
                'created_by' => $actor->id,
                'posted_by' => $actor->id,
                'posted_at' => now(),
                'reverses_id' => $bill->id,
            ]);

            $bill->update([
                'status' => SupplierBill::STATUS_REVERSED,
                'reversed_by_id' => $reversal->id,
            ]);

            $this->logger->log('reversed', "Reversed supplier bill {$bill->bill_number}", 'payables', $bill, [
                'reversal_id' => $reversal->id,
            ]);

            return $reversal;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function syncLines(SupplierBill $bill, array $items): void
    {
        if ($items === []) {
            $bill->update([
                'subtotal' => 0,
                'tax_amount' => 0,
                'discount_amount' => 0,
                'total_amount' => 0,
            ]);

            return;
        }

        $pricingItems = [];
        foreach ($items as $row) {
            $pricingItems[] = [
                'quantity' => $row['quantity'] ?? 0,
                'unit_price' => $row['unit_price'] ?? 0,
                'discount_percent' => $row['discount_percent'] ?? 0,
                'tax_percent' => $row['tax_percent'] ?? 0,
            ];
        }
        $totals = DocumentPricing::calculateTotals($pricingItems);

        foreach ($items as $row) {
            $line = DocumentPricing::lineAmounts([
                'quantity' => $row['quantity'] ?? 0,
                'unit_price' => $row['unit_price'] ?? 0,
                'discount_percent' => $row['discount_percent'] ?? 0,
                'tax_percent' => $row['tax_percent'] ?? 0,
            ]);

            $productId = isset($row['product_id']) ? (int) $row['product_id'] : null;
            $lineType = $row['line_type']
                ?? ($productId ? SupplierBillItem::TYPE_INVENTORY : SupplierBillItem::TYPE_EXPENSE);

            if (! in_array($lineType, [SupplierBillItem::TYPE_INVENTORY, SupplierBillItem::TYPE_EXPENSE], true)) {
                throw ValidationException::withMessages(['items' => 'Invalid line_type.']);
            }

            SupplierBillItem::query()->create([
                'supplier_bill_id' => $bill->id,
                'product_id' => $productId ?: null,
                'description' => $row['description'] ?? null,
                'quantity' => Money::round($row['quantity'] ?? 0, 4),
                'unit' => $row['unit'] ?? null,
                'unit_price' => Money::round($row['unit_price'] ?? 0, 4),
                'discount_percent' => Money::round($row['discount_percent'] ?? 0, Money::PERCENT_SCALE),
                'tax_percent' => Money::round($row['tax_percent'] ?? 0, Money::PERCENT_SCALE),
                'discount_amount' => $line['discount_amount'],
                'tax_amount' => $line['tax_amount'],
                'line_subtotal' => $line['line_subtotal'],
                'line_total' => $line['line_total'],
                'line_type' => $lineType,
                'purchase_order_item_id' => $row['purchase_order_item_id'] ?? null,
                'goods_receipt_item_id' => $row['goods_receipt_item_id'] ?? null,
            ]);
        }

        $bill->update([
            'subtotal' => $totals['subtotal'],
            'tax_amount' => $totals['tax_amount'],
            'discount_amount' => $totals['discount_amount'],
            'total_amount' => $totals['total'],
        ]);
    }

    private function assertUniqueSupplierInvoice(SupplierBill $bill): void
    {
        $exists = SupplierBill::query()
            ->where('supplier_id', $bill->supplier_id)
            ->where('supplier_invoice_number', $bill->supplier_invoice_number)
            ->whereIn('status', [
                SupplierBill::STATUS_POSTED,
                SupplierBill::STATUS_PARTIALLY_PAID,
                SupplierBill::STATUS_PAID,
            ])
            ->where('id', '!=', $bill->id)
            ->lockForUpdate()
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'supplier_invoice_number' => 'Duplicate supplier invoice number for this supplier.',
            ]);
        }
    }

    private function assertOpenPeriod(string $date): void
    {
        $period = $this->periods->resolvePeriodForDate($date);
        if ($period->is_closed || $period->fiscalYear?->is_closed) {
            throw ValidationException::withMessages([
                'bill_date' => 'Cannot use a closed accounting period.',
            ]);
        }
    }
}
