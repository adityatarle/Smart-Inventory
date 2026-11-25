@extends('layouts.app')
@section('title', 'New Purchase Debit Note')
@section('heading', 'New Purchase Debit Note')
@section('subheading', 'Adjust AP without rewriting the bill — no automatic payment')
@section('breadcrumb', 'SmartStock / Accounting / Payables / Debit Notes / Create')

@section('content')
<form method="POST" action="{{ route('accounting.payables.debit-notes.store') }}" class="card mx-auto max-w-4xl space-y-4 p-5">
    @csrf

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm">Supplier</label>
            <select name="supplier_id" class="input" required onchange="if(this.value){ window.location='{{ route('accounting.payables.debit-notes.create') }}?supplier_id='+this.value; }">
                <option value="">Select supplier</option>
                @foreach($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $supplierId) === (string) $supplier->id)>{{ $supplier->name }}</option>
                @endforeach
            </select>
            @error('supplier_id')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Debit note date</label>
            <input type="date" name="debit_note_date" class="input" value="{{ old('debit_note_date', now()->toDateString()) }}" required>
            @error('debit_note_date')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Original bill</label>
            <select name="supplier_bill_id" class="input">
                <option value="">Optional</option>
                @foreach($openBills as $bill)
                    <option value="{{ $bill->id }}" @selected((string) old('supplier_bill_id', $billId) === (string) $bill->id)>
                        {{ $bill->bill_number }} · due {{ number_format((float) $bill->outstandingAmount(), 2) }}
                    </option>
                @endforeach
            </select>
            @error('supplier_bill_id')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Supplier return reference</label>
            <input name="supplier_return_reference" class="input" value="{{ old('supplier_return_reference') }}" placeholder="Free-text only — no supplier return module">
        </div>
        <div>
            <label class="mb-1 block text-sm">Reason</label>
            <input name="reason" class="input" value="{{ old('reason') }}">
        </div>
        <div class="sm:col-span-2">
            <label class="mb-1 block text-sm">Description</label>
            <textarea name="description" class="input" rows="2">{{ old('description') }}</textarea>
        </div>
    </div>

    <div class="border-t border-white/10 pt-4">
        <div class="mb-2 font-semibold">Lines</div>
        <div class="grid gap-2 sm:grid-cols-7 items-end">
            <div class="sm:col-span-2">
                <label class="mb-1 block text-xs text-ss-muted">Description</label>
                <input name="items[0][description]" class="input" value="{{ old('items.0.description', 'Debit adjustment') }}" required>
            </div>
            <div>
                <label class="mb-1 block text-xs text-ss-muted">Qty</label>
                <input type="number" min="1" name="items[0][quantity]" class="input" value="{{ old('items.0.quantity', 1) }}" required>
            </div>
            <div>
                <label class="mb-1 block text-xs text-ss-muted">Unit price</label>
                <input type="number" step="0.0001" min="0" name="items[0][unit_price]" class="input" value="{{ old('items.0.unit_price') }}" required>
            </div>
            <div>
                <label class="mb-1 block text-xs text-ss-muted">Tax %</label>
                <input type="number" step="0.01" min="0" name="items[0][tax_percent]" class="input" value="{{ old('items.0.tax_percent', 0) }}">
            </div>
            <div>
                <label class="mb-1 block text-xs text-ss-muted">Line type</label>
                <select name="items[0][line_type]" class="input">
                    <option value="expense" @selected(old('items.0.line_type', 'expense') === 'expense')>Expense</option>
                    <option value="inventory" @selected(old('items.0.line_type') === 'inventory')>Inventory</option>
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs text-ss-muted">Discount %</label>
                <input type="number" step="0.01" min="0" name="items[0][discount_percent]" class="input" value="{{ old('items.0.discount_percent', 0) }}">
            </div>
        </div>
        @error('items')<p class="mt-2 text-sm text-rose-300">{{ $message }}</p>@enderror
        @error('total_amount')<p class="mt-2 text-sm text-rose-300">{{ $message }}</p>@enderror
    </div>

    @if($openBills->isNotEmpty())
        <div class="border-t border-white/10 pt-4">
            <div class="mb-2 font-semibold">Optional applications</div>
            <p class="mb-3 text-sm text-ss-muted">Leave blank to keep an unallocated supplier debit balance. Linking a bill above auto-applies the full note if applications are empty.</p>
            <div class="space-y-2">
                @foreach($openBills as $i => $bill)
                    <div class="grid gap-2 sm:grid-cols-3 items-end">
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs text-ss-muted">{{ $bill->bill_number }} · outstanding {{ number_format((float) $bill->outstandingAmount(), 2) }}</label>
                            <input type="hidden" name="applications[{{ $i }}][supplier_bill_id]" value="{{ $bill->id }}">
                        </div>
                        <div>
                            <input type="number" step="0.01" min="0" name="applications[{{ $i }}][amount]" class="input" placeholder="0.00"
                                   value="{{ old('applications.'.$i.'.amount') }}">
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="flex justify-end gap-2">
        <a href="{{ route('accounting.payables.debit-notes.index') }}" class="btn-secondary">Cancel</a>
        <button class="btn-primary">Save draft</button>
    </div>
</form>
@endsection
