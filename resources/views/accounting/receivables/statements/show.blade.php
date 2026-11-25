@extends('layouts.app')
@section('title', 'Statement · '.$statement['customer']->name)
@section('heading', 'Statement · '.$statement['customer']->name)
@section('subheading', $statement['from'].' to '.$statement['to'])
@section('breadcrumb', 'SmartStock / Accounting / Receivables / Statements')

@section('content')
<div class="ss-page-toolbar mb-4">
    <form method="GET" class="w-full">
        <div class="grid w-full gap-2 sm:grid-cols-4">
            <input type="date" name="from" class="input" value="{{ request('from', $statement['from']) }}">
            <input type="date" name="to" class="input" value="{{ request('to', $statement['to']) }}">
            <button class="btn-secondary">Refresh</button>
            <a href="{{ route('accounting.receivables.statements.index') }}" class="btn-secondary text-center">Back</a>
        </div>
    </form>
</div>

<div class="mb-4 grid gap-4 sm:grid-cols-3">
    <x-kpi-card label="Opening" :value="number_format((float) $statement['opening'], 2)" icon="play" tone="secondary" />
    <x-kpi-card label="Closing" :value="number_format((float) $statement['closing'], 2)" icon="flag" tone="primary" />
    <x-kpi-card label="Outstanding / Advances" :value="number_format((float) $outstanding, 2).' / '.number_format((float) $advances, 2)" icon="scale" tone="info" />
</div>

<div class="card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Document</th>
                    <th>Memo</th>
                    <th class="text-right">Debit</th>
                    <th class="text-right">Credit</th>
                    <th class="text-right">Balance</th>
                </tr>
            </thead>
            <tbody>
                @forelse($statement['lines'] as $line)
                    <tr>
                        <td>{{ $line->date }}</td>
                        <td>{{ ucfirst($line->type) }}</td>
                        <td class="font-mono">{{ $line->document }}</td>
                        <td>{{ $line->memo }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $line->debit, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $line->credit, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $line->balance, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-ss-muted">No activity in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
