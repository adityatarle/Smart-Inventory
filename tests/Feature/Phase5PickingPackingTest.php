<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\PickList;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\PackingService;
use App\Services\PickingService;
use App\Services\SalesApprovalService;
use App\Services\SalesOrderService;
use App\Services\StockReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase5PickingPackingTest extends TestCase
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
            'email' => 'pick-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'Main WH',
            'code' => 'MWH-PICK',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-PICK',
            'name' => 'Pick Customer',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'PICK-SKU',
            'name' => 'Pick Product',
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

    public function test_generate_picking_list(): void
    {
        $order = $this->reservedOrder(10);
        $pick = app(PickingService::class)->generateForOrder($order);

        $this->assertSame(PickList::STATUS_PENDING_PICKING, $pick->status);
        $this->assertSame(1, $pick->items()->count());
        $this->assertSame(10, (int) $pick->items()->first()->quantity);
        $this->assertSame(100, (int) $this->stock()->quantity); // physical unchanged
    }

    public function test_partial_picking(): void
    {
        $order = $this->reservedOrder(10);
        $pick = app(PickingService::class)->generateForOrder($order);
        $item = $pick->items()->first();

        $pick = app(PickingService::class)->recordPicking($pick, [
            [
                'pick_list_item_id' => $item->id,
                'picked_quantity' => 4,
                'remarks' => 'Partial aisle pull',
            ],
        ]);

        $item = $pick->items->first();
        $this->assertSame(4, (int) $item->picked_quantity);
        $this->assertSame(6, (int) $item->shortage_quantity);
        $this->assertSame(PickList::STATUS_PICKING, $pick->status);
        $this->assertSame(4, (int) $order->items()->first()->fresh()->picked_quantity);
    }

    public function test_packing_validation_cannot_exceed_picked(): void
    {
        $order = $this->reservedOrder(8);
        $picking = app(PickingService::class);
        $packing = app(PackingService::class);

        $pick = $picking->generateForOrder($order);
        $item = $pick->items()->first();
        $picking->recordPicking($pick, [[
            'pick_list_item_id' => $item->id,
            'picked_quantity' => 5,
        ]]);
        $picking->completePicking($pick->fresh());

        $this->expectException(ValidationException::class);
        $packing->recordPacking($pick->fresh(), [[
            'pick_list_item_id' => $item->id,
            'packed_quantity' => 7,
        ]]);
    }

    public function test_partial_packing_and_complete(): void
    {
        $order = $this->reservedOrder(6);
        $picking = app(PickingService::class);
        $packing = app(PackingService::class);

        $pick = $picking->generateForOrder($order);
        $item = $pick->items()->first();
        $picking->recordPicking($pick, [[
            'pick_list_item_id' => $item->id,
            'picked_quantity' => 6,
        ]]);
        $picking->completePicking($pick->fresh());

        $packing->recordPacking($pick->fresh(), [[
            'pick_list_item_id' => $item->id,
            'packed_quantity' => 3,
        ]]);
        $this->assertSame(PickList::STATUS_PACKING, $pick->fresh()->status);

        $packing->recordPacking($pick->fresh(), [[
            'pick_list_item_id' => $item->id,
            'packed_quantity' => 6,
        ]]);
        $packing->completePacking($pick->fresh());

        $pick = $pick->fresh('items');
        $this->assertSame(PickList::STATUS_PACKED, $pick->status);
        $this->assertSame(6, (int) $pick->items->first()->packed_quantity);
        $this->assertSame(6, (int) $order->items()->first()->fresh()->packed_quantity);
        $this->assertSame(100, (int) $this->stock()->quantity);
        $this->assertSame(6, (int) $this->stock()->reserved_quantity);
    }

    public function test_cannot_pick_more_than_requested(): void
    {
        $order = $this->reservedOrder(5);
        $picking = app(PickingService::class);
        $pick = $picking->generateForOrder($order);
        $item = $pick->items()->first();

        $this->expectException(ValidationException::class);
        $picking->recordPicking($pick, [[
            'pick_list_item_id' => $item->id,
            'picked_quantity' => 9,
        ]]);
    }

    public function test_http_generate_pick_list(): void
    {
        $order = $this->reservedOrder(3);

        $this->actingAs($this->admin)
            ->post(route('pick-lists.store'), ['sales_order_id' => $order->id])
            ->assertRedirect();

        $this->assertDatabaseCount('pick_lists', 1);
    }

    private function reservedOrder(int $qty): SalesOrder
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
