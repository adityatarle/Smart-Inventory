@extends('layouts.app')
@section('title', 'Pick & Pack')
@section('heading', 'Pick & Pack')
@section('subheading', 'Warehouse picking and packing lists')
@section('breadcrumb', 'SmartStock / Sales / Fulfilment')

@section('content')
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <form method="GET" class="grid flex-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
        <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Search pick # or SO #">
        <select name="status" class="input">
            <option value="">All statuses</option>
            @foreach($statuses as $status)
                <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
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
                    <th>Pick #</th>
                    <th>Sales order</th>
                    <th>Customer</th>
                    <th>Warehouse</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($pickLists as $pickList)
                    <tr>
                        <td class="font-medium">{{ $pickList->pick_number }}</td>
                        <td>{{ $pickList->salesOrder?->order_number ?: '—' }}</td>
                        <td>{{ $pickList->salesOrder?->customer?->name ?: $pickList->salesOrder?->customer_name }}</td>
                        <td>{{ $pickList->warehouse?->name }}</td>
                        <td><span class="badge {{ $pickList->statusBadgeClass() }}">{{ $pickList->statusLabel() }}</span></td>
                        <td class="text-right"><a href="{{ route('pick-lists.show', $pickList) }}" class="text-teal-300">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-ss-muted">No pick lists yet. Generate one from a reserved sales order.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $pickLists->links() }}</div>
@endsection
