<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Profit &amp; Loss</title>
    <style>
        body { font-family: ui-sans-serif, system-ui, sans-serif; color: #111; margin: 2rem; }
        h1 { margin: 0 0 .25rem; font-size: 1.25rem; }
        h2 { font-size: 1rem; margin: 1.25rem 0 .5rem; }
        .meta { color: #555; margin-bottom: 1rem; font-size: .9rem; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #ddd; padding: .4rem; font-size: .85rem; text-align: left; }
        .r { text-align: right; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
<button class="no-print" onclick="window.print()">Print / Save PDF</button>
<h1>Profit &amp; Loss</h1>
<div class="meta">
    From: {{ $report['from'] ?: '—' }} · To: {{ $report['to'] ?: '—' }}<br>
    Generated: {{ $generatedAt->format('d M Y H:i') }}
</div>
@foreach($report['sections'] as $section => $rows)
    @if($rows->isNotEmpty())
        <h2>{{ str_replace('_', ' ', ucfirst($section)) }}</h2>
        <table>
            <thead><tr><th>Code</th><th>Account</th><th class="r">Amount</th></tr></thead>
            <tbody>
                @foreach($rows as $row)
                    <tr><td>{{ $row->code }}</td><td>{{ $row->name }}</td><td class="r">{{ number_format((float) $row->amount, 2) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endforeach
<p><strong>Total income:</strong> {{ number_format((float) $report['totals']['total_income'], 2) }}</p>
<p><strong>Total expenses:</strong> {{ number_format((float) $report['totals']['total_expenses'], 2) }}</p>
<p><strong>Net profit/(loss):</strong> {{ number_format((float) $report['net_profit'], 2) }}</p>
</body>
</html>
