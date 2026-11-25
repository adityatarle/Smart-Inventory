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
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Phase 5.12.9 — mass-assignment hardening, legacy fulfill retirement, pick-list regression.
 */
class Phase512SecurityLegacyCleanupTest extends TestCase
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
            'email' => 'sec-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'SEC WH',
            'code' => 'SEC-WH',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-SEC',
            'name' => 'Security Customer',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'SEC-SKU',
            'name' => 'Security Product',
            'unit' => 'pcs',
            'cost_price' => 5,
            'sell_price' => 20,
            'reorder_level' => 1,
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

    public function test_sales_order_fill_ignores_protected_totals_and_status(): void
    {
        $order = $this->draftOrder(2);
        $originalTotal = (float) $order->total;
        $originalStatus = $order->status;

        $order->fill([
            'status' => SalesOrder::STATUS_DELIVERED,
            'total' => 99999.99,
            'subtotal' => 88888.88,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
            'created_by' => 999,
        ])->save();

        $order->refresh();
        $this->assertSame($originalStatus, $order->status);
        $this->assertEquals($originalTotal, (float) $order->total);
        $this->assertNull($order->approved_by);
        $this->assertNull($order->approved_at);
        $this->assertSame($this->admin->id, (int) $order->created_by);
    }

    public function test_http_store_cannot_mass_assign_status_or_totals(): void
    {
        $response = $this->actingAs($this->admin)->post(route('sales-orders.store'), [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
            'status' => SalesOrder::STATUS_APPROVED,
            'total' => 99999,
            'subtotal' => 99999,
            'approved_by' => $this->admin->id,
            'items' => [[
                'product_id' => $this->product->id,
                'quantity' => 2,
                'unit_price' => 10,
                'discount_percent' => 0,
                'tax_percent' => 0,
            ]],
        ]);

        $response->assertRedirect();
        $order = SalesOrder::query()->latest('id')->firstOrFail();
        $this->assertSame(SalesOrder::STATUS_DRAFT, $order->status);
        $this->assertEquals(20.0, (float) $order->total);
        $this->assertNull($order->approved_by);
    }

    public function test_sales_order_item_fill_ignores_fulfilment_quantities(): void
    {
        $order = $this->draftOrder(5);
        $item = $order->items()->first();

        $item->fill([
            'reserved_quantity' => 99,
            'dispatched_quantity' => 99,
            'picked_quantity' => 99,
            'packed_quantity' => 99,
            'returned_quantity' => 99,
            'line_total' => 1,
        ])->save();

        $item->refresh();
        $this->assertSame(0, (int) $item->reserved_quantity);
        $this->assertSame(0, (int) $item->dispatched_quantity);
        $this->assertSame(0, (int) $item->picked_quantity);
        $this->assertSame(0, (int) $item->packed_quantity);
        $this->assertSame(0, (int) $item->returned_quantity);
        $this->assertEquals(100.0, (float) $item->line_total);
    }

    public function test_warehouse_stock_fill_ignores_quantity_fields(): void
    {
        $stock = $this->stock();
        $stock->fill([
            'quantity' => 1,
            'reserved_quantity' => 99,
            'average_cost' => 0.01,
        ])->save();

        $stock->refresh();
        $this->assertSame(50, (int) $stock->quantity);
        $this->assertSame(0, (int) $stock->reserved_quantity);
        $this->assertEquals(5.0, (float) $stock->average_cost);
    }

    public function test_legacy_fulfill_returns_410_and_does_not_change_stock(): void
    {
        $this->assertTrue(Route::has('sales-orders.fulfill'));

        $order = $this->draftOrder(3);
        $order = app(SalesOrderService::class)->submit($order);
        app(SalesApprovalService::class)->approve($order->fresh());

        $this->actingAs($this->admin)
            ->post(route('sales-orders.fulfill', $order->fresh()))
            ->assertStatus(410);

        $this->assertSame(50, (int) $this->stock()->quantity);
        $this->assertSame(0, (int) $this->stock()->reserved_quantity);
        $this->assertSame(SalesOrder::STATUS_APPROVED, $order->fresh()->status);
        $this->assertSame(0, (int) $order->items()->first()->fresh()->dispatched_quantity);
    }

    public function test_pick_list_create_and_edit_ignore_delivery_note_id(): void
    {
        $order = $this->reservedOrder(4);
        $picking = app(PickingService::class);
        $packing = app(PackingService::class);

        $pick = $picking->generateForOrder($order);
        $this->assertSame(PickList::STATUS_PENDING_PICKING, $pick->status);
        $this->assertNull($pick->delivery_note_id);
        $this->assertFalse(in_array('delivery_note_id', (new PickList)->getFillable(), true));

        $pick->fill(['delivery_note_id' => 123, 'status' => PickList::STATUS_PACKED])->save();
        $pick->refresh();
        $this->assertNull($pick->delivery_note_id);
        $this->assertSame(PickList::STATUS_PENDING_PICKING, $pick->status);

        $item = $pick->items()->first();
        $picking->startPicking($pick);
        $picking->recordPicking($pick->fresh(), [[
            'pick_list_item_id' => $item->id,
            'picked_quantity' => 4,
        ]]);
        $picking->completePicking($pick->fresh());

        $packing->recordPacking($pick->fresh(), [[
            'pick_list_item_id' => $item->id,
            'packed_quantity' => 4,
        ]]);
        $packing->completePacking($pick->fresh());

        $pick = $pick->fresh('items');
        $this->assertSame(PickList::STATUS_PACKED, $pick->status);
        $this->assertSame(4, (int) $pick->items->first()->packed_quantity);
        $this->assertNull($pick->delivery_note_id);
        $this->assertSame(50, (int) $this->stock()->quantity);
    }

    public function test_http_pick_list_store_and_show_remain_functional(): void
    {
        $order = $this->reservedOrder(2);

        $this->actingAs($this->admin)
            ->post(route('pick-lists.store'), ['sales_order_id' => $order->id])
            ->assertRedirect();

        $pick = PickList::query()->latest('id')->firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('pick-lists.show', $pick))
            ->assertOk();

        $this->assertNull($pick->delivery_note_id);
    }

    private function draftOrder(int $qty): SalesOrder
    {
        return app(SalesOrderService::class)->createDraft([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
        ], [[
            'product_id' => $this->product->id,
            'quantity' => $qty,
            'unit_price' => 20,
            'discount_percent' => 0,
            'tax_percent' => 0,
        ]]);
    }

    private function reservedOrder(int $qty): SalesOrder
    {
        $order = $this->draftOrder($qty);
        $order = app(SalesOrderService::class)->submit($order);
        app(SalesApprovalService::class)->approve($order->fresh());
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
