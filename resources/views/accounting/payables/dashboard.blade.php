@extends('layouts.app')
@section('title', 'Accounts Payable')
@section('heading', 'Accounts Payable')
@section('subheading', 'Supplier bills, payments, ageing and statements')
@section('breadcrumb', 'SmartStock / Accounting / Payables')

@section('content')
<div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-kpi-card label="Open bills" :value="$openBills" icon="file-stack" tone="primary" />
    <x-kpi-card label="Outstanding" :value="number_format((float) $outstanding, 2)" icon="hand-coins" tone="info" />
    <x-kpi-card label="Draft payments" :value="$draftPayments" icon="clipboard" tone="secondary" />
    <x-kpi-card label="Posted payments" :value="$postedPayments" icon="check-circle" tone="success" />
</div>

<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        @if(auth()->user()->hasPermission('supplier_bills.create'))
            <a href="{{ route('accounting.payables.bills.create') }}" class="btn-primary">New bill</a>
        @endif
        @if(auth()->user()->hasPermission('supplier_payments.create'))
            <a href="{{ route('accounting.payables.payments.create') }}" class="btn-secondary">New payment</a>
        @endif
        @if(auth()->user()->hasPermission('purchase_debit_notes.create'))
            <a href="{{ route('accounting.payables.debit-notes.create') }}" class="btn-secondary">New debit note</a>
        @endif
        @if(auth()->user()->hasPermission('purchase_debit_notes.view'))
            <a href="{{ route('accounting.payables.debit-notes.index') }}" class="btn-secondary">Debit notes</a>
        @endif
        <a href="{{ route('accounting.payables.ageing.index') }}" class="btn-secondary">Ageing</a>
        <a href="{{ route('accounting.payables.statements.index') }}" class="btn-secondary">Statements</a>
    </div>
</div>

<div class="mb-6 grid gap-4 lg:grid-cols-2">
    <div class="card overflow-hidden">
        <div class="border-b border-white/10 px-4 py-3 font-semibold">Ageing totals</div>
        <div class="table-wrap border-0">
            <table class="data">
                <tbody>
                    <tr><td>Current</td><td class="text-right font-mono">{{ number_format((float) $ageingTotals['current'], 2) }}</td></tr>
                    <tr><td>1–30</td><td class="text-right font-mono">{{ number_format((float) $ageingTotals['1_30'], 2) }}</td></tr>
                    <tr><td>31–60</td><td class="text-right font-mono">{{ number_format((float) $ageingTotals['31_60'], 2) }}</td></tr>
                    <tr><td>61–90</td><td class="text-right font-mono">{{ number_format((float) $ageingTotals['61_90'], 2) }}</td></tr>
                    <tr><td>Over 90</td><td class="text-right font-mono">{{ number_format((float) $ageingTotals['over_90'], 2) }}</td></tr>
                    <tr class="font-semibold"><td>Total</td><td class="text-right font-mono">{{ number_format((float) $ageingTotals['grand'], 2) }}</td></tr>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card overflow-hidden">
        <div class="border-b border-white/10 px-4 py-3 font-semibold">Recent bills</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead><tr><th>Number</th><th>Supplier</th><th>Status</th><th class="text-right">Total</th></tr></thead>
                <tbody>
                    @forelse($recentBills as $row)
                        <tr>
                            <td><a class="font-mono text-sky-300" href="{{ route('accounting.payables.bills.show', $row) }}">{{ $row->bill_number }}</a></td>
                            <td>{{ $row->supplier?->name }}</td>
                            <td><span class="badge">{{ str_replace('_',' ', $row->status) }}</span></td>
                            <td class="text-right font-mono">{{ number_format((float) $row->total_amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-ss-muted">No bills yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
