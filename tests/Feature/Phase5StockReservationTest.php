<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\SalesApprovalService;
use App\Services\SalesOrderService;
use App\Services\StockReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase5StockReservationTest extends TestCase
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
            'email' => 'rsv-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'Main WH',
            'code' => 'MWH-RSV',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-RSV',
            'name' => 'Reserve Customer',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'RSV-SKU',
            'name' => 'Reserve Product',
            'unit' => 'pcs',
            'cost_price' => 5,
            'sell_price' => 12,
            'reorder_level' => 5,
            'is_active' => true,
        ]);

        WarehouseStock::createTrusted([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'quantity' => 100,
            'reserved_quantity' => 0,
            'average_cost' => 5,
        ]);

        Auth::login($this->admin);
    }

    public function test_reserve_available_stock(): void
    {
        $order = $this->approvedOrder(10);
        $reservation = app(StockReservationService::class)->reserveForOrder($order);

        $stock = $this->stock();
        $this->assertSame(StockReservation::STATUS_ACTIVE, $reservation->status);
        $this->assertSame(100, (int) $stock->quantity); // physical unchanged
        $this->assertSame(10, (int) $stock->reserved_quantity);
        $this->assertSame(90, $stock->availableQuantity());
        $this->assertSame(SalesOrder::STATUS_PROCESSING, $order->fresh()->status);
        $this->assertSame(10, (int) $order->items()->first()->reserved_quantity);
    }

    public function test_prevent_over_reservation(): void
    {
        $order = $this->approvedOrder(150);

        try {
            app(StockReservationService::class)->reserveForOrder($order);
            $this->fail('Expected ValidationException for over-reservation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stock', $e->errors());
        }

        $stock = $this->stock();
        $this->assertSame(0, (int) $stock->reserved_quantity);
        $this->assertSame(SalesOrder::STATUS_APPROVED, $order->fresh()->status);
    }

    public function test_release_reservation_on_cancellation(): void
    {
        $order = $this->approvedOrder(25);
        app(StockReservationService::class)->reserveForOrder($order);
        $this->assertSame(25, (int) $this->stock()->reserved_quantity);

        app(SalesOrderService::class)->cancel($order->fresh(), 'Customer cancelled');

        $stock = $this->stock();
        $this->assertSame(0, (int) $stock->reserved_quantity);
        $this->assertSame(100, (int) $stock->quantity);
        $this->assertSame(SalesOrder::STATUS_CANCELLED, $order->fresh()->status);

        $reservation = StockReservation::query()->where('sales_order_id', $order->id)->first();
        $this->assertSame(StockReservation::STATUS_CANCELLED, $reservation->status);
    }

    public function test_multiple_orders_cannot_reserve_same_stock(): void
    {
        $orderA = $this->approvedOrder(60);
        $orderB = $this->approvedOrder(50);

        app(StockReservationService::class)->reserveForOrder($orderA);

        try {
            app(StockReservationService::class)->reserveForOrder($orderB);
            $this->fail('Expected over-reservation to fail for second order.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stock', $e->errors());
        }

        $this->assertSame(60, (int) $this->stock()->reserved_quantity);
        $this->assertSame(40, $this->stock()->availableQuantity());
        $this->assertSame(SalesOrder::STATUS_APPROVED, $orderB->fresh()->status);
    }

    public function test_prevent_duplicate_reservation(): void
    {
        $order = $this->approvedOrder(5);
        $svc = app(StockReservationService::class);
        $svc->reserveForOrder($order);

        $this->expectException(ValidationException::class);
        $svc->reserveForOrder($order->fresh());
    }

    public function test_http_reserve_and_view_reservation(): void
    {
        $order = $this->approvedOrder(8);

        $this->actingAs($this->admin)
            ->post(route('sales-orders.reserve', $order))
            ->assertRedirect();

        $this->assertSame(8, (int) $this->stock()->reserved_quantity);

        $this->actingAs($this->admin)
            ->get(route('sales-orders.reservation', $order))
            ->assertOk()
            ->assertSee('RSV-');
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

    private function stock(): WarehouseStock
    {
        return WarehouseStock::query()
            ->where('warehouse_id', $this->warehouse->id)
            ->where('product_id', $this->product->id)
            ->firstOrFail();
    }
}
