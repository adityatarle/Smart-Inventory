@extends('layouts.app')
@section('title', 'Dispatches')
@section('heading', 'Dispatches')
@section('subheading', 'Sales order stock-out documents')
@section('breadcrumb', 'SmartStock / Sales / Dispatches')

@section('content')
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <form method="GET" class="grid flex-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
        <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Search DSP / SO / tracking">
        <select name="status" class="input">
            <option value="">All statuses</option>
            @foreach(['draft','posted','cancelled'] as $status)
                <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
            @endforeach
        </select>
        <select name="warehouse_id" class="input">
            <option value="">All warehouses</option>
            @foreach($warehouses as $warehouse)
                <option value="{{ $warehouse->id }}" @selected(request('warehouse_id') == $warehouse->id)>{{ $warehouse->name }}</option>
            @endforeach
        </select>
        <button class="btn-secondary">Filter</button>
    </form>
</div>

<div class="ss-card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Dispatch #</th>
                    <th>Sales order</th>
                    <th>Customer</th>
                    <th>Date</th>
                    <th>Tracking</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($dispatches as $dispatch)
                    <tr>
                        <td class="font-medium">{{ $dispatch->dispatch_number }}</td>
                        <td>{{ $dispatch->salesOrder?->order_number }}</td>
                        <td>{{ $dispatch->customer?->name ?: $dispatch->salesOrder?->customer_name }}</td>
                        <td>{{ optional($dispatch->dispatch_date)->format('Y-m-d') }}</td>
                        <td>{{ $dispatch->tracking_number ?: '—' }}</td>
                        <td><span class="badge {{ $dispatch->statusBadgeClass() }}">{{ $dispatch->statusLabel() }}</span></td>
                        <td class="text-right"><a href="{{ route('dispatches.show', $dispatch) }}" class="text-teal-300">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-ss-muted">No dispatches yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $dispatches->links() }}</div>
@endsection
