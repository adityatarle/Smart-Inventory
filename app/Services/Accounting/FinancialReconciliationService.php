<?php

namespace App\Services\Accounting;

use App\Models\BankAccount;
use App\Models\BankStatementLine;
use App\Models\ChartOfAccount;
use App\Models\CustomerReceipt;
use App\Models\JournalEntry;
use App\Models\SalesInvoice;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\SystemAccountMapping;
use App\Support\Money;

class FinancialReconciliationService
{
    public function __construct(
        private readonly GeneralLedgerService $ledger,
        private readonly TrialBalanceReportService $trialBalance,
        private readonly ReceivablesAgeingService $arAgeing,
        private readonly PayablesAgeingService $apAgeing,
        private readonly BankAccountService $bankAccounts,
        private readonly SystemAccountMappingService $mappings,
    ) {
    }

    /**
     * @return array{as_of: string, checks: list<array<string, mixed>>}
     */
    public function centre(?string $asOf = null): array
    {
        $asOf = $asOf ?: now()->toDateString();
        $checks = [];

        $checks[] = $this->arVsGl($asOf);
        $checks[] = $this->apVsGl($asOf);
        $checks[] = $this->bankVsGl($asOf, BankAccount::TYPE_BANK, 'Bank book vs GL');
        $checks[] = $this->bankVsGl($asOf, BankAccount::TYPE_CASH, 'Cash book vs GL');
        $checks[] = $this->trialBalanceCheck($asOf);
        $checks[] = $this->unclassifiedAccounts();
        $checks[] = $this->unpostedDocuments();
        $checks[] = $this->unreconciledStatementLines();
        $checks[] = $this->inventoryCheck($asOf);

        return [
            'as_of' => $asOf,
            'checks' => $checks,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function arVsGl(string $asOf): array
    {
        $ageing = $this->arAgeing->report($asOf);
        $subledger = Money::format($ageing['totals']['grand'] ?? 0);

        try {
            $coa = $this->mappings->resolve(SystemAccountMapping::KEY_ACCOUNTS_RECEIVABLE);
            $gl = $this->ledger->accountBalance((int) $coa->id, $asOf);
            $diff = Money::format(Money::sub($subledger, $gl, Money::SCALE));

            return [
                'key' => 'ar_vs_gl',
                'label' => 'AR subledger vs GL control',
                'status' => Money::isZero($diff) ? 'verified' : 'difference',
                'subledger' => $subledger,
                'gl' => $gl,
                'difference' => $diff,
                'note' => 'Subledger from AccountsReceivable / ageing outstanding; GL from mapped AR control account.',
            ];
        } catch (\Throwable $e) {
            return [
                'key' => 'ar_vs_gl',
                'label' => 'AR subledger vs GL control',
                'status' => 'not_supported',
                'subledger' => $subledger,
                'gl' => null,
                'difference' => null,
                'note' => 'AR control mapping is not configured.',
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function apVsGl(string $asOf): array
    {
        $ageing = $this->apAgeing->report($asOf);
        $subledger = Money::format($ageing['totals']['grand'] ?? 0);

        try {
            $coa = $this->mappings->resolve(SystemAccountMapping::KEY_ACCOUNTS_PAYABLE);
            $gl = $this->ledger->accountBalance((int) $coa->id, $asOf);
            $diff = Money::format(Money::sub($subledger, $gl, Money::SCALE));

            return [
                'key' => 'ap_vs_gl',
                'label' => 'AP subledger vs GL control',
                'status' => Money::isZero($diff) ? 'verified' : 'difference',
                'subledger' => $subledger,
                'gl' => $gl,
                'difference' => $diff,
                'note' => 'Subledger from AccountsPayable / ageing outstanding; GL from mapped AP control account.',
            ];
        } catch (\Throwable $e) {
            return [
                'key' => 'ap_vs_gl',
                'label' => 'AP subledger vs GL control',
                'status' => 'not_supported',
                'subledger' => $subledger,
                'gl' => null,
                'difference' => null,
                'note' => 'AP control mapping is not configured.',
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function bankVsGl(string $asOf, string $type, string $label): array
    {
        $accounts = BankAccount::query()
            ->where('is_active', true)
            ->where('account_type', $type)
            ->get();

        $book = '0.00';
        $gl = '0.00';
        foreach ($accounts as $account) {
            $book = Money::format(Money::add($book, $this->bankAccounts->calculateBalanceAsOf($account, $asOf), Money::SCALE));
            if ($account->chart_of_account_id) {
                $gl = Money::format(Money::add($gl, $this->ledger->accountBalance((int) $account->chart_of_account_id, $asOf), Money::SCALE));
            }
        }

        $diff = Money::format(Money::sub($book, $gl, Money::SCALE));

        return [
            'key' => $type.'_vs_gl',
            'label' => $label,
            'status' => Money::isZero($diff) ? 'verified' : 'difference',
            'subledger' => $book,
            'gl' => $gl,
            'difference' => $diff,
            'note' => 'Book balance from posted bank transactions; GL from linked CoA accounts.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function trialBalanceCheck(string $asOf): array
    {
        $tb = $this->trialBalance->report(null, $asOf);
        $diff = $tb['imbalance'];

        return [
            'key' => 'trial_balance',
            'label' => 'Trial Balance debit/credit',
            'status' => $tb['is_balanced'] ? 'verified' : 'difference',
            'subledger' => $tb['totals']['closing_debit'],
            'gl' => $tb['totals']['closing_credit'],
            'difference' => $diff,
            'note' => $tb['is_balanced']
                ? 'Closing debit equals closing credit.'
                : 'Imbalance is reported explicitly; figures are not adjusted.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function unclassifiedAccounts(): array
    {
        $valid = [
            ChartOfAccount::NATURE_ASSET,
            ChartOfAccount::NATURE_LIABILITY,
            ChartOfAccount::NATURE_EQUITY,
            ChartOfAccount::NATURE_INCOME,
            ChartOfAccount::NATURE_EXPENSE,
        ];

        $rows = ChartOfAccount::query()
            ->postable()
            ->whereNotIn('nature', $valid)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'nature']);

        return [
            'key' => 'unclassified',
            'label' => 'Unclassified accounts',
            'status' => $rows->isEmpty() ? 'verified' : 'difference',
            'subledger' => (string) $rows->count(),
            'gl' => null,
            'difference' => null,
            'items' => $rows,
            'note' => $rows->isEmpty()
                ? 'All postable accounts have a recognised nature.'
                : 'Accounts with unrecognised nature must be corrected in Chart of Accounts.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function unpostedDocuments(): array
    {
        $draftJournals = JournalEntry::query()->where('status', JournalEntry::STATUS_DRAFT)->count();
        $draftReceipts = CustomerReceipt::query()->where('status', CustomerReceipt::STATUS_DRAFT)->count();
        $draftPayments = SupplierPayment::query()->where('status', SupplierPayment::STATUS_DRAFT)->count();
        $draftBills = SupplierBill::query()->where('status', SupplierBill::STATUS_DRAFT)->count();
        $openInvoices = SalesInvoice::query()
            ->where('status', SalesInvoice::STATUS_SUBMITTED)
            ->count();

        $total = $draftJournals + $draftReceipts + $draftPayments + $draftBills;

        return [
            'key' => 'unposted',
            'label' => 'Unposted / incomplete financial documents',
            'status' => $total === 0 ? 'verified' : 'difference',
            'subledger' => (string) $total,
            'gl' => null,
            'difference' => null,
            'details' => [
                'draft_journals' => $draftJournals,
                'draft_receipts' => $draftReceipts,
                'draft_payments' => $draftPayments,
                'draft_bills' => $draftBills,
                'open_invoices_note' => $openInvoices.' sales invoices in draft/submitted (informational; not auto-posted).',
            ],
            'note' => 'Draft documents never affect financial reports until posted.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function unreconciledStatementLines(): array
    {
        $count = BankStatementLine::query()
            ->where('match_status', BankStatementLine::MATCH_UNMATCHED)
            ->count();

        return [
            'key' => 'unreconciled_bank',
            'label' => 'Unreconciled bank statement items',
            'status' => $count === 0 ? 'verified' : 'difference',
            'subledger' => (string) $count,
            'gl' => null,
            'difference' => null,
            'note' => 'Count of unmatched bank statement lines from Phase 6.7 reconciliation.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inventoryCheck(string $asOf): array
    {
        try {
            $coa = $this->mappings->resolve(SystemAccountMapping::KEY_INVENTORY);
            $gl = $this->ledger->accountBalance((int) $coa->id, $asOf);
        } catch (\Throwable $e) {
            return [
                'key' => 'inventory',
                'label' => 'Inventory valuation vs inventory GL',
                'status' => 'not_supported',
                'subledger' => null,
                'gl' => null,
                'difference' => null,
                'note' => 'Inventory control mapping is not configured.',
            ];
        }

        // Operational stock valuation is not a double-entry subledger; do not claim reconciliation.
        return [
            'key' => 'inventory',
            'label' => 'Inventory valuation vs inventory GL',
            'status' => 'not_supported',
            'subledger' => null,
            'gl' => $gl,
            'difference' => null,
            'note' => 'Inventory GL balance is available ('.$gl.'), but operational stock valuation is not claimed as a reconciled accounting subledger in Phase 6.8.',
        ];
    }
}
