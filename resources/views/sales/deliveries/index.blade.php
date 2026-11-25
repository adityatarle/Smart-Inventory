@extends('layouts.app')
@section('title', 'Deliveries')
@section('heading', 'Deliveries')
@section('subheading', 'Post-dispatch logistics tracking (no stock impact)')
@section('breadcrumb', 'SmartStock / Sales / Deliveries')

@section('content')
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <form method="GET" class="grid flex-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
        <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Search DEL / DSP / SO / tracking">
        <select name="status" class="input">
            <option value="">All statuses</option>
            @foreach($statuses as $status)
                <option value="{{ $status }}" @selected(request('status') === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>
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
                    <th>Delivery #</th>
                    <th>Dispatch</th>
                    <th>Sales order</th>
                    <th>Customer</th>
                    <th>Tracking</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($deliveries as $delivery)
                    <tr>
                        <td class="font-medium">{{ $delivery->delivery_number }}</td>
                        <td>{{ $delivery->dispatch?->dispatch_number }}</td>
                        <td>{{ $delivery->salesOrder?->order_number }}</td>
                        <td>{{ $delivery->customer?->name ?: $delivery->salesOrder?->customer_name }}</td>
                        <td>{{ $delivery->tracking_number ?: '—' }}</td>
                        <td><span class="badge {{ $delivery->statusBadgeClass() }}">{{ $delivery->statusLabel() }}</span></td>
                        <td class="text-right"><a href="{{ route('deliveries.show', $delivery) }}" class="text-teal-300">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-ss-muted">No delivery trackings yet. Start from a posted dispatch.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $deliveries->links() }}</div>
@endsection
