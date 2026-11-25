@extends('layouts.app')
@section('title', 'Supplier Bills')
@section('heading', 'Supplier Bills')
@section('subheading', 'Draft, match, post and reverse supplier invoices')
@section('breadcrumb', 'SmartStock / Accounting / Payables / Bills')

@section('content')
<div class="ss-page-toolbar">
    <form method="GET" class="w-full">
        <div class="grid w-full gap-2 sm:grid-cols-5">
            <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Bill / supplier invoice">
            <select name="supplier_id" class="input">
                <option value="">All suppliers</option>
                @foreach($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" @selected((string) request('supplier_id') === (string) $supplier->id)>{{ $supplier->name }}</option>
                @endforeach
            </select>
            <select name="status" class="input">
                <option value="">All statuses</option>
                @foreach(['draft','posted','partially_paid','paid','reversed','cancelled'] as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ str_replace('_',' ', ucfirst($status)) }}</option>
                @endforeach
            </select>
            <div class="flex gap-2 sm:col-span-2">
                <button class="btn-secondary w-full justify-center">Filter</button>
                @if(auth()->user()->hasPermission('supplier_bills.create'))
                    <a href="{{ route('accounting.payables.bills.create') }}" class="btn-primary shrink-0">New</a>
                @endif
            </div>
        </div>
    </form>
</div>

<div class="card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Bill</th>
                    <th>Supplier inv.</th>
                    <th>Date</th>
                    <th>Supplier</th>
                    <th>Status</th>
                    <th class="text-right">Total</th>
                    <th class="text-right">Outstanding</th>
                </tr>
            </thead>
            <tbody>
                @forelse($entries as $bill)
                    <tr>
                        <td><a href="{{ route('accounting.payables.bills.show', $bill) }}" class="font-mono text-sky-300">{{ $bill->bill_number }}</a></td>
                        <td>{{ $bill->supplier_invoice_number ?: '—' }}</td>
                        <td>{{ $bill->bill_date?->format('d M Y') }}</td>
                        <td>{{ $bill->supplier?->name }}</td>
                        <td><span class="badge">{{ str_replace('_',' ', $bill->status) }}</span></td>
                        <td class="text-right font-mono">{{ number_format((float) $bill->total_amount, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $bill->outstandingAmount(), 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-ss-muted">No bills.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $entries->links() }}</div>
</div>
@endsection
