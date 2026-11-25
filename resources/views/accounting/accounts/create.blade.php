@extends('layouts.app')
@section('title', 'Add Account')
@section('heading', 'Add Account')
@section('subheading', 'Create a chart of accounts entry')
@section('breadcrumb', 'SmartStock / Accounting / Accounts / Create')

@section('content')
<form method="POST" action="{{ route('accounting.accounts.store') }}" class="card mx-auto max-w-3xl space-y-4 p-5">
    @csrf
    @include('accounting.accounts._form')
    <div class="flex justify-end gap-2">
        <a href="{{ route('accounting.accounts.index') }}" class="btn-secondary">Cancel</a>
        <button class="btn-primary">Save account</button>
    </div>
</form>
@endsection
