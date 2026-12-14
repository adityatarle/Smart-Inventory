<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ ucfirst($type) }} Book</title>
    <style>
        body { font-family: ui-sans-serif, system-ui, sans-serif; color: #111; margin: 2rem; }
        h1 { margin: 0 0 .25rem; font-size: 1.25rem; }
        .meta { color: #555; margin-bottom: 1rem; font-size: .9rem; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #ddd; padding: .4rem; font-size: .8rem; text-align: left; }
        .r { text-align: right; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
<button class="no-print" onclick="window.print()">Print / Save PDF</button>
<h1>{{ ucfirst($type) }} Book</h1>
<div class="meta">
    Opening: {{ number_format((float) $report['opening_balance'], 2) }} ·
    Closing: {{ number_format((float) $report['closing_balance'], 2) }} ·
    GL: {{ number_format((float) $report['gl_balance'], 2) }} ·
    Diff: {{ number_format((float) $report['gl_difference'], 2) }}<br>
    Generated: {{ $generatedAt->format('d M Y H:i') }}
</div>
<table>
    <thead>
        <tr><th>Date</th><th>Number</th><th>Type</th><th class="r">In</th><th class="r">Out</th><th class="r">Running</th><th>Journal</th></tr>
    </thead>
    <tbody>
        @foreach($report['lines'] as $line)
            <tr>
                <td>{{ $line->transaction_date?->format('d M Y') }}</td>
                <td>{{ $line->transaction_number }}</td>
                <td>{{ $line->transaction_type }}</td>
                <td class="r">{{ $line->direction === 'in' ? number_format((float) $line->amount, 2) : '' }}</td>
                <td class="r">{{ $line->direction === 'out' ? number_format((float) $line->amount, 2) : '' }}</td>
                <td class="r">{{ number_format((float) $line->running_balance, 2) }}</td>
                <td>{{ $line->journalEntry?->entry_number }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
</body>
</html>
