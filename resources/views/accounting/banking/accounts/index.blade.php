@extends('layouts.app')
@section('title', 'Bank & Cash Accounts')
@section('heading', 'Bank & Cash Accounts')
@section('subheading', 'Operational books linked to chart of accounts')
@section('breadcrumb', 'SmartStock / Accounting / Bank Accounts')

@section('content')
@php $canManage = auth()->user()->hasPermission('bank_accounts.manage') || auth()->user()->hasPermission('bank_accounts.create'); @endphp

<div class="ss-page-toolbar">
    <form method="GET" class="w-full">
        <div class="grid w-full gap-2 sm:grid-cols-4">
            <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Search name / bank / IFSC">
            <select name="type" class="input">
                <option value="">All types</option>
                <option value="bank" @selected(request('type') === 'bank')>Bank</option>
                <option value="cash" @selected(request('type') === 'cash')>Cash</option>
            </select>
            <select name="status" class="input">
                <option value="">All statuses</option>
                <option value="active" @selected(request('status') === 'active')>Active</option>
                <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
            </select>
            <div class="flex gap-2">
                <button class="btn-secondary w-full justify-center">Filter</button>
                @if($canManage)<a href="{{ route('accounting.banking.accounts.create') }}" class="btn-primary shrink-0">Add</a>@endif
            </div>
        </div>
    </form>
</div>

<div class="card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Type</th>
                    <th>GL account</th>
                    <th>Account no.</th>
                    <th class="text-right">Balance</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($accounts as $account)
                    <tr>
                        <td>
                            {{ $account->name }}
                            @unless($account->is_active)<span class="ml-1 text-xs text-ss-muted">inactive</span>@endunless
                        </td>
                        <td>{{ ucfirst($account->account_type) }}</td>
                        <td class="font-mono text-xs">{{ $account->chartAccount?->code }} — {{ $account->chartAccount?->name }}</td>
                        <td class="font-mono text-xs">{{ $account->maskedAccountNumber() ?? '—' }}</td>
                        <td class="text-right font-mono">{{ number_format((float) ($balances[$account->id] ?? 0), 2) }}</td>
                        <td><a href="{{ route('accounting.banking.accounts.show', $account) }}" class="font-semibold text-sky-300">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-ss-muted">No accounts found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $accounts->links() }}</div>
</div>
@endsection
