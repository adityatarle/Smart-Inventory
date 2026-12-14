<?php

namespace App\Services\Accounting;

use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BankStatement;
use App\Support\Money;

class BankReconciliationReportService
{
    public function __construct(private readonly BankReconciliationService $reconciliations)
    {
    }

    /**
     * @return array{draft_recons: int, completed_recons: int, open_statements: int, accounts: int}
     */
    public function dashboardStats(): array
    {
        return [
            'draft_recons' => BankReconciliation::query()->where('status', BankReconciliation::STATUS_DRAFT)->count(),
            'completed_recons' => BankReconciliation::query()->where('status', BankReconciliation::STATUS_COMPLETED)->count(),
            'open_statements' => BankStatement::query()
                ->where('import_status', BankStatement::IMPORT_CONFIRMED)
                ->whereIn('status', [BankStatement::STATUS_IMPORTED, BankStatement::STATUS_RECONCILING])
                ->count(),
            'accounts' => BankAccount::query()->where('is_active', true)->where('account_type', BankAccount::TYPE_BANK)->count(),
        ];
    }

    public function detail(BankReconciliation $recon): array
    {
        return $this->reconciliations->summary($recon);
    }

    public function formatMoney(mixed $amount): string
    {
        return Money::format($amount);
    }
}
