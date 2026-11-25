@extends('layouts.app')
@section('title', 'Sales Orders')
@section('heading', 'Sales Orders')
@section('subheading', 'Customer sales orders and fulfilment status')
@section('breadcrumb', 'SmartStock / Sales / Orders')

@section('content')
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <form method="GET" class="grid flex-1 gap-2 sm:grid-cols-2 lg:grid-cols-5">
        <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Search order or customer">
        <select name="status" class="input">
            <option value="">All statuses</option>
            @foreach($statuses as $status)
                <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
            @endforeach
        </select>
        <select name="customer_id" class="input">
            <option value="">All customers</option>
            @foreach($customers as $customer)
                <option value="{{ $customer->id }}" @selected(request('customer_id') == $customer->id)>{{ $customer->name }}</option>
            @endforeach
        </select>
        <select name="warehouse_id" class="input">
            <option value="">All warehouses</option>
            @foreach($warehouses as $warehouse)
                <option value="{{ $warehouse->id }}" @selected(request('warehouse_id') == $warehouse->id)>{{ $warehouse->name }}</option>
            @endforeach
        </select>
        <button class="btn-secondary">Filter</button>
    </form>
    <div class="flex shrink-0 gap-2">
        <a href="{{ route('sales-orders.approvals') }}" class="btn-secondary justify-center">Pending approvals</a>
        @if($canManage)
            <a href="{{ route('sales-orders.create') }}" class="btn-primary justify-center">New sales order</a>
        @endif
    </div>
</div>

<div class="ss-card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Order #</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Warehouse</th>
                    <th>Status</th>
                    <th>Total</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($orders as $order)
                    <tr>
                        <td class="font-medium">{{ $order->order_number }}</td>
                        <td>{{ optional($order->order_date)->format('Y-m-d') ?: '—' }}</td>
                        <td>{{ $order->customer?->name ?: $order->customer_name }}</td>
                        <td>{{ $order->warehouse?->name }}</td>
                        <td><span class="badge {{ $order->statusBadgeClass() }}">{{ $order->statusLabel() }}</span></td>
                        <td>${{ number_format($order->total, 2) }}</td>
                        <td class="text-right"><a href="{{ route('sales-orders.show', $order) }}" class="text-teal-300">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-ss-muted">No sales orders found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $orders->links() }}</div>
@endsection
