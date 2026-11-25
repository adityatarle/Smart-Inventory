@extends('layouts.app')
@section('title', 'New Bank Transaction')
@section('heading', 'New '.ucfirst($kind))
@section('subheading', 'Inter-book moves use Transfers. Contra must be a GL account.')
@section('breadcrumb', 'SmartStock / Accounting / Bank Transactions / Create')

@section('content')
<form method="POST" action="{{ route('accounting.banking.transactions.store') }}" class="card mx-auto max-w-3xl space-y-4 p-5">
    @csrf
    <input type="hidden" name="kind" value="{{ $kind }}">

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm">Bank / cash account</label>
            <select name="bank_account_id" class="input" required>
                @foreach($accounts as $account)
                    <option value="{{ $account->id }}" @selected((string) old('bank_account_id', request('bank_account_id')) === (string) $account->id)>
                        {{ $account->name }} ({{ $account->account_type }})
                    </option>
                @endforeach
            </select>
            @error('bank_account_id')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Date</label>
            <input type="date" name="transaction_date" class="input" value="{{ old('transaction_date', now()->toDateString()) }}" required>
            @error('transaction_date')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Amount</label>
            <input type="number" step="0.01" min="0.01" name="amount" class="input" value="{{ old('amount') }}" required>
            @error('amount')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Contra GL account</label>
            <select name="contra_account_id" class="input" required>
                <option value="">Select account</option>
                @foreach($glAccounts as $gl)
                    <option value="{{ $gl->id }}" @selected((string) old('contra_account_id') === (string) $gl->id)>{{ $gl->code }} — {{ $gl->name }}</option>
                @endforeach
            </select>
            @error('contra_account_id')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        @if($kind === 'adjustment')
            <div>
                <label class="mb-1 block text-sm">Direction</label>
                <select name="direction" class="input">
                    <option value="in" @selected(old('direction', 'in') === 'in')>Increase (in)</option>
                    <option value="out" @selected(old('direction') === 'out')>Decrease (out)</option>
                </select>
            </div>
        @endif
        <div>
            <label class="mb-1 block text-sm">Reference</label>
            <input name="reference_number" class="input" value="{{ old('reference_number') }}">
        </div>
        <div>
            <label class="mb-1 block text-sm">Counterparty</label>
            <input name="counterparty_name" class="input" value="{{ old('counterparty_name') }}">
        </div>
        <div class="sm:col-span-2">
            <label class="mb-1 block text-sm">Description</label>
            <textarea name="description" class="input" rows="2">{{ old('description') }}</textarea>
        </div>
    </div>

    <div class="flex justify-end gap-2">
        <a href="{{ route('accounting.banking.transactions.index') }}" class="btn-secondary">Cancel</a>
        <button class="btn-primary">Save draft</button>
    </div>
</form>
@endsection
