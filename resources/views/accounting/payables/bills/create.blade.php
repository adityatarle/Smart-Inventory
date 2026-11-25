@extends('layouts.app')
@section('title', 'New Supplier Bill')
@section('heading', 'New Supplier Bill')
@section('subheading', 'Server-side totals and matching on save')
@section('breadcrumb', 'SmartStock / Accounting / Payables / Bills / Create')

@section('content')
<form method="POST" action="{{ route('accounting.payables.bills.store') }}" class="card mx-auto max-w-5xl space-y-4 p-5" x-data="{ rows: 1 }">
    @csrf
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm">Supplier</label>
            <select name="supplier_id" class="input" required>
                <option value="">Select</option>
                @foreach($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $supplierId) === (string) $supplier->id)>{{ $supplier->name }}</option>
                @endforeach
            </select>
            @error('supplier_id')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Supplier invoice #</label>
            <input name="supplier_invoice_number" class="input" value="{{ old('supplier_invoice_number') }}">
            @error('supplier_invoice_number')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Bill date</label>
            <input type="date" name="bill_date" class="input" value="{{ old('bill_date', now()->toDateString()) }}" required>
        </div>
        <div>
            <label class="mb-1 block text-sm">Due date</label>
            <input type="date" name="due_date" class="input" value="{{ old('due_date') }}">
        </div>
        <div>
            <label class="mb-1 block text-sm">Supplier invoice date</label>
            <input type="date" name="supplier_invoice_date" class="input" value="{{ old('supplier_invoice_date') }}">
        </div>
        <div>
            <label class="mb-1 block text-sm">Purchase order</label>
            <select name="purchase_order_id" class="input">
                <option value="">None</option>
                @foreach($purchaseOrders as $order)
                    <option value="{{ $order->id }}" @selected((string) old('purchase_order_id', $po?->id) === (string) $order->id)>{{ $order->order_number }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-sm">Goods receipt</label>
            <select name="goods_receipt_id" class="input">
                <option value="">None</option>
                @foreach($goodsReceipts as $receipt)
                    <option value="{{ $receipt->id }}" @selected((string) old('goods_receipt_id', $grn?->id) === (string) $receipt->id)>{{ $receipt->document_number }}</option>
                @endforeach
            </select>
        </div>
        <div class="sm:col-span-2">
            <label class="mb-1 block text-sm">Notes</label>
            <textarea name="notes" class="input" rows="2">{{ old('notes') }}</textarea>
        </div>
    </div>

    <div class="border-t border-white/10 pt-4">
        <div class="mb-2 font-semibold">Lines</div>
        @error('items')<p class="mb-2 text-sm text-rose-300">{{ is_array($message) ? implode(' ', $message) : $message }}</p>@enderror
        @error('matching')
            <div class="mb-2 text-sm text-rose-300">
                @foreach((array) $message as $m)<div>{{ $m }}</div>@endforeach
            </div>
        @enderror
        <div class="space-y-3">
            @php
                $seed = [];
                if ($grn) {
                    foreach ($grn->items as $gi) {
                        $seed[] = [
                            'product_id' => $gi->product_id,
                            'description' => $gi->product?->name,
                            'quantity' => $gi->accepted_quantity,
                            'unit_price' => $gi->unit_cost,
                            'purchase_order_item_id' => $gi->purchase_order_item_id,
                            'goods_receipt_item_id' => $gi->id,
                            'line_type' => 'inventory',
                        ];
                    }
                } elseif ($po) {
                    foreach ($po->items as $pi) {
                        $seed[] = [
                            'product_id' => $pi->product_id,
                            'description' => $pi->product?->name,
                            'quantity' => $pi->quantity,
                            'unit_price' => $pi->unit_cost,
                            'purchase_order_item_id' => $pi->id,
                            'line_type' => 'inventory',
                        ];
                    }
                }
                if ($seed === []) {
                    $seed[] = ['quantity' => 1, 'unit_price' => '', 'line_type' => 'expense'];
                }
            @endphp
            @foreach($seed as $i => $line)
                <div class="grid gap-2 sm:grid-cols-6">
                    <select name="items[{{ $i }}][product_id]" class="input sm:col-span-2">
                        <option value="">No product (expense)</option>
                        @foreach($products as $product)
                            <option value="{{ $product->id }}" @selected((string) old('items.'.$i.'.product_id', $line['product_id'] ?? '') === (string) $product->id)>{{ $product->sku }} — {{ $product->name }}</option>
                        @endforeach
                    </select>
                    <input name="items[{{ $i }}][description]" class="input" placeholder="Description" value="{{ old('items.'.$i.'.description', $line['description'] ?? '') }}">
                    <input type="number" step="1" min="1" name="items[{{ $i }}][quantity]" class="input" value="{{ old('items.'.$i.'.quantity', $line['quantity'] ?? 1) }}" required>
                    <input type="number" step="0.0001" min="0" name="items[{{ $i }}][unit_price]" class="input" value="{{ old('items.'.$i.'.unit_price', $line['unit_price'] ?? '') }}" required>
                    <select name="items[{{ $i }}][line_type]" class="input">
                        <option value="inventory" @selected(old('items.'.$i.'.line_type', $line['line_type'] ?? '') === 'inventory')>Inventory</option>
                        <option value="expense" @selected(old('items.'.$i.'.line_type', $line['line_type'] ?? 'expense') === 'expense')>Expense</option>
                    </select>
                    <input type="hidden" name="items[{{ $i }}][purchase_order_item_id]" value="{{ old('items.'.$i.'.purchase_order_item_id', $line['purchase_order_item_id'] ?? '') }}">
                    <input type="hidden" name="items[{{ $i }}][goods_receipt_item_id]" value="{{ old('items.'.$i.'.goods_receipt_item_id', $line['goods_receipt_item_id'] ?? '') }}">
                    <input type="number" step="0.01" min="0" name="items[{{ $i }}][discount_percent]" class="input" placeholder="Disc %" value="{{ old('items.'.$i.'.discount_percent', 0) }}">
                    <input type="number" step="0.01" min="0" name="items[{{ $i }}][tax_percent]" class="input" placeholder="Tax %" value="{{ old('items.'.$i.'.tax_percent', 0) }}">
                </div>
            @endforeach
        </div>
    </div>

    <div class="flex justify-end gap-2">
        <a href="{{ route('accounting.payables.bills.index') }}" class="btn-secondary">Cancel</a>
        <button class="btn-primary">Save draft</button>
    </div>
</form>
@endsection
