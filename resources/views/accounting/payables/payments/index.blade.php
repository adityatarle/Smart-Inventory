@extends('layouts.app')
@section('title', 'Supplier Payments')
@section('heading', 'Supplier Payments')
@section('subheading', 'Draft, post, allocate and reverse')
@section('breadcrumb', 'SmartStock / Accounting / Payables / Payments')

@section('content')
<div class="ss-page-toolbar">
    <form method="GET" class="w-full">
        <div class="grid w-full gap-2 sm:grid-cols-5">
            <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Number / reference">
            <select name="supplier_id" class="input">
                <option value="">All suppliers</option>
                @foreach($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" @selected((string) request('supplier_id') === (string) $supplier->id)>{{ $supplier->name }}</option>
                @endforeach
            </select>
            <select name="status" class="input">
                <option value="">All statuses</option>
                @foreach(['draft','posted','reversed'] as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                @endforeach
            </select>
            <div class="flex gap-2 sm:col-span-2">
                <button class="btn-secondary w-full justify-center">Filter</button>
                @if(auth()->user()->hasPermission('supplier_payments.create'))
                    <a href="{{ route('accounting.payables.payments.create') }}" class="btn-primary shrink-0">New</a>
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
                    <th>Number</th>
                    <th>Date</th>
                    <th>Supplier</th>
                    <th>Bank</th>
                    <th>Status</th>
                    <th class="text-right">Amount</th>
                    <th class="text-right">Unallocated</th>
                </tr>
            </thead>
            <tbody>
                @forelse($entries as $payment)
                    <tr>
                        <td><a href="{{ route('accounting.payables.payments.show', $payment) }}" class="font-mono text-sky-300">{{ $payment->payment_number }}</a></td>
                        <td>{{ $payment->payment_date?->format('d M Y') }}</td>
                        <td>{{ $payment->supplier?->name }}</td>
                        <td>{{ $payment->bankAccount?->name }}</td>
                        <td><span class="badge">{{ ucfirst($payment->status) }}</span></td>
                        <td class="text-right font-mono">{{ number_format((float) $payment->amount, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $payment->unallocatedAmount(), 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-ss-muted">No payments.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $entries->links() }}</div>
</div>
@endsection
