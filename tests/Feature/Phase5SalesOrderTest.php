<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\QuotationService;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase5SalesOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $unauthorized;

    private Warehouse $warehouse;

    private Customer $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'so-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->unauthorized = User::query()->create([
            'name' => 'Viewer',
            'email' => 'so-viewer@example.com',
            'password' => 'password',
            'role' => 'customer',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'Main WH',
            'code' => 'MWH-SO',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-SO',
            'name' => 'Order Customer',
            'billing_address' => '10 Bill Rd',
            'shipping_address' => '20 Ship Rd',
            'payment_terms' => 'Net 30',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'SO-SKU',
            'name' => 'Order Product',
            'description' => 'Ordered widget',
            'unit' => 'pcs',
            'cost_price' => 5,
            'sell_price' => 12,
            'reorder_level' => 5,
            'is_active' => true,
        ]);

        Auth::login($this->admin);
    }

    public function test_create_sales_order_draft_with_totals(): void
    {
        $svc = app(SalesOrderService::class);
        $order = $svc->createDraft($this->header(), [$this->line(4, 12, 0, 10)]);

        $this->assertSame(SalesOrder::STATUS_DRAFT, $order->status);
        $this->assertSame('10 Bill Rd', $order->billing_address);
        $this->assertSame('Net 30', $order->payment_terms);
        $this->assertEquals(48.00, (float) $order->subtotal);
        $this->assertEquals(4.80, (float) $order->tax_amount);
        $this->assertEquals(52.80, (float) $order->total);
        $this->assertSame('SO-SKU', $order->items->first()->sku);
    }

    public function test_edit_draft_and_reject_edit_after_submit(): void
    {
        $svc = app(SalesOrderService::class);
        $order = $svc->createDraft($this->header(), [$this->line(2, 10)]);
        $order = $svc->updateDraft($order, $this->header(), [$this->line(3, 10)]);
        $this->assertEquals(30.00, (float) $order->total);

        $svc->submit($order);
        $this->expectException(ValidationException::class);
        $svc->updateDraft($order->fresh(), $this->header(), [$this->line(1, 10)]);
    }

    public function test_submit_for_approval(): void
    {
        $svc = app(SalesOrderService::class);
        $order = $svc->createDraft($this->header(), [$this->line()]);
        $order = $svc->submit($order);

        $this->assertSame(SalesOrder::STATUS_PENDING_APPROVAL, $order->status);
        $this->assertNotNull($order->submitted_by);
        $this->assertNotNull($order->submitted_at);
    }

    public function test_cancel_draft_order(): void
    {
        $svc = app(SalesOrderService::class);
        $order = $svc->createDraft($this->header(), [$this->line()]);
        $order = $svc->cancel($order, 'Customer changed mind');

        $this->assertSame(SalesOrder::STATUS_CANCELLED, $order->status);
        $this->assertSame('Customer changed mind', $order->cancellation_reason);
    }

    public function test_quotation_conversion_creates_draft_sales_order(): void
    {
        $qtSvc = app(QuotationService::class);
        $quotation = $qtSvc->createDraft([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'quotation_date' => now()->toDateString(),
            'valid_until' => now()->addDays(10)->toDateString(),
        ], [$this->line(2, 15, 0, 0)]);
        $qtSvc->send($quotation);
        $qtSvc->accept($quotation->fresh());

        $order = $qtSvc->convertToSalesOrder($quotation->fresh());

        $this->assertSame(SalesOrder::STATUS_DRAFT, $order->status);
        $this->assertSame($quotation->id, $order->quotation_id);
        $this->assertEquals(30.00, (float) $order->total);
        $this->assertSame(Quotation::STATUS_CONVERTED, $quotation->fresh()->status);
    }

    public function test_unauthorized_create_rejected(): void
    {
        $this->actingAs($this->unauthorized)
            ->get(route('sales-orders.create'))
            ->assertForbidden();
    }

    public function test_http_create_list_and_print(): void
    {
        $this->actingAs($this->admin)
            ->post(route('sales-orders.store'), array_merge($this->header(), [
                'items' => [$this->line(1, 20)],
            ]))
            ->assertRedirect();

        $order = SalesOrder::query()->first();
        $this->assertNotNull($order);

        $this->actingAs($this->admin)
            ->get(route('sales-orders.index'))
            ->assertOk()
            ->assertSee($order->order_number);

        $this->actingAs($this->admin)
            ->get(route('sales-orders.print', $order))
            ->assertOk()
            ->assertSee($order->order_number);
    }

    public function test_customer_order_history_visible_on_show_list(): void
    {
        $svc = app(SalesOrderService::class);
        $svc->createDraft($this->header(), [$this->line()]);
        $svc->createDraft($this->header(), [$this->line(2, 8)]);

        $this->actingAs($this->admin)
            ->get(route('sales-orders.index', ['customer_id' => $this->customer->id]))
            ->assertOk()
            ->assertSee('Order Customer');

        $this->assertSame(2, SalesOrder::query()->where('customer_id', $this->customer->id)->count());
    }

    private function header(): array
    {
        return [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
            'expected_delivery_date' => now()->addDays(7)->toDateString(),
            'notes' => 'Test SO',
        ];
    }

    private function line(int $qty = 1, float $price = 10, float $disc = 0, float $tax = 0): array
    {
        return [
            'product_id' => $this->product->id,
            'quantity' => $qty,
            'unit_price' => $price,
            'discount_percent' => $disc,
            'tax_percent' => $tax,
        ];
    }
}
