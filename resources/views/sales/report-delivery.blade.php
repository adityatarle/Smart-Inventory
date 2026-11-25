@extends('layouts.app')
@section('title', 'Delivery Performance')
@section('heading', 'Delivery Performance')
@section('breadcrumb', 'SmartStock / Sales / Reports / Deliveries')
@section('content')
@include('sales._report-filters')

<div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
    @foreach([
        ['Total', $summary['total']],
        ['In flight', $summary['in_flight']],
        ['Delivered', $summary['delivered']],
        ['Failed', $summary['failed']],
        ['Returned', $summary['returned']],
    ] as [$label, $value])
        <div class="ss-card p-4">
            <p class="text-xs text-ss-muted">{{ $label }}</p>
            <p class="mt-1 text-xl font-semibold">{{ $value }}</p>
        </div>
    @endforeach
</div>

<div class="ss-card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead><tr><th>Delivery</th><th>Dispatch</th><th>SO</th><th>Customer</th><th>Status</th><th>Delivered</th><th></th></tr></thead>
            <tbody>
                @forelse($deliveries as $delivery)
                    <tr>
                        <td class="font-mono text-xs">{{ $delivery->delivery_number }}</td>
                        <td>{{ $delivery->dispatch?->dispatch_number }}</td>
                        <td>{{ $delivery->salesOrder?->order_number }}</td>
                        <td>{{ $delivery->customer?->name }}</td>
                        <td><span class="badge {{ $delivery->statusBadgeClass() }}">{{ $delivery->statusLabel() }}</span></td>
                        <td>{{ optional($delivery->delivered_at)->format('Y-m-d H:i') ?: '—' }}</td>
                        <td class="text-right"><a href="{{ route('deliveries.show', $delivery) }}" class="text-teal-300">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-6 text-center text-ss-muted">No rows.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $deliveries->links() }}</div>
@endsection
