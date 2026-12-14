@extends('layouts.app')
@section('title', 'Profit & Loss')
@section('heading', 'Profit & Loss')
@section('subheading', 'Period movements from posted income and expense accounts')
@section('breadcrumb', 'SmartStock / Accounting / Reports / P&L')

@section('content')
<form method="GET" class="ss-page-toolbar mb-4">
    <div class="grid w-full gap-2 sm:grid-cols-6">
        <select name="fiscal_year_id" class="input">
            <option value="">Fiscal year</option>
            @foreach($fiscalYears as $fy)
                <option value="{{ $fy->id }}" @selected((string) request('fiscal_year_id') === (string) $fy->id)>{{ $fy->name }}</option>
            @endforeach
        </select>
        <input type="date" name="from" value="{{ request('from', $report['from']) }}" class="input">
        <input type="date" name="to" value="{{ request('to', $report['to']) }}" class="input">
        <input type="date" name="compare_from" value="{{ request('compare_from') }}" class="input" title="Compare from">
        <input type="date" name="compare_to" value="{{ request('compare_to') }}" class="input" title="Compare to">
        <div class="flex gap-2">
            <button class="btn-secondary">Apply</button>
            @if(auth()->user()?->hasPermission('financial_reports.export'))
                <a class="btn-secondary" href="{{ route('accounting.reports.profit-loss.export', request()->query()) }}">CSV</a>
            @endif
            <a class="btn-secondary" target="_blank" href="{{ route('accounting.reports.profit-loss.print', request()->query()) }}">Print</a>
        </div>
    </div>
</form>

<div class="mb-4 grid gap-4 sm:grid-cols-3">
    <x-kpi-card label="Total income" :value="number_format((float) $report['totals']['total_income'], 2)" icon="trending-up" tone="info" />
    <x-kpi-card label="Total expenses" :value="number_format((float) $report['totals']['total_expenses'], 2)" icon="trending-down" tone="secondary" />
    <x-kpi-card label="Net profit/(loss)" :value="number_format((float) $report['net_profit'], 2)" icon="scale" tone="primary" />
</div>

@foreach($report['sections'] as $section => $rows)
    @if($rows->isNotEmpty())
        <div class="card overflow-hidden mb-4">
            <div class="border-b border-white/10 px-4 py-3 font-semibold">{{ str_replace('_', ' ', ucfirst($section)) }}</div>
            <div class="table-wrap border-0">
                <table class="data">
                    <thead><tr><th>Code</th><th>Account</th><th>Group</th><th class="text-right">Amount</th></tr></thead>
                    <tbody>
                        @foreach($rows as $row)
                            <tr>
                                <td class="font-mono"><a class="text-sky-300" href="{{ route('accounting.general-ledger.index', ['account_id' => $row->id, 'from' => $report['from'], 'to' => $report['to']]) }}">{{ $row->code }}</a></td>
                                <td>{{ $row->name }}</td>
                                <td>{{ $row->group ?: '—' }}</td>
                                <td class="text-right font-mono">{{ number_format((float) $row->amount, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endforeach

@if($report['comparison'])
    <div class="card overflow-hidden">
        <div class="border-b border-white/10 px-4 py-3 font-semibold">Comparison {{ $report['comparison']['compare_from'] }} → {{ $report['comparison']['compare_to'] }}</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead><tr><th>Metric</th><th class="text-right">Current</th><th class="text-right">Prior</th><th class="text-right">Diff</th><th class="text-right">%</th></tr></thead>
                <tbody>
                    @foreach($report['comparison']['lines'] as $key => $line)
                        <tr>
                            <td>{{ str_replace('_', ' ', $key) }}</td>
                            <td class="text-right font-mono">{{ number_format((float) $line['current'], 2) }}</td>
                            <td class="text-right font-mono">{{ number_format((float) $line['comparison'], 2) }}</td>
                            <td class="text-right font-mono">{{ number_format((float) $line['absolute'], 2) }}</td>
                            <td class="text-right font-mono">{{ $line['percent'] === null ? 'n/a' : number_format((float) $line['percent'], 2).'%' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
