@php
    $u = auth()->user();

    $make = function (string $label, string $routeName, string $icon, ?string $permission, array $activePatterns) use ($u) {
        if ($permission && ! $u->hasPermission($permission)) {
            return null;
        }

        return [
            'label' => $label,
            'href' => Route::has($routeName) ? route($routeName) : '#',
            'icon' => $icon,
            'active' => request()->routeIs(...$activePatterns),
        ];
    };

    $links = collect([
        $make('Dashboard', 'dashboard', 'layout-dashboard', 'dashboard.view', ['dashboard']),
        $make('Inventory', 'inventory.index', 'boxes', 'inventory.view', ['inventory.index', 'stock.index', 'stock.live', 'stock.adjust*']),
        $make('Stock In', 'stock-receipts.index', 'arrow-down-to-line', 'inventory.view', ['stock-receipts.*']),
        $make('Stock Out', 'stock-issues.index', 'arrow-up-from-line', 'inventory.view', ['stock-issues.*']),
        $make('Adjustments', 'stock-adjustments.index', 'sliders-horizontal', 'inventory.view', ['stock-adjustments.*', 'stock.adjust*']),
        $make('Transfers', 'stock-transfers.index', 'git-compare-arrows', 'inventory.view', ['stock-transfers.*']),
        $make('Valuation', 'inventory.valuation', 'calculator', 'inventory.view', ['inventory.valuation']),
        $make('Alerts', 'inventory.alerts', 'bell-ring', 'inventory.view', ['inventory.alerts*', 'inventory.low-stock']),
        $make('Stock Ledger', 'stock-movements.index', 'arrow-left-right', 'inventory.view', ['stock-movements.*']),
        $make('Products', 'products.index', 'package', 'products.view', ['products.*']),
        $make('Categories', 'categories.index', 'tags', 'categories.view', ['categories.*']),
        $make('Warehouses', 'warehouses.index', 'warehouse', 'warehouses.view', ['warehouses.*']),
        $make('Suppliers', 'suppliers.index', 'truck', 'suppliers.view', ['suppliers.*']),
        $make('Purchase', 'purchase.dashboard', 'shopping-bag', 'purchase_orders.view', ['purchase.dashboard', 'purchase.reports*']),
        $make('Purchase Orders', 'purchase-orders.index', 'clipboard-list', 'purchase_orders.view', ['purchase-orders.*']),
        $make('Goods Receipts', 'goods-receipts.index', 'package-check', 'purchase_orders.view', ['goods-receipts.*']),
        $make('Customers', 'customers.index', 'users', 'customers.view', ['customers.*']),
        $make('Sales', 'sales.dashboard', 'line-chart', 'sales_orders.view', ['sales.dashboard', 'sales.reports*', 'sales.hub']),
        $make('Quotations', 'quotations.index', 'file-text', 'quotations.view', ['quotations.*']),
        $make('Sales Orders', 'sales-orders.index', 'shopping-cart', 'sales_orders.view', ['sales-orders.index', 'sales-orders.create', 'sales-orders.show', 'sales-orders.edit', 'sales-orders.print', 'sales-orders.reservation']),
        $make('SO Approvals', 'sales-orders.approvals', 'badge-check', 'sales_orders.approve', ['sales-orders.approvals']),
        $make('Pick & Pack', 'pick-lists.index', 'clipboard-check', 'sales_orders.pick', ['pick-lists.*']),
        $make('Dispatches', 'dispatches.index', 'truck', 'sales_orders.dispatch', ['dispatches.*']),
        $make('Deliveries', 'deliveries.index', 'package-check', 'sales_orders.deliver', ['deliveries.*']),
        $make('Returns', 'sales-returns.index', 'undo-2', 'sales_orders.return', ['sales-returns.*']),
        $make('Payments', 'payments.index', 'credit-card', 'payments.view', ['payments.*']),
        $make('Accounting', 'accounting.dashboard', 'landmark', 'accounting.view', ['accounting.dashboard']),
        $make('Chart of Accounts', 'accounting.accounts.index', 'book-open', 'accounts.view', ['accounting.accounts.*']),
        $make('Account Groups', 'accounting.account-groups.index', 'folder-tree', 'accounts.view', ['accounting.account-groups.*']),
        $make('Fiscal Years', 'accounting.fiscal-years.index', 'calendar-range', 'fiscal_years.view', ['accounting.fiscal-years.*']),
        $make('Acct. Periods', 'accounting.periods.index', 'calendar-days', 'accounting_periods.view', ['accounting.periods.*']),
        $make('Journal Entries', 'accounting.journals.index', 'notebook-pen', 'journals.view', ['accounting.journals.*']),
        $make('General Ledger', 'accounting.general-ledger.index', 'scroll-text', 'general_ledger.view', ['accounting.general-ledger.*']),
        $make('Financial Reports', 'accounting.reports.index', 'bar-chart-3', 'financial_reports.view', ['accounting.reports.*']),
        $make('Bank & Cash', 'accounting.banking.dashboard', 'wallet', 'bank_accounts.view', ['accounting.banking.dashboard']),
        $make('Bank Accounts', 'accounting.banking.accounts.index', 'building-2', 'bank_accounts.view', ['accounting.banking.accounts.*']),
        $make('Bank Txns', 'accounting.banking.transactions.index', 'arrow-left-right', 'bank_transactions.view', ['accounting.banking.transactions.*']),
        $make('Bank Transfers', 'accounting.banking.transfers.index', 'repeat', 'bank_transfers.view', ['accounting.banking.transfers.*']),
        $make('Bank Reconciliation', 'accounting.banking.reconciliation.dashboard', 'scale', 'bank_reconciliation.view', ['accounting.banking.reconciliation.*', 'accounting.banking.statements.*']),
        $make('Receivables', 'accounting.receivables.dashboard', 'hand-coins', 'receivables.view', ['accounting.receivables.dashboard']),
        $make('Customer Receipts', 'accounting.receivables.receipts.index', 'receipt', 'customer_receipts.view', ['accounting.receivables.receipts.*']),
        $make('Credit Notes', 'accounting.receivables.credit-notes.index', 'file-minus', 'sales_credit_notes.view', ['accounting.receivables.credit-notes.*']),
        $make('AR Ageing', 'accounting.receivables.ageing.index', 'hourglass', 'receivables.ageing', ['accounting.receivables.ageing.*']),
        $make('Customer Statements', 'accounting.receivables.statements.index', 'file-text', 'customer_statements.view', ['accounting.receivables.statements.*']),
        $make('Payables', 'accounting.payables.dashboard', 'landmark', 'payables.view', ['accounting.payables.dashboard']),
        $make('Supplier Bills', 'accounting.payables.bills.index', 'file-stack', 'supplier_bills.view', ['accounting.payables.bills.*']),
        $make('Supplier Payments', 'accounting.payables.payments.index', 'banknote', 'supplier_payments.view', ['accounting.payables.payments.*']),
        $make('Debit Notes', 'accounting.payables.debit-notes.index', 'file-plus', 'purchase_debit_notes.view', ['accounting.payables.debit-notes.*']),
        $make('AP Ageing', 'accounting.payables.ageing.index', 'hourglass', 'payables.ageing', ['accounting.payables.ageing.*']),
        $make('Supplier Statements', 'accounting.payables.statements.index', 'scroll-text', 'supplier_statements.view', ['accounting.payables.statements.*']),
        $make('Acct. Settings', 'accounting.settings.edit', 'sliders', 'accounting_settings.manage', ['accounting.settings.*']),
        $make('Reports', 'reports.index', 'bar-chart-3', 'reports.view', ['reports.*']),
        $make('Notifications', 'notifications.index', 'bell', 'notifications.view', ['notifications.*']),
        $make('Users & Roles', 'users.index', 'shield', 'users.view', ['users.*', 'roles.*']),
        $make('Settings', 'settings.index', 'settings', 'settings.view', ['settings.*', 'profile.*']),
    ])->filter()->values();
@endphp

@foreach($links as $link)
    <a
        href="{{ $link['href'] }}"
        class="ss-nav-item {{ $link['active'] ? 'ss-nav-item-active' : '' }}"
        :class="!sidebarOpen && isDesktop ? 'justify-center px-0' : ''"
        :title="(!sidebarOpen && isDesktop) ? '{{ $link['label'] }}' : ''"
        @click="mobileOpen = false"
    >
        <i data-lucide="{{ $link['icon'] }}" class="h-4 w-4 shrink-0"></i>
        <span class="truncate" x-show="sidebarOpen || !isDesktop" x-cloak>{{ $link['label'] }}</span>
    </a>
@endforeach
