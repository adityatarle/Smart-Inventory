@extends('layouts.app')
@section('title', 'Import Bank Statement')
@section('heading', 'Import Bank Statement')
@section('subheading', 'CSV preview first — import never posts journals')
@section('breadcrumb', 'SmartStock / Accounting / Banking / Statements / Import')

@section('content')
<form method="POST" action="{{ route('accounting.banking.statements.preview') }}" enctype="multipart/form-data" class="card mx-auto max-w-4xl space-y-4 p-5">
    @csrf
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm">Bank account</label>
            <select name="bank_account_id" class="input" required>
                <option value="">Select</option>
                @foreach($accounts as $account)
                    <option value="{{ $account->id }}" @selected((string) old('bank_account_id') === (string) $account->id)>{{ $account->name }}</option>
                @endforeach
            </select>
            @error('bank_account_id')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Statement reference</label>
            <input name="statement_reference" class="input" value="{{ old('statement_reference') }}" required>
            @error('statement_reference')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Start date</label>
            <input type="date" name="statement_start_date" class="input" value="{{ old('statement_start_date') }}" required>
        </div>
        <div>
            <label class="mb-1 block text-sm">End date</label>
            <input type="date" name="statement_end_date" class="input" value="{{ old('statement_end_date') }}" required>
        </div>
        <div>
            <label class="mb-1 block text-sm">Opening balance</label>
            <input type="number" step="0.01" name="opening_balance" class="input" value="{{ old('opening_balance') }}" required>
        </div>
        <div>
            <label class="mb-1 block text-sm">Closing balance</label>
            <input type="number" step="0.01" name="closing_balance" class="input" value="{{ old('closing_balance') }}" required>
        </div>
        <div class="sm:col-span-2">
            <label class="mb-1 block text-sm">CSV file</label>
            <input type="file" name="file" class="input" accept=".csv,text/csv" required>
            @error('file')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
            @error('lines')
                <ul class="mt-2 list-disc pl-5 text-sm text-rose-300">
                    @foreach((array) $errors->get('lines') as $msg)<li>{{ $msg }}</li>@endforeach
                </ul>
            @enderror
            @error('closing_balance')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
    </div>

    <div class="border-t border-white/10 pt-4">
        <div class="mb-2 font-semibold">Column mapping (CSV header names)</div>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach($defaultMapping as $field => $default)
                <div>
                    <label class="mb-1 block text-xs text-ss-muted">{{ str_replace('_',' ', $field) }}</label>
                    <input name="mapping[{{ $field }}]" class="input" value="{{ old('mapping.'.$field, $default) }}" @if(in_array($field, ['transaction_date','debit_amount','credit_amount'], true)) required @endif>
                </div>
            @endforeach
        </div>
    </div>

    <div class="flex justify-end gap-2">
        <a href="{{ route('accounting.banking.statements.index') }}" class="btn-secondary">Cancel</a>
        <button class="btn-primary">Preview</button>
    </div>
</form>
@endsection
