@extends('layouts.app')
@section('title', 'Sales Order Approvals')
@section('heading', 'Sales Order Approvals')
@section('subheading', 'Pending approval queue')
@section('breadcrumb', 'SmartStock / Sales / Approvals')

@section('content')
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <form method="GET" class="grid flex-1 gap-2 sm:grid-cols-3">
        <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Search order or customer">
        <select name="warehouse_id" class="input">
            <option value="">All warehouses</option>
            @foreach($warehouses as $warehouse)
                <option value="{{ $warehouse->id }}" @selected(request('warehouse_id') == $warehouse->id)>{{ $warehouse->name }}</option>
            @endforeach
        </select>
        <button class="btn-secondary">Filter</button>
    </form>
    <a href="{{ route('sales-orders.index') }}" class="btn-secondary shrink-0 justify-center">All orders</a>
</div>

<div class="ss-card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Order #</th>
                    <th>Customer</th>
                    <th>Warehouse</th>
                    <th>Submitted</th>
                    <th>By</th>
                    <th>Total</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($orders as $order)
                    <tr>
                        <td class="font-medium">{{ $order->order_number }}</td>
                        <td>{{ $order->customer?->name ?: $order->customer_name }}</td>
                        <td>{{ $order->warehouse?->name }}</td>
                        <td>{{ optional($order->submitted_at)->format('Y-m-d H:i') ?: '—' }}</td>
                        <td>{{ $order->submitter?->name ?: '—' }}</td>
                        <td>${{ number_format($order->total, 2) }}</td>
                        <td class="text-right">
                            <div class="flex flex-wrap justify-end gap-2">
                                <a href="{{ route('sales-orders.show', $order) }}" class="text-teal-300">Review</a>
                                @if($canApprove)
                                    <form method="POST" action="{{ route('sales-orders.approve', $order) }}">@csrf<button class="text-emerald-300">Approve</button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-ss-muted">No sales orders pending approval.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $orders->links() }}</div>
@endsection
