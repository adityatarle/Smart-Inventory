@extends('layouts.app')
@section('title', 'Quotation Register')
@section('heading', 'Quotation Register')
@section('breadcrumb', 'SmartStock / Sales / Reports / Quotations')
@section('content')
@include('sales._report-filters', ['export' => true])
<div class="ss-card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead><tr><th>Quotation</th><th>Customer</th><th>Warehouse</th><th>Status</th><th>Date</th><th>Total</th><th></th></tr></thead>
            <tbody>
                @forelse($quotations as $quotation)
                    <tr>
                        <td class="font-mono text-xs">{{ $quotation->quotation_number }}</td>
                        <td>{{ $quotation->customer?->name }}</td>
                        <td>{{ $quotation->warehouse?->name }}</td>
                        <td>{{ $quotation->statusLabel() }}</td>
                        <td>{{ optional($quotation->quotation_date)->format('Y-m-d') }}</td>
                        <td>${{ number_format($quotation->total, 2) }}</td>
                        <td class="text-right"><a href="{{ route('quotations.show', $quotation) }}" class="text-teal-300">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-6 text-center text-ss-muted">No rows.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $quotations->links() }}</div>
@endsection
