@extends('layouts.app')
@section('title', $delivery->delivery_number)
@section('heading', $delivery->delivery_number)
@section('subheading', ($delivery->dispatch?->dispatch_number ?? '').' · '.$delivery->statusLabel())
@section('breadcrumb', 'SmartStock / Sales / Deliveries / Details')

@section('content')
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
    <span class="badge {{ $delivery->statusBadgeClass() }}">{{ $delivery->statusLabel() }}</span>
    <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
        @if($delivery->dispatch)
            <a href="{{ route('dispatches.show', $delivery->dispatch) }}" class="btn-secondary w-full justify-center sm:w-auto">Dispatch</a>
        @endif
        @if($delivery->salesOrder)
            <a href="{{ route('sales-orders.show', $delivery->salesOrder) }}" class="btn-secondary w-full justify-center sm:w-auto">Sales order</a>
        @endif
        <a href="{{ route('deliveries.index') }}" class="btn-secondary w-full justify-center sm:w-auto">Back</a>
    </div>
</div>

<div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Customer</p><p class="mt-1 font-semibold">{{ $delivery->customer?->name ?: $delivery->salesOrder?->customer_name }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Tracking</p><p class="mt-1 font-semibold">{{ $delivery->tracking_number ?: '—' }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Expected</p><p class="mt-1 font-semibold">{{ optional($delivery->expected_delivery_date)->format('Y-m-d') ?: '—' }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">SO status</p><p class="mt-1 font-semibold">{{ $delivery->salesOrder?->statusLabel() }}</p></div>
</div>

<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6">
        <div class="ss-card space-y-3 p-5">
            <h2 class="font-semibold">Details</h2>
            <div class="flex justify-between text-sm"><span class="text-ss-muted">Recipient</span><span>{{ $delivery->recipient_name ?: '—' }}</span></div>
            <div class="flex justify-between text-sm"><span class="text-ss-muted">POD ref</span><span>{{ $delivery->pod_reference ?: '—' }}</span></div>
            <div class="flex justify-between text-sm"><span class="text-ss-muted">Courier</span><span>{{ $delivery->courier_details ?: '—' }}</span></div>
            <div class="flex justify-between text-sm"><span class="text-ss-muted">Shipped</span><span>{{ optional($delivery->shipped_at)->format('Y-m-d H:i') ?: '—' }}</span></div>
            <div class="flex justify-between text-sm"><span class="text-ss-muted">Delivered</span><span>{{ optional($delivery->delivered_at)->format('Y-m-d H:i') ?: '—' }}</span></div>
            @if($delivery->failure_reason)
                <p class="text-sm text-rose-300">Failure: {{ $delivery->failure_reason }}</p>
            @endif
            <p class="text-sm text-ss-muted">{{ $delivery->shipping_address ?: 'No shipping address.' }}</p>
            <p class="text-sm text-ss-muted">{{ $delivery->remarks ?: 'No remarks.' }}</p>
        </div>

        @if($canManage && count($allowedTransitions))
            <div class="ss-card space-y-4 p-5">
                <h2 class="font-semibold">Update status</h2>
                <form method="POST" action="{{ route('deliveries.update-status', $delivery) }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="label">New status</label>
                        <select name="status" class="input" required>
                            @foreach($allowedTransitions as $status)
                                <option value="{{ $status }}" @selected(old('status') === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if(in_array(\App\Models\DeliveryTracking::STATUS_DELIVERED, $allowedTransitions, true))
                        <div>
                            <label class="label">Recipient name (required for delivered)</label>
                            <input name="recipient_name" class="input" value="{{ old('recipient_name', $delivery->recipient_name) }}">
                        </div>
                        <div>
                            <label class="label">POD reference</label>
                            <input name="pod_reference" class="input" value="{{ old('pod_reference', $delivery->pod_reference) }}">
                        </div>
                    @endif
                    @if(in_array(\App\Models\DeliveryTracking::STATUS_DELIVERY_FAILED, $allowedTransitions, true))
                        <div>
                            <label class="label">Failure reason (required for failed)</label>
                            <input name="failure_reason" class="input" value="{{ old('failure_reason') }}">
                        </div>
                    @endif
                    <div>
                        <label class="label">Location</label>
                        <input name="location" class="input" value="{{ old('location') }}">
                    </div>
                    <div>
                        <label class="label">Notes</label>
                        <textarea name="notes" rows="2" class="input">{{ old('notes') }}</textarea>
                    </div>
                    <button class="btn-primary w-full justify-center">Record status</button>
                </form>
            </div>
        @endif
    </div>

    <div class="space-y-6 lg:col-span-2">
        <div class="ss-card overflow-hidden">
            <div class="border-b border-white/10 px-5 py-4 font-semibold">Dispatch lines (reference)</div>
            <div class="table-wrap border-0">
                <table class="data">
                    <thead>
                        <tr><th>SKU</th><th>Description</th><th>Qty</th></tr>
                    </thead>
                    <tbody>
                        @forelse($delivery->dispatch?->items ?? [] as $item)
                            <tr>
                                <td>{{ $item->sku ?: $item->product?->sku }}</td>
                                <td>{{ $item->description ?: $item->product?->name }}</td>
                                <td>{{ $item->quantity }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="py-6 text-center text-ss-muted">No lines.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="ss-card overflow-hidden">
            <div class="border-b border-white/10 px-5 py-4 font-semibold">Status history</div>
            <div class="table-wrap border-0">
                <table class="data">
                    <thead>
                        <tr><th>When</th><th>From</th><th>To</th><th>Location</th><th>By</th><th>Notes</th></tr>
                    </thead>
                    <tbody>
                        @forelse($delivery->events as $event)
                            <tr>
                                <td>{{ optional($event->occurred_at)->format('Y-m-d H:i') }}</td>
                                <td>{{ $event->from_status ? str_replace('_', ' ', $event->from_status) : '—' }}</td>
                                <td>{{ $event->toStatusLabel() }}</td>
                                <td>{{ $event->location ?: '—' }}</td>
                                <td>{{ $event->recordedBy?->name ?: '—' }}</td>
                                <td>{{ $event->notes ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-6 text-center text-ss-muted">No events yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
