@extends('layouts.app')
@section('title', 'New Sales Return')
@section('heading', 'New Sales Return')
@section('subheading', $salesOrder->order_number)
@section('breadcrumb', 'SmartStock / Sales / Returns / New')

@section('content')
<form method="POST" action="{{ route('sales-returns.store') }}" class="space-y-5">
    @csrf
    <input type="hidden" name="sales_order_id" value="{{ $salesOrder->id }}">
    @if($dispatch)
        <input type="hidden" name="dispatch_id" value="{{ $dispatch->id }}">
    @endif

    <div class="ss-card space-y-4 p-4 sm:p-6">
        <p class="text-sm text-ss-muted">Only restock quantity increases inventory on post. Rejected or non-restockable units do not enter stock. Cap is dispatched − already returned.</p>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <label class="label">Warehouse</label>
                <select name="warehouse_id" class="input" required>
                    @foreach($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected(old('warehouse_id', $dispatch?->warehouse_id ?? $salesOrder->warehouse_id) == $warehouse->id)>{{ $warehouse->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label">Return date</label>
                <input type="date" name="return_date" class="input" value="{{ old('return_date', now()->toDateString()) }}" required>
            </div>
            <div>
                <label class="label">Reason</label>
                <select name="reason" class="input">
                    <option value="">Select…</option>
                    @foreach($reasons as $reason)
                        <option value="{{ $reason }}" @selected(old('reason') === $reason)>{{ str_replace('_', ' ', ucfirst($reason)) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label">Credit / refund reference</label>
                <input name="credit_note_reference" class="input" value="{{ old('credit_note_reference') }}" placeholder="Optional CN / refund ref">
            </div>
            <div class="sm:col-span-2">
                <label class="label">Remarks</label>
                <textarea name="remarks" rows="2" class="input">{{ old('remarks') }}</textarea>
            </div>
        </div>
        @if($dispatch)
            <p class="text-sm text-ss-muted">Linked dispatch: {{ $dispatch->dispatch_number }}</p>
        @elseif($salesOrder->dispatches->isNotEmpty())
            <div>
                <label class="label">Or start from a dispatch</label>
                <div class="flex flex-wrap gap-2 mt-1">
                    @foreach($salesOrder->dispatches as $d)
                        <a href="{{ route('sales-returns.create', ['sales_order_id' => $salesOrder->id, 'dispatch_id' => $d->id]) }}" class="btn-secondary text-sm">{{ $d->dispatch_number }}</a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <div class="ss-card overflow-hidden">
        <div class="border-b border-white/10 px-5 py-4 font-semibold">Return lines</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Returnable</th>
                        <th>Return qty</th>
                        <th>Accepted</th>
                        <th>Rejected</th>
                        <th>Restock</th>
                        <th>Condition</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($suggestedLines as $index => $line)
                        <tr>
                            <td>
                                {{ $line['sku'] }}
                                <input type="hidden" name="items[{{ $index }}][sales_order_item_id]" value="{{ $line['sales_order_item_id'] }}">
                                @if($line['dispatch_item_id'])
                                    <input type="hidden" name="items[{{ $index }}][dispatch_item_id]" value="{{ $line['dispatch_item_id'] }}">
                                @endif
                            </td>
                            <td>{{ $line['returnable'] }}</td>
                            <td><input type="number" min="0" max="{{ $line['returnable'] }}" name="items[{{ $index }}][quantity]" class="input w-24" value="{{ old('items.'.$index.'.quantity', $line['quantity']) }}" required></td>
                            <td><input type="number" min="0" name="items[{{ $index }}][accepted_quantity]" class="input w-24" value="{{ old('items.'.$index.'.accepted_quantity', $line['quantity']) }}"></td>
                            <td><input type="number" min="0" name="items[{{ $index }}][rejected_quantity]" class="input w-24" value="{{ old('items.'.$index.'.rejected_quantity', 0) }}"></td>
                            <td><input type="number" min="0" name="items[{{ $index }}][restock_quantity]" class="input w-24" value="{{ old('items.'.$index.'.restock_quantity', $line['restock_quantity']) }}"></td>
                            <td>
                                <select name="items[{{ $index }}][condition]" class="input">
                                    @foreach($conditions as $condition)
                                        <option value="{{ $condition }}" @selected(old('items.'.$index.'.condition', $line['condition']) === $condition)>{{ ucfirst($condition) }}</option>
                                    @endforeach
                                </select>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-6 text-center text-ss-muted">No returnable quantities. Dispatch stock first.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="flex flex-col gap-2 sm:flex-row">
        <button type="submit" class="btn-secondary justify-center">Save draft</button>
        <button type="submit" name="post" value="1" class="btn-primary justify-center" @disabled(empty($suggestedLines))>Save &amp; post return</button>
        <a href="{{ route('sales-orders.show', $salesOrder) }}" class="btn-secondary justify-center">Cancel</a>
    </div>
</form>
@endsection
