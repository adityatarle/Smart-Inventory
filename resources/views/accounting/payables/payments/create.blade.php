@extends('layouts.app')
@section('title', 'New Supplier Payment')
@section('heading', 'New Supplier Payment')
@section('subheading', 'Save draft, then post and allocate')
@section('breadcrumb', 'SmartStock / Accounting / Payables / Payments / Create')

@section('content')
<form method="POST" action="{{ route('accounting.payables.payments.store') }}" class="card mx-auto max-w-3xl space-y-4 p-5">
    @csrf
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm">Supplier</label>
            <select name="supplier_id" class="input" required onchange="if(this.value){ window.location='{{ route('accounting.payables.payments.create') }}?supplier_id='+this.value; }">
                <option value="">Select</option>
                @foreach($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $supplierId) === (string) $supplier->id)>{{ $supplier->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-sm">Bank / cash</label>
            <select name="bank_account_id" class="input" required>
                @foreach($bankAccounts as $account)
                    <option value="{{ $account->id }}">{{ $account->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-sm">Payment date</label>
            <input type="date" name="payment_date" class="input" value="{{ old('payment_date', now()->toDateString()) }}" required>
        </div>
        <div>
            <label class="mb-1 block text-sm">Amount</label>
            <input type="number" step="0.01" min="0.01" name="amount" class="input" value="{{ old('amount') }}" required>
        </div>
        <div>
            <label class="mb-1 block text-sm">Method</label>
            <select name="payment_method" class="input">
                @foreach(['bank_transfer','cash','cheque','upi','other'] as $method)
                    <option value="{{ $method }}">{{ str_replace('_',' ', ucfirst($method)) }}</option>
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

    @if($openBills->isNotEmpty())
        <div class="border-t border-white/10 pt-4 space-y-2">
            <div class="font-semibold">Optional draft allocations</div>
            @foreach($openBills as $i => $bill)
                <div class="grid gap-2 sm:grid-cols-3 items-end">
                    <div class="sm:col-span-2 text-xs text-ss-muted">
                        {{ $bill->bill_number }} · outstanding {{ number_format((float) $bill->outstandingAmount(), 2) }}
                        <input type="hidden" name="allocations[{{ $i }}][supplier_bill_id]" value="{{ $bill->id }}">
                    </div>
                    <input type="number" step="0.01" min="0" name="allocations[{{ $i }}][amount]" class="input"
                           value="{{ old('allocations.'.$i.'.amount', (string) $billId === (string) $bill->id ? $bill->outstandingAmount() : '') }}"
                           placeholder="0.00">
                </div>
            @endforeach
        </div>
    @endif

    <div class="flex justify-end gap-2">
        <a href="{{ route('accounting.payables.payments.index') }}" class="btn-secondary">Cancel</a>
        <button class="btn-primary">Save draft</button>
    </div>
</form>
@endsection
