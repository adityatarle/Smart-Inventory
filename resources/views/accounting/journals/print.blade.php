<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $journal->entry_number }}</title>
    <style>
        body { font-family: ui-sans-serif, system-ui, sans-serif; color: #111; margin: 2rem; }
        h1 { margin: 0 0 .25rem; font-size: 1.25rem; }
        .meta { color: #555; margin-bottom: 1.5rem; font-size: .9rem; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #ddd; padding: .5rem; text-align: left; font-size: .9rem; }
        th { background: #f5f5f5; }
        .r { text-align: right; }
        .totals { margin-top: 1rem; font-weight: 600; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <button class="no-print" onclick="window.print()">Print</button>
    <h1>Journal {{ $journal->entry_number }}</h1>
    <div class="meta">
        Date: {{ $journal->entry_date->format('d M Y') }} · Status: {{ ucfirst($journal->status) }}<br>
        Period: {{ $journal->period?->name }} · FY: {{ $journal->fiscalYear?->name }}<br>
        Memo: {{ $journal->memo ?: '—' }}
    </div>
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Account</th>
                <th>Memo</th>
                <th class="r">Debit</th>
                <th class="r">Credit</th>
            </tr>
        </thead>
        <tbody>
            @foreach($journal->lines as $line)
                <tr>
                    <td>{{ $line->line_no }}</td>
                    <td>{{ $line->account?->code }} — {{ $line->account?->name }}</td>
                    <td>{{ $line->memo }}</td>
                    <td class="r">{{ (float) $line->debit > 0 ? number_format((float) $line->debit, 2) : '' }}</td>
                    <td class="r">{{ (float) $line->credit > 0 ? number_format((float) $line->credit, 2) : '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="totals">
        Debit {{ number_format((float) $journal->total_debit, 2) }}
        · Credit {{ number_format((float) $journal->total_credit, 2) }}
    </div>
</body>
</html>
