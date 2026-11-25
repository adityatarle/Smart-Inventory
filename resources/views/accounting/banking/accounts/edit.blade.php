@extends('layouts.app')
@section('title', 'Edit '.$account->name)
@section('heading', 'Edit '.$account->name)
@section('subheading', 'Opening balance and GL link are immutable')
@section('breadcrumb', 'SmartStock / Accounting / Bank Accounts / Edit')

@section('content')
<form method="POST" action="{{ route('accounting.banking.accounts.update', $account) }}" class="card mx-auto max-w-3xl space-y-4 p-5">
    @csrf
    @method('PUT')
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm">Name</label>
            <input name="name" class="input" value="{{ old('name', $account->name) }}" required>
        </div>
        <div>
            <label class="mb-1 block text-sm">Currency</label>
            <input name="currency" class="input" value="{{ old('currency', $account->currency) }}" maxlength="3">
        </div>
        <div>
            <label class="mb-1 block text-sm">Bank name</label>
            <input name="bank_name" class="input" value="{{ old('bank_name', $account->bank_name) }}">
        </div>
        <div>
            <label class="mb-1 block text-sm">Branch</label>
            <input name="branch_name" class="input" value="{{ old('branch_name', $account->branch_name) }}">
        </div>
        <div>
            <label class="mb-1 block text-sm">Account number (leave blank to clear)</label>
            <input name="account_number" class="input" value="" placeholder="{{ $account->maskedAccountNumber() ?? 'Not set' }}" autocomplete="off">
        </div>
        <div>
            <label class="mb-1 block text-sm">IFSC</label>
            <input name="ifsc" class="input" value="{{ old('ifsc', $account->ifsc) }}">
        </div>
        <div class="flex items-end">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $account->is_active))> Active</label>
        </div>
        <div class="sm:col-span-2">
            <label class="mb-1 block text-sm">Notes</label>
            <textarea name="notes" class="input" rows="2">{{ old('notes', $account->notes) }}</textarea>
        </div>
    </div>
    <div class="flex justify-end gap-2">
        <a href="{{ route('accounting.banking.accounts.show', $account) }}" class="btn-secondary">Cancel</a>
        <button class="btn-primary">Update</button>
    </div>
</form>
@endsection
