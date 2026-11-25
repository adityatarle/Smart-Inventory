@extends('layouts.app')
@section('title', 'Sales Returns')
@section('heading', 'Sales Returns')
@section('subheading', 'Restock accepted returns via InventoryService')
@section('breadcrumb', 'SmartStock / Sales / Returns')

@section('content')
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <form method="GET" class="grid flex-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
        <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Search SRN / SO / credit note">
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
                    <th>Return #</th>
                    <th>Sales order</th>
                    <th>Customer</th>
                    <th>Date</th>
                    <th>Credit note</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($returns as $return)
                    <tr>
                        <td class="font-medium">{{ $return->return_number }}</td>
                        <td>{{ $return->salesOrder?->order_number }}</td>
                        <td>{{ $return->customer?->name ?: $return->salesOrder?->customer_name }}</td>
                        <td>{{ optional($return->return_date)->format('Y-m-d') }}</td>
                        <td>{{ $return->credit_note_reference ?: '—' }}</td>
                        <td><span class="badge {{ $return->statusBadgeClass() }}">{{ $return->statusLabel() }}</span></td>
                        <td class="text-right"><a href="{{ route('sales-returns.show', $return) }}" class="text-teal-300">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-ss-muted">No sales returns yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $returns->links() }}</div>
@endsection
