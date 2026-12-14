<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Trial Balance</title>
    <style>
        body { font-family: ui-sans-serif, system-ui, sans-serif; color: #111; margin: 2rem; }
        h1 { margin: 0 0 .25rem; font-size: 1.25rem; }
        .meta { color: #555; margin-bottom: 1rem; font-size: .9rem; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #ddd; padding: .4rem; font-size: .8rem; text-align: left; }
        .r { text-align: right; }
        .err { color: #b91c1c; font-weight: 600; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
<button class="no-print" onclick="window.print()">Print / Save PDF</button>
<h1>Trial Balance</h1>
<div class="meta">
    From: {{ $report['from'] ?: '—' }} · To: {{ $report['to'] ?: '—' }}<br>
    Generated: {{ $generatedAt->format('d M Y H:i') }}
</div>
@if(! $report['is_balanced'])
    <p class="err">Imbalance: {{ number_format((float) $report['imbalance'], 2) }} (not adjusted)</p>
@endif
<table>
    <thead>
        <tr>
            <th>Code</th><th>Account</th><th>Group</th>
            <th class="r">Open Dr</th><th class="r">Open Cr</th>
            <th class="r">Period Dr</th><th class="r">Period Cr</th>
            <th class="r">Close Dr</th><th class="r">Close Cr</th>
        </tr>
    </thead>
    <tbody>
        @foreach($report['rows'] as $row)
            <tr>
                <td>{{ $row->code }}</td><td>{{ $row->name }}</td><td>{{ $row->group }}</td>
                <td class="r">{{ number_format((float) $row->opening_debit, 2) }}</td>
                <td class="r">{{ number_format((float) $row->opening_credit, 2) }}</td>
                <td class="r">{{ number_format((float) $row->period_debit, 2) }}</td>
                <td class="r">{{ number_format((float) $row->period_credit, 2) }}</td>
                <td class="r">{{ number_format((float) $row->closing_debit, 2) }}</td>
                <td class="r">{{ number_format((float) $row->closing_credit, 2) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <th colspan="3">Totals</th>
            <th class="r">{{ number_format((float) $report['totals']['opening_debit'], 2) }}</th>
            <th class="r">{{ number_format((float) $report['totals']['opening_credit'], 2) }}</th>
            <th class="r">{{ number_format((float) $report['totals']['period_debit'], 2) }}</th>
            <th class="r">{{ number_format((float) $report['totals']['period_credit'], 2) }}</th>
            <th class="r">{{ number_format((float) $report['totals']['closing_debit'], 2) }}</th>
            <th class="r">{{ number_format((float) $report['totals']['closing_credit'], 2) }}</th>
        </tr>
    </tfoot>
</table>
</body>
</html>
