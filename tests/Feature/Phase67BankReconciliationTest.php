<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\ChartOfAccount;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounting\BankAccountService;
use App\Services\Accounting\BankReconciliationService;
use App\Services\Accounting\BankStatementImportService;
use App\Services\Accounting\BankStatementMatchingService;
use App\Services\Accounting\BankTransactionService;
use App\Services\Accounting\FiscalPeriodService;
use App\Support\Money;
use Database\Seeders\AccountingFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase67BankReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private BankAccount $bank;

    private BankAccountService $bankAccounts;

    private BankTransactionService $txns;

    private BankStatementImportService $imports;

    private BankReconciliationService $recons;

    private BankStatementMatchingService $matching;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUserWithPermissions([
            'bank_statements.view', 'bank_statements.import', 'bank_statements.manage',
            'bank_reconciliation.view', 'bank_reconciliation.create', 'bank_reconciliation.match',
            'bank_reconciliation.complete', 'bank_reconciliation.reverse',
            'bank_accounts.view', 'bank_accounts.create', 'bank_accounts.manage',
            'bank_transactions.view', 'bank_transactions.create', 'bank_transactions.post', 'bank_transactions.reverse',
            'accounting.view', 'journals.view', 'journals.create', 'journals.post', 'journals.reverse',
            'accounts.view', 'accounts.create', 'accounts.manage', 'fiscal_years.manage', 'general_ledger.view',
        ], 'recon-admin@example.com');

        Auth::login($this->admin);
        $this->seed(AccountingFoundationSeeder::class);

        app(FiscalPeriodService::class)->createFiscalYear([
            'name' => 'FY 2025-27',
            'starts_on' => '2025-04-01',
            'ends_on' => '2027-03-31',
        ], $this->admin);

        $this->bankAccounts = app(BankAccountService::class);
        $this->txns = app(BankTransactionService::class);
        $this->imports = app(BankStatementImportService::class);
        $this->recons = app(BankReconciliationService::class);
        $this->matching = app(BankStatementMatchingService::class);

        $gl = ChartOfAccount::query()->where('code', '1111')->firstOrFail();
        $this->bank = $this->bankAccounts->create([
            'name' => 'Recon Bank',
            'account_type' => BankAccount::TYPE_BANK,
            'chart_of_account_id' => $gl->id,
            'opening_balance' => '1000.00',
            'opening_balance_date' => '2025-04-01',
        ], $this->admin);
    }

    public function test_reports_phpunit_database_driver(): void
    {
        $this->assertContains(DB::getDriverName(), ['sqlite', 'mysql']);
    }

    public function test_valid_csv_import_and_duplicate_rejection(): void
    {
        $stmt = $this->importSimpleStatement('STMT-1', [
            ['2025-05-02', 'Customer receipt', 'REF-1', '0', '250.00', '1250.00', 'EXT-1'],
            ['2025-05-03', 'Supplier payment', 'REF-2', '100.00', '0', '1150.00', 'EXT-2'],
        ], '1000.00', '1150.00');

        $this->assertSame(BankStatement::STATUS_IMPORTED, $stmt->status);
        $this->assertCount(2, $stmt->lines);
        $this->assertSame(0, DB::table('journal_entries')->where('memo', 'like', '%STMT-1%')->count());

        $this->expectException(ValidationException::class);
        $this->importSimpleStatement('STMT-1', [
            ['2025-05-02', 'Dup', 'X', '0', '10.00', '1010.00', 'EXT-9'],
        ], '1000.00', '1010.00');
    }

    public function test_invalid_csv_both_debit_and_credit_rejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->importSimpleStatement('STMT-BAD', [
            ['2025-05-02', 'Bad', 'R', '10.00', '10.00', '1000.00', 'E1'],
        ], '1000.00', '1000.00');
    }

    public function test_closing_balance_mismatch_rejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->importSimpleStatement('STMT-CL', [
            ['2025-05-02', 'In', 'R', '0', '50.00', '1050.00', 'E1'],
        ], '1000.00', '1100.00');
    }

    public function test_auto_and_manual_match_with_cross_bank_rejection(): void
    {
        $income = ChartOfAccount::query()->where('code', '4510')->firstOrFail();
        $expense = ChartOfAccount::query()->where('code', '7100')->firstOrFail();

        $dep = $this->txns->post($this->txns->createDeposit([
            'bank_account_id' => $this->bank->id,
            'transaction_date' => '2025-05-02',
            'amount' => '250.00',
            'contra_account_id' => $income->id,
            'reference_number' => 'REF-1',
            'description' => 'Customer receipt',
        ], $this->admin), $this->admin);

        $wd = $this->txns->post($this->txns->createWithdrawal([
            'bank_account_id' => $this->bank->id,
            'transaction_date' => '2025-05-03',
            'amount' => '100.00',
            'contra_account_id' => $expense->id,
            'reference_number' => 'REF-2',
            'description' => 'Supplier payment',
        ], $this->admin), $this->admin);

        $stmt = $this->importSimpleStatement('STMT-M', [
            ['2025-05-02', 'Customer receipt', 'REF-1', '0', '250.00', '1250.00', 'E1'],
            ['2025-05-03', 'Supplier payment', 'REF-2', '100.00', '0', '1150.00', 'E2'],
        ], '1000.00', '1150.00');

        $recon = $this->recons->start($stmt, $this->admin);
        $auto = $this->matching->autoMatch($recon, $this->admin);
        $this->assertSame(2, $auto);

        $otherGl = ChartOfAccount::query()->where('code', '1100')->firstOrFail();
        $other = $this->bankAccounts->create([
            'name' => 'Other Bank',
            'account_type' => BankAccount::TYPE_CASH,
            'chart_of_account_id' => $otherGl->id,
            'opening_balance' => '500.00',
            'opening_balance_date' => '2025-04-01',
        ], $this->admin);
        $otherTxn = $this->txns->post($this->txns->createDeposit([
            'bank_account_id' => $other->id,
            'transaction_date' => '2025-05-02',
            'amount' => '250.00',
            'contra_account_id' => $income->id,
            'reference_number' => 'REF-1',
        ], $this->admin), $this->admin);

        $this->assertTrue(Money::equal($dep->fresh()->amount, '250.00'));
        $this->assertTrue(Money::equal($wd->fresh()->amount, '100.00'));

        $this->matching->unmatch($recon->fresh(), $stmt->lines()->first(), $this->admin);
        try {
            $this->matching->matchManual($recon->fresh(), $stmt->lines()->first(), $otherTxn, $this->admin);
            $this->fail('Cross-bank match should be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('transaction', $e->errors());
        }
    }

    public function test_ambiguous_amount_only_does_not_auto_match(): void
    {
        $income = ChartOfAccount::query()->where('code', '4510')->firstOrFail();
        $this->txns->post($this->txns->createDeposit([
            'bank_account_id' => $this->bank->id,
            'transaction_date' => '2025-05-05',
            'amount' => '50.00',
            'contra_account_id' => $income->id,
            'description' => 'A',
        ], $this->admin), $this->admin);
        $this->txns->post($this->txns->createDeposit([
            'bank_account_id' => $this->bank->id,
            'transaction_date' => '2025-05-05',
            'amount' => '50.00',
            'contra_account_id' => $income->id,
            'description' => 'B',
        ], $this->admin), $this->admin);

        $stmt = $this->importSimpleStatement('STMT-AMB', [
            ['2025-05-05', 'Unknown', '', '0', '50.00', '1050.00', 'EA'],
        ], '1000.00', '1050.00');

        // Fix opening: book already has 100 from deposits → opening for statement period uses bank opening 1000
        // Statement arithmetic: 1000+50=1050 OK but book has more. Import only checks statement math.
        $recon = $this->recons->start($stmt, $this->admin);
        $count = $this->matching->autoMatch($recon, $this->admin);
        $this->assertSame(0, $count);
    }

    public function test_bank_charge_adjustment_and_complete(): void
    {
        $income = ChartOfAccount::query()->where('code', '4510')->firstOrFail();
        $this->txns->post($this->txns->createDeposit([
            'bank_account_id' => $this->bank->id,
            'transaction_date' => '2025-05-10',
            'amount' => '200.00',
            'contra_account_id' => $income->id,
            'reference_number' => 'DEP-1',
        ], $this->admin), $this->admin);

        // Statement: +200 deposit, -25 bank charge → closing 1175 from opening 1000
        $stmt = $this->importSimpleStatement('STMT-ADJ', [
            ['2025-05-10', 'Deposit', 'DEP-1', '0', '200.00', '1200.00', 'E1'],
            ['2025-05-11', 'Bank charges', 'CHG-1', '25.00', '0', '1175.00', 'E2'],
        ], '1000.00', '1175.00');

        $recon = $this->recons->start($stmt, $this->admin);
        $this->matching->autoMatch($recon, $this->admin);

        $chargeLine = $stmt->lines()->where('external_transaction_id', 'E2')->firstOrFail();
        $match = $this->recons->postAdjustmentFromLine($recon->fresh(), $chargeLine, 'bank_charge', $this->admin);
        $this->assertSame('adjustment', $match->fresh()->match_type);
        $this->assertTrue(Money::equal($match->bankTransaction->journalEntry->total_debit, $match->bankTransaction->journalEntry->total_credit));

        $summary = $this->recons->summary($recon->fresh());
        $this->assertTrue(Money::isZero($summary['difference']));

        $completed = $this->recons->complete($recon->fresh(), $this->admin);
        $this->assertSame(BankReconciliation::STATUS_COMPLETED, $completed->status);

        $this->expectException(ValidationException::class);
        $this->matching->matchManual($completed->fresh(), $stmt->lines()->first(), $match->bankTransaction, $this->admin);
    }

    public function test_complete_rejected_when_difference_remains(): void
    {
        $income = ChartOfAccount::query()->where('code', '4510')->firstOrFail();
        $this->txns->post($this->txns->createDeposit([
            'bank_account_id' => $this->bank->id,
            'transaction_date' => '2025-05-12',
            'amount' => '80.00',
            'contra_account_id' => $income->id,
            'reference_number' => 'R80',
        ], $this->admin), $this->admin);

        $stmt = $this->importSimpleStatement('STMT-DIFF', [
            ['2025-05-12', 'Deposit', 'R80', '0', '80.00', '1080.00', 'E1'],
            ['2025-05-13', 'Mystery fee', 'F', '5.00', '0', '1075.00', 'E2'],
        ], '1000.00', '1075.00');

        $recon = $this->recons->start($stmt, $this->admin);
        $this->matching->autoMatch($recon, $this->admin);
        $this->matching->excludeLine($recon->fresh(), $stmt->lines()->where('external_transaction_id', 'E2')->first(), $this->admin);

        $summary = $this->recons->summary($recon->fresh());
        $this->assertFalse(Money::isZero($summary['difference']));

        $this->expectException(ValidationException::class);
        $this->recons->complete($recon->fresh(), $this->admin);
    }

    public function test_reopen_workflow_and_permissions(): void
    {
        $income = ChartOfAccount::query()->where('code', '4510')->firstOrFail();
        $this->txns->post($this->txns->createDeposit([
            'bank_account_id' => $this->bank->id,
            'transaction_date' => '2025-05-15',
            'amount' => '40.00',
            'contra_account_id' => $income->id,
            'reference_number' => 'R40',
        ], $this->admin), $this->admin);

        $stmt = $this->importSimpleStatement('STMT-RE', [
            ['2025-05-15', 'Deposit', 'R40', '0', '40.00', '1040.00', 'E1'],
        ], '1000.00', '1040.00');

        $recon = $this->recons->start($stmt, $this->admin);
        $this->matching->autoMatch($recon, $this->admin);
        $this->recons->complete($recon->fresh(), $this->admin);

        $reopened = $this->recons->reverse($recon->fresh(), $this->admin, 'fix');
        $this->assertSame(BankReconciliation::STATUS_DRAFT, $reopened->status);
        $this->assertSame(0, $reopened->matches()->count());

        $this->actingAs($this->admin)->get(route('accounting.banking.reconciliation.dashboard'))->assertOk();
        $viewer = $this->makeUserWithPermissions(['dashboard.view'], 'recon-viewer@example.com');
        $this->actingAs($viewer)->get(route('accounting.banking.reconciliation.dashboard'))->assertForbidden();
    }

    public function test_duplicate_match_prevention(): void
    {
        $income = ChartOfAccount::query()->where('code', '4510')->firstOrFail();
        $txn = $this->txns->post($this->txns->createDeposit([
            'bank_account_id' => $this->bank->id,
            'transaction_date' => '2025-05-16',
            'amount' => '30.00',
            'contra_account_id' => $income->id,
            'reference_number' => 'R30',
        ], $this->admin), $this->admin);

        $stmt = $this->importSimpleStatement('STMT-DUPM', [
            ['2025-05-16', 'A', 'R30', '0', '30.00', '1030.00', 'E1'],
            ['2025-05-16', 'B', 'R30B', '0', '30.00', '1060.00', 'E2'],
        ], '1000.00', '1060.00');

        $recon = $this->recons->start($stmt, $this->admin);
        $line1 = $stmt->lines()->where('external_transaction_id', 'E1')->firstOrFail();
        $this->matching->matchManual($recon, $line1, $txn, $this->admin);

        $line2 = $stmt->lines()->where('external_transaction_id', 'E2')->firstOrFail();
        $this->expectException(ValidationException::class);
        $this->matching->matchManual($recon->fresh(), $line2, $txn->fresh(), $this->admin);
    }

    public function test_concurrent_match_serialize(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite lacks reliable row-level locking for concurrency simulation.');
        }

        $income = ChartOfAccount::query()->where('code', '4510')->firstOrFail();
        $txn = $this->txns->post($this->txns->createDeposit([
            'bank_account_id' => $this->bank->id,
            'transaction_date' => '2025-05-17',
            'amount' => '15.00',
            'contra_account_id' => $income->id,
            'reference_number' => 'R15',
        ], $this->admin), $this->admin);

        $stmt = $this->importSimpleStatement('STMT-CONC', [
            ['2025-05-17', 'A', 'R15', '0', '15.00', '1015.00', 'E1'],
            ['2025-05-17', 'B', 'X', '0', '15.00', '1030.00', 'E2'],
        ], '1000.00', '1030.00');

        $recon = $this->recons->start($stmt, $this->admin);
        $ok = 0;
        $fail = 0;
        foreach ($stmt->lines as $line) {
            try {
                $this->matching->matchManual($recon->fresh(), $line, $txn->fresh(), $this->admin);
                $ok++;
            } catch (ValidationException) {
                $fail++;
            }
        }
        $this->assertSame(1, $ok);
        $this->assertSame(1, $fail);
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function importSimpleStatement(string $ref, array $rows, string $opening, string $closing): BankStatement
    {
        $csv = "transaction_date,description,reference_number,debit_amount,credit_amount,running_balance,external_transaction_id\n";
        foreach ($rows as $r) {
            $csv .= implode(',', $r)."\n";
        }
        $file = UploadedFile::fake()->createWithContent('stmt.csv', $csv);

        $preview = $this->imports->preview($file, BankStatementImportService::DEFAULT_COLUMNS, $opening, $closing);

        return $this->imports->confirmImport([
            'bank_account_id' => $this->bank->id,
            'statement_reference' => $ref,
            'statement_start_date' => '2025-05-01',
            'statement_end_date' => '2025-05-31',
            'opening_balance' => $opening,
            'closing_balance' => $closing,
        ], $preview, $this->admin, 'stmt.csv');
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function makeUserWithPermissions(array $permissionSlugs, string $email): User
    {
        $user = User::query()->create([
            'name' => 'Recon Tester',
            'email' => $email,
            'password' => 'password',
            'role' => 'staff',
            'is_active' => true,
        ]);
        $role = Role::query()->firstOrCreate(
            ['slug' => 'test_recon_'.md5($email)],
            ['name' => 'Test Recon', 'description' => 'Test', 'is_active' => true]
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
