@extends('layouts.app')
@section('title', $quotation->quotation_number)
@section('heading', $quotation->quotation_number)
@section('subheading', ($quotation->customer?->name ?? 'Customer').' · '.$quotation->statusLabel())
@section('breadcrumb', 'SmartStock / Sales / Quotations / Details')

@section('content')
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
    <span class="badge {{ $quotation->statusBadgeClass() }}">{{ $quotation->statusLabel() }}</span>
    <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
        @if($canManage && $quotation->isEditable())
            <a href="{{ route('quotations.edit', $quotation) }}" class="btn-secondary w-full justify-center sm:w-auto">Edit</a>
            <form method="POST" action="{{ route('quotations.send', $quotation) }}">@csrf<button class="btn-primary w-full justify-center sm:w-auto">Send quotation</button></form>
        @endif
        @if($canManage && $quotation->status === 'sent')
            <form method="POST" action="{{ route('quotations.accept', $quotation) }}">@csrf<button class="btn-primary w-full justify-center sm:w-auto">Accept</button></form>
            <form method="POST" action="{{ route('quotations.reject', $quotation) }}" class="flex flex-col gap-2 sm:flex-row">
                @csrf
                <input name="rejection_reason" class="input" placeholder="Rejection reason" required>
                <button class="btn-danger w-full justify-center sm:w-auto">Reject</button>
            </form>
            <form method="POST" action="{{ route('quotations.expire', $quotation) }}" onsubmit="return confirm('Mark this quotation as expired?')">@csrf<button class="btn-secondary w-full justify-center sm:w-auto">Expire</button></form>
        @endif
        @if($canManage && $quotation->isConvertible())
            <form method="POST" action="{{ route('quotations.convert', $quotation) }}" onsubmit="return confirm('Convert to sales order?')">@csrf<button class="btn-primary w-full justify-center sm:w-auto">Convert to sales order</button></form>
        @endif
        @if($canManage)
            <form method="POST" action="{{ route('quotations.duplicate', $quotation) }}">@csrf<button class="btn-secondary w-full justify-center sm:w-auto">Duplicate</button></form>
        @endif
        <a href="{{ route('quotations.print', $quotation) }}" target="_blank" class="btn-secondary w-full justify-center sm:w-auto">Print / PDF</a>
        <a href="{{ route('quotations.index') }}" class="btn-secondary w-full justify-center sm:w-auto">Back</a>
    </div>
</div>

@if($quotation->rejection_reason)
    <div class="mb-4 rounded-xl border border-rose-400/30 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">Rejected: {{ $quotation->rejection_reason }}</div>
@endif

<div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Subtotal</p><p class="mt-1 text-lg font-semibold">${{ number_format($quotation->subtotal, 2) }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Discount</p><p class="mt-1 text-lg font-semibold">${{ number_format($quotation->discount_amount, 2) }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Tax</p><p class="mt-1 text-lg font-semibold">${{ number_format($quotation->tax_amount, 2) }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Grand total</p><p class="mt-1 text-lg font-semibold">${{ number_format($quotation->total, 2) }}</p></div>
</div>

<div class="grid gap-6 lg:grid-cols-3">
    <div class="ss-card space-y-3 p-5">
        <h2 class="font-semibold">Header</h2>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Customer</span><span>{{ $quotation->customer?->name }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Warehouse</span><span>{{ $quotation->warehouse?->name }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Date</span><span>{{ optional($quotation->quotation_date)->format('Y-m-d') }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Valid until</span><span>{{ optional($quotation->valid_until)->format('Y-m-d') ?: '—' }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Sales person</span><span>{{ $quotation->salesPerson?->name ?: '—' }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Partner</span><span>{{ $quotation->partner?->name ?: '—' }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Created by</span><span>{{ $quotation->createdBy?->name }}</span></div>
        @if($quotation->convertedSalesOrder || $quotation->salesOrder)
            @php $linked = $quotation->convertedSalesOrder ?: $quotation->salesOrder; @endphp
            <a href="{{ route('sales-orders.show', $linked) }}" class="text-sm text-teal-300">Sales order: {{ $linked->order_number }}</a>
        @endif
        <p class="text-sm text-ss-muted">{{ $quotation->notes ?: 'No notes.' }}</p>
        @if($quotation->billing_address)
            <div class="text-xs text-ss-muted"><span class="font-medium text-ss-text">Billing</span><br><span class="whitespace-pre-line">{{ $quotation->billing_address }}</span></div>
        @endif
        @if($quotation->shipping_address)
            <div class="text-xs text-ss-muted"><span class="font-medium text-ss-text">Shipping</span><br><span class="whitespace-pre-line">{{ $quotation->shipping_address }}</span></div>
        @endif
        @if($quotation->terms)<p class="text-xs text-ss-muted whitespace-pre-line">{{ $quotation->terms }}</p>@endif
    </div>
    <div class="ss-card overflow-hidden lg:col-span-2">
        <div class="border-b border-white/10 px-5 py-4 font-semibold">Lines</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Description</th>
                        <th>Qty</th>
                        <th>Unit</th>
                        <th>Disc%</th>
                        <th>Tax%</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($quotation->items as $item)
                        <tr>
                            <td>{{ $item->sku ?: $item->product?->sku }}</td>
                            <td>{{ $item->description ?: $item->product?->name }}</td>
                            <td>{{ $item->quantity }}</td>
                            <td>${{ number_format($item->unit_price, 2) }}</td>
                            <td>{{ number_format($item->discount_percent, 2) }}</td>
                            <td>{{ number_format($item->tax_percent, 2) }}</td>
                            <td>${{ number_format($item->lineTotal(), 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
