@extends('layouts.app')
@section('title', 'Bank Reconciliation')
@section('heading', 'Bank Reconciliation')
@section('subheading', 'Import statements, match book transactions, complete with zero difference')
@section('breadcrumb', 'SmartStock / Accounting / Banking / Reconciliation')

@section('content')
<div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-kpi-card label="Bank accounts" :value="$stats['accounts']" icon="building-2" tone="primary" />
    <x-kpi-card label="Open statements" :value="$stats['open_statements']" icon="file-text" tone="info" />
    <x-kpi-card label="Draft reconciliations" :value="$stats['draft_recons']" icon="clipboard" tone="secondary" />
    <x-kpi-card label="Completed" :value="$stats['completed_recons']" icon="check-circle" tone="success" />
</div>

<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        @if(auth()->user()->hasPermission('bank_statements.import'))
            <a href="{{ route('accounting.banking.statements.create') }}" class="btn-primary">Import statement</a>
        @endif
        @if(auth()->user()->hasPermission('bank_statements.view'))
            <a href="{{ route('accounting.banking.statements.index') }}" class="btn-secondary">Statements</a>
        @endif
        @if(auth()->user()->hasPermission('bank_reconciliation.view'))
            <a href="{{ route('accounting.banking.reconciliation.index') }}" class="btn-secondary">Reconciliation history</a>
        @endif
    </div>
</div>

<div class="mb-6 grid gap-4 lg:grid-cols-2">
    <div class="card overflow-hidden">
        <div class="border-b border-white/10 px-4 py-3 font-semibold">Recent statements</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead><tr><th>Reference</th><th>Account</th><th>Status</th><th class="text-right">Closing</th></tr></thead>
                <tbody>
                    @forelse($recentStatements as $row)
                        <tr>
                            <td><a class="font-mono text-sky-300" href="{{ route('accounting.banking.statements.show', $row) }}">{{ $row->statement_reference }}</a></td>
                            <td>{{ $row->bankAccount?->name }}</td>
                            <td><span class="badge">{{ ucfirst($row->status) }}</span></td>
                            <td class="text-right font-mono">{{ number_format((float) $row->closing_balance, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-ss-muted">No statements yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="card overflow-hidden">
        <div class="border-b border-white/10 px-4 py-3 font-semibold">Recent reconciliations</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead><tr><th>Number</th><th>Account</th><th>Status</th><th class="text-right">Difference</th></tr></thead>
                <tbody>
                    @forelse($recentRecons as $row)
                        <tr>
                            <td><a class="font-mono text-sky-300" href="{{ route('accounting.banking.reconciliation.show', $row) }}">{{ $row->reconciliation_number }}</a></td>
                            <td>{{ $row->bankAccount?->name }}</td>
                            <td><span class="badge">{{ ucfirst($row->status) }}</span></td>
                            <td class="text-right font-mono">{{ number_format((float) $row->difference, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-ss-muted">No reconciliations yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
