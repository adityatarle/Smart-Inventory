<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $modules = [
            'dashboard' => ['view'],
            'products' => ['view', 'create', 'update', 'delete', 'manage'],
            'categories' => ['view', 'create', 'update', 'delete', 'manage'],
            'warehouses' => ['view', 'create', 'update', 'delete', 'manage'],
            'inventory' => ['view', 'adjust', 'transfer', 'receive', 'issue', 'manage'],
            'suppliers' => ['view', 'create', 'update', 'delete', 'manage'],
            'purchase_orders' => ['view', 'create', 'update', 'approve', 'receive', 'manage'],
            'customers' => ['view', 'create', 'update', 'delete', 'manage'],
            'quotations' => ['view', 'create', 'update', 'send', 'convert', 'manage'],
            'sales_orders' => ['view', 'create', 'update', 'confirm', 'approve', 'reserve', 'pick', 'pack', 'dispatch', 'deliver', 'return', 'manage'],
            'payments' => ['view', 'create', 'update', 'manage'],
            'reports' => ['view', 'export'],
            'notifications' => ['view', 'manage'],
            'users' => ['view', 'create', 'update', 'delete', 'manage'],
            'roles' => ['view', 'manage'],
            'settings' => ['view', 'manage'],
            'accounting' => ['view'],
            'accounts' => ['view', 'create', 'update', 'manage'],
            'fiscal_years' => ['view', 'manage'],
            'accounting_periods' => ['view', 'manage'],
            'journals' => ['view', 'create', 'update', 'post', 'reverse'],
            'general_ledger' => ['view'],
            'accounting_settings' => ['manage'],
            'bank_accounts' => ['view', 'create', 'update', 'manage'],
            'bank_transactions' => ['view', 'create', 'update', 'post', 'reverse'],
            'bank_transfers' => ['view', 'create'],
            'bank_statements' => ['view', 'import', 'manage'],
            'bank_reconciliation' => ['view', 'create', 'match', 'complete', 'reverse'],
            'customer_receipts' => ['view', 'create', 'update', 'post', 'reverse', 'allocate'],
            'sales_credit_notes' => ['view', 'create', 'update', 'post', 'reverse'],
            'receivables' => ['view', 'ageing'],
            'customer_statements' => ['view'],
            'supplier_bills' => ['view', 'create', 'update', 'post', 'reverse'],
            'supplier_payments' => ['view', 'create', 'update', 'post', 'reverse', 'allocate'],
            'purchase_debit_notes' => ['view', 'create', 'update', 'post', 'reverse'],
            'payables' => ['view', 'ageing'],
            'supplier_statements' => ['view'],
            'financial_reports' => ['view', 'export'],
            'trial_balance' => ['view'],
            'profit_loss' => ['view'],
            'balance_sheet' => ['view'],
            'cash_book' => ['view'],
            'bank_book' => ['view'],
            'financial_dashboard' => ['view'],
            'financial_reconciliation' => ['view'],
        ];

        $permissionIds = [];

        foreach ($modules as $module => $actions) {
            foreach ($actions as $action) {
                $slug = "{$module}.{$action}";
                $permission = Permission::updateOrCreate(
                    ['slug' => $slug],
                    [
                        'name' => ucfirst(str_replace('_', ' ', $module)).' '.ucfirst($action),
                        'module' => $module,
                        'description' => "Allow {$action} on {$module}",
                    ]
                );
                $permissionIds[$slug] = $permission->id;
            }
        }

        $all = array_values($permissionIds);

        $matrix = [
            'super_admin' => [
                'name' => 'Super Admin',
                'description' => 'Full system access',
                'permissions' => $all,
            ],
            'admin' => [
                'name' => 'Admin',
                'description' => 'Administrative access',
                'permissions' => $all,
            ],
            'manager' => [
                'name' => 'Manager',
                'description' => 'Operations manager',
                'permissions' => $this->pick($permissionIds, [
                    'dashboard.view', 'products.manage', 'categories.manage', 'warehouses.manage',
                    'inventory.manage', 'suppliers.manage', 'purchase_orders.manage', 'customers.manage',
                    'quotations.manage', 'sales_orders.manage', 'payments.view', 'reports.view', 'reports.export',
                    'notifications.view', 'settings.view',
                    'accounting.view', 'accounts.manage', 'fiscal_years.manage', 'accounting_periods.manage',
                    'journals.view', 'journals.create', 'journals.update', 'journals.post', 'journals.reverse',
                    'general_ledger.view', 'accounting_settings.manage',
                    'bank_accounts.manage', 'bank_transactions.view', 'bank_transactions.create', 'bank_transactions.update',
                    'bank_transactions.post', 'bank_transactions.reverse', 'bank_transfers.view', 'bank_transfers.create',
                    'bank_statements.view', 'bank_statements.import', 'bank_statements.manage',
                    'bank_reconciliation.view', 'bank_reconciliation.create', 'bank_reconciliation.match', 'bank_reconciliation.complete', 'bank_reconciliation.reverse',
                    'customer_receipts.view', 'customer_receipts.create', 'customer_receipts.update', 'customer_receipts.post',
                    'customer_receipts.reverse', 'customer_receipts.allocate',
                    'sales_credit_notes.view', 'sales_credit_notes.create', 'sales_credit_notes.update', 'sales_credit_notes.post', 'sales_credit_notes.reverse',
                    'receivables.view', 'receivables.ageing', 'customer_statements.view',
                    'supplier_bills.view', 'supplier_bills.create', 'supplier_bills.update', 'supplier_bills.post', 'supplier_bills.reverse',
                    'supplier_payments.view', 'supplier_payments.create', 'supplier_payments.update', 'supplier_payments.post',
                    'supplier_payments.reverse', 'supplier_payments.allocate',
                    'purchase_debit_notes.view', 'purchase_debit_notes.create', 'purchase_debit_notes.update', 'purchase_debit_notes.post', 'purchase_debit_notes.reverse',
                    'payables.view', 'payables.ageing', 'supplier_statements.view',
                    'financial_reports.view', 'financial_reports.export', 'trial_balance.view', 'profit_loss.view', 'balance_sheet.view',
                    'cash_book.view', 'bank_book.view', 'financial_dashboard.view', 'financial_reconciliation.view',
                ]),
            ],
            'storekeeper' => [
                'name' => 'Storekeeper',
                'description' => 'Warehouse operations',
                'permissions' => $this->pick($permissionIds, [
                    'dashboard.view', 'products.view', 'categories.view', 'warehouses.view',
                    'inventory.view', 'inventory.adjust', 'inventory.transfer', 'inventory.receive', 'inventory.issue',
                    'purchase_orders.view', 'purchase_orders.receive',
                    'quotations.view', 'sales_orders.view', 'sales_orders.pick', 'sales_orders.pack', 'sales_orders.dispatch', 'sales_orders.deliver', 'sales_orders.return', 'notifications.view',
                ]),
            ],
            'purchase_manager' => [
                'name' => 'Purchase Manager',
                'description' => 'Procurement operations',
                'permissions' => $this->pick($permissionIds, [
                    'dashboard.view', 'products.view', 'suppliers.manage', 'purchase_orders.manage',
                    'inventory.view', 'inventory.receive', 'warehouses.view', 'payments.view', 'reports.view', 'notifications.view',
                    'accounting.view', 'accounts.view', 'journals.view', 'general_ledger.view', 'fiscal_years.view', 'accounting_periods.view',
                    'bank_accounts.view', 'bank_transactions.view', 'bank_transfers.view',
                    'bank_statements.view', 'bank_reconciliation.view',
                    'customer_receipts.view', 'receivables.view', 'receivables.ageing', 'customer_statements.view',
                    'sales_credit_notes.view',
                    'supplier_bills.view', 'supplier_bills.create', 'supplier_bills.post', 'supplier_bills.reverse',
                    'supplier_payments.view', 'supplier_payments.create', 'supplier_payments.post', 'supplier_payments.allocate',
                    'purchase_debit_notes.view', 'purchase_debit_notes.create', 'purchase_debit_notes.update', 'purchase_debit_notes.post', 'purchase_debit_notes.reverse',
                    'payables.view', 'payables.ageing', 'supplier_statements.view',
                    'financial_reports.view', 'financial_reports.export', 'trial_balance.view', 'profit_loss.view', 'balance_sheet.view',
                    'cash_book.view', 'bank_book.view', 'financial_dashboard.view', 'financial_reconciliation.view',
                ]),
            ],
            'sales_manager' => [
                'name' => 'Sales Manager',
                'description' => 'Sales operations',
                'permissions' => $this->pick($permissionIds, [
                    'dashboard.view', 'products.view', 'customers.manage', 'quotations.manage',
                    'sales_orders.manage', 'sales_orders.approve', 'sales_orders.reserve', 'sales_orders.deliver', 'sales_orders.return',
                    'inventory.view', 'inventory.issue', 'warehouses.view', 'payments.view', 'reports.view', 'notifications.view',
                    'accounting.view', 'accounts.view', 'journals.view', 'general_ledger.view', 'fiscal_years.view', 'accounting_periods.view',
                    'bank_accounts.view', 'bank_transactions.view', 'bank_transfers.view',
                    'bank_statements.view', 'bank_reconciliation.view',
                    'customer_receipts.view', 'customer_receipts.create', 'customer_receipts.post', 'customer_receipts.allocate',
                    'sales_credit_notes.view', 'sales_credit_notes.create', 'sales_credit_notes.update', 'sales_credit_notes.post', 'sales_credit_notes.reverse',
                    'receivables.view', 'receivables.ageing', 'customer_statements.view',
                    'financial_reports.view', 'financial_reports.export', 'trial_balance.view', 'profit_loss.view', 'balance_sheet.view',
                    'cash_book.view', 'bank_book.view', 'financial_dashboard.view', 'financial_reconciliation.view',
                ]),
            ],
            'viewer' => [
                'name' => 'Viewer',
                'description' => 'Read-only access',
                'permissions' => $this->pick($permissionIds, [
                    'dashboard.view', 'products.view', 'categories.view', 'warehouses.view',
                    'inventory.view', 'suppliers.view', 'purchase_orders.view', 'customers.view',
                    'quotations.view', 'sales_orders.view', 'payments.view', 'reports.view', 'notifications.view',
                    'accounting.view', 'accounts.view', 'journals.view', 'general_ledger.view',
                    'fiscal_years.view', 'accounting_periods.view',
                    'bank_accounts.view', 'bank_transactions.view', 'bank_transfers.view',
                    'bank_statements.view', 'bank_reconciliation.view',
                    'customer_receipts.view', 'sales_credit_notes.view', 'receivables.view', 'receivables.ageing', 'customer_statements.view',
                    'supplier_bills.view', 'supplier_payments.view', 'purchase_debit_notes.view', 'payables.view', 'payables.ageing', 'supplier_statements.view',
                    'financial_reports.view', 'financial_reports.export', 'trial_balance.view', 'profit_loss.view', 'balance_sheet.view',
                    'cash_book.view', 'bank_book.view', 'financial_dashboard.view', 'financial_reconciliation.view',
                ]),
            ],
        ];

        foreach ($matrix as $slug => $data) {
            $role = Role::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $data['name'],
                    'description' => $data['description'],
                    'is_active' => true,
                ]
            );
            $role->permissions()->sync($data['permissions']);
        }

        $users = [
            ['name' => 'Super Admin', 'email' => 'superadmin@smartstock.test', 'role' => 'super_admin'],
            ['name' => 'System Admin', 'email' => 'admin@smartstock.test', 'role' => 'admin'],
            ['name' => 'Operations Manager', 'email' => 'manager@smartstock.test', 'role' => 'manager'],
            ['name' => 'Store Keeper', 'email' => 'storekeeper@smartstock.test', 'role' => 'storekeeper'],
            ['name' => 'Purchase Manager', 'email' => 'purchase@smartstock.test', 'role' => 'purchase_manager'],
            ['name' => 'Sales Manager', 'email' => 'sales@smartstock.test', 'role' => 'sales_manager'],
            ['name' => 'Viewer User', 'email' => 'viewer@smartstock.test', 'role' => 'viewer'],
            // Legacy demo accounts mapped into new RBAC
            ['name' => 'System Admin', 'email' => 'admin@smart.test', 'role' => 'admin'],
            ['name' => 'Warehouse Manager', 'email' => 'manager@smart.test', 'role' => 'manager'],
            ['name' => 'Floor Staff', 'email' => 'staff@smart.test', 'role' => 'storekeeper'],
        ];

        foreach ($users as $data) {
            $legacyRole = match ($data['role']) {
                'super_admin', 'admin' => 'admin',
                'manager', 'purchase_manager', 'sales_manager' => 'manager',
                'storekeeper' => 'staff',
                'viewer' => 'customer',
                default => 'staff',
            };

            $user = User::updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => Hash::make('password'),
                    'role' => $legacyRole,
                    'is_active' => true,
                ]
            );

            $role = Role::where('slug', $data['role'])->first();
            if ($role) {
                $user->roles()->sync([$role->id]);
            }
        }
    }

    private function pick(array $permissionIds, array $slugs): array
    {
        return collect($slugs)
            ->map(fn ($slug) => $permissionIds[$slug] ?? null)
            ->filter()
            ->values()
            ->all();
    }
}
