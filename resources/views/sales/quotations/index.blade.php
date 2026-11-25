@extends('layouts.app')
@section('title', 'Quotations')
@section('heading', 'Quotations')
@section('subheading', 'Customer quotes before sales confirmation')
@section('breadcrumb', 'SmartStock / Sales / Quotations')

@section('content')
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <form method="GET" class="grid flex-1 gap-2 sm:grid-cols-2 lg:grid-cols-5">
        <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Search number or customer">
        <select name="status" class="input">
            <option value="">All statuses</option>
            @foreach($statuses as $status)
                <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
            @endforeach
        </select>
        <select name="customer_id" class="input">
            <option value="">All customers</option>
            @foreach($customers as $customer)
                <option value="{{ $customer->id }}" @selected(request('customer_id') == $customer->id)>{{ $customer->name }}</option>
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
    @if($canManage)
        <a href="{{ route('quotations.create') }}" class="btn-primary shrink-0 justify-center">New quotation</a>
    @endif
</div>

<div class="ss-card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Number</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Warehouse</th>
                    <th>Valid until</th>
                    <th>Status</th>
                    <th>Total</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($quotations as $quotation)
                    <tr>
                        <td class="font-medium">{{ $quotation->quotation_number }}</td>
                        <td>{{ optional($quotation->quotation_date)->format('Y-m-d') ?: '—' }}</td>
                        <td>{{ $quotation->customer?->name }}</td>
                        <td>{{ $quotation->warehouse?->name }}</td>
                        <td>{{ optional($quotation->valid_until)->format('Y-m-d') ?: '—' }}</td>
                        <td><span class="badge {{ $quotation->statusBadgeClass() }}">{{ $quotation->statusLabel() }}</span></td>
                        <td>${{ number_format($quotation->total, 2) }}</td>
                        <td class="text-right"><a href="{{ route('quotations.show', $quotation) }}" class="text-teal-300">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-8 text-center text-ss-muted">No quotations found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $quotations->links() }}</div>
@endsection
