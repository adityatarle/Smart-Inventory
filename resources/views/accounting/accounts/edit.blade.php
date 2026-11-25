@extends('layouts.app')
@section('title', 'Edit Account')
@section('heading', 'Edit Account')
@section('subheading', $account->code.' — '.$account->name)
@section('breadcrumb', 'SmartStock / Accounting / Accounts / Edit')

@section('content')
<form method="POST" action="{{ route('accounting.accounts.update', $account) }}" class="card mx-auto max-w-3xl space-y-4 p-5">
    @csrf
    @method('PUT')
    @include('accounting.accounts._form')
    <div class="flex justify-end gap-2">
        <a href="{{ route('accounting.accounts.show', $account) }}" class="btn-secondary">Cancel</a>
        <button class="btn-primary">Update account</button>
    </div>
</form>
@endsection
