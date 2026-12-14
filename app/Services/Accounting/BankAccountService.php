<?php

namespace App\Services\Accounting;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\SystemAccountMapping;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BankAccountService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly ChartOfAccountsService $accounts,
        private readonly SystemAccountMappingService $mappings,
        private readonly JournalService $journals,
        private readonly GeneralLedgerService $ledger,
    ) {
    }

    /**
     * Create bank/cash book linked to a postable CoA account.
     *
     * Opening-balance accounting (when opening_balance != 0):
     * - Positive: Debit bank/cash GL, Credit Opening Balance Equity (system mapping).
     * - Negative: Debit Opening Balance Equity, Credit bank/cash GL.
     * Opening journals are posted immediately and linked via opening_journal_entry_id.
     * Opening is NOT stored as a bank_transaction (avoids double-counting in book balance).
     */
    public function create(array $data, User $actor): BankAccount
    {
        $coa = ChartOfAccount::query()->findOrFail((int) $data['chart_of_account_id']);
        $this->assertValidGlAccount($coa);
        $this->assertGlNotMapped((int) $coa->id);

        $type = $data['account_type'];
        if (! in_array($type, [BankAccount::TYPE_BANK, BankAccount::TYPE_CASH], true)) {
            throw ValidationException::withMessages([
                'account_type' => 'Account type must be bank or cash.',
            ]);
        }

        $opening = Money::format($data['opening_balance'] ?? 0);
        $openingDate = $data['opening_balance_date'] ?? now()->toDateString();

        return DB::transaction(function () use ($data, $actor, $coa, $type, $opening, $openingDate) {
            $account = BankAccount::query()->create([
                'name' => $data['name'],
                'account_type' => $type,
                'chart_of_account_id' => $coa->id,
                'bank_name' => $data['bank_name'] ?? null,
                'branch_name' => $data['branch_name'] ?? null,
                'account_number' => $data['account_number'] ?? null,
                'ifsc' => $data['ifsc'] ?? null,
                'currency' => strtoupper((string) ($data['currency'] ?? 'INR')),
                'opening_balance' => Money::round($opening),
                'opening_balance_date' => $openingDate,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            if (! Money::isZero($opening)) {
                $journal = $this->postOpeningBalanceJournal($account, $opening, $openingDate, $actor);
                $account->update(['opening_journal_entry_id' => $journal->id]);
            }

            $this->logger->log('created', "Created {$type} account {$account->name}", 'banking', $account);

            return $account->fresh(['chartAccount', 'openingJournal']);
        });
    }

    public function update(BankAccount $account, array $data): BankAccount
    {
        return DB::transaction(function () use ($account, $data) {
            $account = BankAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();

            if (array_key_exists('chart_of_account_id', $data)
                && (int) $data['chart_of_account_id'] !== (int) $account->chart_of_account_id) {
                throw ValidationException::withMessages([
                    'chart_of_account_id' => 'Linked GL account cannot be changed after creation.',
                ]);
            }

            if (array_key_exists('opening_balance', $data)
                && ! Money::equal($data['opening_balance'], $account->opening_balance)) {
                throw ValidationException::withMessages([
                    'opening_balance' => 'Opening balance is immutable after account creation.',
                ]);
            }

            if (array_key_exists('is_active', $data) && ! $data['is_active'] && $account->is_active) {
                // deactivation always allowed; deletion is blocked separately
            }

            $account->fill([
                'name' => $data['name'] ?? $account->name,
                'bank_name' => array_key_exists('bank_name', $data) ? $data['bank_name'] : $account->bank_name,
                'branch_name' => array_key_exists('branch_name', $data) ? $data['branch_name'] : $account->branch_name,
                'account_number' => array_key_exists('account_number', $data)
                    ? ($data['account_number'] !== '' ? $data['account_number'] : null)
                    : $account->account_number,
                'ifsc' => array_key_exists('ifsc', $data) ? $data['ifsc'] : $account->ifsc,
                'currency' => isset($data['currency']) ? strtoupper((string) $data['currency']) : $account->currency,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $account->is_active,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $account->notes,
            ]);
            $account->save();

            $this->logger->log('updated', "Updated bank/cash account {$account->name}", 'banking', $account);

            return $account->refresh();
        });
    }

    public function deactivate(BankAccount $account): BankAccount
    {
        return $this->update($account, ['is_active' => false, 'name' => $account->name]);
    }

    public function assertCanDelete(BankAccount $account): void
    {
        if ($account->transactions()->exists()) {
            throw ValidationException::withMessages([
                'account' => 'Account has transactions. Deactivate it instead of deleting.',
            ]);
        }
        if ($account->opening_journal_entry_id) {
            throw ValidationException::withMessages([
                'account' => 'Account has an opening balance journal. Deactivate it instead of deleting.',
            ]);
        }
    }

    public function delete(BankAccount $account): void
    {
        DB::transaction(function () use ($account) {
            $account = BankAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            $this->assertCanDelete($account);
            $name = $account->name;
            $account->delete();
            $this->logger->log('deleted', "Deleted bank/cash account {$name}", 'banking');
        });
    }

    /**
     * Book balance: opening + posted inflows − posted outflows (excludes drafts/reversed).
     */
    public function calculateBalance(BankAccount $account): string
    {
        return $this->calculateBalanceAsOf($account, null);
    }

    /**
     * Book balance as of a date (inclusive). Null date = current balance.
     */
    public function calculateBalanceAsOf(BankAccount $account, ?string $asOfDate, bool $inclusive = true): string
    {
        // Posted originals only. Reversed docs are excluded by status; reversal legs
        // (reverses_id set) are excluded so the original drop-out is not double-applied.
        $query = BankTransaction::query()
            ->where('bank_account_id', $account->id)
            ->where('status', BankTransaction::STATUS_POSTED)
            ->whereNull('reverses_id');

        if ($asOfDate !== null) {
            if ($inclusive) {
                $query->whereDate('transaction_date', '<=', $asOfDate);
            } else {
                $query->whereDate('transaction_date', '<', $asOfDate);
            }
        }

        $posted = $query
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE 0 END), 0) as inflow, COALESCE(SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END), 0) as outflow")
            ->first();

        $balance = Money::add($account->opening_balance, $posted->inflow ?? 0, Money::SCALE);
        $balance = Money::sub($balance, $posted->outflow ?? 0, Money::SCALE);

        return Money::format($balance);
    }

    /**
     * GL balance for the linked CoA (asset nature: debit − credit from posted journals).
     */
    public function glBalance(BankAccount $account): string
    {
        $account->loadMissing('chartAccount');
        $coa = $account->chartAccount;
        $tb = $this->ledger->trialBalance();
        $row = $tb->firstWhere('id', $coa->id);

        return Money::format($row->balance ?? 0);
    }

    public function balancesReconcile(BankAccount $account): bool
    {
        return Money::equal($this->calculateBalance($account), $this->glBalance($account));
    }

    public function assertSufficientBalance(BankAccount $account, string $amount): void
    {
        $available = $this->calculateBalance($account);
        if (Money::compare($available, $amount) < 0) {
            throw ValidationException::withMessages([
                'amount' => "Insufficient balance in {$account->name}. Available: {$available}.",
            ]);
        }
    }

    private function postOpeningBalanceJournal(BankAccount $account, string $opening, string $date, User $actor): JournalEntry
    {
        $equity = $this->mappings->resolve(SystemAccountMapping::KEY_OPENING_BALANCE_EQUITY);
        $glId = (int) $account->chart_of_account_id;
        $abs = Money::isNegative($opening)
            ? Money::format(Money::mul($opening, '-1', Money::SCALE))
            : Money::format($opening);

        if (Money::isNegative($opening)) {
            $lines = [
                ['account_id' => $equity->id, 'debit' => $abs, 'credit' => '0'],
                ['account_id' => $glId, 'debit' => '0', 'credit' => $abs],
            ];
        } else {
            $lines = [
                ['account_id' => $glId, 'debit' => $abs, 'credit' => '0'],
                ['account_id' => $equity->id, 'debit' => '0', 'credit' => $abs],
            ];
        }

        $draft = $this->journals->createDraft([
            'entry_date' => $date,
            'memo' => 'Opening balance for '.$account->name,
            'source_type' => BankAccount::class,
            'source_id' => $account->id,
            'lines' => $lines,
        ], $actor);

        return $this->journals->post($draft, $actor);
    }

    private function assertValidGlAccount(ChartOfAccount $coa): void
    {
        $this->accounts->assertCanPostTo($coa);
        if (! $coa->is_bank_or_cash) {
            throw ValidationException::withMessages([
                'chart_of_account_id' => 'Linked GL account must be marked as bank or cash.',
            ]);
        }
    }

    private function assertGlNotMapped(int $chartOfAccountId, ?int $ignoreId = null): void
    {
        $q = BankAccount::query()->where('chart_of_account_id', $chartOfAccountId);
        if ($ignoreId) {
            $q->whereKeyNot($ignoreId);
        }
        if ($q->exists()) {
            throw ValidationException::withMessages([
                'chart_of_account_id' => 'This GL account is already linked to another bank/cash book.',
            ]);
        }
    }
}
