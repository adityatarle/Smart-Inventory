<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounting\BankAccountService;
use App\Services\Accounting\BankTransactionService;
use App\Services\Accounting\BankTransferService;
use App\Services\Accounting\ChartOfAccountsService;
use App\Services\Accounting\FiscalPeriodService;
use App\Support\Money;
use Database\Seeders\AccountingFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase63BankCashTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private BankAccountService $bankAccounts;

    private BankTransactionService $transactions;

    private BankTransferService $transfers;

    private ChartOfAccount $cashGl;

    private ChartOfAccount $bankGl;

    private ChartOfAccount $incomeGl;

    private ChartOfAccount $expenseGl;

    private BankAccount $cashBook;

    private BankAccount $bankBook;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUserWithPermissions([
            'bank_accounts.view', 'bank_accounts.create', 'bank_accounts.update', 'bank_accounts.manage',
            'bank_transactions.view', 'bank_transactions.create', 'bank_transactions.update',
            'bank_transactions.post', 'bank_transactions.reverse',
            'bank_transfers.view', 'bank_transfers.create',
            'accounting.view', 'journals.view', 'journals.create', 'journals.post', 'journals.reverse',
            'accounts.view', 'accounts.create', 'accounts.manage',
            'fiscal_years.manage', 'general_ledger.view',
        ], 'bank-admin@example.com');

        Auth::login($this->admin);

        $this->seed(AccountingFoundationSeeder::class);

        app(FiscalPeriodService::class)->createFiscalYear([
            'name' => 'FY 2025-26',
            'starts_on' => '2025-04-01',
            'ends_on' => '2026-03-31',
        ], $this->admin);

        $this->bankAccounts = app(BankAccountService::class);
        $this->transactions = app(BankTransactionService::class);
        $this->transfers = app(BankTransferService::class);

        $this->cashGl = ChartOfAccount::query()->where('code', '1100')->firstOrFail();
        $this->bankGl = ChartOfAccount::query()->where('code', '1111')->firstOrFail();
        $this->incomeGl = ChartOfAccount::query()->where('code', '4510')->firstOrFail();
        $this->expenseGl = ChartOfAccount::query()->where('code', '6400')->firstOrFail();

        $this->cashBook = $this->bankAccounts->create([
            'name' => 'Petty Cash',
            'account_type' => BankAccount::TYPE_CASH,
            'chart_of_account_id' => $this->cashGl->id,
            'opening_balance' => '1000.00',
            'opening_balance_date' => '2025-04-01',
        ], $this->admin);

        $this->bankBook = $this->bankAccounts->create([
            'name' => 'HDFC Current',
            'account_type' => BankAccount::TYPE_BANK,
            'chart_of_account_id' => $this->bankGl->id,
            'bank_name' => 'HDFC',
            'account_number' => '123456789012',
            'opening_balance' => '5000.00',
            'opening_balance_date' => '2025-04-01',
        ], $this->admin);
    }

    public function test_reports_phpunit_database_driver(): void
    {
        $this->assertContains(DB::getDriverName(), ['sqlite', 'mysql']);
    }

    public function test_create_bank_and_cash_accounts_with_opening_journals(): void
    {
        $this->assertSame(BankAccount::TYPE_CASH, $this->cashBook->account_type);
        $this->assertSame(BankAccount::TYPE_BANK, $this->bankBook->account_type);
        $this->assertNotNull($this->cashBook->opening_journal_entry_id);
        $this->assertNotNull($this->bankBook->opening_journal_entry_id);
        $this->assertSame(JournalEntry::STATUS_POSTED, $this->cashBook->openingJournal->status);
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->cashBook), '1000.00'));
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->bankBook), '5000.00'));
        $this->assertTrue($this->bankAccounts->balancesReconcile($this->cashBook));
        $this->assertTrue($this->bankAccounts->balancesReconcile($this->bankBook));
        $this->assertSame('••••••••9012', $this->bankBook->maskedAccountNumber());
    }

    public function test_prevent_duplicate_gl_mapping(): void
    {
        $this->expectException(ValidationException::class);

        $this->bankAccounts->create([
            'name' => 'Duplicate',
            'account_type' => BankAccount::TYPE_BANK,
            'chart_of_account_id' => $this->bankGl->id,
            'opening_balance' => 0,
            'opening_balance_date' => '2025-04-01',
        ], $this->admin);
    }

    public function test_deposit_posts_balanced_journal_and_updates_balance(): void
    {
        $draft = $this->transactions->createDeposit([
            'bank_account_id' => $this->bankBook->id,
            'transaction_date' => '2025-05-10',
            'amount' => '250.50',
            'contra_account_id' => $this->incomeGl->id,
            'description' => 'Misc income',
        ], $this->admin);

        $posted = $this->transactions->post($draft, $this->admin);

        $this->assertSame(BankTransaction::STATUS_POSTED, $posted->status);
        $this->assertNotNull($posted->journal_entry_id);
        $this->assertTrue(Money::equal($posted->journalEntry->total_debit, $posted->journalEntry->total_credit));
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->bankBook->fresh()), '5250.50'));
        $this->assertTrue($this->bankAccounts->balancesReconcile($this->bankBook->fresh()));
    }

    public function test_withdrawal_and_insufficient_balance(): void
    {
        $draft = $this->transactions->createWithdrawal([
            'bank_account_id' => $this->cashBook->id,
            'transaction_date' => '2025-05-11',
            'amount' => '100.00',
            'contra_account_id' => $this->expenseGl->id,
        ], $this->admin);
        $this->transactions->post($draft, $this->admin);
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->cashBook->fresh()), '900.00'));

        $over = $this->transactions->createWithdrawal([
            'bank_account_id' => $this->cashBook->id,
            'transaction_date' => '2025-05-12',
            'amount' => '950.00',
            'contra_account_id' => $this->expenseGl->id,
        ], $this->admin);

        $this->expectException(ValidationException::class);
        $this->transactions->post($over, $this->admin);
    }

    public function test_bank_to_cash_and_cash_to_bank_transfers(): void
    {
        $result = $this->transfers->transfer([
            'from_bank_account_id' => $this->bankBook->id,
            'to_bank_account_id' => $this->cashBook->id,
            'transaction_date' => '2025-06-01',
            'amount' => '400.00',
            'description' => 'Bank to cash',
        ], $this->admin, true);

        $this->assertNotNull($result['journal']);
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->bankBook->fresh()), '4600.00'));
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->cashBook->fresh()), '1400.00'));
        $this->assertTrue($this->bankAccounts->balancesReconcile($this->bankBook->fresh()));
        $this->assertTrue($this->bankAccounts->balancesReconcile($this->cashBook->fresh()));

        $result2 = $this->transfers->transfer([
            'from_bank_account_id' => $this->cashBook->id,
            'to_bank_account_id' => $this->bankBook->id,
            'transaction_date' => '2025-06-02',
            'amount' => '150.00',
        ], $this->admin, true);

        $this->assertSame(BankTransaction::STATUS_POSTED, $result2['out']->status);
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->cashBook->fresh()), '1250.00'));
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->bankBook->fresh()), '4750.00'));
    }

    public function test_bank_to_bank_transfer(): void
    {
        $secondGl = app(ChartOfAccountsService::class)->createAccount([
            'account_group_id' => $this->bankGl->account_group_id,
            'code' => '1112',
            'name' => 'Secondary Bank GL',
            'parent_id' => ChartOfAccount::query()->where('code', '1110')->value('id'),
            'is_bank_or_cash' => true,
            'is_postable' => true,
        ]);

        $secondBank = $this->bankAccounts->create([
            'name' => 'ICICI',
            'account_type' => BankAccount::TYPE_BANK,
            'chart_of_account_id' => $secondGl->id,
            'opening_balance' => '0',
            'opening_balance_date' => '2025-04-01',
        ], $this->admin);

        $this->transfers->transfer([
            'from_bank_account_id' => $this->bankBook->id,
            'to_bank_account_id' => $secondBank->id,
            'transaction_date' => '2025-07-01',
            'amount' => '300.00',
        ], $this->admin, true);

        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->bankBook->fresh()), '4700.00'));
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($secondBank->fresh()), '300.00'));
        $this->assertTrue($this->bankAccounts->balancesReconcile($secondBank->fresh()));
    }

    public function test_transfer_insufficient_balance_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->transfers->transfer([
            'from_bank_account_id' => $this->cashBook->id,
            'to_bank_account_id' => $this->bankBook->id,
            'transaction_date' => '2025-07-15',
            'amount' => '5000.00',
        ], $this->admin, true);
    }

    public function test_closed_period_rejection(): void
    {
        $period = \App\Models\AccountingPeriod::query()
            ->whereDate('starts_on', '<=', '2025-05-15')
            ->whereDate('ends_on', '>=', '2025-05-15')
            ->firstOrFail();
        app(FiscalPeriodService::class)->closePeriod($period, $this->admin);

        $this->expectException(ValidationException::class);
        $this->transactions->createDeposit([
            'bank_account_id' => $this->bankBook->id,
            'transaction_date' => '2025-05-15',
            'amount' => '10.00',
            'contra_account_id' => $this->incomeGl->id,
        ], $this->admin);
    }

    public function test_duplicate_posting_and_immutability(): void
    {
        $draft = $this->transactions->createDeposit([
            'bank_account_id' => $this->bankBook->id,
            'transaction_date' => '2025-08-01',
            'amount' => '50.00',
            'contra_account_id' => $this->incomeGl->id,
        ], $this->admin);
        $posted = $this->transactions->post($draft, $this->admin);

        try {
            $this->transactions->post($posted->fresh(), $this->admin);
            $this->fail('Expected duplicate post to fail');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('transaction', $e->errors());
        }

        $this->expectException(ValidationException::class);
        $this->transactions->updateDraft($posted->fresh(), [
            'amount' => '60.00',
            'transaction_date' => '2025-08-01',
            'contra_account_id' => $this->incomeGl->id,
        ], $this->admin);
    }

    public function test_reversal_restores_balance(): void
    {
        $draft = $this->transactions->createDeposit([
            'bank_account_id' => $this->bankBook->id,
            'transaction_date' => '2025-08-10',
            'amount' => '75.00',
            'contra_account_id' => $this->incomeGl->id,
        ], $this->admin);
        $posted = $this->transactions->post($draft, $this->admin);
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->bankBook->fresh()), '5075.00'));

        $this->transactions->reverse($posted, $this->admin);
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->bankBook->fresh()), '5000.00'));
        $this->assertSame(BankTransaction::STATUS_REVERSED, $posted->fresh()->status);
        $this->assertTrue($this->bankAccounts->balancesReconcile($this->bankBook->fresh()));
    }

    public function test_transfer_reversal(): void
    {
        $result = $this->transfers->transfer([
            'from_bank_account_id' => $this->bankBook->id,
            'to_bank_account_id' => $this->cashBook->id,
            'transaction_date' => '2025-09-01',
            'amount' => '200.00',
        ], $this->admin, true);

        $this->transfers->reverseTransfer($result['group_id'], $this->admin);
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->bankBook->fresh()), '5000.00'));
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->cashBook->fresh()), '1000.00'));
    }

    public function test_unauthorized_post_forbidden(): void
    {
        $viewer = $this->makeUserWithPermissions([
            'bank_transactions.view',
        ], 'bank-viewer@example.com');

        $draft = $this->transactions->createDeposit([
            'bank_account_id' => $this->bankBook->id,
            'transaction_date' => '2025-09-10',
            'amount' => '10.00',
            'contra_account_id' => $this->incomeGl->id,
        ], $this->admin);

        $this->actingAs($viewer)
            ->post(route('accounting.banking.transactions.post', $draft))
            ->assertForbidden();
    }

    public function test_transaction_rolls_back_when_journal_fails(): void
    {
        $draft = $this->transactions->createDeposit([
            'bank_account_id' => $this->bankBook->id,
            'transaction_date' => '2025-10-01',
            'amount' => '20.00',
            'contra_account_id' => $this->incomeGl->id,
        ], $this->admin);

        // Force journal failure by closing the period after draft creation.
        $period = \App\Models\AccountingPeriod::query()
            ->whereDate('starts_on', '<=', '2025-10-01')
            ->whereDate('ends_on', '>=', '2025-10-01')
            ->firstOrFail();
        // Close without draft bank txn blocking — period close checks journal drafts, not bank drafts.
        // Create no journal drafts; close period.
        app(FiscalPeriodService::class)->closePeriod($period, $this->admin);

        try {
            $this->transactions->post($draft->fresh(), $this->admin);
            $this->fail('Expected post to fail on closed period');
        } catch (ValidationException $e) {
            $this->assertSame(BankTransaction::STATUS_DRAFT, $draft->fresh()->status);
            $this->assertNull($draft->fresh()->journal_entry_id);
            $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->bankBook->fresh()), '5000.00'));
        }
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function makeUserWithPermissions(array $permissionSlugs, string $email): User
    {
        $user = User::query()->create([
            'name' => 'Bank Tester',
            'email' => $email,
            'password' => 'password',
            'role' => 'staff',
            'is_active' => true,
        ]);

        $role = Role::query()->firstOrCreate(
            ['slug' => 'test_bank_'.md5($email)],
            ['name' => 'Test Bank', 'description' => 'Test', 'is_active' => true]
        );

        $ids = [];
        foreach ($permissionSlugs as $slug) {
            [$module] = explode('.', $slug, 2);
            $permission = Permission::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'module' => $module, 'description' => $slug]
            );
            $ids[] = $permission->id;
        }

        $role->permissions()->sync($ids);
        $user->roles()->sync([$role->id]);

        return $user->fresh(['roles.permissions']);
    }
}
