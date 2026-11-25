@extends('layouts.app')
@section('title', 'Bank & Cash')
@section('heading', 'Bank & Cash')
@section('subheading', 'Operational cash books reconciled to the general ledger')
@section('breadcrumb', 'SmartStock / Accounting / Bank & Cash')

@section('content')
@php $s = $summary; @endphp

<div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-kpi-card label="Total bank" :value="number_format((float) $s['bank_total'], 2)" icon="building-2" tone="primary" />
    <x-kpi-card label="Total cash" :value="number_format((float) $s['cash_total'], 2)" icon="wallet" tone="info" />
    <x-kpi-card label="Posted deposits" :value="number_format((float) $s['deposit_total'], 2)" icon="arrow-down-left" tone="success" />
    <x-kpi-card label="Posted withdrawals" :value="number_format((float) $s['withdrawal_total'], 2)" icon="arrow-up-right" tone="secondary" />
</div>

<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('accounting.banking.accounts.create') }}" class="btn-primary">Add account</a>
        <a href="{{ route('accounting.banking.transactions.create', ['kind' => 'deposit']) }}" class="btn-secondary">Deposit</a>
        <a href="{{ route('accounting.banking.transactions.create', ['kind' => 'withdrawal']) }}" class="btn-secondary">Withdrawal</a>
        <a href="{{ route('accounting.banking.transfers.create') }}" class="btn-secondary">Transfer</a>
    </div>
</div>

<div class="mb-6 grid gap-4 lg:grid-cols-2">
    <div class="card overflow-hidden">
        <div class="border-b border-white/10 px-4 py-3 font-semibold">Account balances</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead>
                    <tr>
                        <th>Account</th>
                        <th>Type</th>
                        <th class="text-right">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($s['accounts'] as $row)
                        <tr>
                            <td>
                                <a href="{{ route('accounting.banking.accounts.show', $row['account']) }}" class="font-semibold text-sky-300">{{ $row['account']->name }}</a>
                                @unless($row['account']->is_active)<span class="ml-2 text-xs text-ss-muted">inactive</span>@endunless
                            </td>
                            <td>{{ ucfirst($row['account']->account_type) }}</td>
                            <td class="text-right font-mono">{{ number_format((float) $row['balance'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-ss-muted">No bank/cash accounts yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="border-b border-white/10 px-4 py-3 font-semibold">Recent transactions</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead>
                    <tr>
                        <th>Number</th>
                        <th>Account</th>
                        <th>Type</th>
                        <th class="text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($s['recent'] as $txn)
                        <tr>
                            <td><a href="{{ route('accounting.banking.transactions.show', $txn) }}" class="font-mono text-sky-300">{{ $txn->transaction_number }}</a></td>
                            <td>{{ $txn->bankAccount?->name }}</td>
                            <td><span class="badge">{{ str_replace('_', ' ', $txn->transaction_type) }}</span></td>
                            <td class="text-right font-mono">{{ number_format((float) $txn->amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-ss-muted">No transactions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
