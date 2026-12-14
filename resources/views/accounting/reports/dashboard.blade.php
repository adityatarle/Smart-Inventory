@extends('layouts.app')
@section('title', 'Financial Dashboard')
@section('heading', 'Financial Dashboard')
@section('subheading', 'Database-driven KPIs — period movements vs as-of balances')
@section('breadcrumb', 'SmartStock / Accounting / Reports / Dashboard')

@section('content')
<form method="GET" class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <input type="date" name="from" value="{{ request('from', $dashboard['from']) }}" class="input">
        <input type="date" name="to" value="{{ request('to', $dashboard['to']) }}" class="input">
        <button class="btn-secondary">Apply</button>
    </div>
</form>

@if(! $dashboard['balance_sheet_ok'])
    <div class="mb-4 rounded-lg border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-rose-200">
        Balance Sheet imbalance as of {{ $dashboard['to'] }}: {{ number_format((float) $dashboard['balance_sheet_imbalance'], 2) }}
    </div>
@endif

<div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    @foreach($dashboard['kpis'] as $kpi)
        <div class="card p-4">
            <div class="text-xs uppercase tracking-wide text-ss-muted">{{ $kpi['label'] }} <span class="opacity-70">({{ $kpi['basis'] }})</span></div>
            <div class="mt-2 text-2xl font-semibold font-mono">{{ is_numeric($kpi['value']) ? number_format((float) $kpi['value'], 2) : $kpi['value'] }}</div>
        </div>
    @endforeach
</div>

<div class="grid gap-4 xl:grid-cols-2">
    <div class="card p-4">
        <div class="font-semibold mb-3">Revenue vs expenses (monthly)</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead><tr><th>Month</th><th class="text-right">Income</th><th class="text-right">Expense</th></tr></thead>
                <tbody>
                    @forelse($dashboard['charts']['revenue_vs_expenses'] as $row)
                        <tr>
                            <td>{{ $row['month'] }}</td>
                            <td class="text-right font-mono">{{ number_format((float) $row['income'], 2) }}</td>
                            <td class="text-right font-mono">{{ number_format((float) $row['expense'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-ss-muted">No data</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="card p-4">
        <div class="font-semibold mb-3">Monthly profit/loss</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead><tr><th>Month</th><th class="text-right">Profit</th></tr></thead>
                <tbody>
                    @forelse($dashboard['charts']['monthly_profit'] as $row)
                        <tr>
                            <td>{{ $row['month'] }}</td>
                            <td class="text-right font-mono">{{ number_format((float) $row['profit'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="text-ss-muted">No data</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="card p-4">
        <div class="font-semibold mb-3">Receivables vs payables (as-of)</div>
        <div class="text-sm">AR: <span class="font-mono">{{ number_format((float) $dashboard['charts']['ar_vs_ap']['receivables'], 2) }}</span></div>
        <div class="text-sm mt-1">AP: <span class="font-mono">{{ number_format((float) $dashboard['charts']['ar_vs_ap']['payables'], 2) }}</span></div>
    </div>
    <div class="card p-4">
        <div class="font-semibold mb-3">Cash & bank trend</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead><tr><th>Month</th><th class="text-right">Bank</th><th class="text-right">Cash</th></tr></thead>
                <tbody>
                    @foreach($dashboard['charts']['cash_bank_trend'] as $row)
                        <tr>
                            <td>{{ $row['month'] }}</td>
                            <td class="text-right font-mono">{{ number_format((float) $row['bank'], 2) }}</td>
                            <td class="text-right font-mono">{{ number_format((float) $row['cash'], 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
