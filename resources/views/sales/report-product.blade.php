@extends('layouts.app')
@section('title', 'Product-wise Sales')
@section('heading', 'Product-wise Sales')
@section('breadcrumb', 'SmartStock / Sales / Reports / Product-wise')
@section('content')
@include('sales._report-filters')
<div class="ss-card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead><tr><th>SKU</th><th>Product</th><th>Ordered</th><th>Dispatched</th><th>Returned</th><th>Value</th></tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td>{{ $row->product?->sku }}</td>
                        <td>{{ $row->product?->name }}</td>
                        <td>{{ $row->ordered_qty }}</td>
                        <td>{{ $row->dispatched_qty }}</td>
                        <td>{{ $row->returned_qty }}</td>
                        <td>${{ number_format($row->ordered_value, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-ss-muted">No rows.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
