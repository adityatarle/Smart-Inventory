<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\StockReservation;
use App\Models\StockReservationItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\DispatchService;
use App\Services\PackingService;
use App\Services\PickingService;
use App\Services\SalesApprovalService;
use App\Services\SalesOrderService;
use App\Services\StockReservationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Phase 5.12.3 — one active reservation per sales order.
 *
 * Active lifecycle (verified against StockReservationService):
 * - active, partially_released → active (block new reserve)
 * - released, cancelled → inactive (allow new reserve if order rules permit)
 *
 * PHPUnit uses sqlite. MariaDB 10.4 generated-column / InnoDB locking is not claimed here.
 */
class Phase512ReservationUniquenessTest extends TestCase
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
            'email' => 'rsv-uniq-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'RSV UNIQ WH',
            'code' => 'RSV-UQ',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-RSV-UQ',
            'name' => 'Reservation Uniq Customer',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'RSV-UQ-SKU',
            'name' => 'Reservation Uniq Product',
            'unit' => 'pcs',
            'cost_price' => 5,
            'sell_price' => 12,
            'reorder_level' => 1,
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

    public function test_reports_phpunit_database_driver(): void
    {
        $this->assertContains(DB::getDriverName(), ['sqlite', 'mysql']);
        $this->assertTrue(Schema::hasColumn('stock_reservations', 'active_sales_order_id'));
    }

    public function test_one_active_reservation_per_sales_order(): void
    {
        $order = $this->approvedOrder(5);
        $svc = app(StockReservationService::class);

        $first = $svc->reserveForOrder($order);
        $this->assertSame(StockReservation::STATUS_ACTIVE, $first->status);
        $this->assertSame(1, StockReservation::query()->where('sales_order_id', $order->id)->count());

        $this->expectException(ValidationException::class);
        $svc->reserveForOrder($order->fresh());
    }

    public function test_database_unique_rejects_duplicate_active_reservation(): void
    {
        $order = $this->approvedOrder(3);
        app(StockReservationService::class)->reserveForOrder($order);

        $this->expectException(QueryException::class);

        StockReservation::createTrusted([
            'reservation_number' => 'RSV-DUP-ACTIVE',
            'sales_order_id' => $order->id,
            'warehouse_id' => $this->warehouse->id,
            'reserved_by' => $this->admin->id,
            'status' => StockReservation::STATUS_ACTIVE,
            'reserved_at' => now(),
        ]);
    }

    public function test_partially_released_still_blocks_new_reservation(): void
    {
        $order = $this->approvedOrder(10);
        $svc = app(StockReservationService::class);
        $reservation = $svc->reserveForOrder($order);
        $item = $reservation->items()->firstOrFail();

        $svc->releaseQuantity($item, 4);
        $this->assertSame(StockReservation::STATUS_PARTIALLY_RELEASED, $reservation->fresh()->status);

        $this->expectException(ValidationException::class);
        $svc->reserveForOrder($order->fresh());
    }

    public function test_released_reservation_allows_new_reservation(): void
    {
        $order = $this->approvedOrder(8);
        $svc = app(StockReservationService::class);
        $reservation = $svc->reserveForOrder($order);
        $item = $reservation->items()->firstOrFail();

        $svc->releaseQuantity($item, 8);
        $this->assertSame(StockReservation::STATUS_RELEASED, $reservation->fresh()->status);
        $this->assertSame(0, (int) $this->stock()->reserved_quantity);

        $second = $svc->reserveForOrder($order->fresh());
        $this->assertTrue($second->wasRecentlyCreated || $second->id !== $reservation->id);
        $this->assertSame(StockReservation::STATUS_ACTIVE, $second->status);
        $this->assertSame(2, StockReservation::query()->where('sales_order_id', $order->id)->count());
        $this->assertSame(8, (int) $this->stock()->reserved_quantity);
    }

    public function test_cancelled_reservation_allows_new_reservation(): void
    {
        $order = $this->approvedOrder(6);
        $svc = app(StockReservationService::class);
        $first = $svc->reserveForOrder($order);

        $svc->releaseForOrder($order->fresh(), 'Manual release without cancelling order');
        $this->assertSame(StockReservation::STATUS_CANCELLED, $first->fresh()->status);
        $this->assertSame(SalesOrder::STATUS_PROCESSING, $order->fresh()->status);
        $this->assertSame(0, (int) $this->stock()->reserved_quantity);

        $second = $svc->reserveForOrder($order->fresh());
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(StockReservation::STATUS_ACTIVE, $second->status);
        $this->assertSame(6, (int) $this->stock()->reserved_quantity);
    }

    public function test_multiple_inactive_reservations_share_null_active_key(): void
    {
        $order = $this->approvedOrder(2);

        StockReservation::createTrusted([
            'reservation_number' => 'RSV-HIST-1',
            'sales_order_id' => $order->id,
            'warehouse_id' => $this->warehouse->id,
            'reserved_by' => $this->admin->id,
            'status' => StockReservation::STATUS_RELEASED,
            'reserved_at' => now()->subDay(),
            'released_at' => now()->subDay(),
        ]);
        StockReservation::createTrusted([
            'reservation_number' => 'RSV-HIST-2',
            'sales_order_id' => $order->id,
            'warehouse_id' => $this->warehouse->id,
            'reserved_by' => $this->admin->id,
            'status' => StockReservation::STATUS_CANCELLED,
            'reserved_at' => now()->subHours(2),
            'released_at' => now()->subHour(),
        ]);

        $this->assertSame(2, StockReservation::query()->where('sales_order_id', $order->id)->count());

        $active = app(StockReservationService::class)->reserveForOrder($order->fresh());
        $this->assertSame(StockReservation::STATUS_ACTIVE, $active->status);
        $this->assertSame(3, StockReservation::query()->where('sales_order_id', $order->id)->count());
    }

    public function test_reservation_create_rolls_back_when_line_insert_fails(): void
    {
        $order = $this->approvedOrder(4);

        StockReservationItem::creating(function () {
            throw new \RuntimeException('Forced reservation line failure for rollback test.');
        });

        try {
            app(StockReservationService::class)->reserveForOrder($order->fresh());
            $this->fail('Expected failure when reservation line insert fails');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Forced reservation line failure', $e->getMessage());
        }

        $this->assertSame(0, StockReservation::query()->count());
        $this->assertSame(0, (int) $this->stock()->reserved_quantity);
        $this->assertSame(SalesOrder::STATUS_APPROVED, $order->fresh()->status);
    }

    public function test_dispatch_release_flow_still_works(): void
    {
        $order = $this->approvedOrder(10);
        app(StockReservationService::class)->reserveForOrder($order->fresh());

        $picking = app(PickingService::class);
        $packing = app(PackingService::class);
        $pick = $picking->generateForOrder($order->fresh());
        $item = $pick->items()->firstOrFail();
        $picking->recordPicking($pick, [[
            'pick_list_item_id' => $item->id,
            'picked_quantity' => 10,
        ]]);
        $picking->completePicking($pick->fresh());
        $packing->recordPacking($pick->fresh(), [[
            'pick_list_item_id' => $item->id,
            'packed_quantity' => 10,
        ]]);
        $packing->completePacking($pick->fresh());

        $soItem = $order->items()->firstOrFail();
        $dispatch = app(DispatchService::class)->createDraft($order->fresh(), [
            'warehouse_id' => $this->warehouse->id,
            'dispatch_date' => now()->toDateString(),
        ], [[
            'sales_order_item_id' => $soItem->id,
            'quantity' => 10,
        ]]);
        app(DispatchService::class)->post($dispatch);

        $reservation = StockReservation::query()->where('sales_order_id', $order->id)->latest('id')->first();
        $this->assertNotNull($reservation);
        $this->assertSame(StockReservation::STATUS_RELEASED, $reservation->status);
        $this->assertSame(90, (int) $this->stock()->quantity);
        $this->assertSame(0, (int) $this->stock()->reserved_quantity);
    }

    public function test_mariadb_generated_column_unique_skipped_on_sqlite(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped(
                'MariaDB 10.4 STORED generated column + unique index is not verified under phpunit sqlite.'
            );
        }

        $this->assertTrue(Schema::hasColumn('stock_reservations', 'active_sales_order_id'));

        $meta = DB::selectOne(
            "SELECT EXTRA, GENERATION_EXPRESSION
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'stock_reservations'
               AND COLUMN_NAME = 'active_sales_order_id'"
        );

        $this->assertNotNull($meta);
        $this->assertStringContainsStringIgnoringCase('STORED', (string) $meta->EXTRA);

        $order = $this->approvedOrder(1);
        app(StockReservationService::class)->reserveForOrder($order);

        $this->expectException(QueryException::class);
        StockReservation::createTrusted([
            'reservation_number' => 'RSV-MARIA-DUP',
            'sales_order_id' => $order->id,
            'warehouse_id' => $this->warehouse->id,
            'reserved_by' => $this->admin->id,
            'status' => StockReservation::STATUS_PARTIALLY_RELEASED,
            'reserved_at' => now(),
        ]);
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
