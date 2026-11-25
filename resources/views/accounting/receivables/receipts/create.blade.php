@extends('layouts.app')
@section('title', 'New Customer Receipt')
@section('heading', 'New Customer Receipt')
@section('subheading', 'Save as draft, then post and allocate')
@section('breadcrumb', 'SmartStock / Accounting / Receivables / Receipts / Create')

@section('content')
@if(session('info'))
    <div class="mb-4 rounded-lg border border-sky-500/40 bg-sky-500/10 p-3 text-sm text-sky-100">{{ session('info') }}</div>
@endif

<form method="POST" action="{{ route('accounting.receivables.receipts.store') }}" class="card mx-auto max-w-3xl space-y-4 p-5">
    @csrf

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm">Customer</label>
            <select name="customer_id" class="input" required onchange="if(this.value){ window.location='{{ route('accounting.receivables.receipts.create') }}?customer_id='+this.value+(new URLSearchParams(window.location.search).get('sales_invoice_id')?'&sales_invoice_id='+new URLSearchParams(window.location.search).get('sales_invoice_id'):''); }">
                <option value="">Select customer</option>
                @foreach($customers as $customer)
                    <option value="{{ $customer->id }}" @selected((string) old('customer_id', $customerId) === (string) $customer->id)>{{ $customer->name }}</option>
                @endforeach
            </select>
            @error('customer_id')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Bank / cash account</label>
            <select name="bank_account_id" class="input" required>
                @foreach($bankAccounts as $account)
                    <option value="{{ $account->id }}" @selected((string) old('bank_account_id') === (string) $account->id)>
                        {{ $account->name }} ({{ $account->account_type }})
                    </option>
                @endforeach
            </select>
            @error('bank_account_id')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Receipt date</label>
            <input type="date" name="receipt_date" class="input" value="{{ old('receipt_date', now()->toDateString()) }}" required>
            @error('receipt_date')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Amount</label>
            <input type="number" step="0.01" min="0.01" name="amount" class="input" value="{{ old('amount') }}" required>
            @error('amount')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Payment method</label>
            <select name="payment_method" class="input" required>
                @foreach(['bank_transfer','cash','cheque','upi','card','other'] as $method)
                    <option value="{{ $method }}" @selected(old('payment_method', 'bank_transfer') === $method)>{{ str_replace('_',' ', ucfirst($method)) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-sm">Reference</label>
            <input name="reference_number" class="input" value="{{ old('reference_number') }}">
        </div>
        <div class="sm:col-span-2">
            <label class="mb-1 block text-sm">Description</label>
            <textarea name="description" class="input" rows="2">{{ old('description') }}</textarea>
        </div>
    </div>

    @if($openInvoices->isNotEmpty())
        <div class="border-t border-white/10 pt-4">
            <div class="mb-2 font-semibold">Optional draft allocations</div>
            <p class="mb-3 text-sm text-ss-muted">Leave blank for an advance. Unallocated amount becomes a customer advance on post.</p>
            <div class="space-y-2">
                @foreach($openInvoices as $i => $invoice)
                    <div class="grid gap-2 sm:grid-cols-3 items-end">
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs text-ss-muted">{{ $invoice->invoice_number }} · due {{ optional($invoice->due_date)->toDateString() }} · outstanding {{ number_format((float) $invoice->outstandingAmount(), 2) }}</label>
                            <input type="hidden" name="allocations[{{ $i }}][sales_invoice_id]" value="{{ $invoice->id }}">
                        </div>
                        <div>
                            <input type="number" step="0.01" min="0" name="allocations[{{ $i }}][amount]" class="input"
                                   value="{{ old('allocations.'.$i.'.amount', (string) $invoiceId === (string) $invoice->id ? $invoice->outstandingAmount() : '') }}"
                                   placeholder="0.00">
                        </div>
                    </div>
                @endforeach
            </div>
            @error('allocations')<p class="mt-2 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
    @endif

    <div class="flex justify-end gap-2">
        <a href="{{ route('accounting.receivables.receipts.index') }}" class="btn-secondary">Cancel</a>
        <button class="btn-primary">Save draft</button>
    </div>
</form>
@endsection
