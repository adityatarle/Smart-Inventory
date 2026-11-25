@extends('layouts.app')
@section('title', 'Accounting Periods')
@section('heading', 'Accounting Periods')
@section('subheading', 'Open and close posting periods')
@section('breadcrumb', 'SmartStock / Accounting / Periods')

@section('content')
@php $canManage = auth()->user()->hasPermission('accounting_periods.manage'); @endphp

<div class="ss-page-toolbar">
    <form method="GET" class="w-full">
        <div class="grid w-full gap-2 sm:grid-cols-3">
            <select name="fiscal_year_id" class="input">
                <option value="">All fiscal years</option>
                @foreach($years as $year)
                    <option value="{{ $year->id }}" @selected((string) request('fiscal_year_id') === (string) $year->id)>{{ $year->name }}</option>
                @endforeach
            </select>
            <select name="status" class="input">
                <option value="">All statuses</option>
                <option value="open" @selected(request('status') === 'open')>Open</option>
                <option value="closed" @selected(request('status') === 'closed')>Closed</option>
            </select>
            <button class="btn-secondary">Filter</button>
        </div>
    </form>
</div>

<div class="card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Fiscal year</th>
                    <th>Period</th>
                    <th>Dates</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach($periods as $period)
                    <tr>
                        <td>{{ $period->fiscalYear?->name }}</td>
                        <td>{{ $period->name }}</td>
                        <td>{{ $period->starts_on->format('d M Y') }} – {{ $period->ends_on->format('d M Y') }}</td>
                        <td><span class="badge">{{ ucfirst($period->status) }}</span></td>
                        <td>
                            @if($canManage)
                                @if(! $period->is_closed)
                                    <form method="POST" action="{{ route('accounting.periods.close', $period) }}" class="inline" onsubmit="return confirm('Close this period?')">
                                        @csrf
                                        <button class="font-semibold text-amber-300">Close</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('accounting.periods.reopen', $period) }}" class="inline" onsubmit="return confirm('Reopen this period? This is audited.')">
                                        @csrf
                                        <button class="font-semibold text-teal-300">Reopen</button>
                                    </form>
                                @endif
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $periods->links() }}</div>
</div>
@endsection
