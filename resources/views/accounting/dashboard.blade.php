@extends('layouts.app')
@section('title', 'Accounting')
@section('heading', 'Accounting Dashboard')
@section('subheading', 'Double-entry foundation, journals and ledger')
@section('breadcrumb', 'SmartStock / Accounting')

@section('content')
@php $s = $summary; @endphp

<div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-kpi-card label="Open Fiscal Year" :value="$s['open_fiscal_year']?->name ?? '—'" icon="calendar-range" tone="primary" />
    <x-kpi-card label="Open Periods" :value="number_format($s['open_periods'])" icon="calendar-days" tone="info" />
    <x-kpi-card label="Draft Journals" :value="number_format($s['draft_journals'])" icon="file-pen" tone="secondary" />
    <x-kpi-card label="Posted Journals" :value="number_format($s['posted_journals'])" icon="badge-check" tone="success" />
</div>

<div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-kpi-card label="Active Accounts" :value="number_format($s['active_accounts'])" icon="book-open" tone="primary" />
    <x-kpi-card label="Postable Accounts" :value="number_format($s['postable_accounts'])" icon="list-checks" tone="info" />
    <x-kpi-card label="Posted Debits" :value="number_format((float) $s['posted_debit_total'], 2)" icon="arrow-down-left" tone="secondary" />
    <x-kpi-card label="Posted Credits" :value="number_format((float) $s['posted_credit_total'], 2)" icon="arrow-up-right" tone="secondary" />
</div>

<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('accounting.journals.create') }}" class="btn-primary">New journal</a>
        <a href="{{ route('accounting.accounts.index') }}" class="btn-secondary">Chart of accounts</a>
        <a href="{{ route('accounting.general-ledger.index') }}" class="btn-secondary">General ledger</a>
        <a href="{{ route('accounting.fiscal-years.create') }}" class="btn-secondary">New fiscal year</a>
    </div>
</div>

<div class="card overflow-hidden">
    <div class="border-b border-white/10 px-4 py-3 font-semibold">Recent journals</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Number</th>
                    <th>Date</th>
                    <th>Status</th>
                    <th>Debit</th>
                    <th>Credit</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($s['recent_journals'] as $journal)
                    <tr>
                        <td class="font-mono text-sm">{{ $journal->entry_number }}</td>
                        <td>{{ $journal->entry_date?->format('d M Y') }}</td>
                        <td><span class="badge">{{ ucfirst($journal->status) }}</span></td>
                        <td class="text-right">{{ number_format((float) $journal->total_debit, 2) }}</td>
                        <td class="text-right">{{ number_format((float) $journal->total_credit, 2) }}</td>
                        <td><a href="{{ route('accounting.journals.show', $journal) }}" class="font-semibold text-sky-300">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-ss-muted">No journals yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
