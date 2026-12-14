@extends('layouts.app')
@section('title', 'Period Comparison')
@section('heading', 'Financial Period Comparison')
@section('subheading', 'Absolute and percentage differences — zero prior values show n/a')
@section('breadcrumb', 'SmartStock / Accounting / Reports / Comparison')

@section('content')
<form method="GET" class="ss-page-toolbar mb-4">
    <div class="grid w-full gap-2 sm:grid-cols-6">
        <select name="mode" class="input">
            <option value="month" @selected($mode === 'month')>Month vs prior</option>
            <option value="quarter" @selected($mode === 'quarter')>Quarter vs prior</option>
            <option value="year" @selected($mode === 'year')>Year vs prior</option>
            <option value="custom" @selected($mode === 'custom')>Custom</option>
        </select>
        <input type="date" name="as_of" value="{{ request('as_of', now()->toDateString()) }}" class="input">
        <input type="date" name="from" value="{{ request('from', $report['from']) }}" class="input">
        <input type="date" name="to" value="{{ request('to', $report['to']) }}" class="input">
        <input type="date" name="compare_from" value="{{ request('compare_from', $report['comparison']['compare_from'] ?? '') }}" class="input">
        <div class="flex gap-2">
            <input type="date" name="compare_to" value="{{ request('compare_to', $report['comparison']['compare_to'] ?? '') }}" class="input">
            <button class="btn-secondary">Apply</button>
        </div>
    </div>
</form>

<div class="mb-4 grid gap-4 sm:grid-cols-3">
    <x-kpi-card label="Current net" :value="number_format((float) $report['net_profit'], 2)" icon="scale" tone="primary" />
    <x-kpi-card label="Prior net" :value="number_format((float) ($report['comparison']['prior_net_profit'] ?? 0), 2)" icon="scale" tone="secondary" />
    <x-kpi-card label="Diff" :value="number_format((float) ($report['comparison']['lines']['net_profit']['absolute'] ?? 0), 2)" icon="git-compare" tone="info" />
</div>

<div class="card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead><tr><th>Metric</th><th class="text-right">Current</th><th class="text-right">Comparison</th><th class="text-right">Absolute</th><th class="text-right">%</th></tr></thead>
            <tbody>
                @foreach(($report['comparison']['lines'] ?? []) as $key => $line)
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
@endsection
