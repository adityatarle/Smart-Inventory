@extends('layouts.app')
@section('title', 'New Fiscal Year')
@section('heading', 'New Fiscal Year')
@section('subheading', 'Monthly periods are generated automatically')
@section('breadcrumb', 'SmartStock / Accounting / Fiscal Years / Create')

@section('content')
<form method="POST" action="{{ route('accounting.fiscal-years.store') }}" class="card mx-auto max-w-xl space-y-4 p-5">
    @csrf
    <div>
        <label class="mb-1 block text-sm">Name</label>
        <input name="name" class="input" value="{{ old('name', $suggestion['name']) }}" required>
        @error('name')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm">Starts on</label>
            <input type="date" name="starts_on" class="input" value="{{ old('starts_on', $suggestion['starts_on']) }}" required>
            @error('starts_on')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1 block text-sm">Ends on</label>
            <input type="date" name="ends_on" class="input" value="{{ old('ends_on', $suggestion['ends_on']) }}" required>
            @error('ends_on')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
    </div>
    <div class="flex justify-end gap-2">
        <a href="{{ route('accounting.fiscal-years.index') }}" class="btn-secondary">Cancel</a>
        <button class="btn-primary">Create</button>
    </div>
</form>
@endsection
