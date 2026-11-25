@extends('layouts.app')
@section('title', 'Add Account Group')
@section('heading', 'Add Account Group')
@section('breadcrumb', 'SmartStock / Accounting / Groups / Create')

@section('content')
<form method="POST" action="{{ route('accounting.account-groups.store') }}" class="card mx-auto max-w-xl space-y-4 p-5">
    @csrf
    @include('accounting.account-groups._form')
    <div class="flex justify-end gap-2">
        <a href="{{ route('accounting.account-groups.index') }}" class="btn-secondary">Cancel</a>
        <button class="btn-primary">Save</button>
    </div>
</form>
@endsection
