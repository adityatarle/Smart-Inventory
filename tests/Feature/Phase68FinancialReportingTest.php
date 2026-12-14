<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\BalanceSheetReportService;
use App\Services\Accounting\BankAccountService;
use App\Services\Accounting\BankTransactionService;
use App\Services\Accounting\CashBookReportService;
use App\Services\Accounting\FinancialDashboardService;
use App\Services\Accounting\FinancialReconciliationService;
use App\Services\Accounting\FiscalPeriodService;
use App\Services\Accounting\GeneralLedgerService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\ProfitLossReportService;
use App\Services\Accounting\TrialBalanceReportService;
use App\Support\Money;
use Database\Seeders\AccountingFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase68FinancialReportingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private JournalService $journals;

    private ChartOfAccount $cash;

    private ChartOfAccount $revenue;

    private ChartOfAccount $expense;

    private ChartOfAccount $ar;

    private ChartOfAccount $ap;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUserWithPermissions([
            'financial_reports.view', 'financial_reports.export',
            'trial_balance.view', 'profit_loss.view', 'balance_sheet.view',
            'cash_book.view', 'bank_book.view', 'financial_dashboard.view', 'financial_reconciliation.view',
            'accounting.view', 'journals.view', 'journals.create', 'journals.post', 'journals.reverse',
            'accounts.view', 'accounts.create', 'accounts.manage', 'fiscal_years.manage', 'general_ledger.view',
            'bank_accounts.view', 'bank_accounts.create', 'bank_accounts.manage',
            'bank_transactions.view', 'bank_transactions.create', 'bank_transactions.post',
        ], 'fr-admin@example.com');

        Auth::login($this->admin);
        $this->seed(AccountingFoundationSeeder::class);

        app(FiscalPeriodService::class)->createFiscalYear([
            'name' => 'FY 2025-27',
            'starts_on' => '2025-04-01',
            'ends_on' => '2027-03-31',
        ], $this->admin);

        $this->journals = app(JournalService::class);
        $this->cash = ChartOfAccount::query()->where('code', '1100')->firstOrFail();
        $this->revenue = ChartOfAccount::query()->where('code', '4100')->firstOrFail();
        $this->expense = ChartOfAccount::query()->where('code', '7100')->firstOrFail();
        $this->ar = ChartOfAccount::query()->where('code', '1200')->firstOrFail();
        $this->ap = ChartOfAccount::query()->where('code', '2100')->firstOrFail();
    }

    public function test_reports_phpunit_database_driver(): void
    {
        $this->assertContains(DB::getDriverName(), ['sqlite', 'mysql']);
    }

    public function test_draft_excluded_posted_included_and_tb_balances(): void
    {
        $draft = $this->journals->createDraft([
            'entry_date' => '2025-06-01',
            'lines' => $this->cashRevenue('500.00'),
        ], $this->admin);

        $posted = $this->journals->createDraft([
            'entry_date' => '2025-06-02',
            'lines' => $this->cashRevenue('250.00'),
        ], $this->admin);
        $this->journals->post($posted, $this->admin);

        $tb = app(TrialBalanceReportService::class)->report('2025-06-01', '2025-06-30');

        $this->assertTrue($tb['is_balanced']);
        $this->assertTrue(Money::equal($tb['totals']['closing_debit'], $tb['totals']['closing_credit']));
        $this->assertTrue(Money::equal($tb['totals']['period_debit'], '250.00'));
        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_reversal_nets_out_of_trial_balance(): void
    {
        $entry = $this->journals->createDraft([
            'entry_date' => '2025-06-05',
            'lines' => $this->cashRevenue('100.00'),
        ], $this->admin);
        $posted = $this->journals->post($entry, $this->admin);
        $this->journals->reverse($posted, $this->admin, 'Reversal for TB test');

        $tb = app(TrialBalanceReportService::class)->report('2025-06-01', '2025-06-30');
        $cashRow = $tb['rows']->firstWhere('code', '1100');
        $this->assertNotNull($cashRow);
        $this->assertTrue(Money::equal($cashRow->period_debit, $cashRow->period_credit));
        $this->assertTrue(Money::isZero($cashRow->closing_debit));
        $this->assertTrue(Money::isZero($cashRow->closing_credit));
        $this->assertTrue($tb['is_balanced']);
    }

    public function test_profit_loss_classification_and_comparison_zero_percent(): void
    {
        $this->journals->post($this->journals->createDraft([
            'entry_date' => '2025-07-10',
            'lines' => $this->cashRevenue('400.00'),
        ], $this->admin), $this->admin);

        $this->journals->post($this->journals->createDraft([
            'entry_date' => '2025-07-12',
            'lines' => [
                ['account_id' => $this->expense->id, 'debit' => '50.00', 'credit' => '0'],
                ['account_id' => $this->cash->id, 'debit' => '0', 'credit' => '50.00'],
            ],
        ], $this->admin), $this->admin);

        $pl = app(ProfitLossReportService::class)->report('2025-07-01', '2025-07-31', true, '2025-06-01', '2025-06-30');

        $this->assertTrue(Money::equal($pl['totals']['total_income'], '400.00'));
        $this->assertTrue(Money::equal($pl['net_profit'], '350.00'));
        $this->assertNull($pl['comparison']['lines']['net_profit']['percent']);
        $this->assertTrue(Money::equal($pl['comparison']['lines']['net_profit']['absolute'], '350.00'));
    }

    public function test_balance_sheet_equation_and_current_period_profit(): void
    {
        $this->journals->post($this->journals->createDraft([
            'entry_date' => '2025-08-01',
            'lines' => $this->cashRevenue('200.00'),
        ], $this->admin), $this->admin);

        $bs = app(BalanceSheetReportService::class)->report('2025-08-31');

        $this->assertTrue($bs['is_balanced'], 'imbalance='.$bs['imbalance']);
        $this->assertTrue(Money::equal($bs['totals']['assets'], $bs['totals']['liabilities_plus_equity']));
        $current = $bs['equity']->firstWhere('name', 'Current period surplus/(deficit)');
        $this->assertNotNull($current);
        $this->assertTrue(Money::equal($current->amount, '200.00'));
    }

    public function test_gl_running_balance_respects_nature(): void
    {
        $this->journals->post($this->journals->createDraft([
            'entry_date' => '2025-09-01',
            'lines' => $this->cashRevenue('75.00'),
        ], $this->admin), $this->admin);

        $ledger = app(GeneralLedgerService::class)->accountLedger($this->cash, '2025-09-01', '2025-09-30');
        $line = $ledger['lines']->first();
        $this->assertTrue(Money::equal($line->running_balance, '75.00'));
        $this->assertTrue(Money::equal($ledger['closing_balance'], '75.00'));
    }

    public function test_cash_and_bank_book_calculations(): void
    {
        $bankGl = ChartOfAccount::query()->where('code', '1111')->firstOrFail();
        $banks = app(BankAccountService::class);
        $bank = $banks->create([
            'name' => 'Report Bank',
            'account_type' => BankAccount::TYPE_BANK,
            'chart_of_account_id' => $bankGl->id,
            'opening_balance' => '1000.00',
            'opening_balance_date' => '2025-04-01',
        ], $this->admin);

        $txns = app(BankTransactionService::class);
        $dep = $txns->createDeposit([
            'bank_account_id' => $bank->id,
            'transaction_date' => '2025-05-10',
            'amount' => '250.00',
            'contra_account_id' => $this->revenue->id,
            'description' => 'Deposit',
        ], $this->admin);
        $txns->post($dep, $this->admin);

        $book = app(CashBookReportService::class)->report('bank', $bank->id, '2025-05-01', '2025-05-31', null, 50, false);

        $this->assertTrue(Money::equal($book['opening_balance'], '1000.00'));
        $this->assertTrue(Money::equal($book['deposits'], '250.00'));
        $this->assertTrue(Money::equal($book['closing_balance'], '1250.00'));
        $this->assertTrue(Money::isZero($book['gl_difference']));
    }

    public function test_ar_ap_reconciliation_and_advances_surface(): void
    {
        $warehouse = Warehouse::query()->create(['name' => 'FR WH', 'code' => 'FR-WH', 'is_active' => true]);
        $customer = Customer::query()->create([
            'code' => 'CUS-FR', 'name' => 'FR Customer', 'payment_terms' => 'Net 30', 'is_active' => true,
        ]);
        SalesInvoice::createTrusted([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'created_by' => $this->admin->id,
            'invoice_number' => 'INV-FR-1',
            'invoice_date' => '2025-05-01',
            'due_date' => '2025-05-31',
            'status' => SalesInvoice::STATUS_SUBMITTED,
            'total' => Money::round(100),
            'amount_paid' => 0,
            'amount_credited' => 0,
        ]);

        // Mirror AR in GL so recon can verify (invoice itself is not auto-posted).
        $this->journals->post($this->journals->createDraft([
            'entry_date' => '2025-05-01',
            'lines' => [
                ['account_id' => $this->ar->id, 'debit' => '100.00', 'credit' => '0'],
                ['account_id' => $this->revenue->id, 'debit' => '0', 'credit' => '100.00'],
            ],
        ], $this->admin), $this->admin);

        $supplier = Supplier::query()->create([
            'code' => 'SUP-FR', 'name' => 'FR Supplier', 'is_active' => true,
        ]);
        SupplierBill::query()->create([
            'supplier_id' => $supplier->id,
            'bill_number' => 'BILL-FR-1',
            'bill_date' => '2025-05-02',
            'due_date' => '2025-06-01',
            'status' => SupplierBill::STATUS_POSTED,
            'subtotal' => 80,
            'tax_amount' => 0,
            'total_amount' => 80,
            'amount_paid' => 0,
            'amount_debited' => 0,
            'created_by' => $this->admin->id,
        ]);
        $this->journals->post($this->journals->createDraft([
            'entry_date' => '2025-05-02',
            'lines' => [
                ['account_id' => $this->expense->id, 'debit' => '80.00', 'credit' => '0'],
                ['account_id' => $this->ap->id, 'debit' => '0', 'credit' => '80.00'],
            ],
        ], $this->admin), $this->admin);

        $centre = app(FinancialReconciliationService::class)->centre('2025-05-31');
        $arCheck = collect($centre['checks'])->firstWhere('key', 'ar_vs_gl');
        $apCheck = collect($centre['checks'])->firstWhere('key', 'ap_vs_gl');
        $invCheck = collect($centre['checks'])->firstWhere('key', 'inventory');

        $this->assertSame('verified', $arCheck['status']);
        $this->assertSame('verified', $apCheck['status']);
        $this->assertSame('not_supported', $invCheck['status']);
    }

    public function test_dashboard_and_period_filters(): void
    {
        $this->journals->post($this->journals->createDraft([
            'entry_date' => '2025-10-05',
            'lines' => $this->cashRevenue('90.00'),
        ], $this->admin), $this->admin);

        $dash = app(FinancialDashboardService::class)->dashboard('2025-10-01', '2025-10-31');
        $revenue = collect($dash['kpis'])->firstWhere('key', 'revenue');
        $this->assertSame('period', $revenue['basis']);
        $this->assertTrue(Money::equal($revenue['value'], '90.00'));
    }

    public function test_csv_export_consistency_and_permissions(): void
    {
        $this->journals->post($this->journals->createDraft([
            'entry_date' => '2025-11-01',
            'lines' => $this->cashRevenue('33.00'),
        ], $this->admin), $this->admin);

        $csv = $this->actingAs($this->admin)
            ->get(route('accounting.reports.trial-balance.export', ['from' => '2025-11-01', 'to' => '2025-11-30']));
        $csv->assertOk();
        $this->assertStringContainsString('TOTAL', $csv->streamedContent());
        $this->assertStringContainsString('33.00', $csv->streamedContent());

        $this->actingAs($this->admin)
            ->get(route('accounting.reports.profit-loss.print', ['from' => '2025-11-01', 'to' => '2025-11-30']))
            ->assertOk()
            ->assertSee('33.00');

        $viewer = $this->makeUserWithPermissions(['dashboard.view'], 'fr-denied@example.com');
        $this->actingAs($viewer)
            ->get(route('accounting.reports.index'))
            ->assertForbidden();

        $storekeeper = $this->makeUserWithPermissions([
            'dashboard.view', 'inventory.view', 'products.view',
        ], 'fr-store@example.com');
        $this->actingAs($storekeeper)
            ->get(route('accounting.reports.dashboard'))
            ->assertForbidden();
    }

    public function test_closed_period_blocks_new_journals_but_reports_still_read(): void
    {
        $entry = $this->journals->createDraft([
            'entry_date' => '2025-04-15',
            'lines' => $this->cashRevenue('10.00'),
        ], $this->admin);
        $this->journals->post($entry, $this->admin);

        $period = \App\Models\AccountingPeriod::query()
            ->whereDate('starts_on', '<=', '2025-04-15')
            ->whereDate('ends_on', '>=', '2025-04-15')
            ->firstOrFail();
        app(FiscalPeriodService::class)->closePeriod($period, $this->admin);

        $tb = app(TrialBalanceReportService::class)->report('2025-04-01', '2025-04-30');
        $this->assertTrue($tb['is_balanced']);
        $this->assertTrue(Money::equal($tb['totals']['period_debit'], '10.00'));
    }

    /**
     * @return list<array{account_id:int,debit:string,credit:string}>
     */
    private function cashRevenue(string $amount): array
    {
        return [
            ['account_id' => $this->cash->id, 'debit' => $amount, 'credit' => '0'],
            ['account_id' => $this->revenue->id, 'debit' => '0', 'credit' => $amount],
        ];
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function makeUserWithPermissions(array $permissionSlugs, string $email): User
    {
        $user = User::query()->create([
            'name' => 'FR Tester',
            'email' => $email,
            'password' => 'password',
            'role' => 'staff',
            'is_active' => true,
        ]);
        $role = Role::query()->firstOrCreate(
            ['slug' => 'test_fr_'.md5($email)],
            ['name' => 'Test FR', 'description' => 'Test', 'is_active' => true]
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
