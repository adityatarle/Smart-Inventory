@extends('layouts.app')
@section('title', 'Sales Summary')
@section('heading', 'Monthly Sales Summary')
@section('breadcrumb', 'SmartStock / Sales / Reports / Summary')
@section('content')
@include('sales._report-filters')
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    @foreach([
        ['Orders', $summary['orders']],
        ['Total value', '$'.number_format($summary['value'], 2)],
        ['Pending approval', $summary['pending']],
        ['Processing', $summary['processing']],
        ['Dispatched (incl. partial)', $summary['dispatched']],
        ['Delivered', $summary['delivered']],
        ['Cancelled', $summary['cancelled']],
        ['Quotations (period)', $summary['quotations']],
        ['Posted returns', $summary['returns_posted']],
    ] as [$label, $value])
        <div class="ss-card p-4">
            <p class="text-xs text-ss-muted">{{ $label }}</p>
            <p class="mt-1 text-xl font-semibold">{{ $value }}</p>
        </div>
    @endforeach
</div>
@endsection
