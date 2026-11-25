@extends('layouts.app')
@section('title', 'Sales Dashboard')
@section('heading', 'Sales Dashboard')
@section('subheading', 'Live sales, fulfilment, delivery, and return KPIs')
@section('breadcrumb', 'SmartStock / Sales / Dashboard')

@section('content')
<div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    @foreach([
        ['Total sales orders', $stats['total'], 'shopping-cart'],
        ['Pending approvals', $stats['pending_approval'], 'hourglass'],
        ['Processing', $stats['processing'], 'loader'],
        ['Pending dispatch', $stats['pending_dispatch'], 'truck'],
        ['Delivered orders', $stats['delivered'], 'package-check'],
        ['Sales value this month', '$'.number_format($stats['monthly_value'], 2), 'wallet'],
        ['Open quotations', $stats['quotations_open'], 'file-text'],
        ['Active reservations', $stats['active_reservations'], 'lock'],
        ['Open deliveries', $stats['open_deliveries'], 'map-pinned'],
        ['Returns this month', $stats['returns_month'], 'undo-2'],
        ['Dispatches this month', $stats['dispatches_month'], 'package'],
    ] as [$label, $value, $icon])
        <div class="ss-card p-4">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-xs text-ss-muted">{{ $label }}</p>
                    <p class="mt-1 text-xl font-semibold">{{ $value }}</p>
                </div>
                <i data-lucide="{{ $icon }}" class="h-5 w-5 text-ss-primary"></i>
            </div>
        </div>
    @endforeach
</div>

<div class="mb-6 flex flex-wrap gap-2">
    <a href="{{ route('sales-orders.create') }}" class="btn-primary">New SO</a>
    <a href="{{ route('quotations.create') }}" class="btn-secondary">New quotation</a>
    <a href="{{ route('sales.reports') }}" class="btn-secondary">Sales reports</a>
</div>

<div class="mb-6 grid gap-6 lg:grid-cols-2">
    <div class="ss-card p-5">
        <h2 class="mb-4 font-semibold">Monthly sales trend</h2>
        <canvas id="salesTrendChart" height="140"></canvas>
    </div>
    <div class="ss-card p-5">
        <h2 class="mb-4 font-semibold">Order status distribution</h2>
        <canvas id="salesStatusChart" height="140"></canvas>
    </div>
</div>

