<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Balance Sheet</title>
    <style>
        body { font-family: ui-sans-serif, system-ui, sans-serif; color: #111; margin: 2rem; }
        h1 { margin: 0 0 .25rem; font-size: 1.25rem; }
        h2 { font-size: 1rem; margin: 1.25rem 0 .5rem; }
        .meta { color: #555; margin-bottom: 1rem; font-size: .9rem; }
        .err { color: #b91c1c; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #ddd; padding: .4rem; font-size: .85rem; text-align: left; }
        .r { text-align: right; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
<button class="no-print" onclick="window.print()">Print / Save PDF</button>
<h1>Balance Sheet</h1>
<div class="meta">As of: {{ $report['as_of'] }} · Generated: {{ $generatedAt->format('d M Y H:i') }}</div>
@if(! $report['is_balanced'])
    <p class="err">Imbalance: {{ number_format((float) $report['imbalance'], 2) }} (not forced)</p>
@endif
@foreach(['assets' => 'Assets', 'liabilities' => 'Liabilities', 'equity' => 'Equity'] as $key => $title)
    <h2>{{ $title }}</h2>
    <table>
        <thead><tr><th>Code</th><th>Account</th><th class="r">Amount</th></tr></thead>
        <tbody>
            @foreach($report[$key] as $row)
                <tr><td>{{ $row->code }}</td><td>{{ $row->name }}</td><td class="r">{{ number_format((float) $row->amount, 2) }}</td></tr>
            @endforeach
            <tr><th colspan="2">Total</th><th class="r">{{ number_format((float) $report['totals'][$key], 2) }}</th></tr>
        </tbody>
    </table>
@endforeach
</body>
</html>
