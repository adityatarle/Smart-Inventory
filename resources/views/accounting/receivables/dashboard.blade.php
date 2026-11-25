@extends('layouts.app')
@section('title', 'Accounts Receivable')
@section('heading', 'Accounts Receivable')
@section('subheading', 'Customer receipts, advances, ageing and statements')
@section('breadcrumb', 'SmartStock / Accounting / Receivables')

@section('content')
<div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-kpi-card label="Open invoices" :value="$openInvoices" icon="file-text" tone="primary" />
    <x-kpi-card label="Outstanding" :value="number_format((float) $outstanding, 2)" icon="hand-coins" tone="info" />
    <x-kpi-card label="Draft receipts" :value="$draftReceipts" icon="clipboard" tone="secondary" />
    <x-kpi-card label="Posted receipts" :value="$postedReceipts" icon="check-circle" tone="success" />
</div>

<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        @if(auth()->user()->hasPermission('customer_receipts.create'))
            <a href="{{ route('accounting.receivables.receipts.create') }}" class="btn-primary">New receipt</a>
        @endif
        @if(auth()->user()->hasPermission('sales_credit_notes.create'))
            <a href="{{ route('accounting.receivables.credit-notes.create') }}" class="btn-primary">New credit note</a>
        @endif
        <a href="{{ route('accounting.receivables.receipts.index') }}" class="btn-secondary">Receipts</a>
        @if(auth()->user()->hasPermission('sales_credit_notes.view'))
            <a href="{{ route('accounting.receivables.credit-notes.index') }}" class="btn-secondary">Credit notes</a>
        @endif
        @if(auth()->user()->hasPermission('receivables.ageing'))
            <a href="{{ route('accounting.receivables.ageing.index') }}" class="btn-secondary">Ageing</a>
        @endif
        @if(auth()->user()->hasPermission('customer_statements.view'))
            <a href="{{ route('accounting.receivables.statements.index') }}" class="btn-secondary">Statements</a>
        @endif
    </div>
</div>

<div class="mb-6 grid gap-4 lg:grid-cols-2">
    <div class="card overflow-hidden">
        <div class="border-b border-white/10 px-4 py-3 font-semibold">Ageing totals (as of today)</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead>
                    <tr>
                        <th>Bucket</th>
                        <th class="text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td>Current / not due</td><td class="text-right font-mono">{{ number_format((float) $ageingTotals['current'], 2) }}</td></tr>
                    <tr><td>1–30 days</td><td class="text-right font-mono">{{ number_format((float) $ageingTotals['1_30'], 2) }}</td></tr>
                    <tr><td>31–60 days</td><td class="text-right font-mono">{{ number_format((float) $ageingTotals['31_60'], 2) }}</td></tr>
                    <tr><td>61–90 days</td><td class="text-right font-mono">{{ number_format((float) $ageingTotals['61_90'], 2) }}</td></tr>
                    <tr><td>Over 90 days</td><td class="text-right font-mono">{{ number_format((float) $ageingTotals['over_90'], 2) }}</td></tr>
                    <tr class="font-semibold"><td>Total</td><td class="text-right font-mono">{{ number_format((float) $ageingTotals['grand'], 2) }}</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="border-b border-white/10 px-4 py-3 font-semibold">Recent receipts</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead>
                    <tr>
                        <th>Number</th>
                        <th>Customer</th>
                        <th>Status</th>
                        <th class="text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recent as $row)
                        <tr>
                            <td><a href="{{ route('accounting.receivables.receipts.show', $row) }}" class="font-mono text-sky-300">{{ $row->receipt_number }}</a></td>
                            <td>{{ $row->customer?->name }}</td>
                            <td><span class="badge">{{ ucfirst($row->status) }}</span></td>
                            <td class="text-right font-mono">{{ number_format((float) $row->amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-ss-muted">No receipts yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
