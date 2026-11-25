@extends('layouts.app')
@section('title', $salesOrder->order_number)
@section('heading', $salesOrder->order_number)
@section('subheading', ($salesOrder->customer?->name ?: $salesOrder->customer_name).' · '.$salesOrder->statusLabel())
@section('breadcrumb', 'SmartStock / Sales / Orders / Details')

@section('content')
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
    <span class="badge {{ $salesOrder->statusBadgeClass() }}">{{ $salesOrder->statusLabel() }}</span>
    <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
        @if($canManage && $salesOrder->isEditable())
            <a href="{{ route('sales-orders.edit', $salesOrder) }}" class="btn-secondary w-full justify-center sm:w-auto">Edit</a>
            <form method="POST" action="{{ route('sales-orders.submit', $salesOrder) }}">@csrf<button class="btn-primary w-full justify-center sm:w-auto">Submit for approval</button></form>
        @endif
        @if($canApprove && $salesOrder->isPendingApproval())
            <form method="POST" action="{{ route('sales-orders.approve', $salesOrder) }}">@csrf<button class="btn-primary w-full justify-center sm:w-auto">Approve</button></form>
            <form method="POST" action="{{ route('sales-orders.reject', $salesOrder) }}" class="flex flex-col gap-2 sm:flex-row">
                @csrf
                <input name="rejection_reason" class="input" placeholder="Rejection reason" required>
                <button class="btn-danger w-full justify-center sm:w-auto">Reject</button>
            </form>
        @endif
        @if($canReserve && $salesOrder->status === 'approved' && empty($activeReservation))
            <form method="POST" action="{{ route('sales-orders.reserve', $salesOrder) }}" onsubmit="return confirm('Reserve available stock for this order? Physical stock will not be deducted.')">@csrf<button class="btn-primary w-full justify-center sm:w-auto">Confirm & reserve stock</button></form>
        @endif
        @if(!empty($activeReservation))
            <a href="{{ route('sales-orders.reservation', $salesOrder) }}" class="btn-secondary w-full justify-center sm:w-auto">View reservation</a>
        @endif
        @if($canManage && $salesOrder->status === 'processing' && !empty($activeReservation))
            <form method="POST" action="{{ route('pick-lists.store') }}">
                @csrf
                <input type="hidden" name="sales_order_id" value="{{ $salesOrder->id }}">
                <button class="btn-primary w-full justify-center sm:w-auto">Generate pick list</button>
            </form>
        @endif
        @if($canManage && in_array($salesOrder->status, ['processing','partially_dispatched'], true))
            <a href="{{ route('dispatches.create', ['sales_order_id' => $salesOrder->id]) }}" class="btn-primary w-full justify-center sm:w-auto">Create dispatch</a>
        @endif
        @if((auth()->user()->hasPermission('sales_orders.return') || auth()->user()->hasPermission('sales_orders.manage') || auth()->user()->isAdmin() || auth()->user()->isManager() || auth()->user()->canOperateOrders()) && in_array($salesOrder->status, ['partially_dispatched','dispatched','delivered'], true))
            <a href="{{ route('sales-returns.create', ['sales_order_id' => $salesOrder->id]) }}" class="btn-secondary w-full justify-center sm:w-auto">Create return</a>
        @endif
        @if($canManage && !$salesOrder->invoice && $salesOrder->isInvoiceable())
            <form method="POST" action="{{ route('sales-orders.invoice', $salesOrder) }}">@csrf<button class="btn-secondary w-full justify-center sm:w-auto">Create invoice</button></form>
        @endif
        @if($canManage && $salesOrder->isCancellable())
            <form method="POST" action="{{ route('sales-orders.cancel', $salesOrder) }}" class="flex flex-col gap-2 sm:flex-row" onsubmit="return confirm('Cancel this sales order?')">
                @csrf
                <input name="cancellation_reason" class="input" placeholder="Cancellation reason (optional)">
                <button class="btn-danger w-full justify-center sm:w-auto">Cancel order</button>
            </form>
        @endif
        <a href="{{ route('sales-orders.print', $salesOrder) }}" target="_blank" class="btn-secondary w-full justify-center sm:w-auto">Print / PDF</a>
        <a href="{{ route('sales-orders.index') }}" class="btn-secondary w-full justify-center sm:w-auto">Back</a>
    </div>
</div>

@if($salesOrder->rejection_reason)
    <div class="mb-4 rounded-xl border border-rose-400/30 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">Rejected: {{ $salesOrder->rejection_reason }}</div>
@endif
@if($salesOrder->cancellation_reason)
    <div class="mb-4 rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm text-amber-200">Cancelled: {{ $salesOrder->cancellation_reason }}</div>
