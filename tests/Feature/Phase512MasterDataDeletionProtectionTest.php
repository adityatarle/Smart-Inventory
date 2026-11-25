<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\ProductService;
use App\Services\WarehouseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Phase 5.12.7 — protect products/warehouses with stock or ledger history.
 */
class Phase512MasterDataDeletionProtectionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'md-del-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);

        Auth::login($this->admin);
    }

    public function test_unused_product_can_be_deleted(): void
    {
        $product = $this->makeProduct('DEL-FREE');

        app(ProductService::class)->delete($product);

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_product_with_stock_row_cannot_be_deleted(): void
    {
        $warehouse = $this->makeWarehouse('WH-STK');
        $product = $this->makeProduct('DEL-STK');
        WarehouseStock::createTrusted([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 0,
            'reserved_quantity' => 0,
            'average_cost' => 0,
        ]);

        try {
            app(ProductService::class)->delete($product);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('product', $e->errors());
        }

        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertSame(1, WarehouseStock::query()->where('product_id', $product->id)->count());
    }

    public function test_product_with_historical_movements_cannot_be_deleted(): void
    {
        $warehouse = $this->makeWarehouse('WH-MOV');
        $product = $this->makeProduct('DEL-MOV');
        $this->makeMovement($warehouse, $product, 5);

        $this->expectException(ValidationException::class);
        app(ProductService::class)->delete($product);
    }

    public function test_product_referenced_by_sales_order_cannot_be_deleted(): void
    {
        $warehouse = $this->makeWarehouse('WH-SO');
        $product = $this->makeProduct('DEL-SO');
        $customer = Customer::query()->create([
            'code' => 'CUS-DEL',
            'name' => 'Delete Customer',
            'is_active' => true,
        ]);

        $order = SalesOrder::createTrusted([
            'order_number' => 'SO-DEL-1',
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'warehouse_id' => $warehouse->id,
            'created_by' => $this->admin->id,
            'status' => 'draft',
            'order_date' => now()->toDateString(),
            'subtotal' => 10,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total' => 10,
        ]);
        SalesOrderItem::createTrusted([
            'sales_order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 10,
            'sku' => $product->sku,
            'description' => $product->name,
        ]);


        $this->expectException(ValidationException::class);
        app(ProductService::class)->delete($product);
    }

    public function test_product_referenced_by_purchase_order_cannot_be_deleted(): void
    {
        $warehouse = $this->makeWarehouse('WH-PO');
        $product = $this->makeProduct('DEL-PO');

        $po = PurchaseOrder::query()->create([
            'order_number' => 'PO-DEL-1',
            'warehouse_id' => $warehouse->id,
            'ordered_by' => $this->admin->id,
            'supplier_name' => 'Test Supplier',
            'status' => 'draft',
            'order_date' => now()->toDateString(),
            'total' => 10,
        ]);
        PurchaseOrderItem::query()->create([
            'purchase_order_id' => $po->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_cost' => 10,
            'line_subtotal' => 10,
            'line_total' => 10,
        ]);

        $this->expectException(ValidationException::class);
        app(ProductService::class)->delete($product);
    }

    public function test_warehouse_with_stock_cannot_be_deleted(): void
    {
        $warehouse = $this->makeWarehouse('WH-HOLD');
        $product = $this->makeProduct('DEL-WH-STK');
        WarehouseStock::createTrusted([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'reserved_quantity' => 0,
            'average_cost' => 5,
        ]);

        try {
            app(WarehouseService::class)->delete($warehouse);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('warehouse', $e->errors());
        }

        $this->assertDatabaseHas('warehouses', ['id' => $warehouse->id]);
        $this->assertSame(3, (int) WarehouseStock::query()->where('warehouse_id', $warehouse->id)->value('quantity'));
    }

    public function test_warehouse_with_historical_movements_cannot_be_deleted(): void
    {
        $warehouse = $this->makeWarehouse('WH-HIST');
        $product = $this->makeProduct('DEL-WH-MOV');
        $this->makeMovement($warehouse, $product, 2);

        $this->expectException(ValidationException::class);
        app(WarehouseService::class)->delete($warehouse);
    }

    public function test_warehouse_referenced_by_sales_order_cannot_be_deleted(): void
    {
        $warehouse = $this->makeWarehouse('WH-SO-REF');
        $customer = Customer::query()->create([
            'code' => 'CUS-WH-DEL',
            'name' => 'WH Delete Customer',
            'is_active' => true,
        ]);
        SalesOrder::createTrusted([
            'order_number' => 'SO-WH-DEL-1',
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'warehouse_id' => $warehouse->id,
            'created_by' => $this->admin->id,
            'status' => 'draft',
            'order_date' => now()->toDateString(),
            'subtotal' => 0,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total' => 0,
        ]);


        $this->expectException(ValidationException::class);
        app(WarehouseService::class)->delete($warehouse);
    }

    public function test_unused_warehouse_can_be_deleted(): void
    {
        $warehouse = $this->makeWarehouse('WH-FREE');

        app(WarehouseService::class)->delete($warehouse);

        $this->assertDatabaseMissing('warehouses', ['id' => $warehouse->id]);
    }

    public function test_deactivate_preserves_stock_and_movements(): void
    {
        $warehouse = $this->makeWarehouse('WH-DEACT');
        $product = $this->makeProduct('DEACT-SKU');
        WarehouseStock::createTrusted([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 7,
            'reserved_quantity' => 0,
            'average_cost' => 4,
        ]);
        $this->makeMovement($warehouse, $product, 7);

        app(ProductService::class)->deactivate($product);
        app(WarehouseService::class)->deactivate($warehouse);

        $this->assertFalse($product->fresh()->is_active);
        $this->assertFalse($warehouse->fresh()->is_active);
        $this->assertSame(7, (int) WarehouseStock::query()->where('product_id', $product->id)->value('quantity'));
        $this->assertSame(1, StockMovement::query()->where('product_id', $product->id)->count());
    }

    public function test_http_delete_product_with_stock_is_rejected(): void
    {
        $warehouse = $this->makeWarehouse('WH-HTTP');
        $product = $this->makeProduct('HTTP-DEL');
        WarehouseStock::createTrusted([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'reserved_quantity' => 0,
            'average_cost' => 1,
        ]);

        $this->actingAs($this->admin)
            ->from(route('products.show', $product))
            ->delete(route('products.destroy', $product))
            ->assertRedirect()
            ->assertSessionHasErrors('product');

        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_http_deactivate_product_succeeds(): void
    {
        $product = $this->makeProduct('HTTP-DEACT');

        $this->actingAs($this->admin)
            ->post(route('products.deactivate', $product))
            ->assertRedirect();

        $this->assertFalse($product->fresh()->is_active);
    }

    public function test_database_restricts_product_delete_when_stock_exists(): void
    {
        $warehouse = $this->makeWarehouse('WH-FK');
        $product = $this->makeProduct('FK-DEL');
        WarehouseStock::createTrusted([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'reserved_quantity' => 0,
            'average_cost' => 1,
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('products')->where('id', $product->id)->delete();
    }

    public function test_restrict_foreign_keys_are_present_on_stock_tables(): void
    {
        $this->assertTrue(Schema::hasTable('warehouse_stocks'));
        $this->assertTrue(Schema::hasTable('stock_movements'));

        // App-level + FK migration applied under RefreshDatabase.
        $warehouse = $this->makeWarehouse('WH-FK2');
        $product = $this->makeProduct('FK2-DEL');
        WarehouseStock::createTrusted([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 0,
            'reserved_quantity' => 0,
            'average_cost' => 0,
        ]);

        try {
            DB::table('warehouses')->where('id', $warehouse->id)->delete();
            $this->fail('Expected warehouse FK restrict');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertDatabaseHas('warehouses', ['id' => $warehouse->id]);
        }
    }

    private function makeProduct(string $sku): Product
    {
        return Product::query()->create([
            'sku' => $sku,
            'name' => "Product {$sku}",
            'unit' => 'pcs',
            'cost_price' => 5,
            'sell_price' => 10,
            'reorder_level' => 1,
            'is_active' => true,
        ]);
    }

    private function makeWarehouse(string $code): Warehouse
    {
        return Warehouse::query()->create([
            'name' => "Warehouse {$code}",
            'code' => $code,
            'is_active' => true,
        ]);
    }

    private function makeMovement(Warehouse $warehouse, Product $product, int $qty): StockMovement
    {
        return StockMovement::query()->create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'user_id' => $this->admin->id,
            'type' => 'in',
            'quantity' => $qty,
            'balance_after' => $qty,
            'notes' => 'Phase 5.12.7 test movement',
        ]);
    }
}
