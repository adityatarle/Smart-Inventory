@extends('layouts.app')
@section('title', 'SO Register')
@section('heading', 'Sales Order Register')
@section('breadcrumb', 'SmartStock / Sales / Reports / SO Register')
@section('content')
@include('sales._report-filters', ['export' => true])
<div class="ss-card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead><tr><th>SO</th><th>Customer</th><th>Warehouse</th><th>Status</th><th>Date</th><th>Total</th><th></th></tr></thead>
            <tbody>
                @forelse($orders as $order)
                    <tr>
                        <td class="font-mono text-xs">{{ $order->order_number }}</td>
                        <td>{{ $order->customer?->name ?: $order->customer_name }}</td>
                        <td>{{ $order->warehouse?->name }}</td>
                        <td>{{ $order->statusLabel() }}</td>
                        <td>{{ optional($order->order_date)->format('Y-m-d') }}</td>
                        <td>${{ number_format($order->total, 2) }}</td>
                        <td class="text-right"><a href="{{ route('sales-orders.show', $order) }}" class="text-teal-300">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-6 text-center text-ss-muted">No rows.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $orders->links() }}</div>
@endsection
