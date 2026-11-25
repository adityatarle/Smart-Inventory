<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SalesApprovalService;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase5SalesApprovalTest extends TestCase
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
            'email' => 'so-appr-admin@example.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->unauthorized = User::query()->create([
            'name' => 'Viewer',
            'email' => 'so-appr-viewer@example.com',
            'password' => 'password',
            'role' => 'customer',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'name' => 'Main WH',
            'code' => 'MWH-APPR',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-APPR',
            'name' => 'Approval Customer',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'APPR-SKU',
            'name' => 'Approval Product',
            'unit' => 'pcs',
            'cost_price' => 5,
            'sell_price' => 12,
            'reorder_level' => 5,
            'is_active' => true,
        ]);

        Auth::login($this->admin);
    }

    public function test_authorized_approval_succeeds(): void
    {
        $order = $this->pendingOrder();
        $approved = app(SalesApprovalService::class)->approve($order);

        $this->assertSame(SalesOrder::STATUS_APPROVED, $approved->status);
        $this->assertSame($this->admin->id, $approved->approved_by);
        $this->assertNotNull($approved->approved_at);
        $this->assertNotNull($approved->confirmed_at);

        $this->assertTrue(
            ActivityLog::query()
                ->where('action', 'sales_order.approved')
                ->where('subject_id', $approved->id)
                ->exists()
        );
    }

    public function test_unauthorized_approval_rejected_http(): void
    {
        $order = $this->pendingOrder();

        $this->actingAs($this->unauthorized)
            ->post(route('sales-orders.approve', $order))
            ->assertForbidden();

        $this->assertSame(SalesOrder::STATUS_PENDING_APPROVAL, $order->fresh()->status);
    }

    public function test_unauthorized_approval_rejected_service(): void
    {
        $order = $this->pendingOrder();
        Auth::login($this->unauthorized);

        $this->expectException(ValidationException::class);
        app(SalesApprovalService::class)->approve($order->fresh());
    }

    public function test_rejection_requires_reason_and_logs_history(): void
    {
        $order = $this->pendingOrder();
        $svc = app(SalesApprovalService::class);

        try {
            $svc->reject($order, '   ');
            $this->fail('Expected ValidationException for empty rejection reason.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('rejection_reason', $e->errors());
        }

        $rejected = $svc->reject($order->fresh(), 'Credit limit exceeded');
        $this->assertSame(SalesOrder::STATUS_REJECTED, $rejected->status);
        $this->assertSame('Credit limit exceeded', $rejected->rejection_reason);
        $this->assertSame($this->admin->id, $rejected->rejected_by);
        $this->assertNotNull($rejected->rejected_at);

        $this->assertTrue(
            ActivityLog::query()
                ->where('action', 'sales_order.rejected')
                ->where('subject_id', $rejected->id)
                ->exists()
        );
    }

    public function test_cannot_approve_non_pending_order(): void
    {
        $svc = app(SalesOrderService::class);
        $order = $svc->createDraft($this->header(), [$this->line()]);

        $this->expectException(ValidationException::class);
        app(SalesApprovalService::class)->approve($order);
    }

    public function test_rejected_order_can_be_resubmitted(): void
    {
        $orderSvc = app(SalesOrderService::class);
        $apprSvc = app(SalesApprovalService::class);

        $order = $this->pendingOrder();
        $apprSvc->reject($order, 'Pricing error');
        $order = $orderSvc->updateDraft($order->fresh(), $this->header(), [$this->line(2, 10)]);
        $order = $orderSvc->submit($order);

        $this->assertSame(SalesOrder::STATUS_PENDING_APPROVAL, $order->status);
        $this->assertNull($order->rejection_reason);

        $approved = $apprSvc->approve($order->fresh());
        $this->assertSame(SalesOrder::STATUS_APPROVED, $approved->status);
    }

    public function test_approvals_queue_lists_pending_only(): void
    {
        $pending = $this->pendingOrder();
        $draft = app(SalesOrderService::class)->createDraft($this->header(), [$this->line()]);

        $this->actingAs($this->admin)
            ->get(route('sales-orders.approvals'))
            ->assertOk()
            ->assertSee($pending->order_number)
            ->assertDontSee($draft->order_number);
    }

    private function pendingOrder(): SalesOrder
    {
        $svc = app(SalesOrderService::class);
        $order = $svc->createDraft($this->header(), [$this->line()]);

        return $svc->submit($order);
    }

    private function header(): array
    {
        return [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
        ];
    }

    private function line(int $qty = 1, float $price = 10): array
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
