@extends('layouts.app')
@section('title', $dispatch->dispatch_number)
@section('heading', $dispatch->dispatch_number)
@section('subheading', ($dispatch->salesOrder?->order_number ?? '').' · '.$dispatch->statusLabel())
@section('breadcrumb', 'SmartStock / Sales / Dispatches / Details')

@section('content')
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
    <span class="badge {{ $dispatch->statusBadgeClass() }}">{{ $dispatch->statusLabel() }}</span>
    <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
        @if($canManage && $dispatch->isDraft())
            <form method="POST" action="{{ route('dispatches.post', $dispatch) }}" onsubmit="return confirm('Post this dispatch? Stock will be issued and reservations released.')">@csrf<button class="btn-primary w-full justify-center sm:w-auto">Post dispatch</button></form>
        @endif
        @if($dispatch->isPosted() && ! $dispatch->deliveryTracking && (auth()->user()->hasPermission('sales_orders.deliver') || auth()->user()->hasPermission('sales_orders.manage') || auth()->user()->isAdmin() || auth()->user()->isManager() || auth()->user()->canOperateOrders()))
            <a href="{{ route('deliveries.create', ['dispatch_id' => $dispatch->id]) }}" class="btn-primary w-full justify-center sm:w-auto">Start delivery tracking</a>
        @elseif($dispatch->deliveryTracking)
            <a href="{{ route('deliveries.show', $dispatch->deliveryTracking) }}" class="btn-secondary w-full justify-center sm:w-auto">View delivery</a>
        @endif
        @if($dispatch->salesOrder)
            <a href="{{ route('sales-orders.show', $dispatch->salesOrder) }}" class="btn-secondary w-full justify-center sm:w-auto">Sales order</a>
        @endif
        <a href="{{ route('dispatches.index') }}" class="btn-secondary w-full justify-center sm:w-auto">Back</a>
    </div>
</div>

<div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Customer</p><p class="mt-1 font-semibold">{{ $dispatch->customer?->name ?: $dispatch->salesOrder?->customer_name }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Warehouse</p><p class="mt-1 font-semibold">{{ $dispatch->warehouse?->name }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Dispatch date</p><p class="mt-1 font-semibold">{{ optional($dispatch->dispatch_date)->format('Y-m-d') }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Tracking</p><p class="mt-1 font-semibold">{{ $dispatch->tracking_number ?: '—' }}</p></div>
</div>

<div class="grid gap-6 lg:grid-cols-3">
    <div class="ss-card space-y-3 p-5">
        <h2 class="font-semibold">Transport</h2>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Transporter</span><span>{{ $dispatch->transporter ?: '—' }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Vehicle</span><span>{{ $dispatch->vehicle_number ?: '—' }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Courier</span><span>{{ $dispatch->courier_details ?: '—' }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Posted by</span><span>{{ $dispatch->postedBy?->name ?: '—' }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Posted at</span><span>{{ optional($dispatch->posted_at)->format('Y-m-d H:i') ?: '—' }}</span></div>
        @if($dispatch->pickList)
            <a href="{{ route('pick-lists.show', $dispatch->pickList) }}" class="text-sm text-teal-300">Pick list: {{ $dispatch->pickList->pick_number }}</a>
        @endif
        <p class="text-sm text-ss-muted">{{ $dispatch->remarks ?: 'No remarks.' }}</p>
    </div>
    <div class="space-y-6 lg:col-span-2">
        <div class="ss-card overflow-hidden">
            <div class="border-b border-white/10 px-5 py-4 font-semibold">Lines</div>
            <div class="table-wrap border-0">
                <table class="data">
                    <thead>
                        <tr><th>SKU</th><th>Description</th><th>Qty</th></tr>
                    </thead>
                    <tbody>
                        @foreach($dispatch->items as $item)
                            <tr>
                                <td>{{ $item->sku ?: $item->product?->sku }}</td>
                                <td>{{ $item->description ?: $item->product?->name }}</td>
                                <td>{{ $item->quantity }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @if($dispatch->isPosted() && $dispatch->movements->isNotEmpty())
            <div class="ss-card overflow-hidden">
                <div class="border-b border-white/10 px-5 py-4 font-semibold">Stock ledger</div>
                <div class="table-wrap border-0">
                    <table class="data">
                        <thead>
                            <tr><th>Document</th><th>Product</th><th>Qty out</th><th>Balance</th></tr>
                        </thead>
                        <tbody>
                            @foreach($dispatch->movements as $movement)
                                <tr>
                                    <td>{{ $movement->document_number }}</td>
                                    <td>{{ $movement->product?->sku }}</td>
                                    <td>{{ $movement->quantity_out }}</td>
                                    <td>{{ $movement->balance_after }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
