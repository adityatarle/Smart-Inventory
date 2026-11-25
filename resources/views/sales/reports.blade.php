@extends('layouts.app')
@section('title', 'Sales Reports')
@section('heading', 'Sales Reports')
@section('subheading', 'Registers and analytical summaries')
@section('breadcrumb', 'SmartStock / Sales / Reports')

@section('content')
<div class="mb-4">
    <a href="{{ route('sales.dashboard') }}" class="btn-secondary">Back to dashboard</a>
</div>
<div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
    @foreach([
        ['SO Register', 'All sales orders with filters and CSV export', 'sales.reports.orders', 'shopping-cart'],
        ['Quotation Register', 'Quotation history and conversion pipeline', 'sales.reports.quotations', 'file-text'],
        ['Customer-wise Sales', 'Order value by customer', 'sales.reports.customer', 'users'],
        ['Product-wise Sales', 'Ordered, dispatched, and returned by product', 'sales.reports.product', 'package'],
        ['Dispatch Register', 'Posted and draft dispatch documents', 'sales.reports.dispatch', 'truck'],
        ['Delivery Performance', 'Delivery status funnel and history', 'sales.reports.delivery', 'map-pinned'],
        ['Sales Returns', 'Return documents and restock quantities', 'sales.reports.returns', 'undo-2'],
        ['Monthly Sales Summary', 'Status counts and totals for a date range', 'sales.reports.summary', 'chart-column'],
    ] as [$title, $desc, $route, $icon])
        <a href="{{ route($route) }}" class="ss-card block p-5 transition hover:border-ss-primary/40">
            <div class="mb-3 flex h-10 w-10 items-center justify-center rounded-xl bg-ss-primary/15 text-ss-primary">
                <i data-lucide="{{ $icon }}" class="h-5 w-5"></i>
            </div>
            <h2 class="font-semibold">{{ $title }}</h2>
            <p class="mt-1 text-sm text-ss-muted">{{ $desc }}</p>
        </a>
    @endforeach
</div>
@endsection
