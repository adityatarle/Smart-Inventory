@extends('layouts.app')
@section('title', 'New Dispatch')
@section('heading', 'New Dispatch')
@section('subheading', $salesOrder->order_number)
@section('breadcrumb', 'SmartStock / Sales / Dispatches / New')

@section('content')
<form method="POST" action="{{ route('dispatches.store') }}" class="space-y-5">
    @csrf
    <input type="hidden" name="sales_order_id" value="{{ $salesOrder->id }}">
    @if($pickList)
        <input type="hidden" name="pick_list_id" value="{{ $pickList->id }}">
    @endif

    <div class="ss-card space-y-4 p-4 sm:p-6">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <label class="label">Warehouse</label>
                <select name="warehouse_id" class="input" required>
                    @foreach($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected(old('warehouse_id', $salesOrder->warehouse_id) == $warehouse->id)>{{ $warehouse->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label">Dispatch date</label>
                <input type="date" name="dispatch_date" class="input" value="{{ old('dispatch_date', now()->toDateString()) }}" required>
            </div>
            <div>
                <label class="label">Transporter</label>
                <input name="transporter" class="input" value="{{ old('transporter') }}">
            </div>
            <div>
                <label class="label">Vehicle number</label>
                <input name="vehicle_number" class="input" value="{{ old('vehicle_number') }}">
            </div>
            <div>
                <label class="label">Tracking number</label>
                <input name="tracking_number" class="input" value="{{ old('tracking_number') }}">
            </div>
            <div>
                <label class="label">Courier details</label>
                <input name="courier_details" class="input" value="{{ old('courier_details') }}">
            </div>
            <div class="sm:col-span-2 lg:col-span-3">
                <label class="label">Remarks</label>
                <textarea name="remarks" rows="2" class="input">{{ old('remarks') }}</textarea>
            </div>
        </div>
        @if($pickList)
            <p class="text-sm text-ss-muted">Linked pick list: {{ $pickList->pick_number }} (packed)</p>
        @endif
    </div>

    <div class="ss-card overflow-hidden">
        <div class="border-b border-white/10 px-5 py-4 font-semibold">Dispatch lines</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Description</th>
                        <th>Outstanding</th>
                        <th>Packed</th>
                        <th>Dispatch qty</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($suggestedLines as $index => $line)
                        <tr>
                            <td>{{ $line['sku'] }}</td>
                            <td>{{ $line['description'] }}</td>
                            <td>{{ $line['outstanding'] }}</td>
                            <td>{{ $line['packed_quantity'] }}</td>
                            <td>
                                <input type="hidden" name="items[{{ $index }}][sales_order_item_id]" value="{{ $line['sales_order_item_id'] }}">
                                <input type="number" min="0" max="{{ $line['outstanding'] }}" name="items[{{ $index }}][quantity]" class="input w-28" value="{{ old('items.'.$index.'.quantity', $line['quantity']) }}" required>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-ss-muted">No dispatchable quantities. Pack items first.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="flex flex-col gap-2 sm:flex-row">
        <button type="submit" class="btn-secondary justify-center">Save draft</button>
        <button type="submit" name="post" value="1" class="btn-primary justify-center" @disabled(empty($suggestedLines))>Save & post stock-out</button>
        <a href="{{ route('sales-orders.show', $salesOrder) }}" class="btn-secondary justify-center">Cancel</a>
    </div>
</form>
@endsection
