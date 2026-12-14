@extends('layouts.app')
@section('title', $statement->statement_reference)
@section('heading', $statement->statement_reference)
@section('subheading', ($statement->bankAccount?->name ?? '—').' · '.ucfirst($statement->status))
@section('breadcrumb', 'SmartStock / Accounting / Banking / Statements')

@section('content')
<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('accounting.banking.statements.index') }}" class="btn-secondary">Back</a>
        @if($statement->canStartReconciliation() && auth()->user()->hasPermission('bank_reconciliation.create'))
            <form method="POST" action="{{ route('accounting.banking.statements.reconcile', $statement) }}">
                @csrf
                <button class="btn-primary">Start reconciliation</button>
            </form>
        @endif
        @if($statement->reconciliation)
            <a href="{{ route('accounting.banking.reconciliation.show', $statement->reconciliation) }}" class="btn-secondary">Open reconciliation</a>
        @endif
        @if($statement->status !== 'reconciled' && $statement->status !== 'cancelled' && auth()->user()->hasPermission('bank_statements.manage'))
            <form method="POST" action="{{ route('accounting.banking.statements.cancel', $statement) }}" onsubmit="return confirm('Cancel this statement?')">
                @csrf
                <button class="btn-secondary">Cancel statement</button>
            </form>
        @endif
    </div>
</div>

@if($errors->any())
    <div class="mb-4 rounded-lg border border-rose-500/40 bg-rose-500/10 p-3 text-sm text-rose-200">
        <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
@if(session('success'))
    <div class="mb-4 rounded-lg border border-emerald-500/40 bg-emerald-500/10 p-3 text-sm text-emerald-100">{{ session('success') }}</div>
@endif

<div class="mb-6 card grid gap-4 p-5 sm:grid-cols-2">
    <div><div class="text-xs text-ss-muted">Account</div><div>{{ $statement->bankAccount?->name }}</div></div>
    <div><div class="text-xs text-ss-muted">File</div><div>{{ $statement->imported_file_name ?: '—' }}</div></div>
    <div><div class="text-xs text-ss-muted">Period</div><div>{{ $statement->statement_start_date?->format('d M Y') }} – {{ $statement->statement_end_date?->format('d M Y') }}</div></div>
    <div><div class="text-xs text-ss-muted">Opening / Closing</div><div class="font-mono">{{ number_format((float) $statement->opening_balance, 2) }} / {{ number_format((float) $statement->closing_balance, 2) }}</div></div>
</div>

<div class="card overflow-hidden">
    <div class="border-b border-white/10 px-4 py-3 font-semibold">Statement lines</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Date</th>
                    <th>Description</th>
                    <th>Reference</th>
                    <th class="text-right">Debit</th>
                    <th class="text-right">Credit</th>
                    <th>Match</th>
                </tr>
            </thead>
            <tbody>
                @foreach($statement->lines as $line)
                    <tr>
                        <td>{{ $line->line_number }}</td>
                        <td>{{ $line->transaction_date?->format('d M Y') }}</td>
                        <td>{{ $line->description ?: '—' }}</td>
                        <td>{{ $line->reference_number ?: '—' }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $line->debit_amount, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $line->credit_amount, 2) }}</td>
                        <td><span class="badge">{{ ucfirst($line->match_status) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
