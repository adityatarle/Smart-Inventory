@extends('layouts.app')
@section('title', 'Trial Balance')
@section('heading', 'Trial Balance')
@section('subheading', 'Opening / period / closing — posted journals only')
@section('breadcrumb', 'SmartStock / Accounting / Reports / Trial Balance')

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
        <select name="group_id" class="input">
            <option value="">All groups</option>
            @foreach($groups as $group)
                <option value="{{ $group->id }}" @selected((string) request('group_id') === (string) $group->id)>{{ $group->name }}</option>
            @endforeach
        </select>
        <button class="btn-secondary">Apply</button>
        <div class="flex gap-2">
            @if(auth()->user()?->hasPermission('financial_reports.export'))
                <a class="btn-secondary" href="{{ route('accounting.reports.trial-balance.export', request()->query()) }}">CSV</a>
            @endif
            <a class="btn-secondary" target="_blank" href="{{ route('accounting.reports.trial-balance.print', request()->query()) }}">Print</a>
        </div>
    </div>
</form>

@if(! $report['is_balanced'])
    <div class="mb-4 rounded-lg border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-rose-200">
        Trial Balance imbalance: {{ number_format((float) $report['imbalance'], 2) }} (not adjusted)
    </div>
@endif

<div class="card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Account</th>
                    <th>Group</th>
                    <th class="text-right">Open Dr</th>
                    <th class="text-right">Open Cr</th>
                    <th class="text-right">Period Dr</th>
                    <th class="text-right">Period Cr</th>
                    <th class="text-right">Close Dr</th>
                    <th class="text-right">Close Cr</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['rows'] as $row)
                    <tr>
                        <td class="font-mono">
                            <a class="text-sky-300" href="{{ route('accounting.general-ledger.index', ['account_id' => $row->id, 'from' => $report['from'], 'to' => $report['to']]) }}">{{ $row->code }}</a>
                        </td>
                        <td>{{ $row->name }}</td>
                        <td>{{ $row->group ?: '—' }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $row->opening_debit, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $row->opening_credit, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $row->period_debit, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $row->period_credit, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $row->closing_debit, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $row->closing_credit, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-ss-muted">No posted movements for filters.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="font-semibold">
                    <td colspan="3">Totals</td>
                    <td class="text-right font-mono">{{ number_format((float) $report['totals']['opening_debit'], 2) }}</td>
                    <td class="text-right font-mono">{{ number_format((float) $report['totals']['opening_credit'], 2) }}</td>
                    <td class="text-right font-mono">{{ number_format((float) $report['totals']['period_debit'], 2) }}</td>
                    <td class="text-right font-mono">{{ number_format((float) $report['totals']['period_credit'], 2) }}</td>
                    <td class="text-right font-mono">{{ number_format((float) $report['totals']['closing_debit'], 2) }}</td>
                    <td class="text-right font-mono">{{ number_format((float) $report['totals']['closing_credit'], 2) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endsection
