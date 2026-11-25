@extends('layouts.app')
@section('title', $fiscalYear->name)
@section('heading', $fiscalYear->name)
@section('subheading', $fiscalYear->starts_on->format('d M Y').' → '.$fiscalYear->ends_on->format('d M Y'))
@section('breadcrumb', 'SmartStock / Accounting / Fiscal Years')

@section('content')
@php $canManage = auth()->user()->hasPermission('fiscal_years.manage'); @endphp

<div class="ss-page-toolbar mb-4">
    <a href="{{ route('accounting.fiscal-years.index') }}" class="btn-secondary">Back</a>
    @if($canManage)
        @if(! $fiscalYear->is_closed)
            <form method="POST" action="{{ route('accounting.fiscal-years.close', $fiscalYear) }}" onsubmit="return confirm('Close this fiscal year?')">
                @csrf
                <button class="btn-secondary">Close year</button>
            </form>
        @else
            <form method="POST" action="{{ route('accounting.fiscal-years.reopen', $fiscalYear) }}" onsubmit="return confirm('Reopen this closed fiscal year? This is audited.')">
                @csrf
                <button class="btn-primary">Reopen year</button>
            </form>
        @endif
    @endif
</div>

<div class="card overflow-hidden">
    <div class="border-b border-white/10 px-4 py-3 font-semibold">Accounting periods</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Name</th>
                    <th>Start</th>
                    <th>End</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($fiscalYear->periods as $period)
                    <tr>
                        <td>{{ $period->period_number }}</td>
                        <td>{{ $period->name }}</td>
                        <td>{{ $period->starts_on->format('d M Y') }}</td>
                        <td>{{ $period->ends_on->format('d M Y') }}</td>
                        <td><span class="badge">{{ ucfirst($period->status) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
