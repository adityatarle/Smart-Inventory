@extends('layouts.app')
@section('title', $account->name)
@section('heading', $account->name)
@section('subheading', ucfirst($account->account_type).' · '.$account->currency)
@section('breadcrumb', 'SmartStock / Accounting / Bank Accounts')

@section('content')
@php $canManage = auth()->user()->hasPermission('bank_accounts.manage') || auth()->user()->hasPermission('bank_accounts.update'); @endphp

<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('accounting.banking.accounts.index') }}" class="btn-secondary">Back</a>
        @if($canManage)
            <a href="{{ route('accounting.banking.accounts.edit', $account) }}" class="btn-primary">Edit</a>
        @endif
        <a href="{{ route('accounting.banking.transactions.create', ['kind' => 'deposit', 'bank_account_id' => $account->id]) }}" class="btn-secondary">Deposit</a>
        <a href="{{ route('accounting.banking.transfers.create') }}" class="btn-secondary">Transfer</a>
    </div>
</div>

<div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-kpi-card label="Book balance" :value="number_format((float) $balance, 2)" icon="wallet" tone="primary" />
    <x-kpi-card label="GL balance" :value="number_format((float) $glBalance, 2)" icon="book-open" tone="info" />
    <x-kpi-card label="Opening" :value="number_format((float) $account->opening_balance, 2)" icon="circle-dot" tone="secondary" />
    <x-kpi-card label="Reconciled" :value="$reconciles ? 'Yes' : 'Check'" icon="badge-check" :tone="$reconciles ? 'success' : 'secondary'" />
</div>

<div class="mb-4 grid gap-4 lg:grid-cols-3">
    <div class="card space-y-2 p-4 lg:col-span-2">
        <div class="grid gap-3 sm:grid-cols-2">
            <div><div class="text-xs text-ss-muted">GL account</div><div class="font-mono text-sm">{{ $account->chartAccount?->code }} — {{ $account->chartAccount?->name }}</div></div>
            <div><div class="text-xs text-ss-muted">Account number</div><div class="font-mono">{{ $account->maskedAccountNumber() ?? '—' }}</div></div>
            <div><div class="text-xs text-ss-muted">Bank / branch</div><div>{{ $account->bank_name ?: '—' }} · {{ $account->branch_name ?: '—' }}</div></div>
            <div><div class="text-xs text-ss-muted">IFSC</div><div>{{ $account->ifsc ?: '—' }}</div></div>
            <div><div class="text-xs text-ss-muted">Opening journal</div>
                <div>
                    @if($account->openingJournal)
                        <a class="text-sky-300" href="{{ route('accounting.journals.show', $account->openingJournal) }}">{{ $account->openingJournal->entry_number }}</a>
                    @else
                        —
                    @endif
                </div>
            </div>
            <div><div class="text-xs text-ss-muted">Status</div><div>{{ $account->is_active ? 'Active' : 'Inactive' }}</div></div>
        </div>
        @if($account->notes)<p class="text-sm text-ss-muted">{{ $account->notes }}</p>@endif
    </div>
</div>

<div class="card overflow-hidden">
    <div class="border-b border-white/10 px-4 py-3 font-semibold">Transaction history</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Number</th>
                    <th>Type</th>
                    <th>Status</th>
                    <th class="text-right">Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse($transactions as $txn)
                    <tr>
                        <td>{{ $txn->transaction_date?->format('d M Y') }}</td>
                        <td><a href="{{ route('accounting.banking.transactions.show', $txn) }}" class="font-mono text-sky-300">{{ $txn->transaction_number }}</a></td>
                        <td>{{ str_replace('_', ' ', $txn->transaction_type) }}</td>
                        <td><span class="badge">{{ ucfirst($txn->status) }}</span></td>
                        <td class="text-right font-mono">{{ $txn->direction === 'out' ? '−' : '+' }}{{ number_format((float) $txn->amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-ss-muted">No transactions.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $transactions->links() }}</div>
</div>
@endsection
