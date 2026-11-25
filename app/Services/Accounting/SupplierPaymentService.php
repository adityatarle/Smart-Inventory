<?php

namespace App\Services\Accounting;

use App\Models\BankAccount;
use App\Models\JournalEntry;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\SupplierPaymentAllocation;
use App\Models\SystemAccountMapping;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\DocumentSequence;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Supplier payments (AP).
 *
 * - On post: Dr AP (allocated) · Dr Supplier Advances (unallocated) · Cr Bank/Cash.
 * - Later allocate: Dr AP · Cr Supplier Advances.
 * - Unallocated = amount − allocated_amount (derived).
 */
class SupplierPaymentService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly JournalService $journals,
        private readonly SystemAccountMappingService $mappings,
        private readonly BankTransactionService $bankTransactions,
        private readonly FiscalPeriodService $periods,
        private readonly AccountsPayableService $payables,
    ) {
    }

    public function createDraft(array $data, User $actor): SupplierPayment
    {
        $amount = Money::format($data['amount'] ?? 0);
        if (! Money::isPositive($amount)) {
            throw ValidationException::withMessages(['amount' => 'Payment amount must be greater than zero.']);
        }

        $date = $data['payment_date'] ?? now()->toDateString();
        $this->assertOpenPeriod($date);

        return DB::transaction(function () use ($data, $actor, $amount, $date) {
            $supplier = Supplier::query()->findOrFail((int) $data['supplier_id']);
            $bank = BankAccount::query()->whereKey((int) $data['bank_account_id'])->lockForUpdate()->firstOrFail();
            if (! $bank->is_active) {
                throw ValidationException::withMessages(['bank_account_id' => 'Bank/cash account is inactive.']);
            }

            $payment = SupplierPayment::query()->create([
                'payment_number' => DocumentSequence::nextFormatted('supplier_payment', 'SP'),
                'supplier_id' => $supplier->id,
                'bank_account_id' => $bank->id,
                'payment_date' => $date,
                'amount' => Money::round($amount),
                'allocated_amount' => 0,
                'payment_method' => $data['payment_method'] ?? 'bank_transfer',
                'reference_number' => $data['reference_number'] ?? null,
                'description' => $data['description'] ?? null,
                'status' => SupplierPayment::STATUS_DRAFT,
                'created_by' => $actor->id,
            ]);

            if (! empty($data['allocations']) && is_array($data['allocations'])) {
                $this->syncDraftAllocations($payment, $data['allocations']);
            }

            $this->logger->log('created', "Created supplier payment draft {$payment->payment_number}", 'payables', $payment);

            return $payment->load(['supplier', 'bankAccount', 'allocations.bill']);
        });
    }

    public function deleteDraft(SupplierPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment = SupplierPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if (! $payment->isDraft()) {
                throw ValidationException::withMessages(['payment' => 'Only draft payments can be deleted.']);
            }
            $number = $payment->payment_number;
            $payment->allocations()->delete();
            $payment->delete();
            $this->logger->log('deleted', "Deleted supplier payment draft {$number}", 'payables');
        });
    }

    public function post(SupplierPayment $payment, User $actor): SupplierPayment
    {
        return DB::transaction(function () use ($payment, $actor) {
            $payment = SupplierPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if (! $payment->canBePosted()) {
                throw ValidationException::withMessages([
                    'payment' => $payment->isPosted() ? 'Payment already posted.' : 'Payment cannot be posted.',
                ]);
            }

            $this->assertOpenPeriod($payment->payment_date->toDateString());

            $bank = BankAccount::query()->whereKey($payment->bank_account_id)->lockForUpdate()->firstOrFail();
            $ap = $this->mappings->resolve(SystemAccountMapping::KEY_ACCOUNTS_PAYABLE);
            $advances = $this->mappings->resolve(SystemAccountMapping::KEY_SUPPLIER_ADVANCES);

            $allocations = $payment->allocations()->lockForUpdate()->get();
            $allocated = '0.00';
            foreach ($allocations as $alloc) {
                $bill = SupplierBill::query()->whereKey($alloc->supplier_bill_id)->lockForUpdate()->firstOrFail();
                $this->assertBillAllocatable($bill, $payment->supplier_id);
                if (Money::compare($alloc->allocated_amount, $bill->outstandingAmount()) > 0) {
                    throw ValidationException::withMessages([
                        'allocations' => "Allocation exceeds outstanding on bill {$bill->bill_number}.",
                    ]);
                }
                $allocated = Money::format(Money::add($allocated, $alloc->allocated_amount, Money::SCALE));
            }

            if (Money::compare($allocated, $payment->amount) > 0) {
                throw ValidationException::withMessages(['allocations' => 'Total allocations exceed payment amount.']);
            }

            $unallocated = Money::format(Money::sub($payment->amount, $allocated, Money::SCALE));
            $lines = [];
            if (Money::isPositive($allocated)) {
                $lines[] = ['account_id' => $ap->id, 'debit' => $allocated, 'credit' => '0', 'memo' => 'AP '.$payment->payment_number];
            }
            if (Money::isPositive($unallocated)) {
                $lines[] = ['account_id' => $advances->id, 'debit' => $unallocated, 'credit' => '0', 'memo' => 'Advance '.$payment->payment_number];
            }
            $lines[] = [
                'account_id' => (int) $bank->chart_of_account_id,
                'debit' => '0',
                'credit' => Money::format($payment->amount),
                'memo' => $payment->payment_number,
            ];

            $draft = $this->journals->createDraft([
                'entry_date' => $payment->payment_date->toDateString(),
                'memo' => $payment->description ?: 'Supplier payment '.$payment->payment_number,
                'source_type' => SupplierPayment::class,
                'source_id' => $payment->id,
                'lines' => $lines,
            ], $actor);
            $journal = $this->journals->post($draft, $actor);

            $payment->loadMissing('supplier');
            $bankTxn = $this->bankTransactions->recordExternalOutboundWithdrawal(
                $bank,
                $journal->load('lines'),
                Money::format($payment->amount),
                $payment->payment_date->toDateString(),
                $actor,
                [
                    'contra_account_id' => Money::isPositive($allocated) ? $ap->id : $advances->id,
                    'reference_number' => $payment->reference_number,
                    'description' => 'Supplier payment '.$payment->payment_number,
                    'counterparty_name' => $payment->supplier?->name,
                ]
            );

            $payment->update([
                'status' => SupplierPayment::STATUS_POSTED,
                'journal_entry_id' => $journal->id,
                'bank_transaction_id' => $bankTxn->id,
                'allocated_amount' => Money::round($allocated),
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            foreach ($allocations as $alloc) {
                $this->payables->applyAllocationToBill($alloc->supplier_bill_id);
            }

            $this->logger->log('posted', "Posted supplier payment {$payment->payment_number}", 'payables', $payment);

            return $payment->fresh()->load(['supplier', 'bankAccount', 'journalEntry', 'allocations.bill', 'bankTransaction']);
        });
    }

    /**
     * @param  list<array{supplier_bill_id:int, amount:mixed}>  $lines
     */
    public function allocate(SupplierPayment $payment, array $lines, User $actor): SupplierPayment
    {
        return DB::transaction(function () use ($payment, $lines, $actor) {
            $payment = SupplierPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if (! $payment->isPosted()) {
                throw ValidationException::withMessages(['payment' => 'Only posted payments can receive additional allocations.']);
            }

            $available = $payment->unallocatedAmount();
            if (! Money::isPositive($available)) {
                throw ValidationException::withMessages(['allocations' => 'Payment has no unallocated balance.']);
            }

            $ap = $this->mappings->resolve(SystemAccountMapping::KEY_ACCOUNTS_PAYABLE);
            $advances = $this->mappings->resolve(SystemAccountMapping::KEY_SUPPLIER_ADVANCES);

            $totalNew = '0.00';
            $normalized = [];
            foreach ($lines as $index => $line) {
                $billId = (int) ($line['supplier_bill_id'] ?? 0);
                $amt = Money::format($line['amount'] ?? 0);
                if ($billId < 1 || ! Money::isPositive($amt)) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}" => 'Each allocation needs bill and positive amount.',
                    ]);
                }
                $bill = SupplierBill::query()->whereKey($billId)->lockForUpdate()->firstOrFail();
                $this->assertBillAllocatable($bill, $payment->supplier_id);
                if (Money::compare($amt, $bill->outstandingAmount()) > 0) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}" => "Exceeds outstanding on {$bill->bill_number}.",
                    ]);
                }
                $totalNew = Money::format(Money::add($totalNew, $amt, Money::SCALE));
                $normalized[] = ['bill' => $bill, 'amount' => $amt];
            }

            if (Money::compare($totalNew, $available) > 0) {
                throw ValidationException::withMessages([
                    'allocations' => "Allocations ({$totalNew}) exceed unallocated ({$available}).",
                ]);
            }

            $date = now()->toDateString();
            $this->assertOpenPeriod($date);

            $draft = $this->journals->createDraft([
                'entry_date' => $date,
                'memo' => 'Allocate advance '.$payment->payment_number,
                'source_type' => SupplierPayment::class,
                'source_id' => $payment->id,
                'lines' => [
                    ['account_id' => $ap->id, 'debit' => $totalNew, 'credit' => '0', 'memo' => 'Apply advance '.$payment->payment_number],
                    ['account_id' => $advances->id, 'debit' => '0', 'credit' => $totalNew, 'memo' => 'Apply advance '.$payment->payment_number],
                ],
            ], $actor);
            $journal = $this->journals->post($draft, $actor);

            foreach ($normalized as $row) {
                $existing = SupplierPaymentAllocation::query()
                    ->where('supplier_payment_id', $payment->id)
                    ->where('supplier_bill_id', $row['bill']->id)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    $existing->update([
                        'allocated_amount' => Money::round(Money::add($existing->allocated_amount, $row['amount'], Money::SCALE)),
                        'allocation_journal_entry_id' => $journal->id,
                    ]);
                } else {
                    SupplierPaymentAllocation::query()->create([
                        'supplier_payment_id' => $payment->id,
                        'supplier_bill_id' => $row['bill']->id,
                        'allocated_amount' => Money::round($row['amount']),
                        'allocation_journal_entry_id' => $journal->id,
                    ]);
                }

                $this->payables->applyAllocationToBill($row['bill']->id);
            }

            $payment->update([
                'allocated_amount' => Money::round(Money::add($payment->allocated_amount, $totalNew, Money::SCALE)),
            ]);

            $this->logger->log('allocated', "Allocated {$totalNew} from {$payment->payment_number}", 'payables', $payment);

            return $payment->fresh()->load(['allocations.bill', 'journalEntry']);
        });
    }

    public function reverse(SupplierPayment $payment, User $actor, ?string $memo = null): SupplierPayment
    {
        return DB::transaction(function () use ($payment, $actor, $memo) {
            $payment = SupplierPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if (! $payment->canBeReversed()) {
                throw ValidationException::withMessages(['payment' => 'Payment cannot be reversed.']);
            }

            $billIds = $payment->allocations()->pluck('supplier_bill_id')->all();

            $allocJournalIds = $payment->allocations()
                ->whereNotNull('allocation_journal_entry_id')
                ->pluck('allocation_journal_entry_id')
                ->unique()
                ->all();

            foreach ($allocJournalIds as $journalId) {
                $je = JournalEntry::query()->whereKey($journalId)->lockForUpdate()->first();
                if ($je && $je->canBeReversed()) {
                    $this->journals->reverse($je, $actor, $memo ?: 'Reversal of advance allocation '.$payment->payment_number);
                }
            }

            $mainJournal = JournalEntry::query()->whereKey($payment->journal_entry_id)->lockForUpdate()->firstOrFail();
            $reversalJournal = $this->journals->reverse($mainJournal, $actor, $memo ?: 'Reversal of '.$payment->payment_number);

            if ($payment->bank_transaction_id) {
                $bankTxn = $payment->bankTransaction()->lockForUpdate()->first();
                if ($bankTxn && $bankTxn->canBeReversed()) {
                    $this->bankTransactions->markReversedFromExternalJournal(
                        $bankTxn,
                        $reversalJournal,
                        $actor,
                        $memo
                    );
                }
            }

            $reversal = SupplierPayment::query()->create([
                'payment_number' => DocumentSequence::nextFormatted('supplier_payment', 'SP'),
                'supplier_id' => $payment->supplier_id,
                'bank_account_id' => $payment->bank_account_id,
                'payment_date' => $reversalJournal->entry_date->toDateString(),
                'amount' => $payment->amount,
                'allocated_amount' => 0,
                'payment_method' => $payment->payment_method,
                'reference_number' => $payment->reference_number,
                'description' => $memo ?: 'Reversal of '.$payment->payment_number,
                'status' => SupplierPayment::STATUS_POSTED,
                'journal_entry_id' => $reversalJournal->id,
                'reverses_id' => $payment->id,
                'created_by' => $actor->id,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ]);

            $payment->allocations()->delete();
            $payment->update([
                'status' => SupplierPayment::STATUS_REVERSED,
                'reversed_by_id' => $reversal->id,
                'allocated_amount' => 0,
            ]);

            foreach ($billIds as $billId) {
                $this->payables->applyAllocationToBill((int) $billId);
            }

            $this->logger->log('reversed', "Reversed payment {$payment->payment_number}", 'payables', $payment, [
                'reversal_id' => $reversal->id,
            ]);

            return $reversal;
        });
    }

    /**
     * @param  list<array{supplier_bill_id:mixed, amount?:mixed, allocated_amount?:mixed}>  $allocations
     */
    private function syncDraftAllocations(SupplierPayment $payment, array $allocations): void
    {
        $total = '0.00';
        foreach ($allocations as $index => $row) {
            $billId = (int) ($row['supplier_bill_id'] ?? 0);
            $amt = Money::format($row['allocated_amount'] ?? $row['amount'] ?? 0);
            if ($billId < 1 || ! Money::isPositive($amt)) {
                throw ValidationException::withMessages(["allocations.{$index}" => 'Invalid allocation line.']);
            }

            $bill = SupplierBill::query()->whereKey($billId)->lockForUpdate()->firstOrFail();
            $this->assertBillAllocatable($bill, $payment->supplier_id);
            if (Money::compare($amt, $bill->outstandingAmount()) > 0) {
                throw ValidationException::withMessages([
                    "allocations.{$index}" => "Exceeds outstanding on {$bill->bill_number}.",
                ]);
            }

            SupplierPaymentAllocation::query()->create([
                'supplier_payment_id' => $payment->id,
                'supplier_bill_id' => $bill->id,
                'allocated_amount' => Money::round($amt),
            ]);
            $total = Money::format(Money::add($total, $amt, Money::SCALE));
        }

        if (Money::compare($total, $payment->amount) > 0) {
            throw ValidationException::withMessages(['allocations' => 'Allocations exceed payment amount.']);
        }

        $payment->update(['allocated_amount' => Money::round($total)]);
    }

    private function assertBillAllocatable(SupplierBill $bill, int $supplierId): void
    {
        if ((int) $bill->supplier_id !== $supplierId) {
            throw ValidationException::withMessages(['allocations' => 'Bill does not belong to this supplier.']);
        }
        if (! $bill->canReceivePayment() && $bill->status !== SupplierBill::STATUS_POSTED && $bill->status !== SupplierBill::STATUS_PARTIALLY_PAID) {
            // Draft allocations before payment post: bill must already be posted open.
            if (! in_array($bill->status, [SupplierBill::STATUS_POSTED, SupplierBill::STATUS_PARTIALLY_PAID], true)) {
                throw ValidationException::withMessages([
                    'allocations' => "Bill {$bill->bill_number} cannot receive payments (status {$bill->status}).",
                ]);
            }
        }
        if (in_array($bill->status, [SupplierBill::STATUS_CANCELLED, SupplierBill::STATUS_REVERSED, SupplierBill::STATUS_DRAFT], true)) {
            throw ValidationException::withMessages([
                'allocations' => "Bill {$bill->bill_number} cannot receive payments.",
            ]);
        }
    }

    private function assertOpenPeriod(string $date): void
    {
        $period = $this->periods->resolvePeriodForDate($date);
        if ($period->is_closed || $period->fiscalYear?->is_closed) {
            throw ValidationException::withMessages([
                'payment_date' => 'Cannot use a closed accounting period.',
            ]);
        }
    }
}
