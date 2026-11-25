@extends('layouts.app')
@section('title', 'Fiscal Years')
@section('heading', 'Fiscal Years')
@section('subheading', 'Indian FY convention default: April–March')
@section('breadcrumb', 'SmartStock / Accounting / Fiscal Years')

@section('content')
@php $canManage = auth()->user()->hasPermission('fiscal_years.manage'); @endphp

<div class="ss-page-toolbar mb-4">
    @if($canManage)
        <a href="{{ route('accounting.fiscal-years.create') }}" class="btn-primary">New fiscal year</a>
    @endif
    <p class="text-sm text-ss-muted">Suggested next: {{ $suggestion['name'] }} ({{ $suggestion['starts_on'] }} → {{ $suggestion['ends_on'] }})</p>
</div>

<div class="card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Start</th>
                    <th>End</th>
                    <th>Periods</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($years as $year)
                    <tr>
                        <td>{{ $year->name }}</td>
                        <td>{{ $year->starts_on->format('d M Y') }}</td>
                        <td>{{ $year->ends_on->format('d M Y') }}</td>
                        <td>{{ $year->periods_count }}</td>
                        <td><span class="badge">{{ ucfirst($year->status) }}</span></td>
                        <td><a href="{{ route('accounting.fiscal-years.show', $year) }}" class="font-semibold text-sky-300">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-ss-muted">No fiscal years yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $years->links() }}</div>
</div>
@endsection
