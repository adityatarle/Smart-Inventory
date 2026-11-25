<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SalesApprovalService;
use App\Services\SalesInvoiceService;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 5.12.6 — invoice creation only for invoiceable sales-order statuses.
 */
class Phase512InvoiceProcessGateTest extends TestCase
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
            'email' => 'inv-gate-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'INV GATE WH',
            'code' => 'INV-GATE',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-INV-GATE',
            'name' => 'Invoice Gate Customer',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'INV-GATE-SKU',
            'name' => 'Invoice Gate Product',
            'unit' => 'pcs',
            'cost_price' => 5,
            'sell_price' => 12,
            'reorder_level' => 1,
            'is_active' => true,
        ]);

        Auth::login($this->admin);
    }

    public function test_invoiceable_statuses_constant_matches_recommended_gate(): void
    {
        $this->assertSame([
            SalesOrder::STATUS_APPROVED,
            SalesOrder::STATUS_PROCESSING,
            SalesOrder::STATUS_PARTIALLY_DISPATCHED,
            SalesOrder::STATUS_DISPATCHED,
            SalesOrder::STATUS_DELIVERED,
        ], SalesOrder::INVOICEABLE_STATUSES);
    }

    #[DataProvider('invoiceableStatusesProvider')]
    public function test_eligible_status_can_be_invoiced(string $status): void
    {
        $order = $this->orderWithStatus($status);

        $result = app(SalesInvoiceService::class)->createFromSalesOrder($order);

        $this->assertTrue($result['created']);
        $this->assertSame($order->id, (int) $result['invoice']->sales_order_id);
    }

    #[DataProvider('ineligibleStatusesProvider')]
    public function test_ineligible_status_cannot_be_invoiced(string $status): void
    {
        $order = $this->orderWithStatus($status);

        try {
            app(SalesInvoiceService::class)->createFromSalesOrder($order);
            $this->fail("Expected ValidationException for status {$status}");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->assertSame(0, SalesInvoice::query()->count());
    }

    public function test_manual_create_rejects_ineligible_linked_order(): void
    {
        $order = $this->orderWithStatus(SalesOrder::STATUS_DRAFT);

        $this->expectException(ValidationException::class);

        app(SalesInvoiceService::class)->createManual([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'sales_order_id' => $order->id,
        ], [[
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => 10,
        ]]);
    }

    public function test_manual_create_allows_null_sales_order_without_status_gate(): void
    {
        $invoice = app(SalesInvoiceService::class)->createManual([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'sales_order_id' => null,
        ], [[
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => 10,
        ]]);

        $this->assertNull($invoice->sales_order_id);
    }

    public function test_http_create_invoice_rejects_draft_order(): void
    {
        $order = $this->orderWithStatus(SalesOrder::STATUS_DRAFT);

        $this->actingAs($this->admin)
            ->from(route('sales-orders.show', $order))
            ->post(route('sales-orders.invoice', $order))
            ->assertRedirect(route('sales-orders.show', $order))
            ->assertSessionHasErrors('status');

        $this->assertSame(0, SalesInvoice::query()->count());
    }

    public function test_http_create_invoice_succeeds_for_approved_order(): void
    {
        $order = $this->orderWithStatus(SalesOrder::STATUS_APPROVED);

        $this->actingAs($this->admin)
            ->post(route('sales-orders.invoice', $order))
            ->assertRedirect();

        $this->assertSame(1, SalesInvoice::query()->where('sales_order_id', $order->id)->count());
    }

    public function test_existing_invoice_still_returned_if_order_later_cancelled(): void
    {
        $order = $this->orderWithStatus(SalesOrder::STATUS_APPROVED);
        $first = app(SalesInvoiceService::class)->createFromSalesOrder($order);
        $this->assertTrue($first['created']);

        $order->updateTrusted(['status' => SalesOrder::STATUS_CANCELLED]);

        $second = app(SalesInvoiceService::class)->createFromSalesOrder($order->fresh());

        $this->assertFalse($second['created']);
        $this->assertSame($first['invoice']->id, $second['invoice']->id);
        $this->assertSame(1, SalesInvoice::query()->count());
    }

    public static function invoiceableStatusesProvider(): array
    {
        return [
            'approved' => [SalesOrder::STATUS_APPROVED],
            'processing' => [SalesOrder::STATUS_PROCESSING],
            'partially_dispatched' => [SalesOrder::STATUS_PARTIALLY_DISPATCHED],
            'dispatched' => [SalesOrder::STATUS_DISPATCHED],
            'delivered' => [SalesOrder::STATUS_DELIVERED],
        ];
    }

    public static function ineligibleStatusesProvider(): array
    {
        return [
            'draft' => [SalesOrder::STATUS_DRAFT],
            'pending_approval' => [SalesOrder::STATUS_PENDING_APPROVAL],
            'rejected' => [SalesOrder::STATUS_REJECTED],
            'cancelled' => [SalesOrder::STATUS_CANCELLED],
        ];
    }

    private function orderWithStatus(string $status): SalesOrder
    {
        $svc = app(SalesOrderService::class);
        $order = $svc->createDraft([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
        ], [[
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => 12,
            'discount_percent' => 0,
            'tax_percent' => 0,
        ]]);

        if ($status === SalesOrder::STATUS_DRAFT) {
            return $order->fresh(['items']);
        }

        $order = $svc->submit($order);

        if ($status === SalesOrder::STATUS_PENDING_APPROVAL) {
            return $order->fresh(['items']);
        }

        if ($status === SalesOrder::STATUS_REJECTED) {
            app(SalesApprovalService::class)->reject($order, 'Gate test rejection');

            return $order->fresh(['items']);
        }

        if ($status === SalesOrder::STATUS_CANCELLED) {
            // Cancel from draft path is simpler; approve then force status for gate coverage.
            app(SalesApprovalService::class)->approve($order);
            $order->updateTrusted(['status' => SalesOrder::STATUS_CANCELLED]);

            return $order->fresh(['items']);
        }

        app(SalesApprovalService::class)->approve($order);
        $order = $order->fresh(['items']);

        if ($status !== SalesOrder::STATUS_APPROVED) {
            $order->updateTrusted(['status' => $status]);
        }


        return $order->fresh(['items']);
    }
}
