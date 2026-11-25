@extends('layouts.app')
@section('title', $salesReturn->return_number)
@section('heading', $salesReturn->return_number)
@section('subheading', ($salesReturn->salesOrder?->order_number ?? '').' · '.$salesReturn->statusLabel())
@section('breadcrumb', 'SmartStock / Sales / Returns / Details')

@section('content')
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
    <span class="badge {{ $salesReturn->statusBadgeClass() }}">{{ $salesReturn->statusLabel() }}</span>
    <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
        @if($canManage && $salesReturn->isDraft())
            <form method="POST" action="{{ route('sales-returns.post', $salesReturn) }}" onsubmit="return confirm('Post this return? Restock quantity will be received into inventory.')">@csrf<button class="btn-primary w-full justify-center sm:w-auto">Post return</button></form>
        @endif
        @if($salesReturn->salesOrder)
            <a href="{{ route('sales-orders.show', $salesReturn->salesOrder) }}" class="btn-secondary w-full justify-center sm:w-auto">Sales order</a>
        @endif
        @if($salesReturn->dispatch)
            <a href="{{ route('dispatches.show', $salesReturn->dispatch) }}" class="btn-secondary w-full justify-center sm:w-auto">Dispatch</a>
        @endif
        <a href="{{ route('sales-returns.index') }}" class="btn-secondary w-full justify-center sm:w-auto">Back</a>
    </div>
</div>

<div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Customer</p><p class="mt-1 font-semibold">{{ $salesReturn->customer?->name ?: $salesReturn->salesOrder?->customer_name }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Warehouse</p><p class="mt-1 font-semibold">{{ $salesReturn->warehouse?->name }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Return date</p><p class="mt-1 font-semibold">{{ optional($salesReturn->return_date)->format('Y-m-d') }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Credit note</p><p class="mt-1 font-semibold">{{ $salesReturn->credit_note_reference ?: '—' }}</p></div>
</div>

<div class="grid gap-6 lg:grid-cols-3">
    <div class="ss-card space-y-3 p-5">
        <h2 class="font-semibold">Details</h2>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Reason</span><span>{{ $salesReturn->reasonLabel() }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Posted by</span><span>{{ $salesReturn->postedBy?->name ?: '—' }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Posted at</span><span>{{ optional($salesReturn->posted_at)->format('Y-m-d H:i') ?: '—' }}</span></div>
        <p class="text-sm text-ss-muted">{{ $salesReturn->remarks ?: 'No remarks.' }}</p>
    </div>
    <div class="space-y-6 lg:col-span-2">
        <div class="ss-card overflow-hidden">
            <div class="border-b border-white/10 px-5 py-4 font-semibold">Lines</div>
            <div class="table-wrap border-0">
                <table class="data">
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Qty</th>
                            <th>Accepted</th>
                            <th>Rejected</th>
                            <th>Restock</th>
                            <th>Condition</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($salesReturn->items as $item)
                            <tr>
                                <td>{{ $item->sku ?: $item->product?->sku }}</td>
                                <td>{{ $item->quantity }}</td>
                                <td>{{ $item->accepted_quantity }}</td>
                                <td>{{ $item->rejected_quantity }}</td>
                                <td>{{ $item->restock_quantity }}</td>
                                <td>{{ $item->conditionLabel() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @if($salesReturn->isPosted() && $salesReturn->movements->isNotEmpty())
            <div class="ss-card overflow-hidden">
                <div class="border-b border-white/10 px-5 py-4 font-semibold">Stock ledger (restock)</div>
                <div class="table-wrap border-0">
                    <table class="data">
                        <thead>
                            <tr><th>Document</th><th>Product</th><th>Qty in</th><th>Balance</th></tr>
                        </thead>
                        <tbody>
                            @foreach($salesReturn->movements as $movement)
                                <tr>
                                    <td>{{ $movement->document_number }}</td>
                                    <td>{{ $movement->product?->sku }}</td>
                                    <td>{{ $movement->quantity_in }}</td>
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
