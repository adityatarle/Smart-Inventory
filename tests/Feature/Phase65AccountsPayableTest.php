<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\ChartOfAccount;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountsPayableService;
use App\Services\Accounting\BankAccountService;
use App\Services\Accounting\FiscalPeriodService;
use App\Services\Accounting\PayablesAgeingService;
use App\Services\Accounting\SupplierBillService;
use App\Services\Accounting\SupplierPaymentService;
use App\Services\Accounting\SupplierStatementService;
use App\Support\Money;
use Database\Seeders\AccountingFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase65AccountsPayableTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private SupplierBillService $bills;

    private SupplierPaymentService $payments;

    private AccountsPayableService $ap;

    private BankAccountService $bankAccounts;

    private BankAccount $bankBook;

    private Supplier $supplier;

    private Warehouse $warehouse;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUserWithPermissions([
            'supplier_bills.view', 'supplier_bills.create', 'supplier_bills.update', 'supplier_bills.post', 'supplier_bills.reverse',
            'supplier_payments.view', 'supplier_payments.create', 'supplier_payments.update',
            'supplier_payments.post', 'supplier_payments.reverse', 'supplier_payments.allocate',
            'payables.view', 'payables.ageing', 'supplier_statements.view',
            'bank_accounts.view', 'bank_accounts.create', 'bank_accounts.manage',
            'bank_transactions.view', 'bank_transactions.create', 'bank_transactions.post', 'bank_transactions.reverse',
            'accounting.view', 'journals.view', 'journals.create', 'journals.post', 'journals.reverse',
            'accounts.view', 'accounts.create', 'accounts.manage', 'fiscal_years.manage', 'general_ledger.view',
        ], 'ap-admin@example.com');

        Auth::login($this->admin);
        $this->seed(AccountingFoundationSeeder::class);

        app(FiscalPeriodService::class)->createFiscalYear([
            'name' => 'FY 2025-27',
            'starts_on' => '2025-04-01',
            'ends_on' => '2027-03-31',
        ], $this->admin);

        $this->bankAccounts = app(BankAccountService::class);
        $this->bills = app(SupplierBillService::class);
        $this->payments = app(SupplierPaymentService::class);
        $this->ap = app(AccountsPayableService::class);

        $bankGl = ChartOfAccount::query()->where('code', '1111')->firstOrFail();
        $this->bankBook = $this->bankAccounts->create([
            'name' => 'AP Bank',
            'account_type' => BankAccount::TYPE_BANK,
            'chart_of_account_id' => $bankGl->id,
            'bank_name' => 'HDFC',
            'account_number' => '111122223333',
            'opening_balance' => '20000.00',
            'opening_balance_date' => '2025-04-01',
        ], $this->admin);

        $this->warehouse = Warehouse::query()->create(['name' => 'AP WH', 'code' => 'AP-WH', 'is_active' => true]);
        $this->supplier = Supplier::query()->create(['code' => 'SUP-AP', 'name' => 'AP Supplier', 'is_active' => true]);
        $this->product = Product::query()->create([
            'sku' => 'AP-SKU',
            'name' => 'AP Product',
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

    public function test_bill_create_post_and_duplicate_invoice_rejection(): void
    {
        $draft = $this->bills->createDraft($this->expenseBillPayload('INV-1', '100.00'), $this->admin);
        $this->assertSame(SupplierBill::STATUS_DRAFT, $draft->status);

        $posted = $this->bills->post($draft, $this->admin);
        $this->assertSame(SupplierBill::STATUS_POSTED, $posted->status);
        $this->assertNotNull($posted->journal_entry_id);
        $this->assertTrue(Money::equal($posted->journalEntry->total_debit, $posted->journalEntry->total_credit));

        $dup = $this->bills->createDraft($this->expenseBillPayload('INV-1', '50.00'), $this->admin);
        $this->expectException(ValidationException::class);
        $this->bills->post($dup, $this->admin);
    }

    public function test_po_grn_matching_partial_and_excess_rejection(): void
    {
        [$po, $grn, $poItem, $grnItem] = $this->makePoAndGrn(10, '12.5000');

        $bill = $this->bills->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_invoice_number' => 'INV-MATCH-1',
            'bill_date' => '2025-05-10',
            'due_date' => '2025-06-10',
            'purchase_order_id' => $po->id,
            'goods_receipt_id' => $grn->id,
            'items' => [[
                'product_id' => $this->product->id,
                'description' => 'Matched',
                'quantity' => 4,
                'unit_price' => '12.5000',
                'line_type' => 'inventory',
                'purchase_order_item_id' => $poItem->id,
                'goods_receipt_item_id' => $grnItem->id,
            ]],
        ], $this->admin);
        $posted = $this->bills->post($bill, $this->admin);
        $this->assertSame(SupplierBill::STATUS_POSTED, $posted->status);

        try {
            $this->bills->createDraft([
                'supplier_id' => $this->supplier->id,
                'supplier_invoice_number' => 'INV-MATCH-2',
                'bill_date' => '2025-05-11',
                'purchase_order_id' => $po->id,
                'goods_receipt_id' => $grn->id,
                'items' => [[
                    'product_id' => $this->product->id,
                    'quantity' => 7,
                    'unit_price' => '12.5000',
                    'line_type' => 'inventory',
                    'purchase_order_item_id' => $poItem->id,
                    'goods_receipt_item_id' => $grnItem->id,
                ]],
            ], $this->admin);
            $this->fail('Expected excess quantity rejection');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('matching', $e->errors());
        }

        try {
            $this->bills->createDraft([
                'supplier_id' => $this->supplier->id,
                'supplier_invoice_number' => 'INV-MATCH-3',
                'bill_date' => '2025-05-11',
                'purchase_order_id' => $po->id,
                'goods_receipt_id' => $grn->id,
                'items' => [[
                    'product_id' => $this->product->id,
                    'quantity' => 1,
                    'unit_price' => '15.0000',
                    'line_type' => 'inventory',
                    'purchase_order_item_id' => $poItem->id,
                    'goods_receipt_item_id' => $grnItem->id,
                ]],
            ], $this->admin);
            $this->fail('Expected price mismatch rejection');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('matching', $e->errors());
        }

        $po->refresh();
        $grn->refresh();
        $this->assertSame(10, (int) $poItem->fresh()->quantity);
        $this->assertSame(10, (int) $grnItem->fresh()->accepted_quantity);
    }

    public function test_inventory_expense_and_tax_accounts_on_post(): void
    {
        $bill = $this->bills->post($this->bills->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_invoice_number' => 'INV-TAX',
            'bill_date' => '2025-05-12',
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

        $journal = $bill->journalEntry->load('lines.account');
        $codes = $journal->lines->mapWithKeys(fn ($l) => [
            $l->account->code => Money::format(Money::isPositive($l->debit) ? $l->debit : $l->credit),
        ]);

        $this->assertTrue(Money::equal($codes['1300'] ?? '0', '100.00')); // inventory subtotal
        $this->assertTrue(Money::equal($codes['5200'] ?? '0', '20.00')); // expense
        $this->assertTrue(Money::equal($codes['1400'] ?? '0', '10.00')); // tax receivable
        $this->assertTrue(Money::equal($codes['2100'] ?? '0', '130.00')); // AP
        $this->assertTrue(Money::equal($journal->total_debit, $journal->total_credit));
    }

    public function test_partial_multi_bill_payments_and_advances(): void
    {
        $b1 = $this->bills->post($this->bills->createDraft($this->expenseBillPayload('INV-P1', '100.00'), $this->admin), $this->admin);
        $b2 = $this->bills->post($this->bills->createDraft($this->expenseBillPayload('INV-P2', '80.00'), $this->admin), $this->admin);

        $pay = $this->payments->post($this->payments->createDraft([
            'supplier_id' => $this->supplier->id,
            'bank_account_id' => $this->bankBook->id,
            'payment_date' => '2025-05-20',
            'amount' => '150.00',
            'payment_method' => 'bank_transfer',
            'allocations' => [
                ['supplier_bill_id' => $b1->id, 'amount' => '60.00'],
                ['supplier_bill_id' => $b2->id, 'amount' => '80.00'],
            ],
        ], $this->admin), $this->admin);

        $this->assertTrue(Money::equal($pay->allocated_amount, '140.00'));
        $this->assertTrue(Money::equal($pay->unallocatedAmount(), '10.00'));
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->bankBook->fresh()), '19850.00'));
        $this->assertTrue($this->bankAccounts->balancesReconcile($this->bankBook->fresh()));

        $b1->refresh();
        $b2->refresh();
        $this->assertSame(SupplierBill::STATUS_PARTIALLY_PAID, $b1->status);
        $this->assertSame(SupplierBill::STATUS_PAID, $b2->status);

        $advance = $this->payments->post($this->payments->createDraft([
            'supplier_id' => $this->supplier->id,
            'bank_account_id' => $this->bankBook->id,
            'payment_date' => '2025-05-21',
            'amount' => '50.00',
            'payment_method' => 'cash',
        ], $this->admin), $this->admin);

        $this->payments->allocate($advance, [
            ['supplier_bill_id' => $b1->id, 'amount' => '40.00'],
        ], $this->admin);

        $b1->refresh();
        $this->assertTrue(Money::equal($b1->amount_paid, '100.00'));
        $this->assertSame(SupplierBill::STATUS_PAID, $b1->status);
        $this->assertTrue(Money::equal($this->ap->supplierUnallocatedAdvances($this->supplier->id), '20.00'));
    }

    public function test_over_allocation_and_cross_supplier_rejection(): void
    {
        $bill = $this->bills->post($this->bills->createDraft($this->expenseBillPayload('INV-X', '50.00'), $this->admin), $this->admin);
        $advance = $this->payments->post($this->payments->createDraft([
            'supplier_id' => $this->supplier->id,
            'bank_account_id' => $this->bankBook->id,
            'payment_date' => '2025-05-22',
            'amount' => '40.00',
            'payment_method' => 'cash',
        ], $this->admin), $this->admin);

        $this->expectException(ValidationException::class);
        $this->payments->allocate($advance, [
            ['supplier_bill_id' => $bill->id, 'amount' => '45.00'],
        ], $this->admin);
    }

    public function test_cross_supplier_allocation_rejected(): void
    {
        $other = Supplier::query()->create(['code' => 'SUP-B', 'name' => 'Other', 'is_active' => true]);
        $bill = $this->bills->post($this->bills->createDraft([
            ...$this->expenseBillPayload('INV-OTHER', '30.00'),
            'supplier_id' => $other->id,
        ], $this->admin), $this->admin);

        $this->expectException(ValidationException::class);
        $this->payments->createDraft([
            'supplier_id' => $this->supplier->id,
            'bank_account_id' => $this->bankBook->id,
            'payment_date' => '2025-05-22',
            'amount' => '30.00',
            'payment_method' => 'cash',
            'allocations' => [['supplier_bill_id' => $bill->id, 'amount' => '30.00']],
        ], $this->admin);
    }

    public function test_payment_and_bill_reversal(): void
    {
        $bill = $this->bills->post($this->bills->createDraft($this->expenseBillPayload('INV-REV', '75.00'), $this->admin), $this->admin);
        $pay = $this->payments->post($this->payments->createDraft([
            'supplier_id' => $this->supplier->id,
            'bank_account_id' => $this->bankBook->id,
            'payment_date' => '2025-05-23',
            'amount' => '75.00',
            'payment_method' => 'bank_transfer',
            'allocations' => [['supplier_bill_id' => $bill->id, 'amount' => '75.00']],
        ], $this->admin), $this->admin);

        $this->payments->reverse($pay, $this->admin, 'rev pay');
        $bill->refresh();
        $this->assertTrue(Money::equal($bill->amount_paid, '0.00'));
        $this->assertSame(SupplierBill::STATUS_POSTED, $bill->status);
        $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->bankBook->fresh()), '20000.00'));

        $this->bills->reverse($bill->fresh(), $this->admin, 'rev bill');
        $this->assertSame(SupplierBill::STATUS_REVERSED, $bill->fresh()->status);
    }

    public function test_closed_period_rejects_bill_post(): void
    {
        $draft = $this->bills->createDraft($this->expenseBillPayload('INV-CL', '10.00', '2025-04-15'), $this->admin);
        $period = app(FiscalPeriodService::class)->resolvePeriodForDate('2025-04-15');
        app(FiscalPeriodService::class)->closePeriod($period, $this->admin);

        $this->expectException(ValidationException::class);
        $this->bills->post($draft, $this->admin);
    }

    public function test_ageing_statement_permissions_and_routes(): void
    {
        $this->bills->post($this->bills->createDraft($this->expenseBillPayload('INV-AGE', '100.00', '2025-04-10', '2025-04-15'), $this->admin), $this->admin);
        $ageing = app(PayablesAgeingService::class)->report('2025-08-20', $this->supplier->id);
        $this->assertTrue(Money::equal($ageing['totals']['grand'], '100.00'));

        $statement = app(SupplierStatementService::class)->statement($this->supplier, '2025-04-01', '2025-08-31');
        $this->assertTrue(Money::equal($statement['closing'], '100.00'));

        $this->actingAs($this->admin)->get(route('accounting.payables.dashboard'))->assertOk();
        $this->actingAs($this->admin)->get(route('accounting.payables.bills.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('accounting.payables.payments.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('accounting.payables.ageing.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('accounting.payables.statements.show', $this->supplier))->assertOk();

        $viewer = $this->makeUserWithPermissions(['dashboard.view'], 'ap-none@example.com');
        $this->actingAs($viewer)->get(route('accounting.payables.dashboard'))->assertForbidden();
    }

    public function test_journal_failure_rolls_back_payment_post(): void
    {
        $draft = $this->payments->createDraft([
            'supplier_id' => $this->supplier->id,
            'bank_account_id' => $this->bankBook->id,
            'payment_date' => '2025-05-25',
            'amount' => '33.00',
            'payment_method' => 'cash',
        ], $this->admin);

        DB::table('system_account_mappings')->where('mapping_key', 'accounts_payable')->delete();
        DB::table('system_account_mappings')->where('mapping_key', 'supplier_advances')->delete();

        try {
            $this->payments->post($draft, $this->admin);
            $this->fail('Expected mapping failure');
        } catch (\Throwable $e) {
            $this->assertSame(SupplierPayment::STATUS_DRAFT, $draft->fresh()->status);
            $this->assertNull($draft->fresh()->journal_entry_id);
            $this->assertTrue(Money::equal($this->bankAccounts->calculateBalance($this->bankBook->fresh()), '20000.00'));
            $this->assertSame(0, JournalEntry::query()->where('source_type', SupplierPayment::class)->count());
        }
    }

    public function test_historical_po_grn_preserved_after_billing(): void
    {
        [$po, $grn, $poItem, $grnItem] = $this->makePoAndGrn(5, '8.0000');
        $poTotal = Money::format($po->total);
        $accepted = (int) $grnItem->accepted_quantity;

        $this->bills->post($this->bills->createDraft([
            'supplier_id' => $this->supplier->id,
            'supplier_invoice_number' => 'INV-HIST',
            'bill_date' => '2025-05-26',
            'purchase_order_id' => $po->id,
            'goods_receipt_id' => $grn->id,
            'items' => [[
                'product_id' => $this->product->id,
                'quantity' => 5,
                'unit_price' => '8.0000',
                'line_type' => 'inventory',
                'purchase_order_item_id' => $poItem->id,
                'goods_receipt_item_id' => $grnItem->id,
            ]],
        ], $this->admin), $this->admin);

        $this->assertTrue(Money::equal($po->fresh()->total, $poTotal));
        $this->assertSame($accepted, (int) $grnItem->fresh()->accepted_quantity);
        $this->assertSame(GoodsReceipt::STATUS_SUBMITTED, $grn->fresh()->status);
    }

    private function expenseBillPayload(string $invoice, string $amount, string $billDate = '2025-05-10', ?string $due = null): array
    {
        return [
            'supplier_id' => $this->supplier->id,
            'supplier_invoice_number' => $invoice,
            'bill_date' => $billDate,
            'due_date' => $due ?? '2025-06-10',
            'items' => [[
                'description' => 'Expense line',
                'quantity' => 1,
                'unit_price' => $amount,
                'line_type' => 'expense',
            ]],
        ];
    }

    /**
     * @return array{0:PurchaseOrder,1:GoodsReceipt,2:PurchaseOrderItem,3:GoodsReceiptItem}
     */
    private function makePoAndGrn(int $qty, string $unitCost): array
    {
        $po = PurchaseOrder::query()->create([
            'order_number' => 'PO-AP-'.uniqid(),
            'warehouse_id' => $this->warehouse->id,
            'ordered_by' => $this->admin->id,
            'supplier_id' => $this->supplier->id,
            'supplier_name' => $this->supplier->name,
            'order_date' => '2025-05-01',
            'status' => PurchaseOrder::STATUS_FULLY_RECEIVED,
            'total' => Money::round(Money::mul($qty, $unitCost, 8)),
            'subtotal' => Money::round(Money::mul($qty, $unitCost, 8)),
        ]);
        $poItem = PurchaseOrderItem::query()->create([
            'purchase_order_id' => $po->id,
            'product_id' => $this->product->id,
            'quantity' => $qty,
            'received_quantity' => $qty,
            'unit_cost' => Money::round($unitCost, 4),
            'line_total' => Money::round(Money::mul($qty, $unitCost, 8)),
        ]);
        $grn = GoodsReceipt::query()->create([
            'document_number' => 'GRN-AP-'.uniqid(),
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'status' => GoodsReceipt::STATUS_SUBMITTED,
            'receipt_date' => '2025-05-05',
            'created_by' => $this->admin->id,
            'submitted_by' => $this->admin->id,
            'submitted_at' => now(),
        ]);
        $grnItem = GoodsReceiptItem::query()->create([
            'goods_receipt_id' => $grn->id,
            'purchase_order_item_id' => $poItem->id,
            'product_id' => $this->product->id,
            'ordered_quantity' => $qty,
            'received_quantity' => $qty,
            'accepted_quantity' => $qty,
            'rejected_quantity' => 0,
            'unit_cost' => Money::round($unitCost, 4),
        ]);

        return [$po, $grn, $poItem, $grnItem];
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function makeUserWithPermissions(array $permissionSlugs, string $email): User
    {
        $user = User::query()->create([
            'name' => 'AP Tester',
            'email' => $email,
            'password' => 'password',
            'role' => 'staff',
            'is_active' => true,
        ]);

        $role = Role::query()->firstOrCreate(
            ['slug' => 'test_ap_'.md5($email)],
            ['name' => 'Test AP', 'description' => 'Test', 'is_active' => true]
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
