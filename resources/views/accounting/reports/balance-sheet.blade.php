@extends('layouts.app')
@section('title', 'Balance Sheet')
@section('heading', 'Balance Sheet')
@section('subheading', 'As-of statement from posted journals')
@section('breadcrumb', 'SmartStock / Accounting / Reports / Balance Sheet')

@section('content')
<form method="GET" class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <input type="date" name="as_of" value="{{ request('as_of', $report['as_of']) }}" class="input">
        <button class="btn-secondary">Apply</button>
        @if(auth()->user()?->hasPermission('financial_reports.export'))
            <a class="btn-secondary" href="{{ route('accounting.reports.balance-sheet.export', request()->query()) }}">CSV</a>
        @endif
        <a class="btn-secondary" target="_blank" href="{{ route('accounting.reports.balance-sheet.print', request()->query()) }}">Print</a>
    </div>
</form>

@if(! $report['is_balanced'])
    <div class="mb-4 rounded-lg border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-rose-200">
        Assets ≠ Liabilities + Equity. Difference: {{ number_format((float) $report['imbalance'], 2) }} (not forced)
    </div>
@endif

@foreach(['assets' => 'Assets', 'liabilities' => 'Liabilities', 'equity' => 'Equity'] as $key => $title)
    <div class="card overflow-hidden mb-4">
        <div class="border-b border-white/10 px-4 py-3 font-semibold">{{ $title }}</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead><tr><th>Code</th><th>Account</th><th>Section</th><th class="text-right">Amount</th></tr></thead>
                <tbody>
                    @forelse($report[$key] as $row)
                        <tr>
                            <td class="font-mono">
                                @if($row->id)
                                    <a class="text-sky-300" href="{{ route('accounting.general-ledger.index', ['account_id' => $row->id, 'to' => $report['as_of']]) }}">{{ $row->code }}</a>
                                @else
                                    {{ $row->code }}
                                @endif
                            </td>
                            <td>{{ $row->name }}</td>
                            <td>{{ $row->section }}</td>
                            <td class="text-right font-mono">{{ number_format((float) $row->amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-ss-muted">None</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="font-semibold">
                        <td colspan="3">Total {{ $title }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $report['totals'][$key], 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
@endforeach

@if($report['unclassified']->isNotEmpty())
    <div class="card overflow-hidden mb-4 border border-amber-500/30">
        <div class="border-b border-white/10 px-4 py-3 font-semibold text-amber-200">Unclassified accounts</div>
        <div class="table-wrap border-0">
            <table class="data">
                <tbody>
                    @foreach($report['unclassified'] as $row)
                        <tr>
                            <td class="font-mono">{{ $row->code }}</td>
                            <td>{{ $row->name }}</td>
                            <td>{{ $row->nature }}</td>
                            <td class="text-right font-mono">{{ number_format((float) $row->amount, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<div class="card p-4 text-sm text-ss-muted space-y-1">
    @foreach($report['notes'] as $note)
        <div>• {{ $note }}</div>
    @endforeach
</div>
@endsection
