<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class Phase5SalesDashboardTest extends TestCase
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
            'email' => 'dash-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'Main WH',
            'code' => 'MWH-DASH',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-DASH',
            'name' => 'Dashboard Customer',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'DASH-SKU',
            'name' => 'Dashboard Product',
            'unit' => 'pcs',
            'cost_price' => 5,
            'sell_price' => 12,
            'reorder_level' => 5,
            'is_active' => true,
        ]);

        WarehouseStock::createTrusted([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'quantity' => 50,
            'reserved_quantity' => 0,
            'average_cost' => 5,
        ]);

        Auth::login($this->admin);
    }

    public function test_dashboard_shows_kpis_for_sales_orders(): void
    {
        $order = app(SalesOrderService::class)->createDraft([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
        ], [[
            'product_id' => $this->product->id,
            'quantity' => 2,
            'unit_price' => 12,
            'discount_percent' => 0,
            'tax_percent' => 0,
        ]]);
        app(SalesOrderService::class)->submit($order);

        $this->actingAs($this->admin)
            ->get(route('sales.dashboard'))
            ->assertOk()
            ->assertSee('Sales Dashboard')
            ->assertSee('Pending approvals')
            ->assertSee($order->order_number);
    }

    public function test_reports_hub_and_order_register_with_csv(): void
    {
        $order = app(SalesOrderService::class)->createDraft([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
        ], [[
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => 12,
            'discount_percent' => 0,
            'tax_percent' => 0,
        ]]);

        $this->actingAs($this->admin)
            ->get(route('sales.reports'))
            ->assertOk()
            ->assertSee('SO Register')
            ->assertSee('Sales Returns');

        $this->actingAs($this->admin)
            ->get(route('sales.reports.orders'))
            ->assertOk()
            ->assertSee($order->order_number);

        $csv = $this->actingAs($this->admin)
            ->get(route('sales.reports.orders', ['export' => 1]));
        $csv->assertOk();
        $this->assertStringContainsString('order_number', $csv->streamedContent());
        $this->assertStringContainsString($order->order_number, $csv->streamedContent());
    }

    public function test_summary_and_customer_product_reports(): void
    {
        app(SalesOrderService::class)->createDraft([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
        ], [[
            'product_id' => $this->product->id,
            'quantity' => 3,
            'unit_price' => 10,
            'discount_percent' => 0,
            'tax_percent' => 0,
        ]]);

        // Move out of draft so value aggregates include it
        SalesOrder::query()->update(['status' => SalesOrder::STATUS_APPROVED]);

        $this->actingAs($this->admin)
            ->get(route('sales.reports.summary'))
            ->assertOk()
            ->assertSee('Total value');

        $this->actingAs($this->admin)
            ->get(route('sales.reports.customer'))
            ->assertOk()
            ->assertSee('Dashboard Customer');

        $this->actingAs($this->admin)
            ->get(route('sales.reports.product'))
            ->assertOk()
            ->assertSee('DASH-SKU');

        $this->actingAs($this->admin)
            ->get(route('sales.reports.dispatch'))
            ->assertOk();

        $this->actingAs($this->admin)
            ->get(route('sales.reports.delivery'))
            ->assertOk();

        $this->actingAs($this->admin)
            ->get(route('sales.reports.returns'))
            ->assertOk();

        $this->actingAs($this->admin)
            ->get(route('sales.reports.quotations'))
            ->assertOk();
    }

    public function test_guest_cannot_view_dashboard(): void
    {
        Auth::logout();

        $this->get(route('sales.dashboard'))->assertRedirect(route('login'));
    }
}
