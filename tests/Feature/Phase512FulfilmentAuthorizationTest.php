<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DeliveryTracking;
use App\Models\Dispatch;
use App\Models\PickList;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesReturn;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\DeliveryService;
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

/**
 * Phase 5.12.4 — customer-level authorization on fulfilment documents.
 * Reuses ScopesSalesByCustomer::authorizeRecord / scopeForCustomerRole.
 */
class Phase512FulfilmentAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customerUserA;

    private User $customerUserB;

    private Warehouse $warehouse;

    private Customer $customerA;

    private Customer $customerB;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'ful-auth-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->customerUserA = User::query()->create([
            'name' => 'Customer A User',
            'email' => 'ful-auth-a@example.com',
            'password' => 'password',
            'role' => 'customer',
            'is_active' => true,
        ]);
        $this->customerUserB = User::query()->create([
            'name' => 'Customer B User',
            'email' => 'ful-auth-b@example.com',
            'password' => 'password',
            'role' => 'customer',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'Auth WH',
            'code' => 'AUTH-WH',
            'is_active' => true,
        ]);
        $this->customerA = Customer::query()->create([
            'code' => 'CUS-AUTH-A',
            'name' => 'Customer A',
            'user_id' => $this->customerUserA->id,
            'is_active' => true,
        ]);
        $this->customerB = Customer::query()->create([
            'code' => 'CUS-AUTH-B',
            'name' => 'Customer B',
            'user_id' => $this->customerUserB->id,
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'AUTH-FUL-SKU',
            'name' => 'Auth Fulfilment Product',
            'unit' => 'pcs',
            'cost_price' => 5,
            'sell_price' => 12,
            'reorder_level' => 1,
            'is_active' => true,
        ]);

        WarehouseStock::createTrusted([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'quantity' => 500,
            'reserved_quantity' => 0,
            'average_cost' => 5,
        ]);

        Auth::login($this->admin);
    }

    public function test_customer_can_view_own_dispatch(): void
    {
        $dispatch = $this->postedDispatchFor($this->customerA, 5);

        $this->actingAs($this->customerUserA)
            ->get(route('dispatches.show', $dispatch))
            ->assertOk()
            ->assertSee($dispatch->dispatch_number);
    }

    public function test_customer_cannot_view_other_customer_dispatch(): void
    {
        $dispatch = $this->postedDispatchFor($this->customerB, 4);

        $this->actingAs($this->customerUserA)
            ->get(route('dispatches.show', $dispatch))
            ->assertForbidden();
    }

    public function test_customer_cannot_post_other_customer_dispatch(): void
    {
        $order = $this->packedOrder($this->customerB, 3);
        $soItem = $order->items()->firstOrFail();

        Auth::login($this->admin);
        $dispatch = app(DispatchService::class)->createDraft($order, [
            'warehouse_id' => $this->warehouse->id,
            'dispatch_date' => now()->toDateString(),
        ], [[
            'sales_order_item_id' => $soItem->id,
            'quantity' => 3,
        ]]);

        $this->actingAs($this->customerUserA)
            ->post(route('dispatches.post', $dispatch))
            ->assertForbidden();

        $this->assertSame(Dispatch::STATUS_DRAFT, $dispatch->fresh()->status);
        $this->assertSame(500, (int) $this->stockQty());
    }

    public function test_customer_cannot_access_other_customer_delivery(): void
    {
        $delivery = $this->deliveryFor($this->customerB, 2);

        $this->actingAs($this->customerUserA)
            ->get(route('deliveries.show', $delivery))
            ->assertForbidden();
    }

    public function test_customer_cannot_update_other_customer_delivery_status(): void
    {
        $delivery = $this->deliveryFor($this->customerB, 2);

        $this->actingAs($this->customerUserA)
            ->post(route('deliveries.update-status', $delivery), [
                'status' => DeliveryTracking::STATUS_IN_TRANSIT,
            ])
            ->assertForbidden();

        $this->assertSame(DeliveryTracking::STATUS_PENDING, $delivery->fresh()->status);
    }

    public function test_customer_can_view_own_delivery(): void
    {
        $delivery = $this->deliveryFor($this->customerA, 2);

        $this->actingAs($this->customerUserA)
            ->get(route('deliveries.show', $delivery))
            ->assertOk()
            ->assertSee($delivery->delivery_number);
    }

    public function test_customer_cannot_access_or_post_other_customer_return(): void
    {
        $return = $this->draftReturnFor($this->customerB, 3);

        $this->actingAs($this->customerUserA)
            ->get(route('sales-returns.show', $return))
            ->assertForbidden();

        $this->actingAs($this->customerUserA)
            ->post(route('sales-returns.post', $return))
            ->assertForbidden();

        $this->assertSame(SalesReturn::STATUS_DRAFT, $return->fresh()->status);
        $this->assertSame(497, (int) $this->stockQty()); // posted dispatch of 3 already issued
    }

    public function test_customer_cannot_access_other_customer_pick_list(): void
    {
        $pick = $this->pickListFor($this->customerB, 4);

        $this->actingAs($this->customerUserA)
            ->get(route('pick-lists.show', $pick))
            ->assertForbidden();

        $this->actingAs($this->customerUserA)
            ->post(route('pick-lists.start', $pick))
            ->assertForbidden();
    }

    public function test_customer_can_view_own_pick_list(): void
    {
        $pick = $this->pickListFor($this->customerA, 3);

        $this->actingAs($this->customerUserA)
            ->get(route('pick-lists.show', $pick))
            ->assertOk()
            ->assertSee($pick->pick_number);
    }

    public function test_cross_customer_nested_sales_order_item_rejected(): void
    {
        $orderA = $this->packedOrder($this->customerA, 5);
        $orderB = $this->packedOrder($this->customerB, 5);
        $foreignItemId = $orderB->items()->firstOrFail()->id;

        $this->actingAs($this->admin)
            ->post(route('dispatches.store'), [
                'sales_order_id' => $orderA->id,
                'warehouse_id' => $this->warehouse->id,
                'dispatch_date' => now()->toDateString(),
                'items' => [[
                    'sales_order_item_id' => $foreignItemId,
                    'quantity' => 1,
                ]],
            ])
            ->assertSessionHasErrors('items');

        $this->assertSame(0, Dispatch::query()->count());
    }

    public function test_cross_pick_list_item_ids_rejected(): void
    {
        $pickA = $this->pickListFor($this->customerA, 4);
        $pickB = $this->pickListFor($this->customerB, 4);
        $foreignItemId = $pickB->items()->firstOrFail()->id;

        Auth::login($this->admin);
        app(PickingService::class)->startPicking($pickA);

        try {
            app(PickingService::class)->recordPicking($pickA->fresh(), [[
                'pick_list_item_id' => $foreignItemId,
                'picked_quantity' => 1,
            ]]);
            $this->fail('Expected ValidationException for foreign pick list item');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }
    }

    public function test_admin_retains_access_to_all_fulfilment_docs(): void
    {
        $dispatch = $this->postedDispatchFor($this->customerB, 2);
        $delivery = $this->deliveryFor($this->customerA, 2);
        $return = $this->draftReturnFor($this->customerB, 2);
        $pick = $this->pickListFor($this->customerA, 2);

        $this->actingAs($this->admin)
            ->get(route('dispatches.show', $dispatch))
            ->assertOk();
        $this->actingAs($this->admin)
            ->get(route('deliveries.show', $delivery))
            ->assertOk();
        $this->actingAs($this->admin)
            ->get(route('sales-returns.show', $return))
            ->assertOk();
        $this->actingAs($this->admin)
            ->get(route('pick-lists.show', $pick))
            ->assertOk();
    }

    public function test_customer_index_lists_only_own_dispatches(): void
    {
        $own = $this->postedDispatchFor($this->customerA, 2);
        $other = $this->postedDispatchFor($this->customerB, 2);

        $this->actingAs($this->customerUserA)
            ->get(route('dispatches.index'))
            ->assertOk()
            ->assertSee($own->dispatch_number)
            ->assertDontSee($other->dispatch_number);
    }

    public function test_mismatched_pick_list_on_dispatch_create_forbidden(): void
    {
        $orderA = $this->packedOrder($this->customerA, 3);
        $pickB = $this->pickListFor($this->customerB, 3);

        $this->actingAs($this->admin)
            ->get(route('dispatches.create', [
                'sales_order_id' => $orderA->id,
                'pick_list_id' => $pickB->id,
            ]))
            ->assertForbidden();
    }

    private function approvedOrder(Customer $customer, int $qty): SalesOrder
    {
        Auth::login($this->admin);

        $order = app(SalesOrderService::class)->createDraft([
            'customer_id' => $customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
        ], [[
            'product_id' => $this->product->id,
            'quantity' => $qty,
            'unit_price' => 12,
            'discount_percent' => 0,
            'tax_percent' => 0,
        ]]);

        $order = app(SalesOrderService::class)->submit($order);
        app(SalesApprovalService::class)->approve($order);

        return $order->fresh(['items']);
    }

    private function packedOrder(Customer $customer, int $qty): SalesOrder
    {
        $order = $this->approvedOrder($customer, $qty);
        app(StockReservationService::class)->reserveForOrder($order->fresh());

        $picking = app(PickingService::class);
        $packing = app(PackingService::class);
        $pick = $picking->generateForOrder($order->fresh());
        $item = $pick->items()->firstOrFail();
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

    private function pickListFor(Customer $customer, int $qty): PickList
    {
        $order = $this->approvedOrder($customer, $qty);
        app(StockReservationService::class)->reserveForOrder($order->fresh());

        return app(PickingService::class)->generateForOrder($order->fresh());
    }

    private function postedDispatchFor(Customer $customer, int $qty): Dispatch
    {
        $order = $this->packedOrder($customer, $qty);
        $soItem = $order->items()->firstOrFail();

        $dispatch = app(DispatchService::class)->createDraft($order, [
            'warehouse_id' => $this->warehouse->id,
            'dispatch_date' => now()->toDateString(),
        ], [[
            'sales_order_item_id' => $soItem->id,
            'quantity' => $qty,
        ]]);

        return app(DispatchService::class)->post($dispatch);
    }

    private function deliveryFor(Customer $customer, int $qty): DeliveryTracking
    {
        $dispatch = $this->postedDispatchFor($customer, $qty);

        return app(DeliveryService::class)->createFromDispatch($dispatch, [
            'expected_delivery_date' => now()->addDay()->toDateString(),
        ]);
    }

    private function draftReturnFor(Customer $customer, int $qty): SalesReturn
    {
        $dispatch = $this->postedDispatchFor($customer, $qty);
        $order = $dispatch->salesOrder()->with('items')->firstOrFail();
        $soItem = $order->items()->firstOrFail();
        $dItem = $dispatch->items()->firstOrFail();

        return app(SalesReturnService::class)->createDraft($order, [
            'warehouse_id' => $this->warehouse->id,
            'return_date' => now()->toDateString(),
            'reason' => 'damaged',
        ], [[
            'sales_order_item_id' => $soItem->id,
            'dispatch_item_id' => $dItem->id,
            'quantity' => min(1, $qty),
            'accepted_quantity' => min(1, $qty),
            'rejected_quantity' => 0,
            'restock_quantity' => 0,
            'condition' => 'damaged',
        ]], $dispatch->id);
    }

    private function stockQty(): int
    {
        return (int) WarehouseStock::query()
            ->where('warehouse_id', $this->warehouse->id)
            ->where('product_id', $this->product->id)
            ->value('quantity');
    }
}
