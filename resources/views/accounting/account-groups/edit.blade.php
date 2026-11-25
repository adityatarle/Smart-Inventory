@extends('layouts.app')
@section('title', 'Edit Account Group')
@section('heading', 'Edit Account Group')
@section('breadcrumb', 'SmartStock / Accounting / Groups / Edit')

@section('content')
<form method="POST" action="{{ route('accounting.account-groups.update', $group) }}" class="card mx-auto max-w-xl space-y-4 p-5">
    @csrf
    @method('PUT')
    @include('accounting.account-groups._form')
    <div class="flex justify-end gap-2">
        <a href="{{ route('accounting.account-groups.index') }}" class="btn-secondary">Cancel</a>
        <button class="btn-primary">Update</button>
    </div>
</form>
@endsection
