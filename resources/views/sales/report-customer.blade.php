@extends('layouts.app')
@section('title', 'Customer-wise Sales')
@section('heading', 'Customer-wise Sales')
@section('breadcrumb', 'SmartStock / Sales / Reports / Customer-wise')
@section('content')
@include('sales._report-filters')
<div class="ss-card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead><tr><th>Customer</th><th>Orders</th><th>Value</th></tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td>{{ $row->customer?->name ?: '—' }}</td>
                        <td>{{ $row->orders }}</td>
                        <td>${{ number_format($row->ordered_value, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="py-6 text-center text-ss-muted">No rows.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
