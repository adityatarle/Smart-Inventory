@extends('layouts.app')
@section('title', 'Chart of Accounts')
@section('heading', 'Chart of Accounts')
@section('subheading', 'Hierarchical ledger accounts')
@section('breadcrumb', 'SmartStock / Accounting / Accounts')

@section('content')
@php
    $canManage = auth()->user()->hasPermission('accounts.manage')
        || auth()->user()->hasPermission('accounts.create');
@endphp

<div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-kpi-card label="Total" :value="number_format($stats['total'])" icon="book-open" tone="primary" />
    <x-kpi-card label="Active" :value="number_format($stats['active'])" icon="check-circle" tone="success" />
    <x-kpi-card label="Postable" :value="number_format($stats['postable'])" icon="list-checks" tone="info" />
    <x-kpi-card label="Groups" :value="number_format($stats['groups'])" icon="folder-tree" tone="secondary" />
</div>

<div class="ss-page-toolbar">
    <form method="GET" class="w-full">
        <div class="grid w-full gap-2 sm:grid-cols-4">
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Search code or name" class="input">
            <select name="nature" class="input">
                <option value="">All natures</option>
                @foreach($natures as $nature)
                    <option value="{{ $nature }}" @selected(request('nature') === $nature)>{{ ucfirst($nature) }}</option>
                @endforeach
            </select>
            <select name="status" class="input">
                <option value="">All statuses</option>
                <option value="active" @selected(request('status') === 'active')>Active</option>
                <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
            </select>
            <div class="flex gap-2">
                <button class="btn-secondary w-full justify-center">Filter</button>
                @if($canManage)
                    <a href="{{ route('accounting.accounts.create') }}" class="btn-primary shrink-0">Add</a>
                @endif
            </div>
        </div>
    </form>
</div>

<div class="mb-6 grid gap-4 lg:grid-cols-2">
    <div class="card p-4">
        <div class="mb-3 font-semibold">Hierarchy</div>
        @include('accounting.partials.account-tree', ['nodes' => $hierarchy])
    </div>
    <div class="card overflow-hidden">
        <div class="table-wrap border-0">
            <table class="data">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Nature</th>
                        <th>Flags</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($accounts as $account)
                        <tr>
                            <td class="font-mono text-sm">{{ $account->code }}</td>
                            <td>{{ $account->name }}</td>
                            <td>{{ ucfirst($account->nature) }}</td>
                            <td class="text-xs text-ss-muted">
                                @if($account->is_group) Group @endif
                                @if($account->is_postable) Postable @endif
                                @if($account->is_system) System @endif
                                @unless($account->is_active) Inactive @endunless
                            </td>
                            <td><a href="{{ route('accounting.accounts.show', $account) }}" class="font-semibold text-sky-300">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-ss-muted">No accounts found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $accounts->links() }}</div>
    </div>
</div>
@endsection
