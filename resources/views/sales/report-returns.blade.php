@extends('layouts.app')
@section('title', 'Sales Returns Report')
@section('heading', 'Sales Returns Report')
@section('breadcrumb', 'SmartStock / Sales / Reports / Returns')
@section('content')
@include('sales._report-filters', ['export' => true])
<div class="ss-card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead><tr><th>Return</th><th>SO</th><th>Customer</th><th>Warehouse</th><th>Status</th><th>Date</th><th>Restock</th><th>Credit note</th><th></th></tr></thead>
            <tbody>
                @forelse($returns as $return)
                    <tr>
                        <td class="font-mono text-xs">{{ $return->return_number }}</td>
                        <td>{{ $return->salesOrder?->order_number }}</td>
                        <td>{{ $return->customer?->name }}</td>
                        <td>{{ $return->warehouse?->name }}</td>
                        <td>{{ $return->statusLabel() }}</td>
                        <td>{{ optional($return->return_date)->format('Y-m-d') }}</td>
                        <td>{{ $return->items->sum('restock_quantity') }}</td>
                        <td>{{ $return->credit_note_reference ?: '—' }}</td>
                        <td class="text-right"><a href="{{ route('sales-returns.show', $return) }}" class="text-teal-300">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="py-6 text-center text-ss-muted">No rows.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $returns->links() }}</div>
@endsection
