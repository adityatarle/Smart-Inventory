<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesReturn;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\DispatchService;
use App\Services\PackingService;
use App\Services\PickingService;
use App\Services\SalesApprovalService;
use App\Services\SalesOrderService;
use App\Services\SalesReturnService;
use App\Services\StockReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase5SalesReturnTest extends TestCase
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
            'email' => 'srn-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'Main WH',
            'code' => 'MWH-SRN',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-SRN',
            'name' => 'Return Customer',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'SRN-SKU',
            'name' => 'Return Product',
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

    public function test_restock_increases_inventory_via_inventory_service(): void
    {
        $dispatch = $this->postedDispatch(10);
        $soItem = $dispatch->salesOrder->items()->first();
        $svc = app(SalesReturnService::class);

        $return = $svc->createDraft($dispatch->salesOrder, [
            'warehouse_id' => $this->warehouse->id,
            'return_date' => now()->toDateString(),
            'reason' => 'defective',
            'credit_note_reference' => 'CN-1',
        ], [[
            'sales_order_item_id' => $soItem->id,
            'quantity' => 4,
            'accepted_quantity' => 4,
            'rejected_quantity' => 0,
            'restock_quantity' => 3,
            'condition' => 'good',
        ]], $dispatch->id);

        $return = $svc->post($return);

        $this->assertSame(SalesReturn::STATUS_POSTED, $return->status);
        $this->assertSame(93, (int) $this->stock()->quantity); // 100 - 10 + 3
        $this->assertSame(4, (int) $soItem->fresh()->returned_quantity);
        $this->assertSame(1, StockMovement::query()->where('type', 'in')->where('reference_id', $return->id)->count());
    }

    public function test_non_restockable_does_not_increase_stock(): void
    {
        $dispatch = $this->postedDispatch(5);
        $soItem = $dispatch->salesOrder->items()->first();
        $qtyAfterDispatch = (int) $this->stock()->quantity; // 95
        $svc = app(SalesReturnService::class);

        $return = $svc->createDraft($dispatch->salesOrder, [
            'warehouse_id' => $this->warehouse->id,
            'return_date' => now()->toDateString(),
            'reason' => 'damaged',
        ], [[
            'sales_order_item_id' => $soItem->id,
            'quantity' => 2,
            'accepted_quantity' => 2,
            'rejected_quantity' => 0,
            'restock_quantity' => 0,
            'condition' => 'damaged',
        ]]);

        $svc->post($return);

        $this->assertSame($qtyAfterDispatch, (int) $this->stock()->quantity);
        $this->assertSame(2, (int) $soItem->fresh()->returned_quantity);
        $this->assertSame(0, StockMovement::query()->where('type', 'in')->where('reference_type', SalesReturn::class)->count());
    }

    public function test_cannot_over_return_and_duplicate_post_rejected(): void
    {
        $dispatch = $this->postedDispatch(3);
        $soItem = $dispatch->salesOrder->items()->first();
        $svc = app(SalesReturnService::class);

        try {
            $svc->createDraft($dispatch->salesOrder, [
                'warehouse_id' => $this->warehouse->id,
                'return_date' => now()->toDateString(),
            ], [[
                'sales_order_item_id' => $soItem->id,
                'quantity' => 9,
            ]]);
            $this->fail('Expected over-return ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }

        $return = $svc->createDraft($dispatch->salesOrder, [
            'warehouse_id' => $this->warehouse->id,
            'return_date' => now()->toDateString(),
        ], [[
            'sales_order_item_id' => $soItem->id,
            'quantity' => 3,
            'accepted_quantity' => 3,
            'rejected_quantity' => 0,
            'restock_quantity' => 3,
        ]]);

        $svc->post($return);
        $this->expectException(ValidationException::class);
        $svc->post($return->fresh());
    }

    public function test_http_create_and_post_return(): void
    {
        $dispatch = $this->postedDispatch(2);
        $soItem = $dispatch->salesOrder->items()->first();

        $this->actingAs($this->admin)
            ->post(route('sales-returns.store'), [
                'sales_order_id' => $dispatch->sales_order_id,
                'dispatch_id' => $dispatch->id,
                'warehouse_id' => $this->warehouse->id,
                'return_date' => now()->toDateString(),
                'reason' => 'excess_quantity',
                'credit_note_reference' => 'CN-HTTP',
                'items' => [[
                    'sales_order_item_id' => $soItem->id,
                    'quantity' => 2,
                    'accepted_quantity' => 2,
                    'rejected_quantity' => 0,
                    'restock_quantity' => 2,
                    'condition' => 'good',
                ]],
                'post' => 1,
            ])
            ->assertRedirect();

        $this->assertSame(1, SalesReturn::query()->where('status', SalesReturn::STATUS_POSTED)->count());
        $this->assertSame(100, (int) $this->stock()->quantity); // 100 - 2 + 2
    }

    private function postedDispatch(int $qty): Dispatch
    {
        $order = $this->packedOrder($qty);
        $soItem = $order->items()->first();
        $svc = app(DispatchService::class);

        $dispatch = $svc->createDraft($order, [
            'warehouse_id' => $this->warehouse->id,
            'dispatch_date' => now()->toDateString(),
        ], [[
            'sales_order_item_id' => $soItem->id,
            'quantity' => $qty,
        ]]);

        return $svc->post($dispatch)->load('salesOrder.items');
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
