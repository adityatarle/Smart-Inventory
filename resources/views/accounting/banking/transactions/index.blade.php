@extends('layouts.app')
@section('title', 'Bank Transactions')
@section('heading', 'Bank Transactions')
@section('subheading', 'Deposits, withdrawals and adjustments')
@section('breadcrumb', 'SmartStock / Accounting / Bank Transactions')

@section('content')
<div class="ss-page-toolbar">
    <form method="GET" class="w-full">
        <div class="grid w-full gap-2 sm:grid-cols-5">
            <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Number / reference">
            <select name="bank_account_id" class="input">
                <option value="">All accounts</option>
                @foreach($accounts as $account)
                    <option value="{{ $account->id }}" @selected((string) request('bank_account_id') === (string) $account->id)>{{ $account->name }}</option>
                @endforeach
            </select>
            <select name="status" class="input">
                <option value="">All statuses</option>
                @foreach(['draft','posted','reversed'] as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                @endforeach
            </select>
            <select name="type" class="input">
                <option value="">All types</option>
                @foreach(['deposit','withdrawal','transfer_in','transfer_out','adjustment'] as $type)
                    <option value="{{ $type }}" @selected(request('type') === $type)>{{ str_replace('_',' ', $type) }}</option>
                @endforeach
            </select>
            <div class="flex gap-2">
                <button class="btn-secondary w-full justify-center">Filter</button>
                @if(auth()->user()->hasPermission('bank_transactions.create'))
                    <a href="{{ route('accounting.banking.transactions.create') }}" class="btn-primary shrink-0">New</a>
                @endif
            </div>
        </div>
    </form>
</div>

<div class="card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Number</th>
                    <th>Date</th>
                    <th>Account</th>
                    <th>Type</th>
                    <th>Status</th>
                    <th class="text-right">Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse($entries as $txn)
                    <tr>
                        <td><a href="{{ route('accounting.banking.transactions.show', $txn) }}" class="font-mono text-sky-300">{{ $txn->transaction_number }}</a></td>
                        <td>{{ $txn->transaction_date?->format('d M Y') }}</td>
                        <td>{{ $txn->bankAccount?->name }}</td>
                        <td>{{ str_replace('_', ' ', $txn->transaction_type) }}</td>
                        <td><span class="badge">{{ ucfirst($txn->status) }}</span></td>
                        <td class="text-right font-mono">{{ number_format((float) $txn->amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-ss-muted">No transactions.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $entries->links() }}</div>
</div>
@endsection
