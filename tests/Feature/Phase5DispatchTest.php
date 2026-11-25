<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\PickList;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\DispatchService;
use App\Services\PackingService;
use App\Services\PickingService;
use App\Services\SalesApprovalService;
use App\Services\SalesOrderService;
use App\Services\StockReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase5DispatchTest extends TestCase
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
            'email' => 'dsp-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'Main WH',
            'code' => 'MWH-DSP',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-DSP',
            'name' => 'Dispatch Customer',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'DSP-SKU',
            'name' => 'Dispatch Product',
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

    public function test_partial_dispatch_updates_inventory_through_inventory_service(): void
    {
        $order = $this->packedOrder(10);
        $soItem = $order->items()->first();
        $svc = app(DispatchService::class);

        $dispatch = $svc->createDraft($order, [
            'warehouse_id' => $this->warehouse->id,
            'dispatch_date' => now()->toDateString(),
            'tracking_number' => 'TRK-1',
        ], [[
            'sales_order_item_id' => $soItem->id,
            'quantity' => 4,
        ]]);

        $dispatch = $svc->post($dispatch);

        $this->assertSame(Dispatch::STATUS_POSTED, $dispatch->status);
        $this->assertSame(96, (int) $this->stock()->quantity);
        $this->assertSame(6, (int) $this->stock()->reserved_quantity);
        $this->assertSame(4, (int) $soItem->fresh()->dispatched_quantity);
        $this->assertSame(SalesOrder::STATUS_PARTIALLY_DISPATCHED, $order->fresh()->status);
        $this->assertSame(1, StockMovement::query()->where('type', 'out')->where('reference_id', $dispatch->id)->count());
    }

    public function test_full_dispatch_and_duplicate_post_rejected(): void
    {
        $order = $this->packedOrder(5);
        $soItem = $order->items()->first();
        $svc = app(DispatchService::class);

        $dispatch = $svc->createDraft($order, [
            'warehouse_id' => $this->warehouse->id,
            'dispatch_date' => now()->toDateString(),
        ], [[
            'sales_order_item_id' => $soItem->id,
            'quantity' => 5,
        ]]);

        $dispatch = $svc->post($dispatch);
        $this->assertSame(SalesOrder::STATUS_DISPATCHED, $order->fresh()->status);
        $this->assertSame(95, (int) $this->stock()->quantity);
        $this->assertSame(0, (int) $this->stock()->reserved_quantity);

        $this->expectException(ValidationException::class);
        $svc->post($dispatch->fresh());
    }

    public function test_cannot_over_dispatch(): void
    {
        $order = $this->packedOrder(3);
        $soItem = $order->items()->first();
        $svc = app(DispatchService::class);

        $this->expectException(ValidationException::class);
        $svc->createDraft($order, [
            'warehouse_id' => $this->warehouse->id,
            'dispatch_date' => now()->toDateString(),
        ], [[
            'sales_order_item_id' => $soItem->id,
            'quantity' => 9,
        ]]);
    }

    public function test_http_create_and_post_dispatch(): void
    {
        $order = $this->packedOrder(2);
        $soItem = $order->items()->first();

        $this->actingAs($this->admin)
            ->post(route('dispatches.store'), [
                'sales_order_id' => $order->id,
                'warehouse_id' => $this->warehouse->id,
                'dispatch_date' => now()->toDateString(),
                'items' => [[
                    'sales_order_item_id' => $soItem->id,
                    'quantity' => 2,
                ]],
                'post' => 1,
            ])
            ->assertRedirect();

        $this->assertSame(1, Dispatch::query()->where('status', Dispatch::STATUS_POSTED)->count());
        $this->assertSame(98, (int) $this->stock()->quantity);
    }

    private function packedOrder(int $qty): SalesOrder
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
        app(StockReservationService::class)->reserveForOrder($order->fresh());

        $picking = app(PickingService::class);
        $packing = app(PackingService::class);
        $pick = $picking->generateForOrder($order->fresh());
        $item = $pick->items()->first();
        $picking->recordPicking($pick, [[
            'pick_list_item_id' => $item->id,
            'picked_quantity' => $qty,
        ]]);
        $picking->completePicking($pick->fresh());
        $packing->recordPacking($pick->fresh(), [[
            'pick_list_item_id' => $item->id,
            'packed_quantity' => $qty,
        ]]);
        $packing->completePacking($pick->fresh());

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
