@extends('layouts.app')
@section('title', 'AP Ageing')
@section('heading', 'Payables Ageing')
@section('subheading', 'Outstanding by due-date buckets as of '.$report['as_of'])
@section('breadcrumb', 'SmartStock / Accounting / Payables / Ageing')

@section('content')
<div class="ss-page-toolbar mb-4">
    <form method="GET" class="w-full">
        <div class="grid w-full gap-2 sm:grid-cols-4">
            <input type="date" name="as_of" class="input" value="{{ request('as_of', $report['as_of']) }}">
            <select name="supplier_id" class="input">
                <option value="">All suppliers</option>
                @foreach($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" @selected((string) request('supplier_id') === (string) $supplier->id)>{{ $supplier->name }}</option>
                @endforeach
            </select>
            <button class="btn-secondary">Run</button>
            @if(auth()->user()->hasPermission('payables.ageing'))
                <a href="{{ route('accounting.payables.ageing.export', request()->query()) }}" class="btn-primary text-center">Export CSV</a>
            @endif
        </div>
    </form>
</div>

<div class="mb-6 card overflow-hidden">
    <div class="border-b border-white/10 px-4 py-3 font-semibold">Supplier-wise</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Supplier</th>
                    <th class="text-right">Current</th>
                    <th class="text-right">1–30</th>
                    <th class="text-right">31–60</th>
                    <th class="text-right">61–90</th>
                    <th class="text-right">Over 90</th>
                    <th class="text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['suppliers'] as $row)
                    <tr>
                        <td>{{ $row['supplier_name'] }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $row['current'], 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $row['1_30'], 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $row['31_60'], 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $row['61_90'], 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $row['over_90'], 2) }}</td>
                        <td class="text-right font-mono font-semibold">{{ number_format((float) $row['total'], 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-ss-muted">No outstanding bills.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card overflow-hidden">
    <div class="border-b border-white/10 px-4 py-3 font-semibold">Bill-wise</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead><tr><th>Bill</th><th>Supplier</th><th>Due</th><th>Bucket</th><th class="text-right">Outstanding</th></tr></thead>
            <tbody>
                @forelse($report['bills'] as $bill)
                    <tr>
                        <td class="font-mono">{{ $bill->bill_number }}</td>
                        <td>{{ $bill->supplier_name }}</td>
                        <td>{{ $bill->due_date }}</td>
                        <td>{{ $report['buckets'][$bill->bucket] ?? $bill->bucket }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $bill->outstanding, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-ss-muted">No rows.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
