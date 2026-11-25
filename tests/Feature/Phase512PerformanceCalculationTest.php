<?php

namespace Tests\Feature;

use App\Http\Controllers\SalesReportController;
use App\Http\Controllers\StockController;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Support\DocumentPricing;
use App\Support\Money;
use App\Services\QuotationService;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 5.12.10 — decimal money math, dashboard aggregates, report bounds, stock.live limits.
 */
class Phase512PerformanceCalculationTest extends TestCase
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
            'email' => 'perf-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'PERF WH',
            'code' => 'PERF-WH',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-PERF',
            'name' => 'Perf Customer',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'PERF-SKU',
            'name' => 'Perf Product',
            'unit' => 'pcs',
            'cost_price' => 5,
            'sell_price' => 20,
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
    }

    public function test_percentage_discount_and_tax_after_discount(): void
    {
        // gross 100.00, 10% discount => 10.00, subtotal 90.00, 5% tax => 4.50, total 94.50
        $line = DocumentPricing::lineAmounts([
            'quantity' => 10,
            'unit_price' => 10,
            'discount_percent' => 10,
            'tax_percent' => 5,
        ]);

        $this->assertEquals(10.00, $line['discount_amount']);
        $this->assertEquals(90.00, $line['line_subtotal']);
        $this->assertEquals(4.50, $line['tax_amount']);
        $this->assertEquals(94.50, $line['line_total']);
    }

    public function test_decimal_unit_prices_use_unit_scale_then_currency_round(): void
    {
        // unit 10.1250 × 3 = 30.375 → gross 30.38
        $line = DocumentPricing::lineAmounts([
            'quantity' => 3,
            'unit_price' => '10.125',
            'discount_percent' => 0,
            'tax_percent' => 0,
        ]);

        $this->assertEquals(30.38, $line['line_subtotal']);
        $this->assertEquals(30.38, $line['line_total']);
    }

    public function test_half_unit_rounding_boundaries(): void
    {
        $this->assertEquals(1.24, Money::round('1.235', 2));
        $this->assertEquals(1.23, Money::round('1.234', 2));
        $this->assertEquals(10.01, Money::round('10.005', 2));

        // 3 × 3.335 → unit rounded to 3.3350; gross 10.005 → 10.01
        $line = DocumentPricing::lineAmounts([
            'quantity' => 3,
            'unit_price' => '3.335',
            'discount_percent' => 0,
            'tax_percent' => 0,
        ]);
        $this->assertEquals(10.01, $line['line_total']);
    }

    public function test_client_submitted_fixed_discount_amount_is_ignored(): void
    {
        // Only discount_percent is a business input; a fake discount_amount must not affect math.
        $line = DocumentPricing::lineAmounts([
            'quantity' => 2,
            'unit_price' => 50,
            'discount_percent' => 10,
            'discount_amount' => 9999,
            'tax_percent' => 0,
        ]);

        $this->assertEquals(10.00, $line['discount_amount']);
        $this->assertEquals(90.00, $line['line_total']);
    }

    public function test_multiple_line_aggregation_and_so_quotation_consistency(): void
    {
        $items = [
            ['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 10.5, 'discount_percent' => 5, 'tax_percent' => 10],
            ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 7.25, 'discount_percent' => 0, 'tax_percent' => 10],
        ];

        // Distinct products required by SalesOrderService assertItems distinct rule — use second product.
        $productB = Product::query()->create([
            'sku' => 'PERF-SKU-B',
            'name' => 'Perf B',
            'unit' => 'pcs',
            'cost_price' => 3,
            'sell_price' => 8,
            'reorder_level' => 1,
            'is_active' => true,
        ]);
        $items[1]['product_id'] = $productB->id;

        $totals = DocumentPricing::calculateTotals($items);
        $order = app(SalesOrderService::class)->createDraft([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
        ], $items);
        $quote = app(QuotationService::class)->createDraft([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'quotation_date' => now()->toDateString(),
            'valid_until' => now()->addDays(7)->toDateString(),
        ], $items);

        $this->assertEquals($totals['total'], (float) $order->total);
        $this->assertEquals($totals['subtotal'], (float) $order->subtotal);
        $this->assertEquals($totals['discount_amount'], (float) $order->discount_amount);
        $this->assertEquals($totals['tax_amount'], (float) $order->tax_amount);
        $this->assertEquals((float) $order->total, (float) $quote->total);
        $this->assertEquals(
            Money::round(Money::add($order->items[0]->line_total, $order->items[1]->line_total, 8)),
            (float) $order->total
        );
    }

    public function test_sales_order_item_fallback_includes_discount_and_tax(): void
    {
        $item = new SalesOrderItem([
            'quantity' => 4,
            'unit_price' => 25,
            'discount_percent' => 10,
            'tax_percent' => 8,
            'line_total' => null,
        ]);

        // gross 100, disc 10, sub 90, tax 7.20, total 97.20 — must NOT be qty*price=100
        $this->assertEquals(97.20, $item->lineTotal());
        $this->assertNotEquals(100.0, $item->lineTotal());
    }

    public function test_sales_dashboard_status_counts_match_group_query(): void
    {
        $svc = app(SalesOrderService::class);
        $svc->createDraft($this->header(), [$this->line()]);
        $pending = $svc->submit($svc->createDraft($this->header(), [$this->line()]));

        $this->actingAs($this->admin)
            ->get(route('sales.dashboard'))
            ->assertOk()
            ->assertViewHas('stats', function (array $stats) {
                return $stats['total'] >= 2
                    && $stats['pending_approval'] >= 1;
            });

        $this->assertSame(SalesOrder::STATUS_PENDING_APPROVAL, $pending->status);
    }

    public function test_customer_wise_report_is_bounded_and_scoped(): void
    {
        $other = Customer::query()->create([
            'code' => 'CUS-OTHER',
            'name' => 'Other Customer',
            'is_active' => true,
            'user_id' => null,
        ]);
        $customerUser = User::query()->create([
            'name' => 'Cust',
            'email' => 'perf-cust@example.com',
            'password' => 'password',
            'role' => 'customer',
            'is_active' => true,
        ]);
        $this->customer->update(['user_id' => $customerUser->id]);

        app(SalesOrderService::class)->createDraft([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
        ], [$this->line()]);
        // Force approved-like value path by updating status via trusted write after create
        SalesOrder::query()->where('customer_id', $this->customer->id)->update([
            'status' => SalesOrder::STATUS_APPROVED,
        ]);
        app(SalesOrderService::class)->createDraft([
            'customer_id' => $other->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
        ], [$this->line()]);
        SalesOrder::query()->where('customer_id', $other->id)->update([
            'status' => SalesOrder::STATUS_APPROVED,
        ]);

        $this->actingAs($customerUser)
            ->get(route('sales.reports.customer'))
            ->assertOk()
            ->assertViewHas('rows', function ($rows) {
                return $rows->count() <= SalesReportController::AGGREGATION_LIMIT
                    && $rows->every(fn ($r) => (int) $r->customer_id === (int) $this->customer->id);
            });

        $this->actingAs($customerUser)
            ->get(route('sales.reports.customer', ['customer_id' => $other->id]))
            ->assertForbidden();
    }

    public function test_order_register_csv_export_streams_filtered_rows(): void
    {
        $order = app(SalesOrderService::class)->createDraft($this->header(), [$this->line()]);

        $response = $this->actingAs($this->admin)
            ->get(route('sales.reports.orders', ['export' => 1]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        $content = $response->streamedContent();
        $this->assertStringContainsString('order_number', $content);
        $this->assertStringContainsString($order->order_number, $content);
    }

    public function test_stock_live_is_bounded_and_includes_meta(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $p = Product::query()->create([
                'sku' => 'LIVE-'.$i,
                'name' => 'Live '.$i,
                'unit' => 'pcs',
                'cost_price' => 1,
                'sell_price' => 2,
                'reorder_level' => 1,
                'is_active' => true,
            ]);
            WarehouseStock::createTrusted([
                'warehouse_id' => $this->warehouse->id,
                'product_id' => $p->id,
                'quantity' => 1,
                'reserved_quantity' => 0,
                'average_cost' => 1,
            ]);
        }

        $response = $this->actingAs($this->admin)
            ->getJson(route('stock.live', [
                'warehouse_id' => $this->warehouse->id,
                'limit' => 2,
            ]));

        $response->assertOk()
            ->assertJsonPath('meta.limit', 2)
            ->assertJsonPath('meta.truncated', true);

        $this->assertLessThanOrEqual(2, count($response->json('stocks')));
        $this->assertLessThanOrEqual(StockController::LIVE_MOVEMENT_LIMIT, count($response->json('movements')));
        $this->assertLessThanOrEqual(StockController::LIVE_STOCK_LIMIT, 500);
    }

    public function test_stock_movement_composite_indexes_migration_is_safe(): void
    {
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_11_23_220000_phase5_12_10_stock_movement_composite_indexes.php'])
            ->assertSuccessful();

        if (DB::getDriverName() === 'sqlite') {
            $names = collect(DB::select("PRAGMA index_list('stock_movements')"))->pluck('name');
            $this->assertTrue($names->contains('stock_movements_warehouse_id_transaction_date_index'));
            $this->assertTrue($names->contains('stock_movements_product_id_transaction_date_index'));
        }
    }

    private function header(): array
    {
        return [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
        ];
    }

    private function line(int $qty = 1, float $price = 20.0): array
    {
        return [
            'product_id' => $this->product->id,
            'quantity' => $qty,
            'unit_price' => $price,
            'discount_percent' => 0,
            'tax_percent' => 0,
        ];
    }
}
