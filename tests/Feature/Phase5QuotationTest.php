<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\QuotationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase5QuotationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $unauthorized;

    private Warehouse $warehouse;

    private Customer $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'qt-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->unauthorized = User::query()->create([
            'name' => 'Viewer',
            'email' => 'qt-viewer@example.com',
            'password' => 'password',
            'role' => 'customer',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'Main WH',
            'code' => 'MWH-QT',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-QT',
            'name' => 'Quote Customer',
            'billing_address' => '100 Billing St',
            'shipping_address' => '200 Shipping Ave',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'QT-SKU',
            'name' => 'Quote Product',
            'description' => 'Quoted widget',
            'unit' => 'pcs',
            'cost_price' => 8,
            'sell_price' => 20,
            'reorder_level' => 5,
            'is_active' => true,
        ]);

        Auth::login($this->admin);
    }

    public function test_create_quotation_with_totals_and_snapshots(): void
    {
        $svc = app(QuotationService::class);
        $quotation = $svc->createDraft($this->header(), [
            $this->line(10, 20, 10, 5),
        ]);

        $this->assertSame(Quotation::STATUS_DRAFT, $quotation->status);
        $this->assertNotEmpty($quotation->quotation_number);
        $this->assertSame('100 Billing St', $quotation->billing_address);
        $this->assertSame('200 Shipping Ave', $quotation->shipping_address);

        $item = $quotation->items->first();
        $this->assertSame('QT-SKU', $item->sku);
        $this->assertSame('Quoted widget', $item->description);
        $this->assertEquals(180.00, (float) $quotation->subtotal);
        $this->assertEquals(20.00, (float) $quotation->discount_amount);
        $this->assertEquals(9.00, (float) $quotation->tax_amount);
        $this->assertEquals(189.00, (float) $quotation->total);
    }

    public function test_only_draft_can_be_edited(): void
    {
        $svc = app(QuotationService::class);
        $quotation = $svc->createDraft($this->header(), [$this->line()]);
        $svc->send($quotation);

        $this->expectException(ValidationException::class);
        $svc->updateDraft($quotation->fresh(), $this->header(), [$this->line(2, 10)]);
    }

    public function test_send_accept_and_convert_accepted_quotation(): void
    {
        $svc = app(QuotationService::class);
        $quotation = $svc->createDraft($this->header(), [$this->line(3, 15)]);
        $quotation = $svc->send($quotation);
        $this->assertSame(Quotation::STATUS_SENT, $quotation->status);

        $quotation = $svc->accept($quotation);
        $this->assertSame(Quotation::STATUS_ACCEPTED, $quotation->status);

        $order = $svc->convertToSalesOrder($quotation);
        $this->assertInstanceOf(SalesOrder::class, $order);
        $this->assertSame('draft', $order->status);
        $this->assertSame($quotation->id, $order->quotation_id);
        $this->assertSame(1, $order->items()->count());

        $quotation = $quotation->fresh();
        $this->assertSame(Quotation::STATUS_CONVERTED, $quotation->status);
        $this->assertSame($order->id, $quotation->converted_sales_order_id);
        $this->assertNotNull($quotation->converted_at);
        // Original quote totals preserved
        $this->assertEquals(45.00, (float) $quotation->total);
    }

    public function test_prevent_duplicate_conversion(): void
    {
        $svc = app(QuotationService::class);
        $quotation = $svc->createDraft($this->header(), [$this->line()]);
        $svc->send($quotation);
        $svc->accept($quotation->fresh());
        $svc->convertToSalesOrder($quotation->fresh());

        $this->expectException(ValidationException::class);
        $svc->convertToSalesOrder($quotation->fresh());
    }

    public function test_prevent_conversion_of_expired_quotation(): void
    {
        $svc = app(QuotationService::class);
        $quotation = $svc->createDraft($this->header(), [$this->line()]);
        $svc->send($quotation);
        $svc->accept($quotation->fresh());
        // Backdate validity so conversion detects expiry
        $quotation->fresh()->update(['valid_until' => now()->subDay()->toDateString()]);

        try {
            $svc->convertToSalesOrder($quotation->fresh());
            $this->fail('Expected ValidationException for expired conversion.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->assertSame(Quotation::STATUS_EXPIRED, $quotation->fresh()->status);
        $this->assertSame(0, SalesOrder::query()->where('quotation_id', $quotation->id)->count());
    }

    public function test_accepting_does_not_auto_create_sales_order(): void
    {
        $svc = app(QuotationService::class);
        $quotation = $svc->createDraft($this->header(), [$this->line()]);
        $svc->send($quotation);
        $svc->accept($quotation->fresh());

        $this->assertSame(0, SalesOrder::query()->where('quotation_id', $quotation->id)->count());
        $this->assertNull($quotation->fresh()->converted_sales_order_id);
    }

    public function test_duplicate_creates_new_draft(): void
    {
        $svc = app(QuotationService::class);
        $source = $svc->createDraft($this->header(), [$this->line(5, 12, 0, 10)]);
        $copy = $svc->duplicate($source);

        $this->assertNotSame($source->id, $copy->id);
        $this->assertNotSame($source->quotation_number, $copy->quotation_number);
        $this->assertSame(Quotation::STATUS_DRAFT, $copy->status);
        $this->assertSame(1, $copy->items()->count());
        $this->assertEquals((float) $source->total, (float) $copy->total);
    }

    public function test_unauthorized_access_rejected(): void
    {
        $svc = app(QuotationService::class);
        $quotation = $svc->createDraft($this->header(), [$this->line()]);

        $this->actingAs($this->unauthorized)
            ->get(route('quotations.create'))
            ->assertForbidden();

        $this->actingAs($this->unauthorized)
            ->post(route('quotations.convert', $quotation))
            ->assertForbidden();
    }

    public function test_http_create_and_list_quotation(): void
    {
        $this->actingAs($this->admin)
            ->post(route('quotations.store'), array_merge($this->header(), [
                'items' => [$this->line(2, 25, 0, 0)],
            ]))
            ->assertRedirect();

        $this->assertDatabaseCount('quotations', 1);

        $this->actingAs($this->admin)
            ->get(route('quotations.index'))
            ->assertOk()
            ->assertSee('QT-');
    }

    private function header(): array
    {
        return [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'quotation_date' => now()->toDateString(),
            'valid_until' => now()->addDays(14)->toDateString(),
            'notes' => 'Test quote',
            'terms' => 'Net 15',
        ];
    }

    private function line(int $qty = 1, float $price = 10, float $disc = 0, float $tax = 0): array
    {
        return [
            'product_id' => $this->product->id,
            'quantity' => $qty,
            'unit_price' => $price,
            'discount_percent' => $disc,
            'tax_percent' => $tax,
        ];
    }
}
