@extends('layouts.app')
@section('title', 'Reservation · '.$salesOrder->order_number)
@section('heading', 'Stock Reservation')
@section('subheading', $salesOrder->order_number.' · '.$salesOrder->statusLabel())
@section('breadcrumb', 'SmartStock / Sales / Reservation')

@section('content')
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
    @if($reservation)
        <span class="badge bg-sky-400/15 text-sky-300">{{ $reservation->statusLabel() }} · {{ $reservation->reservation_number }}</span>
    @else
        <span class="badge bg-slate-400/15 text-slate-300">No reservation</span>
    @endif
    <div class="flex flex-col gap-2 sm:flex-row">
        @if($canReserve && $salesOrder->status === 'approved' && ! $reservation)
            <form method="POST" action="{{ route('sales-orders.reserve', $salesOrder) }}">@csrf<button class="btn-primary w-full justify-center sm:w-auto">Confirm & reserve stock</button></form>
        @endif
        <a href="{{ route('sales-orders.show', $salesOrder) }}" class="btn-secondary w-full justify-center sm:w-auto">Back to order</a>
    </div>
</div>

<div class="mb-6 grid gap-4 sm:grid-cols-3">
    <div class="ss-card p-4">
        <p class="text-xs text-ss-muted">Physical stock formula</p>
        <p class="mt-2 text-sm">Available = Physical − Reserved</p>
    </div>
    <div class="ss-card p-4">
        <p class="text-xs text-ss-muted">Warehouse</p>
        <p class="mt-2 font-semibold">{{ $salesOrder->warehouse?->name }}</p>
    </div>
    <div class="ss-card p-4">
        <p class="text-xs text-ss-muted">Reserved by</p>
        <p class="mt-2 font-semibold">{{ $reservation?->reservedBy?->name ?: '—' }}</p>
        <p class="text-xs text-ss-muted">{{ optional($reservation?->reserved_at)->format('Y-m-d H:i') }}</p>
    </div>
</div>

<div class="ss-card overflow-hidden">
    <div class="border-b border-white/10 px-5 py-4 font-semibold">Reservation lines</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Product</th>
                    <th>Ordered</th>
                    <th>Reserved</th>
                    <th>Physical</th>
                    <th>WH Reserved</th>
                    <th>Available</th>
                </tr>
            </thead>
            <tbody>
                @foreach($salesOrder->items as $item)
                    @php $stock = $stockPreview[$item->id] ?? ['physical'=>0,'reserved'=>0,'available'=>0]; @endphp
                    <tr>
                        <td>{{ $item->sku ?: $item->product?->sku }}</td>
                        <td>{{ $item->description ?: $item->product?->name }}</td>
                        <td>{{ $item->quantity }}</td>
                        <td>{{ $item->reserved_quantity }}</td>
                        <td>{{ $stock['physical'] }}</td>
                        <td>{{ $stock['reserved'] }}</td>
                        <td>{{ $stock['available'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

@if($reservation)
    <p class="mt-4 text-sm text-ss-muted">
        Physical stock is not reduced by reservation. Stock-out happens only when a dispatch is posted.
    </p>
@endif
@endsection
