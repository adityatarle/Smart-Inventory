@extends('layouts.app')
@section('title', 'AR Ageing')
@section('heading', 'Receivables Ageing')
@section('subheading', 'Outstanding by due-date buckets as of '.$report['as_of'])
@section('breadcrumb', 'SmartStock / Accounting / Receivables / Ageing')

@section('content')
<div class="ss-page-toolbar mb-4">
    <form method="GET" class="w-full">
        <div class="grid w-full gap-2 sm:grid-cols-4">
            <input type="date" name="as_of" class="input" value="{{ request('as_of', $report['as_of']) }}">
            <select name="customer_id" class="input">
                <option value="">All customers</option>
                @foreach($customers as $customer)
                    <option value="{{ $customer->id }}" @selected((string) request('customer_id') === (string) $customer->id)>{{ $customer->name }}</option>
                @endforeach
            </select>
            <button class="btn-secondary">Run</button>
            @if(auth()->user()->hasPermission('receivables.ageing'))
                <a href="{{ route('accounting.receivables.ageing.export', request()->query()) }}" class="btn-primary text-center">Export CSV</a>
            @endif
        </div>
    </form>
</div>

<div class="mb-6 card overflow-hidden">
    <div class="border-b border-white/10 px-4 py-3 font-semibold">Customer-wise</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Customer</th>
                    <th class="text-right">Current</th>
                    <th class="text-right">1–30</th>
                    <th class="text-right">31–60</th>
                    <th class="text-right">61–90</th>
                    <th class="text-right">Over 90</th>
                    <th class="text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['customers'] as $row)
                    <tr>
                        <td>{{ $row['customer_name'] }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $row['current'], 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $row['1_30'], 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $row['31_60'], 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $row['61_90'], 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $row['over_90'], 2) }}</td>
                        <td class="text-right font-mono font-semibold">{{ number_format((float) $row['total'], 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-ss-muted">No outstanding invoices.</td></tr>
                @endforelse
                @if($report['customers']->isNotEmpty())
                    <tr class="font-semibold">
                        <td>TOTAL</td>
                        <td class="text-right font-mono">{{ number_format((float) $report['totals']['current'], 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $report['totals']['1_30'], 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $report['totals']['31_60'], 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $report['totals']['61_90'], 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $report['totals']['over_90'], 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $report['totals']['grand'], 2) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>
</div>

<div class="card overflow-hidden">
    <div class="border-b border-white/10 px-4 py-3 font-semibold">Invoice-wise</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Invoice</th>
                    <th>Customer</th>
                    <th>Due</th>
                    <th>Bucket</th>
                    <th class="text-right">Outstanding</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['invoices'] as $inv)
                    <tr>
                        <td class="font-mono">{{ $inv->invoice_number }}</td>
                        <td>{{ $inv->customer_name }}</td>
                        <td>{{ $inv->due_date }}</td>
                        <td>{{ $report['buckets'][$inv->bucket] ?? $inv->bucket }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $inv->outstanding, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-ss-muted">No rows.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
