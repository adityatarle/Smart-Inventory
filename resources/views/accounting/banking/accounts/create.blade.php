@extends('layouts.app')
@section('title', 'Add Bank/Cash Account')
@section('heading', 'Add Bank/Cash Account')
@section('subheading', 'Opening balance posts to Opening Balance Equity via JournalService')
@section('breadcrumb', 'SmartStock / Accounting / Bank Accounts / Create')

@section('content')
<form method="POST" action="{{ route('accounting.banking.accounts.store') }}" class="card mx-auto max-w-3xl space-y-4 p-5">
    @csrf
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm">Name</label>
            <input name="name" class="input" value="{{ old('name') }}" required>
            @error('name')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Type</label>
            <select name="account_type" class="input" required>
                <option value="bank" @selected(old('account_type') === 'bank')>Bank</option>
                <option value="cash" @selected(old('account_type') === 'cash')>Cash</option>
            </select>
        </div>
        <div class="sm:col-span-2">
            <label class="mb-1 block text-sm">Chart of Accounts (bank/cash, postable)</label>
            <select name="chart_of_account_id" class="input" required>
                <option value="">Select GL account</option>
                @foreach($glAccounts as $gl)
                    <option value="{{ $gl->id }}" @selected((string) old('chart_of_account_id') === (string) $gl->id)>{{ $gl->code }} — {{ $gl->name }}</option>
                @endforeach
            </select>
            @error('chart_of_account_id')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Bank name</label>
            <input name="bank_name" class="input" value="{{ old('bank_name') }}">
        </div>
        <div>
            <label class="mb-1 block text-sm">Branch</label>
            <input name="branch_name" class="input" value="{{ old('branch_name') }}">
        </div>
        <div>
            <label class="mb-1 block text-sm">Account number</label>
            <input name="account_number" class="input" value="{{ old('account_number') }}" autocomplete="off">
            <p class="mt-1 text-xs text-ss-muted">Stored encrypted; listings show masked digits only.</p>
        </div>
        <div>
            <label class="mb-1 block text-sm">IFSC</label>
            <input name="ifsc" class="input" value="{{ old('ifsc') }}">
        </div>
        <div>
            <label class="mb-1 block text-sm">Opening balance</label>
            <input type="number" step="0.01" name="opening_balance" class="input" value="{{ old('opening_balance', '0') }}">
            @error('opening_balance')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Opening date</label>
            <input type="date" name="opening_balance_date" class="input" value="{{ old('opening_balance_date', now()->toDateString()) }}">
        </div>
        <div>
            <label class="mb-1 block text-sm">Currency</label>
            <input name="currency" class="input" value="{{ old('currency', 'INR') }}" maxlength="3">
        </div>
        <div class="flex items-end">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', true))> Active</label>
        </div>
        <div class="sm:col-span-2">
            <label class="mb-1 block text-sm">Notes</label>
            <textarea name="notes" class="input" rows="2">{{ old('notes') }}</textarea>
        </div>
    </div>
    <div class="flex justify-end gap-2">
        <a href="{{ route('accounting.banking.accounts.index') }}" class="btn-secondary">Cancel</a>
        <button class="btn-primary">Create account</button>
    </div>
</form>
@endsection
