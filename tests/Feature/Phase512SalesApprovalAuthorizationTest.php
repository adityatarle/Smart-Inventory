<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SalesApprovalService;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Phase 5.12.5 — one authorization rule for sales order approval.
 * Source of truth: User::canApproveSalesOrders().
 */
class Phase512SalesApprovalAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Customer $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warehouse = Warehouse::query()->create([
            'name' => 'APPR AUTH WH',
            'code' => 'APPR-AUTH',
            'is_active' => true,
        ]);
        $this->customer = Customer::query()->create([
            'code' => 'CUS-APPR-AUTH',
            'name' => 'Approval Auth Customer',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'sku' => 'APPR-AUTH-SKU',
            'name' => 'Approval Auth Product',
            'unit' => 'pcs',
            'cost_price' => 5,
            'sell_price' => 12,
            'reorder_level' => 1,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_approve_via_controller_and_service(): void
    {
        $admin = $this->userWithLegacyRole('admin');
        $order = $this->pendingOrderAs($admin);

        $this->assertTrue($admin->canApproveSalesOrders());

        $this->actingAs($admin)
            ->post(route('sales-orders.approve', $order))
            ->assertRedirect();

        $this->assertSame(SalesOrder::STATUS_APPROVED, $order->fresh()->status);
    }

    public function test_manager_can_approve_via_controller_and_service(): void
    {
        $manager = $this->userWithLegacyRole('manager');
        $order = $this->pendingOrderAs($manager);

        $this->assertTrue($manager->canApproveSalesOrders());

        Auth::login($manager);
        $approved = app(SalesApprovalService::class)->approve($order->fresh());
        $this->assertSame(SalesOrder::STATUS_APPROVED, $approved->status);

        $order2 = $this->pendingOrderAs($manager);
        $this->actingAs($manager)
            ->post(route('sales-orders.approve', $order2))
            ->assertRedirect();
        $this->assertSame(SalesOrder::STATUS_APPROVED, $order2->fresh()->status);
    }

    public function test_user_with_sales_orders_approve_can_approve(): void
    {
        $user = $this->userWithPermissions(['sales_orders.approve']);
        $order = $this->pendingOrderAs($user);

        $this->assertTrue($user->canApproveSalesOrders());

        Auth::login($user);
        $approved = app(SalesApprovalService::class)->approve($order->fresh());
        $this->assertSame(SalesOrder::STATUS_APPROVED, $approved->status);

        $order2 = $this->pendingOrderAs($user);
        $this->actingAs($user)
            ->post(route('sales-orders.approve', $order2))
            ->assertRedirect();
        $this->assertSame(SalesOrder::STATUS_APPROVED, $order2->fresh()->status);
    }

    public function test_user_with_sales_orders_manage_can_approve(): void
    {
        $user = $this->userWithPermissions(['sales_orders.manage']);
        $order = $this->pendingOrderAs($user);

        $this->assertTrue($user->canApproveSalesOrders());

        Auth::login($user);
        $approved = app(SalesApprovalService::class)->approve($order->fresh());
        $this->assertSame(SalesOrder::STATUS_APPROVED, $approved->status);
    }

    public function test_user_with_neither_permission_is_denied_consistently(): void
    {
        $user = $this->userWithLegacyRole('staff');
        $admin = $this->userWithLegacyRole('admin', 'appr-auth-admin2@example.com');
        $order = $this->pendingOrderAs($admin);

        $this->assertFalse($user->canApproveSalesOrders());

        $this->actingAs($user)
            ->post(route('sales-orders.approve', $order))
            ->assertForbidden();
        $this->assertSame(SalesOrder::STATUS_PENDING_APPROVAL, $order->fresh()->status);

        Auth::login($user);
        try {
            app(SalesApprovalService::class)->approve($order->fresh());
            $this->fail('Expected ValidationException for unauthorized service approve');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('order', $e->errors());
        }

        $this->assertSame(SalesOrder::STATUS_PENDING_APPROVAL, $order->fresh()->status);
    }

    public function test_controller_and_service_authorization_agree_for_manager_role_without_manage_permission(): void
    {
        // RBAC manager role with no sales permissions; legacy column is viewer.
        // isManager() is true via hasRole('manager') — both entry points must allow.
        $role = Role::query()->create([
            'name' => 'Ops Manager',
            'slug' => 'manager',
            'is_active' => true,
        ]);
        $user = User::query()->create([
            'name' => 'RBAC Manager',
            'email' => 'appr-auth-rbac-mgr@example.com',
            'password' => 'password',
            // Legacy column is staff (no approve); RBAC role slug manager grants isManager().
            'role' => 'staff',
            'is_active' => true,
        ]);
        $user->roles()->attach($role->id);
        $user->load('roles.permissions');

        $this->assertTrue($user->isManager());
        $this->assertFalse($user->hasPermission('sales_orders.approve'));
        $this->assertFalse($user->hasPermission('sales_orders.manage'));
        $this->assertTrue($user->canApproveSalesOrders());

        $admin = $this->userWithLegacyRole('admin', 'appr-auth-admin3@example.com');
        $order = $this->pendingOrderAs($admin);

        Auth::login($user);
        $approved = app(SalesApprovalService::class)->approve($order->fresh());
        $this->assertSame(SalesOrder::STATUS_APPROVED, $approved->status);

        $order2 = $this->pendingOrderAs($admin);
        $this->actingAs($user)
            ->post(route('sales-orders.approve', $order2))
            ->assertRedirect();
        $this->assertSame(SalesOrder::STATUS_APPROVED, $order2->fresh()->status);
    }

    public function test_unauthorized_direct_service_invocation_cannot_approve(): void
    {
        $admin = $this->userWithLegacyRole('admin', 'appr-auth-admin4@example.com');
        $order = $this->pendingOrderAs($admin);

        $denied = $this->userWithLegacyRole('customer', 'appr-auth-customer@example.com');
        Auth::login($denied);

        $this->expectException(ValidationException::class);
        app(SalesApprovalService::class)->approve($order->fresh());
    }

    public function test_reject_uses_same_authorization_rule(): void
    {
        $denied = $this->userWithLegacyRole('staff', 'appr-auth-reject-denied@example.com');
        $admin = $this->userWithLegacyRole('admin', 'appr-auth-reject-admin@example.com');
        $order = $this->pendingOrderAs($admin);

        Auth::login($denied);
        try {
            app(SalesApprovalService::class)->reject($order->fresh(), 'No credit');
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('order', $e->errors());
        }

        $this->assertSame(SalesOrder::STATUS_PENDING_APPROVAL, $order->fresh()->status);

        Auth::login($admin);
        $rejected = app(SalesApprovalService::class)->reject($order->fresh(), 'No credit');
        $this->assertSame(SalesOrder::STATUS_REJECTED, $rejected->status);
    }

    private function pendingOrderAs(User $actor): SalesOrder
    {
        Auth::login($actor);

        $order = app(SalesOrderService::class)->createDraft([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
        ], [[
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => 10,
            'discount_percent' => 0,
            'tax_percent' => 0,
        ]]);

        return app(SalesOrderService::class)->submit($order);
    }

    private function userWithLegacyRole(string $role, ?string $email = null): User
    {
        return User::query()->create([
            'name' => ucfirst($role).' User',
            'email' => $email ?? 'appr-auth-'.$role.'-'.uniqid('', true).'@example.com',
            'password' => 'password',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function userWithPermissions(array $permissionSlugs): User
    {
        $user = User::query()->create([
            'name' => 'Perm User',
            'email' => 'appr-auth-perm-'.uniqid('', true).'@example.com',
            'password' => 'password',
            'role' => 'staff',
            'is_active' => true,
        ]);

        $role = Role::query()->create([
            'name' => 'Custom Approver '.uniqid(),
            'slug' => 'custom_approver_'.uniqid(),
            'is_active' => true,
        ]);

        $permissionIds = [];
        foreach ($permissionSlugs as $slug) {
            [$module] = explode('.', $slug, 2);
            $permission = Permission::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'module' => $module, 'description' => $slug]
            );
            $permissionIds[] = $permission->id;
        }

        $role->permissions()->sync($permissionIds);
        $user->roles()->attach($role->id);
        $user->load('roles.permissions');

        return $user;
    }
}