<div class="grid gap-6 lg:grid-cols-2">
    <div class="ss-card overflow-hidden">
        <div class="border-b border-white/10 px-5 py-4 font-semibold">Pending approvals</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead><tr><th>SO</th><th>Customer</th><th>Total</th><th></th></tr></thead>
                <tbody>
                    @forelse($pendingApprovals as $order)
                        <tr>
                            <td class="font-mono text-xs">{{ $order->order_number }}</td>
                            <td>{{ $order->customer?->name ?: $order->customer_name }}</td>
                            <td>${{ number_format($order->total, 2) }}</td>
                            <td class="text-right"><a href="{{ route('sales-orders.show', $order) }}" class="text-teal-300">Review</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-ss-muted">No pending approvals.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="ss-card overflow-hidden">
        <div class="border-b border-white/10 px-5 py-4 font-semibold">Customer-wise sales</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead><tr><th>Customer</th><th>Orders</th><th>Value</th></tr></thead>
                <tbody>
                    @forelse($customerWise as $row)
                        <tr>
                            <td>{{ $row->customer?->name ?: '—' }}</td>
                            <td>{{ $row->orders }}</td>
                            <td>${{ number_format($row->value, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-6 text-center text-ss-muted">No customer totals yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <div class="ss-card overflow-hidden">
        <div class="border-b border-white/10 px-5 py-4 font-semibold">Pending picking</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead><tr><th>Pick #</th><th>SO</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse($pendingPicking as $pick)
                        <tr>
                            <td class="font-mono text-xs">{{ $pick->pick_number }}</td>
                            <td>{{ $pick->salesOrder?->order_number }}</td>
                            <td>{{ $pick->statusLabel() }}</td>
                            <td class="text-right"><a href="{{ route('pick-lists.show', $pick) }}" class="text-teal-300">Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-ss-muted">No open pick lists.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="ss-card overflow-hidden">
        <div class="border-b border-white/10 px-5 py-4 font-semibold">Packed — pending dispatch</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead><tr><th>Pick #</th><th>SO</th><th></th></tr></thead>
                <tbody>
                    @forelse($pendingDispatch as $pick)
                        <tr>
                            <td class="font-mono text-xs">{{ $pick->pick_number }}</td>
                            <td>{{ $pick->salesOrder?->order_number }}</td>
                            <td class="text-right"><a href="{{ route('dispatches.create', ['sales_order_id' => $pick->sales_order_id, 'pick_list_id' => $pick->id]) }}" class="text-teal-300">Dispatch</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-6 text-center text-ss-muted">No packed lists waiting.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <div class="ss-card overflow-hidden">
        <div class="border-b border-white/10 px-5 py-4 font-semibold">Top products</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead><tr><th>Product</th><th>Ordered</th><th>Dispatched</th><th>Value</th></tr></thead>
                <tbody>
                    @forelse($topProducts as $row)
                        <tr>
                            <td>{{ $row->product?->sku ?: '—' }}</td>
                            <td>{{ $row->ordered_qty }}</td>
                            <td>{{ $row->dispatched_qty }}</td>
                            <td>${{ number_format($row->value, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-ss-muted">No product sales yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="ss-card overflow-hidden">
        <div class="border-b border-white/10 px-5 py-4 font-semibold">Recent deliveries</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead><tr><th>Delivery</th><th>SO</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse($recentDeliveries as $delivery)
                        <tr>
                            <td class="font-mono text-xs">{{ $delivery->delivery_number }}</td>
                            <td>{{ $delivery->salesOrder?->order_number }}</td>
                            <td><span class="badge {{ $delivery->statusBadgeClass() }}">{{ $delivery->statusLabel() }}</span></td>
                            <td class="text-right"><a href="{{ route('deliveries.show', $delivery) }}" class="text-teal-300">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-ss-muted">No deliveries yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="mt-6 ss-card overflow-hidden">
    <div class="border-b border-white/10 px-5 py-4 font-semibold">Recent sales orders</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead><tr><th>SO</th><th>Customer</th><th>Status</th><th>Total</th><th></th></tr></thead>
            <tbody>
                @forelse($recentOrders as $order)
                    <tr>
                        <td class="font-mono text-xs">{{ $order->order_number }}</td>
                        <td>{{ $order->customer?->name ?: $order->customer_name }}</td>
                        <td><span class="badge {{ $order->statusBadgeClass() }}">{{ $order->statusLabel() }}</span></td>
                        <td>${{ number_format($order->total, 2) }}</td>
                        <td class="text-right"><a href="{{ route('sales-orders.show', $order) }}" class="text-teal-300">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-ss-muted">No sales orders yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const months = @json($months);
    const monthlyValues = @json($monthlyValues);
    const statusLabels = @json($statusLabels->values());
    const statusCounts = @json($statusCounts->values());

    if (typeof Chart === 'undefined') return;

    new Chart(document.getElementById('salesTrendChart'), {
        type: 'line',
        data: {
            labels: months,
            datasets: [{
                label: 'Sales value',
                data: monthlyValues,
                borderColor: '#2dd4bf',
                backgroundColor: 'rgba(45, 212, 191, 0.15)',
                fill: true,
                tension: 0.3,
            }],
        },
        options: {
            plugins: { legend: { display: false } },
            scales: {
                x: { ticks: { color: '#94a3b8' }, grid: { color: 'rgba(148,163,184,0.1)' } },
                y: { ticks: { color: '#94a3b8' }, grid: { color: 'rgba(148,163,184,0.1)' } },
            },
        },
    });

    new Chart(document.getElementById('salesStatusChart'), {
        type: 'doughnut',
        data: {
            labels: statusLabels,
            datasets: [{
                data: statusCounts,
                backgroundColor: ['#64748b','#fbbf24','#38bdf8','#f87171','#22d3ee','#fb923c','#a78bfa','#34d399','#f43f5e'],
            }],
        },
        options: {
            plugins: { legend: { position: 'bottom', labels: { color: '#94a3b8', boxWidth: 12 } } },
        },
    });
})();
</script>
@endpush
