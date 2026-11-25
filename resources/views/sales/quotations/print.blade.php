<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $quotation->quotation_number }}</title>
    <style>
        body { font-family: ui-sans-serif, system-ui, sans-serif; color: #111; margin: 24px; }
        h1 { margin: 0 0 4px; font-size: 22px; }
        .muted { color: #555; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; font-size: 13px; }
        th { background: #f5f5f5; }
        .meta { margin-top: 16px; display: grid; grid-template-columns: 1fr 1fr; gap: 8px; font-size: 13px; }
        .totals { margin-top: 16px; text-align: right; font-size: 14px; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <button class="no-print" onclick="window.print()">Print / Save as PDF</button>
    <h1>Quotation {{ $quotation->quotation_number }}</h1>
    <div class="muted">{{ $quotation->statusLabel() }} · {{ optional($quotation->quotation_date)->format('Y-m-d') }} · Valid until {{ optional($quotation->valid_until)->format('Y-m-d') ?: '—' }}</div>
    <div class="meta">
        <div>
            <strong>Customer</strong><br>
            {{ $quotation->customer?->name }}<br>
            {{ $quotation->customer?->email }}<br>
            {{ $quotation->customer?->phone }}
            @if($quotation->billing_address)
                <br><br><strong>Billing</strong><br><span style="white-space:pre-line;">{{ $quotation->billing_address }}</span>
            @endif
        </div>
        <div>
            <strong>Warehouse</strong><br>{{ $quotation->warehouse?->name }}<br>
            <strong>Prepared by</strong><br>{{ $quotation->createdBy?->name }}<br>
            @if($quotation->shipping_address)
                <br><strong>Shipping</strong><br><span style="white-space:pre-line;">{{ $quotation->shipping_address }}</span>
            @endif
        </div>
    </div>
    <table>
        <thead>
            <tr><th>SKU</th><th>Description</th><th>Qty</th><th>Unit</th><th>Disc%</th><th>Tax%</th><th>Total</th></tr>
        </thead>
        <tbody>
            @foreach($quotation->items as $item)
                <tr>
                    <td>{{ $item->sku ?: $item->product?->sku }}</td>
                    <td>{{ $item->description ?: $item->product?->name }}</td>
                    <td>{{ $item->quantity }}</td>
                    <td>{{ number_format($item->unit_price, 4) }}</td>
                    <td>{{ number_format($item->discount_percent, 2) }}</td>
                    <td>{{ number_format($item->tax_percent, 2) }}</td>
                    <td>{{ number_format($item->lineTotal(), 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="totals">
        <div>Subtotal: {{ number_format($quotation->subtotal, 2) }}</div>
        <div>Discount: {{ number_format($quotation->discount_amount, 2) }}</div>
        <div>Tax: {{ number_format($quotation->tax_amount, 2) }}</div>
        <div><strong>Grand total: {{ number_format($quotation->total, 2) }}</strong></div>
    </div>
    @if($quotation->terms)
        <p class="muted" style="margin-top:24px; white-space:pre-line;">{{ $quotation->terms }}</p>
    @endif
    @if($quotation->notes)
        <p class="muted" style="margin-top:12px; white-space:pre-line;">Notes: {{ $quotation->notes }}</p>
    @endif
</body>
</html>
