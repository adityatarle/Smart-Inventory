<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SalesApprovalService;
use App\Services\SalesInvoiceService;
use App\Services\SalesOrderService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Phase 5.12.2 — one invoice per sales order.
 * PHPUnit uses sqlite; MySQL parallel lock contention is not claimed here.
 */
class Phase512InvoiceUniquenessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Warehouse $warehouse;

    private Customer $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'inv-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'INV WH',
            'code' => 'INV-WH',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-INV',
            'name' => 'Invoice Customer',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'INV-SKU',
            'name' => 'Invoice Product',
            'unit' => 'pcs',
            'cost_price' => 5,
            'sell_price' => 12,
            'reorder_level' => 1,
            'is_active' => true,
        ]);

        Auth::login($this->admin);
    }

    public function test_reports_phpunit_database_driver(): void
    {
        $this->assertContains(DB::getDriverName(), ['sqlite', 'mysql']);
    }

    public function test_first_invoice_from_sales_order(): void
    {
        $order = $this->approvedOrder(3);

        $result = app(SalesInvoiceService::class)->createFromSalesOrder($order);

        $this->assertTrue($result['created']);
        $this->assertSame($order->id, (int) $result['invoice']->sales_order_id);
        $this->assertSame(1, SalesInvoice::query()->count());
        $this->assertEquals((float) $order->total, (float) $result['invoice']->total);
        $this->assertSame(1, $result['invoice']->items()->count());
        $this->assertSame(3, (int) $result['invoice']->items->first()->quantity);
    }

    public function test_repeated_create_returns_existing_invoice(): void
    {
        $order = $this->approvedOrder(2);
        $svc = app(SalesInvoiceService::class);

        $first = $svc->createFromSalesOrder($order);
        $second = $svc->createFromSalesOrder($order->fresh());

        $this->assertTrue($first['created']);
        $this->assertFalse($second['created']);
        $this->assertSame($first['invoice']->id, $second['invoice']->id);
        $this->assertSame(1, SalesInvoice::query()->count());
    }

    public function test_two_sales_orders_can_each_have_an_invoice(): void
    {
        $a = $this->approvedOrder(1);
        $b = $this->approvedOrder(2);
        $svc = app(SalesInvoiceService::class);

        $invA = $svc->createFromSalesOrder($a)['invoice'];
        $invB = $svc->createFromSalesOrder($b)['invoice'];

        $this->assertNotSame($invA->id, $invB->id);
        $this->assertSame(2, SalesInvoice::query()->count());
    }

    public function test_multiple_null_sales_order_id_invoices_allowed(): void
    {
        $svc = app(SalesInvoiceService::class);

        $svc->createManual([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'sales_order_id' => null,
        ], [[
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => 10,
        ]]);

        $svc->createManual([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'sales_order_id' => null,
        ], [[
            'product_id' => $this->product->id,
            'quantity' => 2,
            'unit_price' => 8,
        ]]);

        $this->assertSame(2, SalesInvoice::query()->whereNull('sales_order_id')->count());
    }

    public function test_database_unique_rejects_duplicate_non_null_sales_order_id(): void
    {
        $order = $this->approvedOrder(1);
        app(SalesInvoiceService::class)->createFromSalesOrder($order);

        $this->expectException(QueryException::class);

        SalesInvoice::createTrusted([
            'invoice_number' => 'INV-DUP-TEST',
            'sales_order_id' => $order->id,
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'created_by' => $this->admin->id,
            'status' => 'submitted',
            'invoice_date' => now()->toDateString(),
            'total' => 1,
            'amount_paid' => 0,
        ]);

    }

    public function test_manual_create_with_existing_order_link_rejected(): void
    {
        $order = $this->approvedOrder(1);
        app(SalesInvoiceService::class)->createFromSalesOrder($order);

        $this->expectException(ValidationException::class);

        app(SalesInvoiceService::class)->createManual([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'sales_order_id' => $order->id,
        ], [[
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => 12,
        ]]);
    }

    public function test_http_create_invoice_is_idempotent(): void
    {
        $order = $this->approvedOrder(1);

        $this->actingAs($this->admin)
            ->post(route('sales-orders.invoice', $order))
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->post(route('sales-orders.invoice', $order))
            ->assertRedirect();

        $this->assertSame(1, SalesInvoice::query()->count());
    }

    public function test_invoice_create_rolls_back_when_line_insert_fails(): void
    {
        $order = $this->approvedOrder(1);

        SalesInvoiceItem::creating(function () {
            throw new \RuntimeException('Forced line insert failure for rollback test.');
        });

        try {
            app(SalesInvoiceService::class)->createFromSalesOrder($order->fresh(['items']));
            $this->fail('Expected failure creating invoice when line insert fails');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Forced line insert failure', $e->getMessage());
        }

        $this->assertSame(0, SalesInvoice::query()->count());
    }

    public function test_cancelled_order_cannot_be_invoiced(): void
    {
        $order = $this->approvedOrder(1);
        $order->updateTrusted(['status' => SalesOrder::STATUS_CANCELLED]);


        $this->expectException(ValidationException::class);
        app(SalesInvoiceService::class)->createFromSalesOrder($order->fresh());
    }

    public function test_mysql_parallel_invoice_lock_skipped_on_sqlite(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped(
                'Parallel MySQL InnoDB lock contention for invoice creation is not verified under phpunit sqlite.'
            );
        }

        $order = $this->approvedOrder(1);
        $a = app(SalesInvoiceService::class)->createFromSalesOrder($order);
        $b = app(SalesInvoiceService::class)->createFromSalesOrder($order->fresh());
        $this->assertSame($a['invoice']->id, $b['invoice']->id);
    }

    private function approvedOrder(int $qty): SalesOrder
    {
        $orderSvc = app(SalesOrderService::class);
        $order = $orderSvc->createDraft([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
        ], [[
            'product_id' => $this->product->id,
            'quantity' => $qty,
            'unit_price' => 12,
            'discount_percent' => 0,
            'tax_percent' => 0,
        ]]);

        $order = $orderSvc->submit($order);
        app(SalesApprovalService::class)->approve($order);

        return $order->fresh(['items']);
    }
}
