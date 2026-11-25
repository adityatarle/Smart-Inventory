@extends('layouts.app')
@section('title', 'Start Delivery')
@section('heading', 'Start Delivery Tracking')
@section('subheading', $dispatch->dispatch_number.' · '.$salesOrder->order_number)
@section('breadcrumb', 'SmartStock / Sales / Deliveries / New')

@section('content')
<form method="POST" action="{{ route('deliveries.store') }}" class="space-y-5">
    @csrf
    <input type="hidden" name="dispatch_id" value="{{ $dispatch->id }}">

    <div class="ss-card space-y-3 p-4 sm:p-6">
        <p class="text-sm text-ss-muted">Dispatch posts stock. Delivery tracking only records logistics status — posting a dispatch does not mean the order is delivered.</p>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 text-sm">
            <div><span class="text-ss-muted">Customer</span><p class="font-semibold">{{ $dispatch->customer?->name ?: $salesOrder->customer_name }}</p></div>
            <div><span class="text-ss-muted">Warehouse</span><p class="font-semibold">{{ $dispatch->warehouse?->name }}</p></div>
            <div><span class="text-ss-muted">Dispatch tracking</span><p class="font-semibold">{{ $dispatch->tracking_number ?: '—' }}</p></div>
        </div>
    </div>

    <div class="ss-card space-y-4 p-4 sm:p-6">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <label class="label">Expected delivery</label>
                <input type="date" name="expected_delivery_date" class="input" value="{{ old('expected_delivery_date', optional($salesOrder->expected_delivery_date)->format('Y-m-d')) }}">
            </div>
            <div>
                <label class="label">Tracking number</label>
                <input name="tracking_number" class="input" value="{{ old('tracking_number', $dispatch->tracking_number) }}">
            </div>
            <div>
                <label class="label">Courier details</label>
                <input name="courier_details" class="input" value="{{ old('courier_details', $dispatch->courier_details) }}">
            </div>
            <div class="sm:col-span-2 lg:col-span-3">
                <label class="label">Shipping address</label>
                <textarea name="shipping_address" rows="2" class="input">{{ old('shipping_address', $salesOrder->shipping_address) }}</textarea>
            </div>
            <div>
                <label class="label">Initial location</label>
                <input name="location" class="input" value="{{ old('location') }}" placeholder="Warehouse / hub">
            </div>
            <div class="sm:col-span-2">
                <label class="label">Notes</label>
                <input name="notes" class="input" value="{{ old('notes') }}">
            </div>
            <div class="sm:col-span-2 lg:col-span-3">
                <label class="label">Remarks</label>
                <textarea name="remarks" rows="2" class="input">{{ old('remarks') }}</textarea>
            </div>
        </div>
    </div>

    <div class="flex flex-col gap-2 sm:flex-row">
        <button type="submit" class="btn-primary justify-center">Start tracking (pending)</button>
        <a href="{{ route('dispatches.show', $dispatch) }}" class="btn-secondary justify-center">Cancel</a>
    </div>
</form>
@endsection
