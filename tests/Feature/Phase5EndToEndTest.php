<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DeliveryTracking;
use App\Models\Dispatch;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\SalesReturn;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\DeliveryService;
use App\Services\DispatchService;
use App\Services\PackingService;
use App\Services\PickingService;
use App\Services\QuotationService;
use App\Services\SalesApprovalService;
use App\Services\SalesOrderService;
use App\Services\SalesReturnService;
use App\Services\StockReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Full Phase 5 pipeline: quotation → SO → approve → reserve → pick → pack → dispatch → deliver → return.
 */
class Phase5EndToEndTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $viewer;

    private Warehouse $warehouse;

    private Customer $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'e2e-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->viewer = User::query()->create([
            'name' => 'Viewer',
            'email' => 'e2e-viewer@example.com',
            'password' => 'password',
            'role' => 'customer',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'Main WH',
            'code' => 'MWH-E2E',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-E2E',
            'name' => 'E2E Customer',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'E2E-SKU',
            'name' => 'E2E Product',
            'unit' => 'pcs',
            'cost_price' => 5,
            'sell_price' => 15,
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

    public function test_quotation_to_return_pipeline_updates_stock_correctly(): void
    {
        $qty = 10;
        $returnQty = 3;
        $restockQty = 2;

        $quotation = app(QuotationService::class)->createDraft([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'quotation_date' => now()->toDateString(),
            'valid_until' => now()->addDays(14)->toDateString(),
        ], [[
            'product_id' => $this->product->id,
            'quantity' => $qty,
            'unit_price' => 15,
            'discount_percent' => 0,
            'tax_percent' => 0,
        ]]);

        $qt = app(QuotationService::class);
        $qt->send($quotation);
        $qt->accept($quotation->fresh());
        $order = $qt->convertToSalesOrder($quotation->fresh());

        $this->assertSame(Quotation::STATUS_CONVERTED, $quotation->fresh()->status);
        $this->assertSame(SalesOrder::STATUS_DRAFT, $order->status);

        $order = app(SalesOrderService::class)->submit($order);
        app(SalesApprovalService::class)->approve($order->fresh());
        app(StockReservationService::class)->reserveForOrder($order->fresh());

        $this->assertSame(10, (int) $this->stock()->reserved_quantity);
        $this->assertSame(100, (int) $this->stock()->quantity);

        $picking = app(PickingService::class);
        $packing = app(PackingService::class);
        $pick = $picking->generateForOrder($order->fresh());
        $pickItem = $pick->items()->first();
        $picking->recordPicking($pick, [['pick_list_item_id' => $pickItem->id, 'picked_quantity' => $qty]]);
        $picking->completePicking($pick->fresh());
        $packing->recordPacking($pick->fresh(), [['pick_list_item_id' => $pickItem->id, 'packed_quantity' => $qty]]);
        $packing->completePacking($pick->fresh());

        $soItem = $order->fresh()->items()->first();
        $dispatch = app(DispatchService::class)->createDraft($order->fresh(), [
            'warehouse_id' => $this->warehouse->id,
            'dispatch_date' => now()->toDateString(),
        ], [[
            'sales_order_item_id' => $soItem->id,
            'quantity' => $qty,
        ]], $pick->id);

        $dispatch = app(DispatchService::class)->post($dispatch);

        $this->assertSame(Dispatch::STATUS_POSTED, $dispatch->status);
        $this->assertSame(90, (int) $this->stock()->quantity);
        $this->assertSame(0, (int) $this->stock()->reserved_quantity);
        $this->assertSame(SalesOrder::STATUS_DISPATCHED, $order->fresh()->status);

        $delivery = app(DeliveryService::class)->createFromDispatch($dispatch);
        $delivery = app(DeliveryService::class)->updateStatus($delivery, DeliveryTracking::STATUS_IN_TRANSIT, [
            'location' => 'Hub',
        ]);
        $delivery = app(DeliveryService::class)->updateStatus($delivery, DeliveryTracking::STATUS_DELIVERED, [
            'recipient_name' => 'Receiver',
            'pod_reference' => 'POD-E2E',
        ]);

        $this->assertSame(DeliveryTracking::STATUS_DELIVERED, $delivery->status);
        $this->assertSame(SalesOrder::STATUS_DELIVERED, $order->fresh()->status);
        $this->assertSame(90, (int) $this->stock()->quantity); // delivery does not touch stock

        $return = app(SalesReturnService::class)->createDraft($order->fresh(), [
            'warehouse_id' => $this->warehouse->id,
            'return_date' => now()->toDateString(),
            'reason' => 'defective',
            'credit_note_reference' => 'CN-E2E',
        ], [[
            'sales_order_item_id' => $soItem->id,
            'quantity' => $returnQty,
            'accepted_quantity' => $returnQty,
            'rejected_quantity' => 0,
            'restock_quantity' => $restockQty,
            'condition' => 'good',
        ]], $dispatch->id);

        $return = app(SalesReturnService::class)->post($return);

        $this->assertSame(SalesReturn::STATUS_POSTED, $return->status);
        $this->assertSame(92, (int) $this->stock()->quantity); // 90 + 2 restock
        $this->assertSame($returnQty, (int) $soItem->fresh()->returned_quantity);
        $this->assertSame(7, (int) $soItem->fresh()->returnableQuantity());
    }

    public function test_unauthorized_fulfilment_actions_forbidden(): void
    {
        $order = app(SalesOrderService::class)->createDraft([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
        ], [[
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => 15,
            'discount_percent' => 0,
            'tax_percent' => 0,
        ]]);

        $this->actingAs($this->viewer)
            ->get(route('dispatches.create', ['sales_order_id' => $order->id]))
            ->assertForbidden();

        $this->actingAs($this->viewer)
            ->post(route('dispatches.store'), [
                'sales_order_id' => $order->id,
                'warehouse_id' => $this->warehouse->id,
                'dispatch_date' => now()->toDateString(),
                'items' => [['sales_order_item_id' => $order->items()->first()->id, 'quantity' => 1]],
            ])
            ->assertForbidden();

        $this->actingAs($this->viewer)
            ->get(route('deliveries.create', ['dispatch_id' => 1]))
            ->assertForbidden();

        $this->actingAs($this->viewer)
            ->post(route('deliveries.store'), ['dispatch_id' => 1])
            ->assertForbidden();

        $this->actingAs($this->viewer)
            ->get(route('sales-returns.create', ['sales_order_id' => $order->id]))
            ->assertForbidden();

        $this->actingAs($this->viewer)
            ->post(route('sales-returns.store'), [
                'sales_order_id' => $order->id,
                'warehouse_id' => $this->warehouse->id,
                'return_date' => now()->toDateString(),
                'items' => [['sales_order_item_id' => $order->items()->first()->id, 'quantity' => 1]],
            ])
            ->assertForbidden();

        $this->actingAs($this->viewer)
            ->post(route('sales-orders.fulfill', $order))
            ->assertForbidden();
    }

    public function test_legacy_fulfill_disabled_for_admin(): void
    {
        $order = app(SalesOrderService::class)->createDraft([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
        ], [[
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => 15,
            'discount_percent' => 0,
            'tax_percent' => 0,
        ]]);
        $order = app(SalesOrderService::class)->submit($order);
        app(SalesApprovalService::class)->approve($order->fresh());

        $this->actingAs($this->admin)
            ->from(route('sales-orders.show', $order))
            ->post(route('sales-orders.fulfill', $order->fresh()))
            ->assertStatus(410);

        $this->assertSame(100, (int) $this->stock()->quantity);
        $this->assertNotSame(SalesOrder::STATUS_DISPATCHED, $order->fresh()->status);

    }

    private function stock(): WarehouseStock
    {
        return WarehouseStock::query()
            ->where('warehouse_id', $this->warehouse->id)
            ->where('product_id', $this->product->id)
            ->firstOrFail();
    }
}
