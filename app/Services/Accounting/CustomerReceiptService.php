<?php

namespace App\Services\Accounting;

use App\Models\BankAccount;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\CustomerReceiptAllocation;
use App\Models\JournalEntry;
use App\Models\SalesInvoice;
use App\Models\SystemAccountMapping;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\DocumentSequence;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Accounts receivable receipts.
 *
 * Accounting (documented Phase 6.4 decision):
 * - On post: Dr Bank/Cash · Cr AR (allocated portion) · Cr Customer Advances (unallocated).
 * - Later allocate from advances: Dr Customer Advances · Cr AR (allocation journal).
 * - Unallocated balance is derived: receipt.amount − allocated_amount (no duplicate advance table).
 * - Invoice amount_paid / status always recalculated from posted allocations.
 * - Bank book updated via BankTransactionService::recordExternalInboundDeposit (same journal).
 */
class CustomerReceiptService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly JournalService $journals,
        private readonly SystemAccountMappingService $mappings,
        private readonly BankTransactionService $bankTransactions,
        private readonly FiscalPeriodService $periods,
        private readonly AccountsReceivableService $receivables,
    ) {
    }

    public function createDraft(array $data, User $actor): CustomerReceipt
    {
        $amount = Money::format($data['amount'] ?? 0);
        if (! Money::isPositive($amount)) {
            throw ValidationException::withMessages(['amount' => 'Receipt amount must be greater than zero.']);
        }

        $date = $data['receipt_date'] ?? now()->toDateString();
        $this->assertOpenPeriod($date);

        return DB::transaction(function () use ($data, $actor, $amount, $date) {
            $customer = Customer::query()->findOrFail((int) $data['customer_id']);
            $bank = BankAccount::query()->whereKey((int) $data['bank_account_id'])->lockForUpdate()->firstOrFail();
            if (! $bank->is_active) {
                throw ValidationException::withMessages(['bank_account_id' => 'Bank/cash account is inactive.']);
            }

            $receipt = CustomerReceipt::query()->create([
                'receipt_number' => DocumentSequence::nextFormatted('customer_receipt', 'CR'),
                'customer_id' => $customer->id,
                'bank_account_id' => $bank->id,
                'receipt_date' => $date,
                'amount' => Money::round($amount),
                'allocated_amount' => 0,
                'payment_method' => $data['payment_method'] ?? 'bank_transfer',
                'reference_number' => $data['reference_number'] ?? null,
                'description' => $data['description'] ?? null,
                'status' => CustomerReceipt::STATUS_DRAFT,
                'created_by' => $actor->id,
            ]);

            if (! empty($data['allocations']) && is_array($data['allocations'])) {
                $this->syncDraftAllocations($receipt, $data['allocations']);
            }

            $this->logger->log('created', "Created customer receipt draft {$receipt->receipt_number}", 'receivables', $receipt);

            return $receipt->load(['customer', 'bankAccount', 'allocations.invoice']);
        });
    }

    public function updateDraft(CustomerReceipt $receipt, array $data, User $actor): CustomerReceipt
    {
        return DB::transaction(function () use ($receipt, $data, $actor) {
            $receipt = CustomerReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if (! $receipt->isDraft()) {
                throw ValidationException::withMessages([
                    'receipt' => 'Posted receipts are immutable. Reverse or allocate advances instead.',
                ]);
            }

            $amount = Money::format($data['amount'] ?? $receipt->amount);
            if (! Money::isPositive($amount)) {
                throw ValidationException::withMessages(['amount' => 'Receipt amount must be greater than zero.']);
            }

            $date = $data['receipt_date'] ?? $receipt->receipt_date->toDateString();
            $this->assertOpenPeriod($date);

            if (isset($data['bank_account_id'])) {
                $bank = BankAccount::query()->whereKey((int) $data['bank_account_id'])->lockForUpdate()->firstOrFail();
                if (! $bank->is_active) {
                    throw ValidationException::withMessages(['bank_account_id' => 'Bank/cash account is inactive.']);
                }
            }

            $receipt->update([
                'customer_id' => $data['customer_id'] ?? $receipt->customer_id,
                'bank_account_id' => $data['bank_account_id'] ?? $receipt->bank_account_id,
                'receipt_date' => $date,
                'amount' => Money::round($amount),
                'payment_method' => $data['payment_method'] ?? $receipt->payment_method,
                'reference_number' => array_key_exists('reference_number', $data) ? $data['reference_number'] : $receipt->reference_number,
                'description' => array_key_exists('description', $data) ? $data['description'] : $receipt->description,
            ]);

            if (array_key_exists('allocations', $data)) {
                $receipt->allocations()->delete();
                $receipt->update(['allocated_amount' => 0]);
                if (! empty($data['allocations'])) {
                    $this->syncDraftAllocations($receipt->fresh(), $data['allocations']);
                }
            }

            $this->logger->log('updated', "Updated receipt draft {$receipt->receipt_number}", 'receivables', $receipt, [
                'actor_id' => $actor->id,
            ]);

            return $receipt->fresh()->load(['customer', 'bankAccount', 'allocations.invoice']);
        });
    }

    public function deleteDraft(CustomerReceipt $receipt): void
    {
        DB::transaction(function () use ($receipt) {
            $receipt = CustomerReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if (! $receipt->isDraft()) {
                throw ValidationException::withMessages(['receipt' => 'Only draft receipts can be deleted.']);
            }
            $number = $receipt->receipt_number;
            $receipt->allocations()->delete();
            $receipt->delete();
            $this->logger->log('deleted', "Deleted receipt draft {$number}", 'receivables');
        });
    }

    public function post(CustomerReceipt $receipt, User $actor): CustomerReceipt
    {
        return DB::transaction(function () use ($receipt, $actor) {
            $receipt = CustomerReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if (! $receipt->canBePosted()) {
                throw ValidationException::withMessages([
                    'receipt' => $receipt->isPosted() ? 'Receipt already posted.' : 'Receipt cannot be posted.',
                ]);
            }

            $this->assertOpenPeriod($receipt->receipt_date->toDateString());

            $bank = BankAccount::query()->whereKey($receipt->bank_account_id)->lockForUpdate()->firstOrFail();
            $ar = $this->mappings->resolve(SystemAccountMapping::KEY_ACCOUNTS_RECEIVABLE);
            $advances = $this->mappings->resolve(SystemAccountMapping::KEY_CUSTOMER_ADVANCES);

            $allocations = $receipt->allocations()->lockForUpdate()->get();
            $allocated = '0.00';
            foreach ($allocations as $alloc) {
                $invoice = SalesInvoice::query()->whereKey($alloc->sales_invoice_id)->lockForUpdate()->firstOrFail();
                $this->assertInvoiceAllocatable($invoice, $receipt->customer_id);
                $outstanding = $invoice->outstandingAmount();
                if (Money::compare($alloc->allocated_amount, $outstanding) > 0) {
                    throw ValidationException::withMessages([
                        'allocations' => "Allocation exceeds outstanding on invoice {$invoice->invoice_number}.",
                    ]);
                }
                $allocated = Money::format(Money::add($allocated, $alloc->allocated_amount, Money::SCALE));
            }

            if (Money::compare($allocated, $receipt->amount) > 0) {
                throw ValidationException::withMessages([
                    'allocations' => 'Total allocations exceed receipt amount.',
                ]);
            }

            $unallocated = Money::format(Money::sub($receipt->amount, $allocated, Money::SCALE));
            $lines = [
                ['account_id' => (int) $bank->chart_of_account_id, 'debit' => Money::format($receipt->amount), 'credit' => '0', 'memo' => $receipt->receipt_number],
            ];
            if (Money::isPositive($allocated)) {
                $lines[] = ['account_id' => $ar->id, 'debit' => '0', 'credit' => $allocated, 'memo' => 'AR '.$receipt->receipt_number];
            }
            if (Money::isPositive($unallocated)) {
                $lines[] = ['account_id' => $advances->id, 'debit' => '0', 'credit' => $unallocated, 'memo' => 'Advance '.$receipt->receipt_number];
            }
            if (count($lines) < 2) {
                throw ValidationException::withMessages(['amount' => 'Receipt journal requires at least two lines.']);
            }

            $draft = $this->journals->createDraft([
                'entry_date' => $receipt->receipt_date->toDateString(),
                'memo' => $receipt->description ?: 'Customer receipt '.$receipt->receipt_number,
                'source_type' => CustomerReceipt::class,
                'source_id' => $receipt->id,
                'lines' => $lines,
            ], $actor);
            $journal = $this->journals->post($draft, $actor);

            $receipt->loadMissing('customer');
            $bankTxn = $this->bankTransactions->recordExternalInboundDeposit(
                $bank,
                $journal->load('lines'),
                Money::format($receipt->amount),
                $receipt->receipt_date->toDateString(),
                $actor,
                [
                    'contra_account_id' => Money::isPositive($allocated) ? $ar->id : $advances->id,
                    'reference_number' => $receipt->reference_number,
                    'description' => 'Customer receipt '.$receipt->receipt_number,
                    'counterparty_name' => $receipt->customer?->name,
                ]
            );

            $receipt->update([
                'status' => CustomerReceipt::STATUS_POSTED,
                'journal_entry_id' => $journal->id,
                'bank_transaction_id' => $bankTxn->id,
                'allocated_amount' => Money::round($allocated),
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            foreach ($allocations as $alloc) {
                $this->receivables->applyAllocationToInvoice($alloc->sales_invoice_id);
            }

            $this->logger->log('posted', "Posted customer receipt {$receipt->receipt_number}", 'receivables', $receipt);

            return $receipt->fresh()->load(['customer', 'bankAccount', 'journalEntry', 'allocations.invoice', 'bankTransaction']);
        });
    }

    /**
     * Allocate unallocated (advance) portion of a posted receipt to invoices.
     *
     * @param  list<array{sales_invoice_id:int, amount:string|float|int}>  $lines
     */
    public function allocate(CustomerReceipt $receipt, array $lines, User $actor): CustomerReceipt
    {
        return DB::transaction(function () use ($receipt, $lines, $actor) {
            $receipt = CustomerReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if (! $receipt->isPosted()) {
                throw ValidationException::withMessages(['receipt' => 'Only posted receipts can receive additional allocations.']);
            }

            $available = $receipt->unallocatedAmount();
            if (! Money::isPositive($available)) {
                throw ValidationException::withMessages(['allocations' => 'Receipt has no unallocated balance.']);
            }

            $ar = $this->mappings->resolve(SystemAccountMapping::KEY_ACCOUNTS_RECEIVABLE);
            $advances = $this->mappings->resolve(SystemAccountMapping::KEY_CUSTOMER_ADVANCES);

            $totalNew = '0.00';
            $normalized = [];
            foreach ($lines as $index => $line) {
                $invoiceId = (int) ($line['sales_invoice_id'] ?? 0);
                $amt = Money::format($line['amount'] ?? 0);
                if ($invoiceId < 1 || ! Money::isPositive($amt)) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}" => 'Each allocation needs invoice and positive amount.',
                    ]);
                }
                $invoice = SalesInvoice::query()->whereKey($invoiceId)->lockForUpdate()->firstOrFail();
                $this->assertInvoiceAllocatable($invoice, $receipt->customer_id);
                if (Money::compare($amt, $invoice->outstandingAmount()) > 0) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}" => "Exceeds outstanding on {$invoice->invoice_number}.",
                    ]);
                }
                $totalNew = Money::format(Money::add($totalNew, $amt, Money::SCALE));
                $normalized[] = ['invoice' => $invoice, 'amount' => $amt];
            }

            if (Money::compare($totalNew, $available) > 0) {
                throw ValidationException::withMessages([
                    'allocations' => "Allocations ({$totalNew}) exceed unallocated ({$available}).",
                ]);
            }

            $date = now()->toDateString();
            $this->assertOpenPeriod($date);

            $journalLines = [
                ['account_id' => $advances->id, 'debit' => $totalNew, 'credit' => '0', 'memo' => 'Apply advance '.$receipt->receipt_number],
                ['account_id' => $ar->id, 'debit' => '0', 'credit' => $totalNew, 'memo' => 'Apply advance '.$receipt->receipt_number],
            ];
            $draft = $this->journals->createDraft([
                'entry_date' => $date,
                'memo' => 'Allocate advance '.$receipt->receipt_number,
                'source_type' => CustomerReceipt::class,
                'source_id' => $receipt->id,
                'lines' => $journalLines,
            ], $actor);
            $journal = $this->journals->post($draft, $actor);

            foreach ($normalized as $row) {
                $existing = CustomerReceiptAllocation::query()
                    ->where('customer_receipt_id', $receipt->id)
                    ->where('sales_invoice_id', $row['invoice']->id)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    $existing->update([
                        'allocated_amount' => Money::round(Money::add($existing->allocated_amount, $row['amount'], Money::SCALE)),
                        'allocation_journal_entry_id' => $journal->id,
                    ]);
                } else {
                    CustomerReceiptAllocation::query()->create([
                        'customer_receipt_id' => $receipt->id,
                        'sales_invoice_id' => $row['invoice']->id,
                        'allocated_amount' => Money::round($row['amount']),
                        'allocation_journal_entry_id' => $journal->id,
                    ]);
                }

                $this->receivables->applyAllocationToInvoice($row['invoice']->id);
            }

            $newAllocated = Money::format(Money::add($receipt->allocated_amount, $totalNew, Money::SCALE));
            $receipt->update(['allocated_amount' => Money::round($newAllocated)]);

            $this->logger->log('allocated', "Allocated {$totalNew} from {$receipt->receipt_number}", 'receivables', $receipt);

            return $receipt->fresh()->load(['allocations.invoice', 'journalEntry']);
        });
    }

    public function reverse(CustomerReceipt $receipt, User $actor, ?string $memo = null): CustomerReceipt
    {
        return DB::transaction(function () use ($receipt, $actor, $memo) {
            $receipt = CustomerReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if (! $receipt->canBeReversed()) {
                throw ValidationException::withMessages([
                    'receipt' => $receipt->reversed_by_id ? 'Receipt already reversed.' : 'Only posted receipts can be reversed.',
                ]);
            }

            $invoiceIds = $receipt->allocations()->pluck('sales_invoice_id')->all();

            // Reverse later allocation journals first (unique journals).
            $allocJournalIds = $receipt->allocations()
                ->whereNotNull('allocation_journal_entry_id')
                ->pluck('allocation_journal_entry_id')
                ->unique()
                ->all();

            foreach ($allocJournalIds as $journalId) {
                $je = JournalEntry::query()->whereKey($journalId)->lockForUpdate()->first();
                if ($je && $je->canBeReversed()) {
                    $this->journals->reverse($je, $actor, $memo ?: 'Reversal of advance allocation '.$receipt->receipt_number);
                }
            }

            $mainJournal = JournalEntry::query()->whereKey($receipt->journal_entry_id)->lockForUpdate()->firstOrFail();
            $reversalJournal = $this->journals->reverse($mainJournal, $actor, $memo ?: 'Reversal of '.$receipt->receipt_number);

            if ($receipt->bank_transaction_id) {
                $bankTxn = $receipt->bankTransaction()->lockForUpdate()->first();
                if ($bankTxn && $bankTxn->canBeReversed()) {
                    $this->bankTransactions->markReversedFromExternalJournal(
                        $bankTxn,
                        $reversalJournal,
                        $actor,
                        $memo
                    );
                }
            }

            $reversal = CustomerReceipt::query()->create([
                'receipt_number' => DocumentSequence::nextFormatted('customer_receipt', 'CR'),
                'customer_id' => $receipt->customer_id,
                'bank_account_id' => $receipt->bank_account_id,
                'bank_transaction_id' => null,
                'receipt_date' => $reversalJournal->entry_date->toDateString(),
                'amount' => $receipt->amount,
                'allocated_amount' => 0,
                'payment_method' => $receipt->payment_method,
                'reference_number' => $receipt->reference_number,
                'description' => $memo ?: 'Reversal of '.$receipt->receipt_number,
                'status' => CustomerReceipt::STATUS_POSTED,
                'journal_entry_id' => $reversalJournal->id,
                'reverses_id' => $receipt->id,
                'created_by' => $actor->id,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            // Remove allocation rows effect by deleting them after invoice refresh
            $receipt->allocations()->delete();
            $receipt->update([
                'status' => CustomerReceipt::STATUS_REVERSED,
                'reversed_by_id' => $reversal->id,
                'allocated_amount' => 0,
            ]);

            foreach ($invoiceIds as $invoiceId) {
                $this->receivables->applyAllocationToInvoice((int) $invoiceId);
            }

            $this->logger->log('reversed', "Reversed receipt {$receipt->receipt_number}", 'receivables', $receipt, [
                'reversal_id' => $reversal->id,
            ]);

            return $reversal;
        });
    }

    /**
     * @param  list<array{sales_invoice_id:int|string, amount?:mixed, allocated_amount?:mixed}>  $allocations
     */
    private function syncDraftAllocations(CustomerReceipt $receipt, array $allocations): void
    {
        $total = '0.00';
        foreach ($allocations as $index => $row) {
            $invoiceId = (int) ($row['sales_invoice_id'] ?? 0);
            $amt = Money::format($row['allocated_amount'] ?? $row['amount'] ?? 0);
            if ($invoiceId < 1 || ! Money::isPositive($amt)) {
                throw ValidationException::withMessages([
                    "allocations.{$index}" => 'Invalid allocation line.',
                ]);
            }

            $invoice = SalesInvoice::query()->whereKey($invoiceId)->lockForUpdate()->firstOrFail();
            $this->assertInvoiceAllocatable($invoice, $receipt->customer_id);
            if (Money::compare($amt, $invoice->outstandingAmount()) > 0) {
                throw ValidationException::withMessages([
                    "allocations.{$index}" => "Exceeds outstanding on {$invoice->invoice_number}.",
                ]);
            }

            CustomerReceiptAllocation::query()->create([
                'customer_receipt_id' => $receipt->id,
                'sales_invoice_id' => $invoice->id,
                'allocated_amount' => Money::round($amt),
            ]);
            $total = Money::format(Money::add($total, $amt, Money::SCALE));
        }

        if (Money::compare($total, $receipt->amount) > 0) {
            throw ValidationException::withMessages([
                'allocations' => 'Allocations exceed receipt amount.',
            ]);
        }

        $receipt->update(['allocated_amount' => Money::round($total)]);
    }

    private function assertInvoiceAllocatable(SalesInvoice $invoice, int $customerId): void
    {
        if ((int) $invoice->customer_id !== $customerId) {
            throw ValidationException::withMessages([
                'allocations' => 'Invoice does not belong to this customer.',
            ]);
        }
        if ($invoice->status === SalesInvoice::STATUS_CANCELLED) {
            throw ValidationException::withMessages([
                'allocations' => "Invoice {$invoice->invoice_number} is cancelled.",
            ]);
        }
    }

    private function assertOpenPeriod(string $date): void
    {
        $period = $this->periods->resolvePeriodForDate($date);
        if ($period->is_closed || $period->fiscalYear?->is_closed) {
            throw ValidationException::withMessages([
                'receipt_date' => 'Cannot use a closed accounting period.',
            ]);
        }
    }
}
