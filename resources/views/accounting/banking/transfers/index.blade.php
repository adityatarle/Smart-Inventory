@extends('layouts.app')
@section('title', 'Bank Transfers')
@section('heading', 'Bank Transfers')
@section('subheading', 'Atomic transfers between bank and cash books')
@section('breadcrumb', 'SmartStock / Accounting / Transfers')

@section('content')
<div class="ss-page-toolbar mb-4">
    <form method="GET" class="flex flex-wrap gap-2">
        <select name="status" class="input">
            <option value="">All statuses</option>
            @foreach(['draft','posted','reversed'] as $status)
                <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
            @endforeach
        </select>
        <button class="btn-secondary">Filter</button>
    </form>
    @if(auth()->user()->hasPermission('bank_transfers.create'))
        <a href="{{ route('accounting.banking.transfers.create') }}" class="btn-primary">New transfer</a>
    @endif
</div>

<div class="card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>From</th>
                    <th>To</th>
                    <th>Status</th>
                    <th class="text-right">Amount</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($outs as $out)
                    <tr>
                        <td>{{ $out->transaction_date?->format('d M Y') }}</td>
                        <td>{{ $out->bankAccount?->name }}</td>
                        <td>{{ $out->contraBankAccount?->name }}</td>
                        <td><span class="badge">{{ ucfirst($out->status) }}</span></td>
                        <td class="text-right font-mono">{{ number_format((float) $out->amount, 2) }}</td>
                        <td><a href="{{ route('accounting.banking.transfers.show', $out->transfer_group_id) }}" class="font-semibold text-sky-300">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-ss-muted">No transfers yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $outs->links() }}</div>
</div>
@endsection
