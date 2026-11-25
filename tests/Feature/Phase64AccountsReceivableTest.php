<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountsReceivableService;
use App\Services\Accounting\BankAccountService;
use App\Services\Accounting\CustomerReceiptService;
use App\Services\Accounting\CustomerStatementService;
use App\Services\Accounting\FiscalPeriodService;
use App\Services\Accounting\ReceivablesAgeingService;
use App\Support\Money;
use Database\Seeders\AccountingFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase64AccountsReceivableTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private CustomerReceiptService $receipts;

    private AccountsReceivableService $ar;

    private BankAccountService $bankAccounts;

    private BankAccount $bankBook;

    private Customer $customer;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUserWithPermissions([
            'customer_receipts.view', 'customer_receipts.create', 'customer_receipts.update',
            'customer_receipts.post', 'customer_receipts.reverse', 'customer_receipts.allocate',
            'receivables.view', 'receivables.ageing', 'customer_statements.view',
            'bank_accounts.view', 'bank_accounts.create', 'bank_accounts.manage',
            'bank_transactions.view', 'bank_transactions.create', 'bank_transactions.post', 'bank_transactions.reverse',
            'accounting.view', 'journals.view', 'journals.create', 'journals.post', 'journals.reverse',
            'accounts.view', 'accounts.create', 'accounts.manage', 'fiscal_years.manage', 'general_ledger.view',
            'sales_orders.view',
        ], 'ar-admin@example.com');

        Auth::login($this->admin);

        $this->seed(AccountingFoundationSeeder::class);

        app(FiscalPeriodService::class)->createFiscalYear([
            'name' => 'FY 2025-27',
            'starts_on' => '2025-04-01',
            'ends_on' => '2027-03-31',
        ], $this->admin);

        $this->bankAccounts = app(BankAccountService::class);
        $this->receipts = app(CustomerReceiptService::class);
        $this->ar = app(AccountsReceivableService::class);

        $bankGl = ChartOfAccount::query()->where('code', '1111')->firstOrFail();
        $this->bankBook = $this->bankAccounts->create([
            'name' => 'AR Bank',
            'account_type' => BankAccount::TYPE_BANK,
            'chart_of_account_id' => $bankGl->id,
            'bank_name' => 'HDFC',
            'account_number' => '999988887777',
            'opening_balance' => '10000.00',
            'opening_balance_date' => '2025-04-01',
        ], $this->admin);

        $this->warehouse = Warehouse::query()->create([
            'name' => 'AR WH',
            'code' => 'AR-WH',
            'is_active' => true,
        ]);

        $this->customer = Customer::query()->create([
            'code' => 'CUS-AR',
            'name' => 'AR Customer',
            'payment_terms' => 'Net 30',
            'is_active' => true,
        ]);
    }

    public function test_reports_phpunit_database_driver(): void
    {
        $this->assertContains(DB::getDriverName(), ['sqlite', 'mysql']);
    }

    public function test_receipt_draft_creation(): void
    {
        $draft = $this->receipts->createDraft([
            'customer_id' => $this->customer->id,
            'bank_account_id' => $this->bankBook->id,
            'receipt_date' => '2025-05-01',
            'amount' => '500.00',
            'payment_method' => 'upi',
            'reference_number' => 'UPI-1',
        ], $this->admin);

        $this->assertSame(CustomerReceipt::STATUS_DRAFT, $draft->status);
        $this->assertTrue(Money::equal($draft->amount, '500.00'));
        $this->assertNull($draft->journal_entry_id);
    }

    public function test_receipt_posting_and_duplicate_prevention(): void
    {
        $draft = $this->makeDraft('250.00');
        $posted = $this->receipts->post($draft, $this->admin);

        $this->assertSame(CustomerReceipt::STATUS_POSTED, $posted->status);
        $this->assertNotNull($posted->journal_entry_id);
        $this->assertNotNull($posted->bank_transaction_id);
        $this->assertTrue(Money::equal($posted->journalEntry->total_debit, $posted->journalEntry->total_credit));
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->bankBook->fresh()), '10250.00'));
        $this->assertTrue($this->bankAccounts->balancesReconcile($this->bankBook->fresh()));
        $this->assertTrue(Money::equal($this->ar->customerUnallocatedAdvances($this->customer->id), '250.00'));

        $this->expectException(ValidationException::class);
        $this->receipts->post($posted->fresh(), $this->admin);
    }

    public function test_partial_and_multi_invoice_allocations_on_post(): void
    {
        $invA = $this->makeInvoice('INV-A', '100.00', '2025-04-10', '2025-05-10');
        $invB = $this->makeInvoice('INV-B', '80.00', '2025-04-11', '2025-05-11');

        $draft = $this->receipts->createDraft([
            'customer_id' => $this->customer->id,
            'bank_account_id' => $this->bankBook->id,
            'receipt_date' => '2025-05-15',
            'amount' => '150.00',
            'payment_method' => 'bank_transfer',
            'allocations' => [
                ['sales_invoice_id' => $invA->id, 'amount' => '60.00'],
                ['sales_invoice_id' => $invB->id, 'amount' => '80.00'],
            ],
        ], $this->admin);

        $posted = $this->receipts->post($draft, $this->admin);

        $this->assertTrue(Money::equal($posted->allocated_amount, '140.00'));
        $this->assertTrue(Money::equal($posted->unallocatedAmount(), '10.00'));

        $invA->refresh();
        $invB->refresh();
        $this->assertSame(SalesInvoice::STATUS_PARTIALLY_PAID, $invA->status);
        $this->assertTrue(Money::equal($invA->amount_paid, '60.00'));
        $this->assertSame(SalesInvoice::STATUS_PAID, $invB->status);
        $this->assertTrue(Money::equal($invB->amount_paid, '80.00'));
    }

    public function test_multiple_receipts_on_one_invoice(): void
    {
        $invoice = $this->makeInvoice('INV-MULTI', '100.00', '2025-04-01', '2025-05-01');

        $r1 = $this->receipts->post($this->receipts->createDraft([
            'customer_id' => $this->customer->id,
            'bank_account_id' => $this->bankBook->id,
            'receipt_date' => '2025-05-02',
            'amount' => '40.00',
            'payment_method' => 'cash',
            'allocations' => [['sales_invoice_id' => $invoice->id, 'amount' => '40.00']],
        ], $this->admin), $this->admin);

        $r2 = $this->receipts->post($this->receipts->createDraft([
            'customer_id' => $this->customer->id,
            'bank_account_id' => $this->bankBook->id,
            'receipt_date' => '2025-05-03',
            'amount' => '60.00',
            'payment_method' => 'cash',
            'allocations' => [['sales_invoice_id' => $invoice->id, 'amount' => '60.00']],
        ], $this->admin), $this->admin);

        $invoice->refresh();
        $this->assertSame(SalesInvoice::STATUS_PAID, $invoice->status);
        $this->assertTrue(Money::equal($invoice->amount_paid, '100.00'));
        $this->assertTrue(Money::equal($r1->allocated_amount, '40.00'));
        $this->assertTrue(Money::equal($r2->allocated_amount, '60.00'));
    }

    public function test_advance_then_partial_allocation(): void
    {
        $advance = $this->receipts->post($this->makeDraft('200.00'), $this->admin);
        $this->assertTrue(Money::equal($this->ar->customerUnallocatedAdvances($this->customer->id), '200.00'));

        $invoice = $this->makeInvoice('INV-ADV', '150.00', '2025-06-01', '2025-07-01');

        $allocated = $this->receipts->allocate($advance, [
            ['sales_invoice_id' => $invoice->id, 'amount' => '100.00'],
        ], $this->admin);

        $this->assertTrue(Money::equal($allocated->unallocatedAmount(), '100.00'));
        $invoice->refresh();
        $this->assertSame(SalesInvoice::STATUS_PARTIALLY_PAID, $invoice->status);
        $this->assertTrue(Money::equal($invoice->amount_paid, '100.00'));
        $this->assertTrue(Money::equal($this->ar->customerUnallocatedAdvances($this->customer->id), '100.00'));
    }

    public function test_rejects_excess_allocation_and_over_invoice(): void
    {
        $invoice = $this->makeInvoice('INV-OV', '50.00', '2025-04-01', '2025-05-01');
        $advance = $this->receipts->post($this->makeDraft('40.00'), $this->admin);

        try {
            $this->receipts->allocate($advance, [
                ['sales_invoice_id' => $invoice->id, 'amount' => '45.00'],
            ], $this->admin);
            $this->fail('Expected over-receipt allocation rejection');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('allocations', $e->errors());
        }

        try {
            $this->receipts->allocate($advance->fresh(), [
                ['sales_invoice_id' => $invoice->id, 'amount' => '55.00'],
            ], $this->admin);
            $this->fail('Expected over-invoice rejection');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        $invoice->refresh();
        $this->assertTrue(Money::equal($invoice->amount_paid, '0.00'));
        $this->assertSame(SalesInvoice::STATUS_SUBMITTED, $invoice->status);
    }

    public function test_receipt_reversal_restores_invoice_and_bank(): void
    {
        $invoice = $this->makeInvoice('INV-REV', '75.00', '2025-04-01', '2025-05-01');
        $posted = $this->receipts->post($this->receipts->createDraft([
            'customer_id' => $this->customer->id,
            'bank_account_id' => $this->bankBook->id,
            'receipt_date' => '2025-05-05',
            'amount' => '75.00',
            'payment_method' => 'bank_transfer',
            'allocations' => [['sales_invoice_id' => $invoice->id, 'amount' => '75.00']],
        ], $this->admin), $this->admin);

        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->bankBook->fresh()), '10075.00'));

        $reversal = $this->receipts->reverse($posted, $this->admin, 'Test reverse');

        $this->assertTrue($reversal->isReversalDocument());
        $this->assertSame(CustomerReceipt::STATUS_REVERSED, $posted->fresh()->status);
        $invoice->refresh();
        $this->assertTrue(Money::equal($invoice->amount_paid, '0.00'));
        $this->assertSame(SalesInvoice::STATUS_SUBMITTED, $invoice->status);
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->bankBook->fresh()), '10000.00'));
        $this->assertTrue(Money::equal($this->ar->customerUnallocatedAdvances($this->customer->id), '0.00'));
        $this->assertTrue($this->bankAccounts->balancesReconcile($this->bankBook->fresh()));
    }

    public function test_closed_fiscal_period_rejects_post(): void
    {
        $draft = $this->makeDraft('10.00', '2025-04-15');
        $period = app(FiscalPeriodService::class)->resolvePeriodForDate('2025-04-15');
        app(FiscalPeriodService::class)->closePeriod($period, $this->admin);

        $this->expectException(ValidationException::class);
        $this->receipts->post($draft, $this->admin);
    }

    public function test_ageing_and_statement_consistency(): void
    {
        $this->makeInvoice('INV-AGE-1', '100.00', '2025-01-01', '2025-01-15');
        $this->makeInvoice('INV-AGE-2', '50.00', '2025-04-01', '2025-06-30');

        $ageing = app(ReceivablesAgeingService::class)->report('2025-05-20', $this->customer->id);
        $this->assertTrue(Money::equal($ageing['totals']['grand'], '150.00'));
        $this->assertTrue(Money::isPositive($ageing['totals']['over_90']));
        $this->assertTrue(Money::isPositive($ageing['totals']['current']));

        $advance = $this->receipts->post($this->makeDraft('25.00', '2025-05-10'), $this->admin);
        $statement = app(CustomerStatementService::class)->statement($this->customer, '2025-01-01', '2025-05-31');
        $this->assertTrue(Money::equal($statement['closing'], '125.00'));
        $this->assertTrue(Money::equal($this->ar->customerOutstanding($this->customer->id), '150.00'));
        $this->assertTrue(Money::equal($this->ar->customerUnallocatedAdvances($this->customer->id), '25.00'));
        $this->assertNotNull($advance->journal_entry_id);
    }

    public function test_mark_paid_route_redirects_to_receipt_workflow(): void
    {
        $invoice = $this->makeInvoice('INV-PAY', '30.00', '2025-05-01', '2025-06-01');

        $response = $this->actingAs($this->admin)->post(route('sales-invoices.pay', $invoice));

        $response->assertRedirect(route('accounting.receivables.receipts.create', [
            'customer_id' => $invoice->customer_id,
            'sales_invoice_id' => $invoice->id,
        ]));
        $invoice->refresh();
        $this->assertTrue(Money::equal($invoice->amount_paid, '0.00'));
        $this->assertNotSame(SalesInvoice::STATUS_PAID, $invoice->status);
    }

    public function test_permission_enforcement_and_customer_scoping(): void
    {
        $viewer = $this->makeUserWithPermissions(['dashboard.view'], 'ar-none@example.com');
        $this->actingAs($viewer)->get(route('accounting.receivables.dashboard'))->assertForbidden();
        $this->actingAs($viewer)->get(route('accounting.receivables.receipts.index'))->assertForbidden();

        $other = Customer::query()->create(['code' => 'CUS-B', 'name' => 'Other', 'is_active' => true]);
        $customerUser = User::query()->create([
            'name' => 'Cust',
            'email' => 'cust-ar@example.com',
            'password' => 'password',
            'role' => 'customer',
            'is_active' => true,
        ]);
        $this->customer->update(['user_id' => $customerUser->id]);

        $receiptOther = $this->receipts->createDraft([
            'customer_id' => $other->id,
            'bank_account_id' => $this->bankBook->id,
            'receipt_date' => '2025-05-01',
            'amount' => '10.00',
            'payment_method' => 'cash',
        ], $this->admin);

        $this->actingAs($customerUser)
            ->get(route('accounting.receivables.receipts.show', $receiptOther))
            ->assertForbidden();

        $own = $this->receipts->createDraft([
            'customer_id' => $this->customer->id,
            'bank_account_id' => $this->bankBook->id,
            'receipt_date' => '2025-05-01',
            'amount' => '10.00',
            'payment_method' => 'cash',
        ], $this->admin);

        // Customer without receipts.view still blocked
        $this->actingAs($customerUser)
            ->get(route('accounting.receivables.receipts.show', $own))
            ->assertForbidden();
    }

    public function test_journal_failure_rolls_back_receipt_post(): void
    {
        $draft = $this->makeDraft('99.00');

        DB::table('system_account_mappings')->where('mapping_key', 'accounts_receivable')->delete();
        DB::table('system_account_mappings')->where('mapping_key', 'customer_advances')->delete();

        try {
            $this->receipts->post($draft, $this->admin);
            $this->fail('Expected mapping failure');
        } catch (\Throwable $e) {
            $this->assertSame(CustomerReceipt::STATUS_DRAFT, $draft->fresh()->status);
            $this->assertNull($draft->fresh()->journal_entry_id);
            $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->bankBook->fresh()), '10000.00'));
            $this->assertSame(0, JournalEntry::query()->where('source_type', CustomerReceipt::class)->count());
        }
    }

    public function test_historical_invoice_totals_preserved(): void
    {
        $invoice = $this->makeInvoice('INV-HIST', '120.00', '2025-03-01', '2025-04-01');
        $originalTotal = Money::format($invoice->total);

        $this->receipts->post($this->receipts->createDraft([
            'customer_id' => $this->customer->id,
            'bank_account_id' => $this->bankBook->id,
            'receipt_date' => '2025-05-01',
            'amount' => '40.00',
            'payment_method' => 'cash',
            'allocations' => [['sales_invoice_id' => $invoice->id, 'amount' => '40.00']],
        ], $this->admin), $this->admin);

        $invoice->refresh();
        $this->assertTrue(Money::equal($invoice->total, $originalTotal));
        $this->assertTrue(Money::equal($invoice->amount_paid, '40.00'));
        $this->assertSame(SalesInvoice::STATUS_PARTIALLY_PAID, $invoice->status);
    }

    public function test_ui_routes_render_for_authorized_user(): void
    {
        $this->actingAs($this->admin)->get(route('accounting.receivables.dashboard'))->assertOk();
        $this->actingAs($this->admin)->get(route('accounting.receivables.receipts.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('accounting.receivables.receipts.create'))->assertOk();
        $this->actingAs($this->admin)->get(route('accounting.receivables.ageing.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('accounting.receivables.statements.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('accounting.receivables.statements.show', $this->customer))->assertOk();
    }

    private function makeDraft(string $amount, string $date = '2025-05-01'): CustomerReceipt
    {
        return $this->receipts->createDraft([
            'customer_id' => $this->customer->id,
            'bank_account_id' => $this->bankBook->id,
            'receipt_date' => $date,
            'amount' => $amount,
            'payment_method' => 'bank_transfer',
        ], $this->admin);
    }

    private function makeInvoice(string $number, string $total, string $invoiceDate, string $dueDate): SalesInvoice
    {
        return SalesInvoice::createTrusted([
            'invoice_number' => $number,
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'created_by' => $this->admin->id,
            'status' => SalesInvoice::STATUS_SUBMITTED,
            'invoice_date' => $invoiceDate,
            'due_date' => $dueDate,
            'total' => Money::round($total),
            'amount_paid' => 0,
        ]);
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function makeUserWithPermissions(array $permissionSlugs, string $email): User
    {
        $user = User::query()->create([
            'name' => 'AR Tester',
            'email' => $email,
            'password' => 'password',
            'role' => 'staff',
            'is_active' => true,
        ]);

        $role = Role::query()->firstOrCreate(
            ['slug' => 'test_ar_'.md5($email)],
            ['name' => 'Test AR', 'description' => 'Test', 'is_active' => true]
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
