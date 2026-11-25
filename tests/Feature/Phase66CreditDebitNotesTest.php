<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchaseDebitNote;
use App\Models\Role;
use App\Models\SalesCreditNote;
use App\Models\SalesInvoice;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountsPayableService;
use App\Services\Accounting\AccountsReceivableService;
use App\Services\Accounting\FiscalPeriodService;
use App\Services\Accounting\PurchaseDebitNoteService;
use App\Services\Accounting\SalesCreditNoteService;
use App\Services\Accounting\SupplierBillService;
use App\Support\Money;
use Database\Seeders\AccountingFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase66CreditDebitNotesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private SalesCreditNoteService $creditNotes;

    private PurchaseDebitNoteService $debitNotes;

    private AccountsReceivableService $ar;

    private AccountsPayableService $ap;

    private SupplierBillService $bills;

    private Customer $customer;

    private Supplier $supplier;

    private Warehouse $warehouse;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUserWithPermissions([
            'sales_credit_notes.view', 'sales_credit_notes.create', 'sales_credit_notes.update',
            'sales_credit_notes.post', 'sales_credit_notes.reverse',
            'purchase_debit_notes.view', 'purchase_debit_notes.create', 'purchase_debit_notes.update',
            'purchase_debit_notes.post', 'purchase_debit_notes.reverse',
            'supplier_bills.view', 'supplier_bills.create', 'supplier_bills.post', 'supplier_bills.reverse',
            'receivables.view', 'payables.view', 'customer_statements.view', 'supplier_statements.view',
            'accounting.view', 'journals.view', 'journals.create', 'journals.post', 'journals.reverse',
            'accounts.view', 'accounts.create', 'accounts.manage', 'fiscal_years.manage', 'general_ledger.view',
            'sales_orders.view',
        ], 'cn-dn-admin@example.com');

        Auth::login($this->admin);

        $this->seed(AccountingFoundationSeeder::class);

        app(FiscalPeriodService::class)->createFiscalYear([
            'name' => 'FY 2025-27',
            'starts_on' => '2025-04-01',
            'ends_on' => '2027-03-31',
        ], $this->admin);

        $this->creditNotes = app(SalesCreditNoteService::class);
        $this->debitNotes = app(PurchaseDebitNoteService::class);
        $this->ar = app(AccountsReceivableService::class);
        $this->ap = app(AccountsPayableService::class);
        $this->bills = app(SupplierBillService::class);

        $this->warehouse = Warehouse::query()->create([
            'name' => 'CN WH',
            'code' => 'CN-WH',
            'is_active' => true,
        ]);

        $this->customer = Customer::query()->create([
            'code' => 'CUS-CN',
            'name' => 'CN Customer',
            'payment_terms' => 'Net 30',
            'is_active' => true,
        ]);

        $this->supplier = Supplier::query()->create([
            'code' => 'SUP-DN',
            'name' => 'DN Supplier',
            'is_active' => true,
        ]);

        $this->product = Product::query()->create([
            'name' => 'CN Product',
            'sku' => 'CN-SKU-1',
            'unit' => 'pcs',
            'cost_price' => 10,
            'sell_price' => 20,
            'reorder_level' => 1,
            'is_active' => true,
        ]);
    }

    public function test_reports_phpunit_database_driver(): void
    {
        $this->assertContains(DB::getDriverName(), ['sqlite', 'mysql']);
    }

    public function test_credit_note_create_and_post_with_tax_and_ar(): void
    {
        $invoice = $this->makeInvoice('INV-CN-1', '110.00');

        $draft = $this->creditNotes->createDraft([
            'customer_id' => $this->customer->id,
            'sales_invoice_id' => $invoice->id,
            'credit_note_date' => '2025-05-10',
            'reason' => 'Price adjustment',
            'items' => [[
                'description' => 'Partial credit',
                'quantity' => 1,
                'unit_price' => '100.00',
                'tax_percent' => 10,
            ]],
        ], $this->admin);

        $this->assertSame(SalesCreditNote::STATUS_DRAFT, $draft->status);
        $this->assertTrue(Money::equal($draft->total_amount, '110.00'));
        $this->assertTrue(Money::equal($draft->allocated_amount, '110.00'));

        $posted = $this->creditNotes->post($draft, $this->admin);
        $this->assertSame(SalesCreditNote::STATUS_POSTED, $posted->status);
        $this->assertNotNull($posted->journal_entry_id);
        $this->assertTrue(Money::equal($posted->journalEntry->total_debit, $posted->journalEntry->total_credit));

        $codes = $posted->journalEntry->load('lines.account')->lines->mapWithKeys(fn ($l) => [
            $l->account->code => Money::format(Money::isPositive($l->debit) ? $l->debit : $l->credit),
        ]);
        $this->assertTrue(Money::equal($codes['4200'] ?? '0', '100.00')); // sales returns
        $this->assertTrue(Money::equal($codes['2200'] ?? '0', '10.00')); // tax payable
        $this->assertTrue(Money::equal($codes['1200'] ?? '0', '110.00')); // AR

        $invoice->refresh();
        $this->assertTrue(Money::equal($invoice->amount_credited, '110.00'));
        $this->assertSame(SalesInvoice::STATUS_PAID, $invoice->status);
        $this->assertTrue(Money::equal($invoice->outstandingAmount(), '0.00'));

        $this->expectException(ValidationException::class);
        $this->creditNotes->post($posted->fresh(), $this->admin);
    }

    public function test_partial_credit_and_unallocated_customer_credit_balance(): void
    {
        $invoice = $this->makeInvoice('INV-CN-2', '200.00');

        $partial = $this->creditNotes->post($this->creditNotes->createDraft([
            'customer_id' => $this->customer->id,
            'sales_invoice_id' => $invoice->id,
            'credit_note_date' => '2025-05-11',
            'items' => [['description' => 'Partial', 'quantity' => 1, 'unit_price' => '50.00']],
        ], $this->admin), $this->admin);

        $invoice->refresh();
        $this->assertTrue(Money::equal($invoice->amount_credited, '50.00'));
        $this->assertTrue(Money::equal($invoice->outstandingAmount(), '150.00'));
        $this->assertSame(SalesInvoice::STATUS_PARTIALLY_PAID, $invoice->status);

        $unallocated = $this->creditNotes->post($this->creditNotes->createDraft([
            'customer_id' => $this->customer->id,
            'credit_note_date' => '2025-05-12',
            'items' => [['description' => 'Goodwill', 'quantity' => 1, 'unit_price' => '25.00']],
        ], $this->admin), $this->admin);

        $this->assertTrue(Money::equal($unallocated->allocated_amount, '0.00'));
        $this->assertTrue(Money::equal($this->ar->customerUnallocatedCreditNotes($this->customer->id), '25.00'));

        $this->creditNotes->apply($unallocated, [
            ['sales_invoice_id' => $invoice->id, 'amount' => '25.00'],
        ], $this->admin);

        $invoice->refresh();
        $this->assertTrue(Money::equal($invoice->amount_credited, '75.00'));
        $this->assertTrue(Money::equal($this->ar->customerUnallocatedCreditNotes($this->customer->id), '0.00'));
        $this->assertTrue(Money::equal($partial->fresh()->total_amount, '50.00'));
    }

    public function test_credit_note_cannot_exceed_invoice_outstanding(): void
    {
        $invoice = $this->makeInvoice('INV-CN-3', '40.00');

        $this->expectException(ValidationException::class);
        $this->creditNotes->createDraft([
            'customer_id' => $this->customer->id,
            'sales_invoice_id' => $invoice->id,
            'credit_note_date' => '2025-05-13',
            'items' => [['description' => 'Over', 'quantity' => 1, 'unit_price' => '50.00']],
        ], $this->admin);
    }

    public function test_duplicate_bill_item_debit_rejected(): void
    {
        $bill = $this->bills->post($this->bills->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_invoice_number' => 'SUP-INV-DUP',
            'bill_date' => '2025-05-14',
            'items' => [[
                'product_id' => $this->product->id,
                'quantity' => 2,
                'unit_price' => '25.00',
                'line_type' => 'inventory',
            ]],
        ], $this->admin), $this->admin);

        $billItem = $bill->items()->firstOrFail();

        $this->debitNotes->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_bill_id' => $bill->id,
            'debit_note_date' => '2025-05-14',
            'items' => [[
                'description' => 'First',
                'quantity' => 2,
                'unit_price' => '25.00',
                'line_type' => 'inventory',
                'supplier_bill_item_id' => $billItem->id,
            ]],
        ], $this->admin);

        $this->expectException(ValidationException::class);
        $this->debitNotes->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_bill_id' => $bill->id,
            'debit_note_date' => '2025-05-14',
            'items' => [[
                'description' => 'Duplicate qty',
                'quantity' => 1,
                'unit_price' => '25.00',
                'line_type' => 'inventory',
                'supplier_bill_item_id' => $billItem->id,
            ]],
        ], $this->admin);
    }

    public function test_credit_note_reversal_restores_outstanding(): void
    {
        $invoice = $this->makeInvoice('INV-CN-REV', '80.00');
        $originalInvoiceTotal = $invoice->total;

        $posted = $this->creditNotes->post($this->creditNotes->createDraft([
            'customer_id' => $this->customer->id,
            'sales_invoice_id' => $invoice->id,
            'credit_note_date' => '2025-05-15',
            'items' => [['description' => 'Rev', 'quantity' => 1, 'unit_price' => '80.00']],
        ], $this->admin), $this->admin);

        $reversal = $this->creditNotes->reverse($posted, $this->admin, 'reverse cn');
        $this->assertSame(SalesCreditNote::STATUS_POSTED, $reversal->status);
        $this->assertSame($posted->id, $reversal->reverses_id);
        $this->assertSame(SalesCreditNote::STATUS_REVERSED, $posted->fresh()->status);

        $invoice->refresh();
        $this->assertTrue(Money::equal($invoice->amount_credited, '0.00'));
        $this->assertTrue(Money::equal($invoice->outstandingAmount(), '80.00'));
        $this->assertTrue(Money::equal($invoice->total, $originalInvoiceTotal));

        $this->expectException(ValidationException::class);
        $this->creditNotes->reverse($posted->fresh(), $this->admin);
    }

    public function test_debit_note_create_post_expense_and_inventory_with_tax(): void
    {
        $bill = $this->bills->post($this->bills->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_invoice_number' => 'SUP-INV-DN-1',
            'bill_date' => '2025-05-16',
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 2,
                    'unit_price' => '50.00',
                    'tax_percent' => 10,
                    'line_type' => 'inventory',
                ],
                [
                    'description' => 'Freight',
                    'quantity' => 1,
                    'unit_price' => '20.00',
                    'line_type' => 'expense',
                ],
            ],
        ], $this->admin), $this->admin);

        $draft = $this->debitNotes->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_bill_id' => $bill->id,
            'debit_note_date' => '2025-05-17',
            'reason' => 'Short supply',
            'items' => [
                [
                    'description' => 'Inventory return',
                    'quantity' => 1,
                    'unit_price' => '50.00',
                    'tax_percent' => 10,
                    'line_type' => 'inventory',
                ],
                [
                    'description' => 'Freight clawback',
                    'quantity' => 1,
                    'unit_price' => '10.00',
                    'line_type' => 'expense',
                ],
            ],
        ], $this->admin);

        $posted = $this->debitNotes->post($draft, $this->admin);
        $this->assertSame(PurchaseDebitNote::STATUS_POSTED, $posted->status);
        $this->assertTrue(Money::equal($posted->journalEntry->total_debit, $posted->journalEntry->total_credit));

        $codes = $posted->journalEntry->load('lines.account')->lines->mapWithKeys(fn ($l) => [
            $l->account->code => Money::format(Money::isPositive($l->debit) ? $l->debit : $l->credit),
        ]);
        // total = 50+5 + 10 = 65
        $this->assertTrue(Money::equal($codes['2100'] ?? '0', '65.00')); // AP debit
        $this->assertTrue(Money::equal($codes['1300'] ?? '0', '50.00')); // inventory credit
        $this->assertTrue(Money::equal($codes['5200'] ?? '0', '10.00')); // expense credit
        $this->assertTrue(Money::equal($codes['1400'] ?? '0', '5.00')); // tax receivable credit

        $bill->refresh();
        $this->assertTrue(Money::equal($bill->amount_debited, '65.00'));
        $this->assertTrue(Money::equal($bill->outstandingAmount(), Money::format(Money::sub($bill->total_amount, '65.00', Money::SCALE))));
    }

    public function test_partial_debit_and_limit_rejection(): void
    {
        $bill = $this->bills->post($this->bills->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_invoice_number' => 'SUP-INV-DN-2',
            'bill_date' => '2025-05-18',
            'items' => [[
                'description' => 'Service',
                'quantity' => 1,
                'unit_price' => '100.00',
                'line_type' => 'expense',
            ]],
        ], $this->admin), $this->admin);

        $this->debitNotes->post($this->debitNotes->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_bill_id' => $bill->id,
            'debit_note_date' => '2025-05-18',
            'items' => [['description' => 'Partial', 'quantity' => 1, 'unit_price' => '40.00', 'line_type' => 'expense']],
        ], $this->admin), $this->admin);

        $bill->refresh();
        $this->assertTrue(Money::equal($bill->amount_debited, '40.00'));
        $this->assertTrue(Money::equal($bill->outstandingAmount(), '60.00'));

        $this->expectException(ValidationException::class);
        $this->debitNotes->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_bill_id' => $bill->id,
            'debit_note_date' => '2025-05-18',
            'items' => [['description' => 'Too much', 'quantity' => 1, 'unit_price' => '70.00', 'line_type' => 'expense']],
        ], $this->admin);
    }

    public function test_debit_note_reversal_and_closed_period_rejection(): void
    {
        $bill = $this->bills->post($this->bills->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_invoice_number' => 'SUP-INV-DN-3',
            'bill_date' => '2025-05-19',
            'items' => [['description' => 'Svc', 'quantity' => 1, 'unit_price' => '55.00', 'line_type' => 'expense']],
        ], $this->admin), $this->admin);

        $posted = $this->debitNotes->post($this->debitNotes->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_bill_id' => $bill->id,
            'debit_note_date' => '2025-05-19',
            'items' => [['description' => 'Adj', 'quantity' => 1, 'unit_price' => '55.00', 'line_type' => 'expense']],
        ], $this->admin), $this->admin);

        $this->debitNotes->reverse($posted, $this->admin, 'rev dn');
        $bill->refresh();
        $this->assertTrue(Money::equal($bill->amount_debited, '0.00'));
        $this->assertTrue(Money::equal($bill->outstandingAmount(), '55.00'));

        $draft = $this->debitNotes->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_bill_id' => $bill->id,
            'debit_note_date' => '2025-04-20',
            'items' => [['description' => 'Closed', 'quantity' => 1, 'unit_price' => '10.00', 'line_type' => 'expense']],
        ], $this->admin);
        $period = app(FiscalPeriodService::class)->resolvePeriodForDate('2025-04-20');
        app(FiscalPeriodService::class)->closePeriod($period, $this->admin);

        $this->expectException(ValidationException::class);
        $this->debitNotes->post($draft, $this->admin);
    }

    public function test_no_automatic_cash_movement_on_notes(): void
    {
        $bankBefore = DB::table('bank_transactions')->count();

        $invoice = $this->makeInvoice('INV-CN-CASH', '30.00');
        $cn = $this->creditNotes->post($this->creditNotes->createDraft([
            'customer_id' => $this->customer->id,
            'sales_invoice_id' => $invoice->id,
            'credit_note_date' => '2025-05-20',
            'items' => [['description' => 'No cash', 'quantity' => 1, 'unit_price' => '30.00']],
        ], $this->admin), $this->admin);

        $bill = $this->bills->post($this->bills->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_invoice_number' => 'SUP-INV-DN-CASH',
            'bill_date' => '2025-05-20',
            'items' => [['description' => 'Svc', 'quantity' => 1, 'unit_price' => '30.00', 'line_type' => 'expense']],
        ], $this->admin), $this->admin);

        $dn = $this->debitNotes->post($this->debitNotes->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_bill_id' => $bill->id,
            'debit_note_date' => '2025-05-20',
            'items' => [['description' => 'No cash', 'quantity' => 1, 'unit_price' => '30.00', 'line_type' => 'expense']],
        ], $this->admin), $this->admin);

        $this->assertSame($bankBefore, DB::table('bank_transactions')->count());

        $cashBankIds = ChartOfAccount::query()->whereIn('code', ['1100', '1111'])->pluck('id');
        $cnAccounts = $cn->journalEntry->lines()->pluck('account_id');
        $dnAccounts = $dn->journalEntry->lines()->pluck('account_id');
        $this->assertTrue($cnAccounts->intersect($cashBankIds)->isEmpty());
        $this->assertTrue($dnAccounts->intersect($cashBankIds)->isEmpty());
    }

    public function test_permissions_and_ui_routes(): void
    {
        $this->actingAs($this->admin)
            ->get(route('accounting.receivables.credit-notes.index'))
            ->assertOk();
        $this->actingAs($this->admin)
            ->get(route('accounting.payables.debit-notes.index'))
            ->assertOk();

        $viewer = $this->makeUserWithPermissions(['dashboard.view'], 'cn-viewer@example.com');
        $this->actingAs($viewer)
            ->get(route('accounting.receivables.credit-notes.index'))
            ->assertForbidden();
        $this->actingAs($viewer)
            ->get(route('accounting.payables.debit-notes.index'))
            ->assertForbidden();
    }

    public function test_historical_invoice_and_bill_totals_preserved(): void
    {
        $invoice = $this->makeInvoice('INV-HIST', '90.00');
        $original = $invoice->total;
        $this->creditNotes->post($this->creditNotes->createDraft([
            'customer_id' => $this->customer->id,
            'sales_invoice_id' => $invoice->id,
            'credit_note_date' => '2025-05-21',
            'items' => [['description' => 'Hist', 'quantity' => 1, 'unit_price' => '20.00']],
        ], $this->admin), $this->admin);
        $this->assertTrue(Money::equal($invoice->fresh()->total, $original));

        $bill = $this->bills->post($this->bills->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_invoice_number' => 'SUP-HIST',
            'bill_date' => '2025-05-21',
            'items' => [['description' => 'Hist', 'quantity' => 1, 'unit_price' => '90.00', 'line_type' => 'expense']],
        ], $this->admin), $this->admin);
        $billTotal = $bill->total_amount;
        $this->debitNotes->post($this->debitNotes->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_bill_id' => $bill->id,
            'debit_note_date' => '2025-05-21',
            'items' => [['description' => 'Hist', 'quantity' => 1, 'unit_price' => '20.00', 'line_type' => 'expense']],
        ], $this->admin), $this->admin);
        $this->assertTrue(Money::equal($bill->fresh()->total_amount, $billTotal));
    }

    public function test_concurrent_credit_note_applications_serialize(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite lacks reliable row-level locking for concurrency simulation.');
        }

        $invoice = $this->makeInvoice('INV-CONC', '100.00');
        $cn = $this->creditNotes->post($this->creditNotes->createDraft([
            'customer_id' => $this->customer->id,
            'credit_note_date' => '2025-05-22',
            'items' => [['description' => 'Conc', 'quantity' => 1, 'unit_price' => '100.00']],
        ], $this->admin), $this->admin);

        $ok = 0;
        $fail = 0;
        for ($i = 0; $i < 2; $i++) {
            try {
                $this->creditNotes->apply($cn->fresh(), [
                    ['sales_invoice_id' => $invoice->id, 'amount' => '100.00'],
                ], $this->admin);
                $ok++;
            } catch (ValidationException) {
                $fail++;
            }
        }

        $this->assertSame(1, $ok);
        $this->assertSame(1, $fail);
        $this->assertTrue(Money::equal($invoice->fresh()->amount_credited, '100.00'));
    }

    public function test_journal_balance_count_after_credit_and_debit(): void
    {
        $invoice = $this->makeInvoice('INV-GL', '50.00');
        $this->creditNotes->post($this->creditNotes->createDraft([
            'customer_id' => $this->customer->id,
            'sales_invoice_id' => $invoice->id,
            'credit_note_date' => '2025-05-23',
            'items' => [['description' => 'GL', 'quantity' => 1, 'unit_price' => '50.00']],
        ], $this->admin), $this->admin);

        $bill = $this->bills->post($this->bills->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_invoice_number' => 'SUP-GL',
            'bill_date' => '2025-05-23',
            'items' => [['description' => 'GL', 'quantity' => 1, 'unit_price' => '50.00', 'line_type' => 'expense']],
        ], $this->admin), $this->admin);

        $this->debitNotes->post($this->debitNotes->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_bill_id' => $bill->id,
            'debit_note_date' => '2025-05-23',
            'items' => [['description' => 'GL', 'quantity' => 1, 'unit_price' => '50.00', 'line_type' => 'expense']],
        ], $this->admin), $this->admin);

        $unbalanced = JournalEntry::query()
            ->where('status', JournalEntry::STATUS_POSTED)
            ->get()
            ->filter(fn (JournalEntry $j) => ! Money::equal($j->total_debit, $j->total_credit));

        $this->assertTrue($unbalanced->isEmpty());
        $this->assertNotNull(ChartOfAccount::query()->where('code', '4200')->first());
    }

    private function makeInvoice(string $number, string $total): SalesInvoice
    {
        return SalesInvoice::createTrusted([
            'invoice_number' => $number,
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'created_by' => $this->admin->id,
            'status' => SalesInvoice::STATUS_SUBMITTED,
            'invoice_date' => '2025-05-01',
            'due_date' => '2025-05-31',
            'total' => Money::round($total),
            'amount_paid' => 0,
            'amount_credited' => 0,
        ]);
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function makeUserWithPermissions(array $permissionSlugs, string $email): User
    {
        $user = User::query()->create([
            'name' => 'CN/DN Tester',
            'email' => $email,
            'password' => 'password',
            'role' => 'staff',
            'is_active' => true,
        ]);

        $role = Role::query()->firstOrCreate(
            ['slug' => 'test_cn_'.md5($email)],
            ['name' => 'Test CN', 'description' => 'Test', 'is_active' => true]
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