@endif

<div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Subtotal</p><p class="mt-1 text-lg font-semibold">${{ number_format($salesOrder->subtotal, 2) }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Discount</p><p class="mt-1 text-lg font-semibold">${{ number_format($salesOrder->discount_amount, 2) }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Tax</p><p class="mt-1 text-lg font-semibold">${{ number_format($salesOrder->tax_amount, 2) }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Grand total</p><p class="mt-1 text-lg font-semibold">${{ number_format($salesOrder->total, 2) }}</p></div>
</div>

<div class="grid gap-6 lg:grid-cols-3">
    <div class="ss-card space-y-3 p-5">
        <h2 class="font-semibold">Header</h2>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Customer</span><span>{{ $salesOrder->customer?->name ?: $salesOrder->customer_name }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Warehouse</span><span>{{ $salesOrder->warehouse?->name }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Order date</span><span>{{ optional($salesOrder->order_date)->format('Y-m-d') }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Expected</span><span>{{ optional($salesOrder->expected_delivery_date)->format('Y-m-d') ?: '—' }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Payment terms</span><span>{{ $salesOrder->payment_terms ?: '—' }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Sales person</span><span>{{ $salesOrder->salesPerson?->name ?: '—' }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Created by</span><span>{{ $salesOrder->createdBy?->name }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Submitted by</span><span>{{ $salesOrder->submitter?->name ?: '—' }}</span></div>
        <div class="flex justify-between text-sm"><span class="text-ss-muted">Approved by</span><span>{{ $salesOrder->approver?->name ?: '—' }}</span></div>
        @if($salesOrder->quotation)
            <a href="{{ route('quotations.show', $salesOrder->quotation) }}" class="text-sm text-teal-300">From quote: {{ $salesOrder->quotation->quotation_number }}</a>
        @endif
        @if($salesOrder->blanketOrder)
            <a href="{{ route('blanket-orders.show', $salesOrder->blanketOrder) }}" class="text-sm text-teal-300">Blanket: {{ $salesOrder->blanketOrder->blanket_number }}</a>
        @endif
        @if($salesOrder->invoice)
            <a href="{{ route('sales-invoices.show', $salesOrder->invoice) }}" class="text-sm text-teal-300">Invoice: {{ $salesOrder->invoice->invoice_number }}</a>
        @endif
        <p class="text-sm text-ss-muted">{{ $salesOrder->notes ?: 'No notes.' }}</p>
        @if($salesOrder->billing_address)
            <div class="text-xs text-ss-muted"><span class="font-medium text-ss-text">Billing</span><br><span class="whitespace-pre-line">{{ $salesOrder->billing_address }}</span></div>
        @endif
        @if($salesOrder->shipping_address)
            <div class="text-xs text-ss-muted"><span class="font-medium text-ss-text">Shipping</span><br><span class="whitespace-pre-line">{{ $salesOrder->shipping_address }}</span></div>
        @endif
        <div class="border-t border-white/10 pt-3 text-xs text-ss-muted space-y-1">
            <div>Submitted: {{ optional($salesOrder->submitted_at)->format('Y-m-d H:i') ?: '—' }} @if($salesOrder->submitter) · {{ $salesOrder->submitter->name }} @endif</div>
            <div>Approved: {{ optional($salesOrder->approved_at)->format('Y-m-d H:i') ?: '—' }} @if($salesOrder->approver) · {{ $salesOrder->approver->name }} @endif</div>
            <div>Rejected: {{ optional($salesOrder->rejected_at)->format('Y-m-d H:i') ?: '—' }} @if($salesOrder->rejector) · {{ $salesOrder->rejector->name }} @endif</div>
        </div>
    </div>
    <div class="space-y-6 lg:col-span-2">
        <div class="ss-card overflow-hidden">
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
                        @foreach($salesOrder->items as $item)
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

        <div class="ss-card overflow-hidden">
            <div class="border-b border-white/10 px-5 py-4 font-semibold">Approval & activity history</div>
            <div class="divide-y divide-white/5">
                @forelse($approvalHistory as $log)
                    <div class="flex items-start justify-between gap-3 px-5 py-3 text-sm">
                        <div>
                            <div class="font-medium">{{ $log->description }}</div>
                            <div class="text-xs text-ss-muted">{{ $log->action }} · {{ $log->user?->name ?: 'System' }}</div>
                        </div>
                        <div class="shrink-0 text-xs text-ss-muted">{{ $log->created_at?->format('Y-m-d H:i') }}</div>
                    </div>
                @empty
                    <p class="px-5 py-4 text-sm text-ss-muted">No approval activity logged yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
