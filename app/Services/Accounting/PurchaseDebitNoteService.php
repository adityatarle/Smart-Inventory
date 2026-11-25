<?php

namespace App\Services\Accounting;

use App\Models\JournalEntry;
use App\Models\PurchaseDebitNote;
use App\Models\PurchaseDebitNoteApplication;
use App\Models\PurchaseDebitNoteItem;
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

/**
 * Purchase debit notes.
 * Post: Dr AP · Cr Inventory/Expense · Cr Tax Receivable (tax).
 * Applications update bill amount_debited without a second AP journal.
 * No supplier-return module — optional text reference only.
 */
class PurchaseDebitNoteService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly JournalService $journals,
        private readonly SystemAccountMappingService $mappings,
        private readonly FiscalPeriodService $periods,
        private readonly AccountsPayableService $payables,
    ) {
    }

    public function createDraft(array $data, User $actor): PurchaseDebitNote
    {
        return DB::transaction(function () use ($data, $actor) {
            $date = $data['debit_note_date'] ?? now()->toDateString();
            $this->assertOpenPeriod($date);

            $note = PurchaseDebitNote::query()->create([
                'debit_note_number' => DocumentSequence::nextFormatted('purchase_debit_note', 'PDN'),
                'supplier_id' => (int) $data['supplier_id'],
                'supplier_bill_id' => $data['supplier_bill_id'] ?? null,
                'supplier_return_reference' => $data['supplier_return_reference'] ?? null,
                'debit_note_date' => $date,
                'reason' => $data['reason'] ?? null,
                'description' => $data['description'] ?? null,
                'status' => PurchaseDebitNote::STATUS_DRAFT,
                'created_by' => $actor->id,
            ]);

            $this->assertReferences($note);
            $this->syncLines($note, $data['items'] ?? []);
            $this->assertEligibleTotal($note->fresh());

            if (! empty($data['applications']) && is_array($data['applications'])) {
                $this->syncDraftApplications($note->fresh(), $data['applications']);
            } elseif ($note->supplier_bill_id) {
                $this->syncDraftApplications($note->fresh(), [[
                    'supplier_bill_id' => $note->supplier_bill_id,
                    'amount' => $note->fresh()->total_amount,
                ]]);
            }

            $this->logger->log('created', "Created purchase debit note draft {$note->debit_note_number}", 'payables', $note);

            return $note->fresh()->load(['supplier', 'items', 'applications.bill']);
        });
    }

    public function deleteDraft(PurchaseDebitNote $note): void
    {
        DB::transaction(function () use ($note) {
            $note = PurchaseDebitNote::query()->whereKey($note->id)->lockForUpdate()->firstOrFail();
            if (! $note->isDraft()) {
                throw ValidationException::withMessages(['note' => 'Only draft debit notes can be deleted.']);
            }
            $number = $note->debit_note_number;
            $note->applications()->delete();
            $note->items()->delete();
            $note->delete();
            $this->logger->log('deleted', "Deleted debit note draft {$number}", 'payables');
        });
    }

    public function post(PurchaseDebitNote $note, User $actor): PurchaseDebitNote
    {
        return DB::transaction(function () use ($note, $actor) {
            $note = PurchaseDebitNote::query()->whereKey($note->id)->lockForUpdate()->firstOrFail();
            if (! $note->canBePosted()) {
                throw ValidationException::withMessages([
                    'note' => $note->isPosted() ? 'Debit note already posted.' : 'Debit note cannot be posted.',
                ]);
            }

            $this->assertOpenPeriod($note->debit_note_date->toDateString());
            $note->load(['items', 'applications']);
            if ($note->items->isEmpty() || ! Money::isPositive($note->total_amount)) {
                throw ValidationException::withMessages(['items' => 'Debit note needs positive lines.']);
            }

            $this->assertEligibleTotal($note);
            $this->assertApplicationsFit($note);

            $ap = $this->mappings->resolve(SystemAccountMapping::KEY_ACCOUNTS_PAYABLE);
            $inventory = $this->mappings->resolve(SystemAccountMapping::KEY_INVENTORY);
            $expense = $this->mappings->resolve(SystemAccountMapping::KEY_PURCHASE_EXPENSE);
            $taxRecv = $this->mappings->resolve(SystemAccountMapping::KEY_TAX_RECEIVABLE);

            $inventoryAmt = '0.00';
            $expenseAmt = '0.00';
            foreach ($note->items as $item) {
                if ($item->line_type === PurchaseDebitNoteItem::TYPE_INVENTORY) {
                    $inventoryAmt = Money::format(Money::add($inventoryAmt, $item->line_subtotal, Money::SCALE));
                } else {
                    $expenseAmt = Money::format(Money::add($expenseAmt, $item->line_subtotal, Money::SCALE));
                }
            }

            $lines = [
                ['account_id' => $ap->id, 'debit' => Money::format($note->total_amount), 'credit' => '0', 'memo' => 'AP '.$note->debit_note_number],
            ];
            if (Money::isPositive($inventoryAmt)) {
                $lines[] = ['account_id' => $inventory->id, 'debit' => '0', 'credit' => $inventoryAmt, 'memo' => 'Inventory '.$note->debit_note_number];
            }
            if (Money::isPositive($expenseAmt)) {
                $lines[] = ['account_id' => $expense->id, 'debit' => '0', 'credit' => $expenseAmt, 'memo' => 'Expense '.$note->debit_note_number];
            }
            if (Money::isPositive($note->tax_amount)) {
                $lines[] = ['account_id' => $taxRecv->id, 'debit' => '0', 'credit' => Money::format($note->tax_amount), 'memo' => 'Tax '.$note->debit_note_number];
            }

            $draft = $this->journals->createDraft([
                'entry_date' => $note->debit_note_date->toDateString(),
                'memo' => $note->description ?: 'Purchase debit note '.$note->debit_note_number,
                'source_type' => PurchaseDebitNote::class,
                'source_id' => $note->id,
                'lines' => $lines,
            ], $actor);
            $journal = $this->journals->post($draft, $actor);

            $allocated = Money::format($note->applications->sum('applied_amount'));
            $note->update([
                'status' => PurchaseDebitNote::STATUS_POSTED,
                'journal_entry_id' => $journal->id,
                'allocated_amount' => Money::round($allocated),
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            foreach ($note->applications as $app) {
                $this->payables->applyAllocationToBill((int) $app->supplier_bill_id);
            }

            $this->logger->log('posted', "Posted purchase debit note {$note->debit_note_number}", 'payables', $note);

            return $note->fresh()->load(['supplier', 'items', 'applications.bill', 'journalEntry']);
        });
    }

    /**
     * @param  list<array{supplier_bill_id:int, amount:mixed}>  $lines
     */
    public function apply(PurchaseDebitNote $note, array $lines, User $actor): PurchaseDebitNote
    {
        return DB::transaction(function () use ($note, $lines, $actor) {
            $note = PurchaseDebitNote::query()->whereKey($note->id)->lockForUpdate()->firstOrFail();
            if (! $note->isPosted()) {
                throw ValidationException::withMessages(['note' => 'Only posted debit notes can be applied.']);
            }

            $available = $note->unallocatedAmount();
            if (! Money::isPositive($available)) {
                throw ValidationException::withMessages(['applications' => 'No unallocated debit balance.']);
            }

            $totalNew = '0.00';
            $normalized = [];
            foreach ($lines as $index => $line) {
                $billId = (int) ($line['supplier_bill_id'] ?? 0);
                $amt = Money::format($line['amount'] ?? 0);
                if ($billId < 1 || ! Money::isPositive($amt)) {
                    throw ValidationException::withMessages(["applications.{$index}" => 'Invalid application line.']);
                }
                $bill = SupplierBill::query()->whereKey($billId)->lockForUpdate()->firstOrFail();
                if ((int) $bill->supplier_id !== (int) $note->supplier_id) {
                    throw ValidationException::withMessages(["applications.{$index}" => 'Bill supplier mismatch.']);
                }
                if (! $bill->canReceivePayment() && $bill->status !== SupplierBill::STATUS_PAID) {
                    if (! in_array($bill->status, [SupplierBill::STATUS_POSTED, SupplierBill::STATUS_PARTIALLY_PAID], true)) {
                        throw ValidationException::withMessages(["applications.{$index}" => 'Bill cannot receive debit adjustments.']);
                    }
                }
                if (Money::compare($amt, $bill->outstandingAmount()) > 0) {
                    throw ValidationException::withMessages(["applications.{$index}" => 'Exceeds bill outstanding.']);
                }
                $totalNew = Money::format(Money::add($totalNew, $amt, Money::SCALE));
                $normalized[] = ['bill' => $bill, 'amount' => $amt];
            }

            if (Money::compare($totalNew, $available) > 0) {
                throw ValidationException::withMessages([
                    'applications' => "Applications ({$totalNew}) exceed unallocated ({$available}).",
                ]);
            }

            foreach ($normalized as $row) {
                $existing = PurchaseDebitNoteApplication::query()
                    ->where('purchase_debit_note_id', $note->id)
                    ->where('supplier_bill_id', $row['bill']->id)
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    $existing->update([
                        'applied_amount' => Money::round(Money::add($existing->applied_amount, $row['amount'], Money::SCALE)),
                    ]);
                } else {
                    PurchaseDebitNoteApplication::query()->create([
                        'purchase_debit_note_id' => $note->id,
                        'supplier_bill_id' => $row['bill']->id,
                        'applied_amount' => Money::round($row['amount']),
                    ]);
                }
                $this->payables->applyAllocationToBill($row['bill']->id);
            }

            $note->update([
                'allocated_amount' => Money::round(Money::add($note->allocated_amount, $totalNew, Money::SCALE)),
            ]);

            $this->logger->log('applied', "Applied {$totalNew} from {$note->debit_note_number}", 'payables', $note, [
                'actor_id' => $actor->id,
            ]);

            return $note->fresh()->load(['applications.bill']);
        });
    }

    public function reverse(PurchaseDebitNote $note, User $actor, ?string $memo = null): PurchaseDebitNote
    {
        return DB::transaction(function () use ($note, $actor, $memo) {
            $note = PurchaseDebitNote::query()->whereKey($note->id)->lockForUpdate()->firstOrFail();
            if (! $note->canBeReversed()) {
                throw ValidationException::withMessages(['note' => 'Debit note cannot be reversed.']);
            }

            $billIds = $note->applications()->pluck('supplier_bill_id')->all();

            $mainJournal = JournalEntry::query()->whereKey($note->journal_entry_id)->lockForUpdate()->firstOrFail();
            $reversalJournal = $this->journals->reverse($mainJournal, $actor, $memo ?: 'Reversal of '.$note->debit_note_number);

            $reversal = PurchaseDebitNote::query()->create([
                'debit_note_number' => DocumentSequence::nextFormatted('purchase_debit_note', 'PDN'),
                'supplier_id' => $note->supplier_id,
                'supplier_bill_id' => $note->supplier_bill_id,
                'supplier_return_reference' => $note->supplier_return_reference,
                'debit_note_date' => $reversalJournal->entry_date->toDateString(),
                'reason' => $note->reason,
                'description' => $memo ?: 'Reversal of '.$note->debit_note_number,
                'subtotal' => $note->subtotal,
                'tax_amount' => $note->tax_amount,
                'discount_amount' => $note->discount_amount,
                'total_amount' => $note->total_amount,
                'allocated_amount' => 0,
                'status' => PurchaseDebitNote::STATUS_POSTED,
                'journal_entry_id' => $reversalJournal->id,
                'created_by' => $actor->id,
                'posted_by' => $actor->id,
                'posted_at' => now(),
                'reverses_id' => $note->id,
            ]);

            $note->applications()->delete();
            $note->update([
                'status' => PurchaseDebitNote::STATUS_REVERSED,
                'reversed_by_id' => $reversal->id,
                'allocated_amount' => 0,
            ]);

            foreach ($billIds as $billId) {
                $this->payables->applyAllocationToBill((int) $billId);
            }

            $this->logger->log('reversed', "Reversed debit note {$note->debit_note_number}", 'payables', $note, [
                'reversal_id' => $reversal->id,
            ]);

            return $reversal;
        });
    }

    private function syncLines(PurchaseDebitNote $note, array $items): void
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'At least one line is required.']);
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

            $billItemId = isset($row['supplier_bill_item_id']) ? (int) $row['supplier_bill_item_id'] : null;
            $lineType = $row['line_type'] ?? PurchaseDebitNoteItem::TYPE_EXPENSE;
            if ($billItemId) {
                $billItem = SupplierBillItem::query()->findOrFail($billItemId);
                $lineType = $row['line_type'] ?? $billItem->line_type;
                $this->assertBillItemAvailable($note, $billItem, (int) ($row['quantity'] ?? 0));
            }

            if (! in_array($lineType, [PurchaseDebitNoteItem::TYPE_INVENTORY, PurchaseDebitNoteItem::TYPE_EXPENSE], true)) {
                throw ValidationException::withMessages(['items' => 'Invalid line_type.']);
            }

            PurchaseDebitNoteItem::query()->create([
                'purchase_debit_note_id' => $note->id,
                'product_id' => $row['product_id'] ?? null,
                'supplier_bill_item_id' => $billItemId,
                'description' => $row['description'] ?? null,
                'quantity' => (int) ($row['quantity'] ?? 1),
                'unit_price' => Money::round($row['unit_price'] ?? 0, 4),
                'discount_percent' => Money::round($row['discount_percent'] ?? 0, Money::PERCENT_SCALE),
                'tax_percent' => Money::round($row['tax_percent'] ?? 0, Money::PERCENT_SCALE),
                'discount_amount' => $line['discount_amount'],
                'tax_amount' => $line['tax_amount'],
                'line_subtotal' => $line['line_subtotal'],
                'line_total' => $line['line_total'],
                'line_type' => $lineType,
            ]);
        }

        $note->update([
            'subtotal' => $totals['subtotal'],
            'tax_amount' => $totals['tax_amount'],
            'discount_amount' => $totals['discount_amount'],
            'total_amount' => $totals['total'],
        ]);
    }

    private function syncDraftApplications(PurchaseDebitNote $note, array $applications): void
    {
        $note->applications()->delete();
        $total = '0.00';
        foreach ($applications as $index => $row) {
            $billId = (int) ($row['supplier_bill_id'] ?? 0);
            $amt = Money::format($row['applied_amount'] ?? $row['amount'] ?? 0);
            if ($billId < 1 || ! Money::isPositive($amt)) {
                continue;
            }
            $bill = SupplierBill::query()->whereKey($billId)->lockForUpdate()->firstOrFail();
            if ((int) $bill->supplier_id !== (int) $note->supplier_id) {
                throw ValidationException::withMessages(["applications.{$index}" => 'Bill supplier mismatch.']);
            }
            if (Money::compare($amt, $bill->outstandingAmount()) > 0) {
                throw ValidationException::withMessages(["applications.{$index}" => 'Exceeds bill outstanding.']);
            }
            PurchaseDebitNoteApplication::query()->create([
                'purchase_debit_note_id' => $note->id,
                'supplier_bill_id' => $bill->id,
                'applied_amount' => Money::round($amt),
            ]);
            $total = Money::format(Money::add($total, $amt, Money::SCALE));
        }
        if (Money::compare($total, $note->total_amount) > 0) {
            throw ValidationException::withMessages(['applications' => 'Applications exceed debit note total.']);
        }
        $note->update(['allocated_amount' => Money::round($total)]);
    }

    private function assertReferences(PurchaseDebitNote $note): void
    {
        if ($note->supplier_bill_id) {
            $bill = SupplierBill::query()->findOrFail($note->supplier_bill_id);
            if ((int) $bill->supplier_id !== (int) $note->supplier_id) {
                throw ValidationException::withMessages(['supplier_bill_id' => 'Bill does not belong to this supplier.']);
            }
            if (in_array($bill->status, [SupplierBill::STATUS_DRAFT, SupplierBill::STATUS_CANCELLED, SupplierBill::STATUS_REVERSED], true)) {
                throw ValidationException::withMessages(['supplier_bill_id' => 'Bill is not open for debit notes.']);
            }
        }
    }

    private function assertEligibleTotal(PurchaseDebitNote $note): void
    {
        if (! $note->supplier_bill_id) {
            return;
        }
        $bill = SupplierBill::query()->whereKey($note->supplier_bill_id)->lockForUpdate()->firstOrFail();
        $remaining = $bill->outstandingAmount();
        if (Money::compare($note->total_amount, $remaining) > 0) {
            throw ValidationException::withMessages([
                'total_amount' => "Debit note ({$note->total_amount}) exceeds bill outstanding ({$remaining}).",
            ]);
        }
    }

    private function assertApplicationsFit(PurchaseDebitNote $note): void
    {
        $sum = Money::format($note->applications->sum('applied_amount'));
        if (Money::compare($sum, $note->total_amount) > 0) {
            throw ValidationException::withMessages(['applications' => 'Applications exceed debit note total.']);
        }
        foreach ($note->applications as $app) {
            $bill = SupplierBill::query()->whereKey($app->supplier_bill_id)->lockForUpdate()->firstOrFail();
            if ((int) $bill->supplier_id !== (int) $note->supplier_id) {
                throw ValidationException::withMessages(['applications' => 'Cross-supplier application rejected.']);
            }
            if (Money::compare($app->applied_amount, $bill->outstandingAmount()) > 0) {
                throw ValidationException::withMessages([
                    'applications' => "Application exceeds outstanding on {$bill->bill_number}.",
                ]);
            }
        }
    }

    private function assertBillItemAvailable(PurchaseDebitNote $note, SupplierBillItem $billItem, int $qty): void
    {
        if ($note->supplier_bill_id && (int) $billItem->supplier_bill_id !== (int) $note->supplier_bill_id) {
            throw ValidationException::withMessages(['items' => 'Bill item does not belong to linked bill.']);
        }
        $already = PurchaseDebitNoteItem::query()
            ->where('supplier_bill_item_id', $billItem->id)
            ->whereHas('debitNote', fn ($q) => $q
                ->whereIn('status', [PurchaseDebitNote::STATUS_DRAFT, PurchaseDebitNote::STATUS_POSTED])
                ->whereNull('reverses_id')
                ->when($note->id, fn ($q2) => $q2->where('purchase_debit_notes.id', '!=', $note->id)))
            ->sum('quantity');
        $eligible = (int) round((float) $billItem->quantity);
        if ($qty + (int) $already > $eligible) {
            throw ValidationException::withMessages([
                'items' => "Duplicate/excess debit quantity for bill item (eligible {$eligible}, already {$already}).",
            ]);
        }
    }

    private function assertOpenPeriod(string $date): void
    {
        $period = $this->periods->resolvePeriodForDate($date);
        if ($period->is_closed || $period->fiscalYear?->is_closed) {
            throw ValidationException::withMessages([
                'debit_note_date' => 'Cannot use a closed accounting period.',
            ]);
        }
    }
}
