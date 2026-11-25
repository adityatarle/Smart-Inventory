@extends('layouts.app')
@section('title', 'New Transfer')
@section('heading', 'New Bank/Cash Transfer')
@section('subheading', 'Both legs and the journal post in one transaction')
@section('breadcrumb', 'SmartStock / Accounting / Transfers / Create')

@section('content')
<form method="POST" action="{{ route('accounting.banking.transfers.store') }}" class="card mx-auto max-w-2xl space-y-4 p-5">
    @csrf
    <div>
        <label class="mb-1 block text-sm">From account</label>
        <select name="from_bank_account_id" class="input" required>
            @foreach($accounts as $account)
                <option value="{{ $account->id }}" @selected((string) old('from_bank_account_id') === (string) $account->id)>{{ $account->name }} ({{ $account->account_type }})</option>
            @endforeach
        </select>
        @error('from_bank_account_id')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        @error('amount')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="mb-1 block text-sm">To account</label>
        <select name="to_bank_account_id" class="input" required>
            @foreach($accounts as $account)
                <option value="{{ $account->id }}" @selected((string) old('to_bank_account_id') === (string) $account->id)>{{ $account->name }} ({{ $account->account_type }})</option>
            @endforeach
        </select>
        @error('to_bank_account_id')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm">Date</label>
            <input type="date" name="transaction_date" class="input" value="{{ old('transaction_date', now()->toDateString()) }}" required>
            @error('transaction_date')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Amount</label>
            <input type="number" step="0.01" min="0.01" name="amount" class="input" value="{{ old('amount') }}" required>
        </div>
    </div>
    <div>
        <label class="mb-1 block text-sm">Reference</label>
        <input name="reference_number" class="input" value="{{ old('reference_number') }}">
    </div>
    <div>
        <label class="mb-1 block text-sm">Description</label>
        <textarea name="description" class="input" rows="2">{{ old('description') }}</textarea>
    </div>
    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" name="post_immediately" value="1" @checked(old('post_immediately', true))>
        Post immediately
    </label>
    <div class="flex justify-end gap-2">
        <a href="{{ route('accounting.banking.transfers.index') }}" class="btn-secondary">Cancel</a>
        <button class="btn-primary">Create transfer</button>
    </div>
</form>
@endsection
