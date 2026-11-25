<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\ActivityLogger;
use App\Services\DispatchService;
use App\Services\InventoryService;
use App\Services\PackingService;
use App\Services\PickingService;
use App\Services\SalesApprovalService;
use App\Services\SalesOrderService;
use App\Services\StockReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Phase 5.12.1 — ATP enforcement under lockForUpdate.
 *
 * PHPUnit uses sqlite (phpunit.xml). These tests verify ATP rules and transactional
 * rollback semantics; they do NOT prove MySQL InnoDB row-lock concurrency under load.
 */
class Phase512InventoryAtpTest extends TestCase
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
            'email' => 'atp-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'ATP WH',
            'code' => 'ATP-WH',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-ATP',
            'name' => 'ATP Customer',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'ATP-SKU',
            'name' => 'ATP Product',
            'unit' => 'pcs',
            'cost_price' => 5,
            'sell_price' => 12,
            'reorder_level' => 2,
            'is_active' => true,
        ]);

        Auth::login($this->admin);
    }

    public function test_reports_phpunit_database_driver(): void
    {
        // Document engine for audit: concurrency claims must not overstate SQLite coverage.
        $this->assertContains(DB::getDriverName(), ['sqlite', 'mysql']);
    }

    public function test_issue_against_available_stock_succeeds(): void
    {
        $this->seedStock(100, 0);

        app(InventoryService::class)->issue(
            $this->warehouse->id,
            $this->product->id,
            30,
            null,
            $this->admin->id
        );

        $stock = $this->stock();
        $this->assertSame(70, (int) $stock->quantity);
        $this->assertSame(0, (int) $stock->reserved_quantity);
        $this->assertSame(1, StockMovement::query()->where('type', 'out')->count());
    }

    public function test_issue_that_would_consume_reserved_stock_is_rejected(): void
    {
        $this->seedStock(100, 80); // ATP = 20

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Insufficient available stock');

        app(InventoryService::class)->issue(
            $this->warehouse->id,
            $this->product->id,
            21,
            null,
            $this->admin->id
        );
    }

    public function test_issue_exactly_atp_leaves_reserved_intact(): void
    {
        $this->seedStock(100, 80); // ATP = 20

        app(InventoryService::class)->issue(
            $this->warehouse->id,
            $this->product->id,
            20,
            null,
            $this->admin->id
        );

        $stock = $this->stock();
        $this->assertSame(80, (int) $stock->quantity);
        $this->assertSame(80, (int) $stock->reserved_quantity);
        $this->assertSame(0, $stock->availableQuantity());
    }

    public function test_allow_negative_cannot_consume_reserved_quantity(): void
    {
        $this->seedStock(10, 8); // ATP = 2

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Insufficient available stock');

        app(InventoryService::class)->post(
            $this->warehouse->id,
            $this->product->id,
            -5,
            'out',
            null,
            null,
            $this->admin->id,
            'attempt oversell reserved',
            null,
            null,
            true // allowNegative — must still respect reserved floor
        );
    }

    public function test_allow_negative_with_zero_reserved_can_go_below_zero(): void
    {
        $this->seedStock(2, 0);

        app(InventoryService::class)->post(
            $this->warehouse->id,
            $this->product->id,
            -5,
            'out',
            null,
            null,
            $this->admin->id,
            'explicit negative',
            null,
            null,
            true
        );

        $this->assertSame(-3, (int) $this->stock()->quantity);
    }

    public function test_dispatch_after_reservation_release_succeeds(): void
    {
        $this->seedStock(50, 0);
        $order = $this->packedOrder(10);
        $soItem = $order->items()->first();

        $dispatch = app(DispatchService::class)->createDraft($order, [
            'warehouse_id' => $this->warehouse->id,
            'dispatch_date' => now()->toDateString(),
        ], [[
            'sales_order_item_id' => $soItem->id,
            'quantity' => 10,
        ]]);

        $posted = app(DispatchService::class)->post($dispatch);

        $stock = $this->stock();
        $this->assertSame('posted', $posted->status);
        $this->assertSame(40, (int) $stock->quantity);
        $this->assertSame(0, (int) $stock->reserved_quantity);
        $this->assertSame(10, (int) $soItem->fresh()->dispatched_quantity);
    }

    public function test_dispatch_rolls_back_release_when_issue_fails_on_later_line(): void
    {
        $productB = Product::query()->create([
            'sku' => 'ATP-SKU-B',
            'name' => 'ATP Product B',
            'unit' => 'pcs',
            'cost_price' => 4,
            'sell_price' => 10,
            'reorder_level' => 1,
            'is_active' => true,
        ]);

        $this->seedStock(20, 0);
        WarehouseStock::createTrusted([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $productB->id,
            'quantity' => 20,
            'reserved_quantity' => 0,
            'average_cost' => 4,
        ]);

        $orderSvc = app(SalesOrderService::class);
        $order = $orderSvc->createDraft([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
        ], [
            [
                'product_id' => $this->product->id,
                'quantity' => 5,
                'unit_price' => 12,
                'discount_percent' => 0,
                'tax_percent' => 0,
            ],
            [
                'product_id' => $productB->id,
                'quantity' => 5,
                'unit_price' => 10,
                'discount_percent' => 0,
                'tax_percent' => 0,
            ],
        ]);

        $order = $orderSvc->submit($order);
        app(SalesApprovalService::class)->approve($order);
        app(StockReservationService::class)->reserveForOrder($order->fresh());

        $this->assertSame(5, (int) $this->stock()->reserved_quantity);
        $this->assertSame(5, (int) WarehouseStock::query()
            ->where('warehouse_id', $this->warehouse->id)
            ->where('product_id', $productB->id)
            ->value('reserved_quantity'));

        // Force InventoryService::issue to fail on the 2nd call after 1st succeeds.
        $this->app->instance(
            InventoryService::class,
            new class(app(ActivityLogger::class)) extends InventoryService
            {
                private int $issueCalls = 0;

                public function issue(
                    int $warehouseId,
                    int $productId,
                    int $quantity,
                    $reference = null,
                    ?int $userId = null,
                    ?string $notes = null,
                    ?string $documentNumber = null,
                    ?\DateTimeInterface $transactionDate = null,
                ): StockMovement {
                    $this->issueCalls++;
                    if ($this->issueCalls >= 2) {
                        throw new InvalidArgumentException('Forced failure on second issue.');
                    }

                    return parent::issue(
                        $warehouseId,
                        $productId,
                        $quantity,
                        $reference,
                        $userId,
                        $notes,
                        $documentNumber,
                        $transactionDate
                    );
                }
            }
        );

        $order = $order->fresh(['items']);
        $items = $order->items->values();
        $dispatch = app(DispatchService::class)->createDraft($order, [
            'warehouse_id' => $this->warehouse->id,
            'dispatch_date' => now()->toDateString(),
        ], [
            ['sales_order_item_id' => $items[0]->id, 'quantity' => 5],
            ['sales_order_item_id' => $items[1]->id, 'quantity' => 5],
        ]);

        try {
            app(DispatchService::class)->post($dispatch);
            $this->fail('Expected ValidationException from forced issue failure');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stock', $e->errors());
        }

        // Outer transaction rolled back: stock, reserved, and dispatch draft state restored.
        $this->assertSame(20, (int) $this->stock()->quantity);
        $this->assertSame(5, (int) $this->stock()->reserved_quantity);
        $this->assertSame(20, (int) WarehouseStock::query()
            ->where('product_id', $productB->id)
            ->value('quantity'));
        $this->assertSame(5, (int) WarehouseStock::query()
            ->where('product_id', $productB->id)
            ->value('reserved_quantity'));
        $this->assertSame('draft', $dispatch->fresh()->status);
        $this->assertSame(0, (int) $items[0]->fresh()->dispatched_quantity);
        $this->assertSame(0, StockMovement::query()->where('type', 'out')->count());
    }

    public function test_serial_contention_second_outbound_sees_updated_atp(): void
    {
        // Serial contention model (valid on SQLite + MySQL). Not a parallel MySQL lock proof.
        $this->seedStock(10, 0);

        app(InventoryService::class)->issue($this->warehouse->id, $this->product->id, 7);

        $this->expectException(InvalidArgumentException::class);
        app(InventoryService::class)->issue($this->warehouse->id, $this->product->id, 4);
    }

    public function test_mysql_parallel_lock_test_is_skipped_on_sqlite(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped(
                'Parallel MySQL InnoDB lock contention is not verified under phpunit sqlite. '.
                'Run a dedicated MySQL integration job to prove concurrent lockForUpdate behaviour.'
            );
        }

        $this->seedStock(5, 0);

        // Minimal same-connection sequential check still holds on MySQL CI.
        app(InventoryService::class)->issue($this->warehouse->id, $this->product->id, 5);

        $this->expectException(InvalidArgumentException::class);
        app(InventoryService::class)->issue($this->warehouse->id, $this->product->id, 1);
    }

    private function seedStock(int $qty, int $reserved): void
    {
        $stock = WarehouseStock::query()->firstOrNew([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
        ]);
        $stock->forceFill([
            'quantity' => $qty,
            'reserved_quantity' => $reserved,
            'average_cost' => 5,
        ])->save();
    }


    private function stock(): WarehouseStock
    {
        return WarehouseStock::query()
            ->where('warehouse_id', $this->warehouse->id)
            ->where('product_id', $this->product->id)
            ->firstOrFail();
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
}
