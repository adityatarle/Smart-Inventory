@extends('layouts.app')
@section('title', 'New Sales Credit Note')
@section('heading', 'New Sales Credit Note')
@section('subheading', 'Adjust AR without rewriting the invoice — no cash refund')
@section('breadcrumb', 'SmartStock / Accounting / Receivables / Credit Notes / Create')

@section('content')
<form method="POST" action="{{ route('accounting.receivables.credit-notes.store') }}" class="card mx-auto max-w-4xl space-y-4 p-5">
    @csrf

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm">Customer</label>
            <select name="customer_id" class="input" required onchange="if(this.value){ window.location='{{ route('accounting.receivables.credit-notes.create') }}?customer_id='+this.value; }">
                <option value="">Select customer</option>
                @foreach($customers as $customer)
                    <option value="{{ $customer->id }}" @selected((string) old('customer_id', $customerId) === (string) $customer->id)>{{ $customer->name }}</option>
                @endforeach
            </select>
            @error('customer_id')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Credit note date</label>
            <input type="date" name="credit_note_date" class="input" value="{{ old('credit_note_date', now()->toDateString()) }}" required>
            @error('credit_note_date')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Original invoice</label>
            <select name="sales_invoice_id" class="input">
                <option value="">Optional</option>
                @foreach($openInvoices as $invoice)
                    <option value="{{ $invoice->id }}" @selected((string) old('sales_invoice_id', $invoiceId) === (string) $invoice->id)>
                        {{ $invoice->invoice_number }} · due {{ number_format((float) $invoice->outstandingAmount(), 2) }}
                    </option>
                @endforeach
            </select>
            @error('sales_invoice_id')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Sales return</label>
            <select name="sales_return_id" class="input">
                <option value="">Optional</option>
                @foreach($returns as $return)
                    <option value="{{ $return->id }}" @selected((string) old('sales_return_id', $returnId) === (string) $return->id)>
                        {{ $return->return_number ?? ('RET-'.$return->id) }} · {{ optional($return->return_date)->toDateString() }}
                    </option>
                @endforeach
            </select>
            @error('sales_return_id')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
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
        <div class="grid gap-2 sm:grid-cols-6 items-end">
            <div class="sm:col-span-2">
                <label class="mb-1 block text-xs text-ss-muted">Description</label>
                <input name="items[0][description]" class="input" value="{{ old('items.0.description', 'Credit adjustment') }}" required>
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
                <label class="mb-1 block text-xs text-ss-muted">Discount %</label>
                <input type="number" step="0.01" min="0" name="items[0][discount_percent]" class="input" value="{{ old('items.0.discount_percent', 0) }}">
            </div>
            <div>
                <label class="mb-1 block text-xs text-ss-muted">Tax %</label>
                <input type="number" step="0.01" min="0" name="items[0][tax_percent]" class="input" value="{{ old('items.0.tax_percent', 0) }}">
            </div>
        </div>
        @error('items')<p class="mt-2 text-sm text-rose-300">{{ $message }}</p>@enderror
        @error('total_amount')<p class="mt-2 text-sm text-rose-300">{{ $message }}</p>@enderror
    </div>

    @if($openInvoices->isNotEmpty())
        <div class="border-t border-white/10 pt-4">
            <div class="mb-2 font-semibold">Optional applications</div>
            <p class="mb-3 text-sm text-ss-muted">Leave blank to keep an unallocated customer credit balance. Linking an invoice above auto-applies the full note if applications are empty.</p>
            <div class="space-y-2">
                @foreach($openInvoices as $i => $invoice)
                    <div class="grid gap-2 sm:grid-cols-3 items-end">
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs text-ss-muted">{{ $invoice->invoice_number }} · outstanding {{ number_format((float) $invoice->outstandingAmount(), 2) }}</label>
                            <input type="hidden" name="applications[{{ $i }}][sales_invoice_id]" value="{{ $invoice->id }}">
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
        <a href="{{ route('accounting.receivables.credit-notes.index') }}" class="btn-secondary">Cancel</a>
        <button class="btn-primary">Save draft</button>
    </div>
</form>
@endsection
