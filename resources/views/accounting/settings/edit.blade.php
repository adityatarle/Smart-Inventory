@extends('layouts.app')
@section('title', 'Accounting Settings')
@section('heading', 'Accounting Settings')
@section('subheading', 'System account mappings for future financial workflows')
@section('breadcrumb', 'SmartStock / Accounting / Settings')

@section('content')
<form method="POST" action="{{ route('accounting.settings.update') }}" class="card mx-auto max-w-4xl space-y-4 p-5">
    @csrf
    @method('PUT')

    <p class="text-sm text-ss-muted">Mapped accounts must be active and postable. Historical sales invoices and GRNs are not auto-posted.</p>

    <div class="space-y-3">
        @foreach($mappings as $mapping)
            <div class="grid gap-2 sm:grid-cols-3 sm:items-center">
                <div>
                    <div class="font-medium">{{ $mapping->label }}</div>
                    <div class="text-xs text-ss-muted">{{ $mapping->mapping_key }}</div>
                </div>
                <div class="sm:col-span-2">
                    <select name="mappings[{{ $mapping->mapping_key }}]" class="input" @disabled(! $canManage)>
                        <option value="">— Unmapped —</option>
                        @foreach($accounts as $account)
                            <option value="{{ $account->id }}" @selected((string) old('mappings.'.$mapping->mapping_key, $mapping->chart_of_account_id) === (string) $account->id)>
                                {{ $account->code }} — {{ $account->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        @endforeach
    </div>

    @error('mappings')<p class="text-sm text-rose-300">{{ $message }}</p>@enderror

    @if($canManage)
        <div class="flex justify-end">
            <button class="btn-primary">Save mappings</button>
        </div>
    @endif
</form>
@endsection
