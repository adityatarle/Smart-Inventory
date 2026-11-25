<?php

namespace App\Services\Accounting;

use App\Models\JournalEntry;
use App\Models\SalesCreditNote;
use App\Models\SalesCreditNoteApplication;
use App\Models\SalesCreditNoteItem;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Models\SystemAccountMapping;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\DocumentPricing;
use App\Support\DocumentSequence;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sales credit notes.
 * Post: Dr Sales Returns · Dr Tax Payable (tax) · Cr AR (once).
 * Applications update invoice amount_credited without a second AR journal.
 */
class SalesCreditNoteService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly JournalService $journals,
        private readonly SystemAccountMappingService $mappings,
        private readonly FiscalPeriodService $periods,
        private readonly AccountsReceivableService $receivables,
    ) {
    }

    public function createDraft(array $data, User $actor): SalesCreditNote
    {
        return DB::transaction(function () use ($data, $actor) {
            $date = $data['credit_note_date'] ?? now()->toDateString();
            $this->assertOpenPeriod($date);

            $note = SalesCreditNote::query()->create([
                'credit_note_number' => DocumentSequence::nextFormatted('sales_credit_note', 'SCN'),
                'customer_id' => (int) $data['customer_id'],
                'sales_invoice_id' => $data['sales_invoice_id'] ?? null,
                'sales_return_id' => $data['sales_return_id'] ?? null,
                'credit_note_date' => $date,
                'reason' => $data['reason'] ?? null,
                'description' => $data['description'] ?? null,
                'status' => SalesCreditNote::STATUS_DRAFT,
                'created_by' => $actor->id,
            ]);

            $this->assertReferences($note);
            $this->syncLines($note, $data['items'] ?? []);
            $this->assertEligibleTotal($note->fresh());

            if (! empty($data['applications']) && is_array($data['applications'])) {
                $this->syncDraftApplications($note->fresh(), $data['applications']);
            } elseif ($note->sales_invoice_id) {
                $this->syncDraftApplications($note->fresh(), [[
                    'sales_invoice_id' => $note->sales_invoice_id,
                    'amount' => $note->fresh()->total_amount,
                ]]);
            }

            $this->logger->log('created', "Created sales credit note draft {$note->credit_note_number}", 'receivables', $note);

            return $note->fresh()->load(['customer', 'items', 'applications.invoice', 'salesReturn']);
        });
    }

    public function deleteDraft(SalesCreditNote $note): void
    {
        DB::transaction(function () use ($note) {
            $note = SalesCreditNote::query()->whereKey($note->id)->lockForUpdate()->firstOrFail();
            if (! $note->isDraft()) {
                throw ValidationException::withMessages(['note' => 'Only draft credit notes can be deleted.']);
            }
            $number = $note->credit_note_number;
            $note->applications()->delete();
            $note->items()->delete();
            $note->delete();
            $this->logger->log('deleted', "Deleted credit note draft {$number}", 'receivables');
        });
    }

    public function post(SalesCreditNote $note, User $actor): SalesCreditNote
    {
        return DB::transaction(function () use ($note, $actor) {
            $note = SalesCreditNote::query()->whereKey($note->id)->lockForUpdate()->firstOrFail();
            if (! $note->canBePosted()) {
                throw ValidationException::withMessages([
                    'note' => $note->isPosted() ? 'Credit note already posted.' : 'Credit note cannot be posted.',
                ]);
            }

            $this->assertOpenPeriod($note->credit_note_date->toDateString());
            $note->load(['items', 'applications']);
            if ($note->items->isEmpty() || ! Money::isPositive($note->total_amount)) {
                throw ValidationException::withMessages(['items' => 'Credit note needs positive lines.']);
            }

            $this->assertEligibleTotal($note);
            $this->assertApplicationsFit($note);

            $returns = $this->mappings->resolve(SystemAccountMapping::KEY_SALES_RETURNS);
            $taxPayable = $this->mappings->resolve(SystemAccountMapping::KEY_TAX_PAYABLE);
            $ar = $this->mappings->resolve(SystemAccountMapping::KEY_ACCOUNTS_RECEIVABLE);

            $net = Money::format($note->subtotal);
            $tax = Money::format($note->tax_amount);
            $lines = [
                ['account_id' => $returns->id, 'debit' => $net, 'credit' => '0', 'memo' => $note->credit_note_number],
            ];
            if (Money::isPositive($tax)) {
                $lines[] = ['account_id' => $taxPayable->id, 'debit' => $tax, 'credit' => '0', 'memo' => 'Tax '.$note->credit_note_number];
            }
            $lines[] = ['account_id' => $ar->id, 'debit' => '0', 'credit' => Money::format($note->total_amount), 'memo' => 'AR '.$note->credit_note_number];

            $draft = $this->journals->createDraft([
                'entry_date' => $note->credit_note_date->toDateString(),
                'memo' => $note->description ?: 'Sales credit note '.$note->credit_note_number,
                'source_type' => SalesCreditNote::class,
                'source_id' => $note->id,
                'lines' => $lines,
            ], $actor);
            $journal = $this->journals->post($draft, $actor);

            $allocated = Money::format($note->applications->sum('applied_amount'));
            $note->update([
                'status' => SalesCreditNote::STATUS_POSTED,
                'journal_entry_id' => $journal->id,
                'allocated_amount' => Money::round($allocated),
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            foreach ($note->applications as $app) {
                $this->receivables->applyAllocationToInvoice((int) $app->sales_invoice_id);
            }

            if ($note->sales_return_id) {
                $return = SalesReturn::query()->whereKey($note->sales_return_id)->lockForUpdate()->first();
                if ($return && blank($return->credit_note_reference)) {
                    $return->update(['credit_note_reference' => $note->credit_note_number]);
                }
            }

            $this->logger->log('posted', "Posted sales credit note {$note->credit_note_number}", 'receivables', $note);

            return $note->fresh()->load(['customer', 'items', 'applications.invoice', 'journalEntry']);
        });
    }

    /**
     * Apply unallocated credit to invoices (no additional AR journal).
     *
     * @param  list<array{sales_invoice_id:int, amount:mixed}>  $lines
     */
    public function apply(SalesCreditNote $note, array $lines, User $actor): SalesCreditNote
    {
        return DB::transaction(function () use ($note, $lines, $actor) {
            $note = SalesCreditNote::query()->whereKey($note->id)->lockForUpdate()->firstOrFail();
            if (! $note->isPosted()) {
                throw ValidationException::withMessages(['note' => 'Only posted credit notes can be applied.']);
            }

            $available = $note->unallocatedAmount();
            if (! Money::isPositive($available)) {
                throw ValidationException::withMessages(['applications' => 'No unallocated credit balance.']);
            }

            $totalNew = '0.00';
            $normalized = [];
            foreach ($lines as $index => $line) {
                $invoiceId = (int) ($line['sales_invoice_id'] ?? 0);
                $amt = Money::format($line['amount'] ?? 0);
                if ($invoiceId < 1 || ! Money::isPositive($amt)) {
                    throw ValidationException::withMessages(["applications.{$index}" => 'Invalid application line.']);
                }
                $invoice = SalesInvoice::query()->whereKey($invoiceId)->lockForUpdate()->firstOrFail();
                if ((int) $invoice->customer_id !== (int) $note->customer_id) {
                    throw ValidationException::withMessages(["applications.{$index}" => 'Invoice customer mismatch.']);
                }
                if ($invoice->status === SalesInvoice::STATUS_CANCELLED) {
                    throw ValidationException::withMessages(["applications.{$index}" => 'Invoice is cancelled.']);
                }
                if (Money::compare($amt, $invoice->outstandingAmount()) > 0) {
                    throw ValidationException::withMessages(["applications.{$index}" => 'Exceeds invoice outstanding.']);
                }
                $totalNew = Money::format(Money::add($totalNew, $amt, Money::SCALE));
                $normalized[] = ['invoice' => $invoice, 'amount' => $amt];
            }

            if (Money::compare($totalNew, $available) > 0) {
                throw ValidationException::withMessages([
                    'applications' => "Applications ({$totalNew}) exceed unallocated ({$available}).",
                ]);
            }

            foreach ($normalized as $row) {
                $existing = SalesCreditNoteApplication::query()
                    ->where('sales_credit_note_id', $note->id)
                    ->where('sales_invoice_id', $row['invoice']->id)
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    $existing->update([
                        'applied_amount' => Money::round(Money::add($existing->applied_amount, $row['amount'], Money::SCALE)),
                    ]);
                } else {
                    SalesCreditNoteApplication::query()->create([
                        'sales_credit_note_id' => $note->id,
                        'sales_invoice_id' => $row['invoice']->id,
                        'applied_amount' => Money::round($row['amount']),
                    ]);
                }
                $this->receivables->applyAllocationToInvoice($row['invoice']->id);
            }

            $note->update([
                'allocated_amount' => Money::round(Money::add($note->allocated_amount, $totalNew, Money::SCALE)),
            ]);

            $this->logger->log('applied', "Applied {$totalNew} from {$note->credit_note_number}", 'receivables', $note, [
                'actor_id' => $actor->id,
            ]);

            return $note->fresh()->load(['applications.invoice']);
        });
    }

    public function reverse(SalesCreditNote $note, User $actor, ?string $memo = null): SalesCreditNote
    {
        return DB::transaction(function () use ($note, $actor, $memo) {
            $note = SalesCreditNote::query()->whereKey($note->id)->lockForUpdate()->firstOrFail();
            if (! $note->canBeReversed()) {
                throw ValidationException::withMessages(['note' => 'Credit note cannot be reversed.']);
            }

            $invoiceIds = $note->applications()->pluck('sales_invoice_id')->all();

            $mainJournal = JournalEntry::query()->whereKey($note->journal_entry_id)->lockForUpdate()->firstOrFail();
            $reversalJournal = $this->journals->reverse($mainJournal, $actor, $memo ?: 'Reversal of '.$note->credit_note_number);

            $reversal = SalesCreditNote::query()->create([
                'credit_note_number' => DocumentSequence::nextFormatted('sales_credit_note', 'SCN'),
                'customer_id' => $note->customer_id,
                'sales_invoice_id' => $note->sales_invoice_id,
                'sales_return_id' => $note->sales_return_id,
                'credit_note_date' => $reversalJournal->entry_date->toDateString(),
                'reason' => $note->reason,
                'description' => $memo ?: 'Reversal of '.$note->credit_note_number,
                'subtotal' => $note->subtotal,
                'tax_amount' => $note->tax_amount,
                'discount_amount' => $note->discount_amount,
                'total_amount' => $note->total_amount,
                'allocated_amount' => 0,
                'status' => SalesCreditNote::STATUS_POSTED,
                'journal_entry_id' => $reversalJournal->id,
                'created_by' => $actor->id,
                'posted_by' => $actor->id,
                'posted_at' => now(),
                'reverses_id' => $note->id,
            ]);

            $note->applications()->delete();
            $note->update([
                'status' => SalesCreditNote::STATUS_REVERSED,
                'reversed_by_id' => $reversal->id,
                'allocated_amount' => 0,
            ]);

            foreach ($invoiceIds as $invoiceId) {
                $this->receivables->applyAllocationToInvoice((int) $invoiceId);
            }

            $this->logger->log('reversed', "Reversed credit note {$note->credit_note_number}", 'receivables', $note, [
                'reversal_id' => $reversal->id,
            ]);

            return $reversal;
        });
    }

    private function syncLines(SalesCreditNote $note, array $items): void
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

            $returnItemId = isset($row['sales_return_item_id']) ? (int) $row['sales_return_item_id'] : null;
            if ($returnItemId) {
                $this->assertReturnItemAvailable($note, $returnItemId, (int) ($row['quantity'] ?? 0));
            }

            SalesCreditNoteItem::query()->create([
                'sales_credit_note_id' => $note->id,
                'product_id' => $row['product_id'] ?? null,
                'sales_invoice_item_id' => $row['sales_invoice_item_id'] ?? null,
                'sales_return_item_id' => $returnItemId,
                'description' => $row['description'] ?? null,
                'quantity' => (int) ($row['quantity'] ?? 1),
                'unit_price' => Money::round($row['unit_price'] ?? 0, 4),
                'discount_percent' => Money::round($row['discount_percent'] ?? 0, Money::PERCENT_SCALE),
                'tax_percent' => Money::round($row['tax_percent'] ?? 0, Money::PERCENT_SCALE),
                'discount_amount' => $line['discount_amount'],
                'tax_amount' => $line['tax_amount'],
                'line_subtotal' => $line['line_subtotal'],
                'line_total' => $line['line_total'],
            ]);
        }

        $note->update([
            'subtotal' => $totals['subtotal'],
            'tax_amount' => $totals['tax_amount'],
            'discount_amount' => $totals['discount_amount'],
            'total_amount' => $totals['total'],
        ]);
    }

    private function syncDraftApplications(SalesCreditNote $note, array $applications): void
    {
        $note->applications()->delete();
        $total = '0.00';
        foreach ($applications as $index => $row) {
            $invoiceId = (int) ($row['sales_invoice_id'] ?? 0);
            $amt = Money::format($row['applied_amount'] ?? $row['amount'] ?? 0);
            if ($invoiceId < 1 || ! Money::isPositive($amt)) {
                continue;
            }
            $invoice = SalesInvoice::query()->whereKey($invoiceId)->lockForUpdate()->firstOrFail();
            if ((int) $invoice->customer_id !== (int) $note->customer_id) {
                throw ValidationException::withMessages(["applications.{$index}" => 'Invoice customer mismatch.']);
            }
            if (Money::compare($amt, $invoice->outstandingAmount()) > 0) {
                throw ValidationException::withMessages(["applications.{$index}" => 'Exceeds invoice outstanding.']);
            }
            SalesCreditNoteApplication::query()->create([
                'sales_credit_note_id' => $note->id,
                'sales_invoice_id' => $invoice->id,
                'applied_amount' => Money::round($amt),
            ]);
            $total = Money::format(Money::add($total, $amt, Money::SCALE));
        }
        if (Money::compare($total, $note->total_amount) > 0) {
            throw ValidationException::withMessages(['applications' => 'Applications exceed credit note total.']);
        }
        $note->update(['allocated_amount' => Money::round($total)]);
    }

    private function assertReferences(SalesCreditNote $note): void
    {
        if ($note->sales_invoice_id) {
            $invoice = SalesInvoice::query()->findOrFail($note->sales_invoice_id);
            if ((int) $invoice->customer_id !== (int) $note->customer_id) {
                throw ValidationException::withMessages(['sales_invoice_id' => 'Invoice does not belong to this customer.']);
            }
            if ($invoice->status === SalesInvoice::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['sales_invoice_id' => 'Cannot credit a cancelled invoice.']);
            }
        }
        if ($note->sales_return_id) {
            $return = SalesReturn::query()->findOrFail($note->sales_return_id);
            if ((int) $return->customer_id !== (int) $note->customer_id) {
                throw ValidationException::withMessages(['sales_return_id' => 'Return does not belong to this customer.']);
            }
            if (! $return->isPosted()) {
                throw ValidationException::withMessages(['sales_return_id' => 'Only posted sales returns can be linked.']);
            }
        }
    }

    private function assertEligibleTotal(SalesCreditNote $note): void
    {
        if (! $note->sales_invoice_id) {
            return;
        }
        $invoice = SalesInvoice::query()->whereKey($note->sales_invoice_id)->lockForUpdate()->firstOrFail();
        $remaining = $invoice->outstandingAmount();
        // Other posted CNs already in amount_credited; this draft is not yet. Cap by remaining + zero for this note.
        if (Money::compare($note->total_amount, $remaining) > 0) {
            throw ValidationException::withMessages([
                'total_amount' => "Credit note ({$note->total_amount}) exceeds invoice outstanding ({$remaining}).",
            ]);
        }
    }

    private function assertApplicationsFit(SalesCreditNote $note): void
    {
        $sum = Money::format($note->applications->sum('applied_amount'));
        if (Money::compare($sum, $note->total_amount) > 0) {
            throw ValidationException::withMessages(['applications' => 'Applications exceed credit note total.']);
        }
        foreach ($note->applications as $app) {
            $invoice = SalesInvoice::query()->whereKey($app->sales_invoice_id)->lockForUpdate()->firstOrFail();
            if ((int) $invoice->customer_id !== (int) $note->customer_id) {
                throw ValidationException::withMessages(['applications' => 'Cross-customer application rejected.']);
            }
            if (Money::compare($app->applied_amount, $invoice->outstandingAmount()) > 0) {
                throw ValidationException::withMessages([
                    'applications' => "Application exceeds outstanding on {$invoice->invoice_number}.",
                ]);
            }
        }
    }

    private function assertReturnItemAvailable(SalesCreditNote $note, int $returnItemId, int $qty): void
    {
        $item = SalesReturnItem::query()->whereKey($returnItemId)->firstOrFail();
        if ($note->sales_return_id && (int) $item->sales_return_id !== (int) $note->sales_return_id) {
            throw ValidationException::withMessages(['items' => 'Return item does not belong to linked sales return.']);
        }
        $already = SalesCreditNoteItem::query()
            ->where('sales_return_item_id', $returnItemId)
            ->whereHas('creditNote', fn ($q) => $q
                ->whereIn('status', [SalesCreditNote::STATUS_DRAFT, SalesCreditNote::STATUS_POSTED])
                ->whereNull('reverses_id')
                ->when($note->id, fn ($q2) => $q2->where('sales_credit_notes.id', '!=', $note->id)))
            ->sum('quantity');
        $eligible = (int) $item->accepted_quantity;
        if ($qty + (int) $already > $eligible) {
            throw ValidationException::withMessages([
                'items' => "Duplicate/excess credit quantity for return item (eligible {$eligible}, already credited {$already}).",
            ]);
        }
    }

    private function assertOpenPeriod(string $date): void
    {
        $period = $this->periods->resolvePeriodForDate($date);
        if ($period->is_closed || $period->fiscalYear?->is_closed) {
            throw ValidationException::withMessages([
                'credit_note_date' => 'Cannot use a closed accounting period.',
            ]);
        }
    }
}
