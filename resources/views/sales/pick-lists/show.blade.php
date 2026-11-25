@extends('layouts.app')
@section('title', $pickList->pick_number)
@section('heading', $pickList->pick_number)
@section('subheading', ($pickList->salesOrder?->order_number ?? 'Sales order').' · '.$pickList->statusLabel())
@section('breadcrumb', 'SmartStock / Sales / Pick & Pack')

@section('content')
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
    <span class="badge {{ $pickList->statusBadgeClass() }}">{{ $pickList->statusLabel() }}</span>
    <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
        @if($canManage && $pickList->status === 'pending_picking')
            <form method="POST" action="{{ route('pick-lists.start', $pickList) }}">@csrf<button class="btn-primary w-full justify-center sm:w-auto">Start picking</button></form>
        @endif
        @if($canManage && $pickList->status === 'picked')
            <form method="POST" action="{{ route('pick-lists.start-packing', $pickList) }}">@csrf<button class="btn-primary w-full justify-center sm:w-auto">Start packing</button></form>
        @endif
        @if($canManage && $pickList->status === 'packed' && $pickList->salesOrder)
            <a href="{{ route('dispatches.create', ['sales_order_id' => $pickList->sales_order_id, 'pick_list_id' => $pickList->id]) }}" class="btn-primary w-full justify-center sm:w-auto">Create dispatch</a>
        @endif
        @if($pickList->salesOrder)
            <a href="{{ route('sales-orders.show', $pickList->salesOrder) }}" class="btn-secondary w-full justify-center sm:w-auto">Sales order</a>
        @endif
        <a href="{{ route('pick-lists.index') }}" class="btn-secondary w-full justify-center sm:w-auto">Back</a>
    </div>
</div>

<div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Warehouse</p><p class="mt-1 font-semibold">{{ $pickList->warehouse?->name }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Customer</p><p class="mt-1 font-semibold">{{ $pickList->salesOrder?->customer?->name ?: $pickList->salesOrder?->customer_name }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Picked by</p><p class="mt-1 font-semibold">{{ $pickList->pickedBy?->name ?: '—' }}</p></div>
    <div class="ss-card p-4"><p class="text-xs text-ss-muted">Packed by</p><p class="mt-1 font-semibold">{{ $pickList->packedBy?->name ?: '—' }}</p></div>
</div>

@if($canManage && $pickList->isPickEditable())
<form method="POST" action="{{ route('pick-lists.picking', $pickList) }}" class="ss-card mb-6 overflow-hidden">
    @csrf
    <div class="border-b border-white/10 px-5 py-4 font-semibold">Picking</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Product</th>
                    <th>Requested</th>
                    <th>Picked</th>
                    <th>Shortage</th>
                    <th>Remarks</th>
                </tr>
            </thead>
            <tbody>
                @foreach($pickList->items as $index => $item)
                    <tr>
                        <td>{{ $item->product?->sku }}</td>
                        <td>{{ $item->product?->name }}</td>
                        <td>{{ $item->quantity }}</td>
                        <td>
                            <input type="hidden" name="items[{{ $index }}][pick_list_item_id]" value="{{ $item->id }}">
                            <input type="number" min="0" max="{{ $item->quantity }}" name="items[{{ $index }}][picked_quantity]" class="input w-24" value="{{ old('items.'.$index.'.picked_quantity', $item->picked_quantity) }}" required>
                        </td>
                        <td>{{ max(0, $item->quantity - $item->picked_quantity) }}</td>
                        <td><input type="text" name="items[{{ $index }}][remarks]" class="input" value="{{ old('items.'.$index.'.remarks', $item->remarks) }}"></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="flex flex-col gap-2 border-t border-white/10 p-4 sm:flex-row">
        <button type="submit" class="btn-secondary justify-center">Save picking</button>
        <button type="submit" name="complete" value="1" class="btn-primary justify-center">Save & complete picking</button>
    </div>
</form>
@endif

@if($canManage && $pickList->isPackEditable())
<form method="POST" action="{{ route('pick-lists.packing', $pickList) }}" class="ss-card mb-6 overflow-hidden">
    @csrf
    <div class="border-b border-white/10 px-5 py-4 font-semibold">Packing</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Product</th>
                    <th>Picked</th>
                    <th>Packed</th>
                    <th>Remarks</th>
                </tr>
            </thead>
            <tbody>
                @foreach($pickList->items as $index => $item)
                    <tr>
                        <td>{{ $item->product?->sku }}</td>
                        <td>{{ $item->product?->name }}</td>
                        <td>{{ $item->picked_quantity }}</td>
                        <td>
                            <input type="hidden" name="items[{{ $index }}][pick_list_item_id]" value="{{ $item->id }}">
                            <input type="number" min="0" max="{{ $item->picked_quantity }}" name="items[{{ $index }}][packed_quantity]" class="input w-24" value="{{ old('items.'.$index.'.packed_quantity', $item->packed_quantity ?: $item->picked_quantity) }}" required>
                        </td>
                        <td><input type="text" name="items[{{ $index }}][remarks]" class="input" value="{{ old('items.'.$index.'.remarks', $item->remarks) }}"></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="space-y-3 border-t border-white/10 p-4">
        <div>
            <label class="label">Packing notes</label>
            <textarea name="packing_notes" rows="2" class="input">{{ old('packing_notes', $pickList->packing_notes) }}</textarea>
        </div>
        <div class="flex flex-col gap-2 sm:flex-row">
            <button type="submit" class="btn-secondary justify-center">Save packing</button>
            <button type="submit" name="complete" value="1" class="btn-primary justify-center">Save & complete packing</button>
        </div>
    </div>
</form>
@endif

@if(! $pickList->isPickEditable() && ! $pickList->isPackEditable())
<div class="ss-card overflow-hidden">
    <div class="border-b border-white/10 px-5 py-4 font-semibold">Lines</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Product</th>
                    <th>Requested</th>
                    <th>Picked</th>
                    <th>Shortage</th>
                    <th>Packed</th>
                    <th>Remarks</th>
                </tr>
            </thead>
            <tbody>
                @foreach($pickList->items as $item)
                    <tr>
                        <td>{{ $item->product?->sku }}</td>
                        <td>{{ $item->product?->name }}</td>
                        <td>{{ $item->quantity }}</td>
                        <td>{{ $item->picked_quantity }}</td>
                        <td>{{ $item->shortage_quantity }}</td>
                        <td>{{ $item->packed_quantity }}</td>
                        <td>{{ $item->remarks ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
