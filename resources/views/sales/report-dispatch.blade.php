@extends('layouts.app')
@section('title', 'Dispatch Register')
@section('heading', 'Dispatch Register')
@section('breadcrumb', 'SmartStock / Sales / Reports / Dispatches')
@section('content')
@include('sales._report-filters', ['export' => true])
<div class="ss-card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead><tr><th>Dispatch</th><th>SO</th><th>Customer</th><th>Warehouse</th><th>Status</th><th>Date</th><th>Tracking</th><th></th></tr></thead>
            <tbody>
                @forelse($dispatches as $dispatch)
                    <tr>
                        <td class="font-mono text-xs">{{ $dispatch->dispatch_number }}</td>
                        <td>{{ $dispatch->salesOrder?->order_number }}</td>
                        <td>{{ $dispatch->customer?->name }}</td>
                        <td>{{ $dispatch->warehouse?->name }}</td>
                        <td>{{ $dispatch->statusLabel() }}</td>
                        <td>{{ optional($dispatch->dispatch_date)->format('Y-m-d') }}</td>
                        <td>{{ $dispatch->tracking_number ?: '—' }}</td>
                        <td class="text-right"><a href="{{ route('dispatches.show', $dispatch) }}" class="text-teal-300">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-6 text-center text-ss-muted">No rows.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $dispatches->links() }}</div>
@endsection
