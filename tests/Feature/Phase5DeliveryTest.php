<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DeliveryTracking;
use App\Models\Dispatch;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\DeliveryService;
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

class Phase5DeliveryTest extends TestCase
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
            'email' => 'del-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'Main WH',
            'code' => 'MWH-DEL',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-DEL',
            'name' => 'Delivery Customer',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'DEL-SKU',
            'name' => 'Delivery Product',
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

    public function test_create_tracking_from_posted_dispatch_does_not_change_stock(): void
    {
        $dispatch = $this->postedDispatch(5);
        $qtyBefore = (int) $this->stock()->quantity;

        $tracking = app(DeliveryService::class)->createFromDispatch($dispatch, [
            'tracking_number' => 'TRK-DEL-1',
        ]);

        $this->assertSame(DeliveryTracking::STATUS_PENDING, $tracking->status);
        $this->assertSame(1, $tracking->events()->count());
        $this->assertSame($qtyBefore, (int) $this->stock()->quantity);
        $this->assertSame(SalesOrder::STATUS_DISPATCHED, $dispatch->salesOrder->fresh()->status);
    }

    public function test_cannot_track_draft_dispatch_or_duplicate(): void
    {
        $order = $this->packedOrder(3);
        $soItem = $order->items()->first();
        $svc = app(DispatchService::class);

        $draft = $svc->createDraft($order, [
            'warehouse_id' => $this->warehouse->id,
            'dispatch_date' => now()->toDateString(),
        ], [[
            'sales_order_item_id' => $soItem->id,
            'quantity' => 3,
        ]]);

        $delivery = app(DeliveryService::class);

        try {
            $delivery->createFromDispatch($draft);
            $this->fail('Expected ValidationException for draft dispatch');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('dispatch', $e->errors());
        }

        $posted = $svc->post($draft);
        $delivery->createFromDispatch($posted);

        $this->expectException(ValidationException::class);
        $delivery->createFromDispatch($posted->fresh());
    }

    public function test_status_transitions_and_so_delivered_without_stock_change(): void
    {
        $dispatch = $this->postedDispatch(4);
        $qtyBefore = (int) $this->stock()->quantity;
        $svc = app(DeliveryService::class);

        $tracking = $svc->createFromDispatch($dispatch);
        $tracking = $svc->updateStatus($tracking, DeliveryTracking::STATUS_IN_TRANSIT, [
            'location' => 'Hub A',
            'notes' => 'Left warehouse',
        ]);
        $this->assertSame(DeliveryTracking::STATUS_IN_TRANSIT, $tracking->status);
        $this->assertNotNull($tracking->shipped_at);

        $tracking = $svc->updateStatus($tracking, DeliveryTracking::STATUS_OUT_FOR_DELIVERY, [
            'location' => 'Last mile',
        ]);

        $tracking = $svc->updateStatus($tracking, DeliveryTracking::STATUS_DELIVERED, [
            'recipient_name' => 'Jane Doe',
            'pod_reference' => 'POD-99',
        ]);

        $this->assertSame(DeliveryTracking::STATUS_DELIVERED, $tracking->status);
        $this->assertSame('Jane Doe', $tracking->recipient_name);
        $this->assertGreaterThanOrEqual(3, $tracking->events()->count());
        $this->assertSame(SalesOrder::STATUS_DELIVERED, $dispatch->salesOrder->fresh()->status);
        $this->assertSame($qtyBefore, (int) $this->stock()->quantity);
    }

    public function test_delivery_failed_requires_reason_and_partial_so_not_delivered(): void
    {
        $order = $this->packedOrder(10);
        $soItem = $order->items()->first();
        $dsp = app(DispatchService::class);

        $partial = $dsp->createDraft($order, [
            'warehouse_id' => $this->warehouse->id,
            'dispatch_date' => now()->toDateString(),
        ], [[
            'sales_order_item_id' => $soItem->id,
            'quantity' => 4,
        ]]);
        $partial = $dsp->post($partial);

        $svc = app(DeliveryService::class);
        $tracking = $svc->createFromDispatch($partial);

        try {
            $svc->updateStatus($tracking, DeliveryTracking::STATUS_DELIVERY_FAILED, []);
            $this->fail('Expected ValidationException for missing failure reason');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('failure_reason', $e->errors());
        }

        $tracking = $svc->updateStatus($tracking, DeliveryTracking::STATUS_DELIVERY_FAILED, [
            'failure_reason' => 'Customer unavailable',
        ]);
        $this->assertSame(DeliveryTracking::STATUS_DELIVERY_FAILED, $tracking->status);
        $this->assertSame(SalesOrder::STATUS_PARTIALLY_DISPATCHED, $order->fresh()->status);

        $this->expectException(ValidationException::class);
        $svc->updateStatus($tracking->fresh(), DeliveryTracking::STATUS_DELIVERED, [
            'recipient_name' => 'X',
        ]);
    }

    public function test_http_create_and_mark_delivered(): void
    {
        $dispatch = $this->postedDispatch(2);

        $this->actingAs($this->admin)
            ->post(route('deliveries.store'), [
                'dispatch_id' => $dispatch->id,
                'tracking_number' => 'HTTP-TRK',
            ])
            ->assertRedirect();

        $tracking = DeliveryTracking::query()->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('deliveries.update-status', $tracking), [
                'status' => DeliveryTracking::STATUS_DELIVERED,
                'recipient_name' => 'Receiver',
                'pod_reference' => 'POD-1',
            ])
            ->assertRedirect();

        $this->assertSame(DeliveryTracking::STATUS_DELIVERED, $tracking->fresh()->status);
        $this->assertSame(SalesOrder::STATUS_DELIVERED, $dispatch->salesOrder->fresh()->status);
    }

    private function postedDispatch(int $qty): Dispatch
    {
        $order = $this->packedOrder($qty);
        $soItem = $order->items()->first();
        $svc = app(DispatchService::class);

        $dispatch = $svc->createDraft($order, [
            'warehouse_id' => $this->warehouse->id,
            'dispatch_date' => now()->toDateString(),
            'tracking_number' => 'TRK-BASE',
        ], [[
            'sales_order_item_id' => $soItem->id,
            'quantity' => $qty,
        ]]);

        return $svc->post($dispatch);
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
