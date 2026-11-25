@extends('layouts.app')
@section('title', 'Account Groups')
@section('heading', 'Account Groups')
@section('subheading', 'Asset, liability, equity, income and expense groups')
@section('breadcrumb', 'SmartStock / Accounting / Groups')

@section('content')
@php $canManage = auth()->user()->hasPermission('accounts.manage') || auth()->user()->hasPermission('accounts.create'); @endphp

<div class="ss-page-toolbar">
    <form method="GET" class="w-full">
        <div class="grid w-full gap-2 sm:grid-cols-3">
            <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Search groups">
            <select name="nature" class="input">
                <option value="">All natures</option>
                @foreach($natures as $nature)
                    <option value="{{ $nature }}" @selected(request('nature') === $nature)>{{ ucfirst($nature) }}</option>
                @endforeach
            </select>
            <div class="flex gap-2">
                <button class="btn-secondary w-full justify-center">Filter</button>
                @if($canManage)<a href="{{ route('accounting.account-groups.create') }}" class="btn-primary shrink-0">Add</a>@endif
            </div>
        </div>
    </form>
</div>

<div class="card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Name</th>
                    <th>Nature</th>
                    <th>Accounts</th>
                    <th>System</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach($groups as $group)
                    <tr>
                        <td class="font-mono">{{ $group->code }}</td>
                        <td>{{ $group->name }}</td>
                        <td>{{ ucfirst($group->nature) }}</td>
                        <td>{{ $group->accounts_count }}</td>
                        <td>{{ $group->is_system ? 'Yes' : 'No' }}</td>
                        <td class="space-x-2">
                            @if($canManage)
                                <a href="{{ route('accounting.account-groups.edit', $group) }}" class="font-semibold text-teal-300">Edit</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $groups->links() }}</div>
</div>
@endsection
