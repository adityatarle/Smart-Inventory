@extends('layouts.app')
@section('title', 'Customer Receipts')
@section('heading', 'Customer Receipts')
@section('subheading', 'Draft, post, allocate and reverse customer payments')
@section('breadcrumb', 'SmartStock / Accounting / Receivables / Receipts')

@section('content')
<div class="ss-page-toolbar">
    <form method="GET" class="w-full">
        <div class="grid w-full gap-2 sm:grid-cols-5">
            <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Number / reference">
            <select name="customer_id" class="input">
                <option value="">All customers</option>
                @foreach($customers as $customer)
                    <option value="{{ $customer->id }}" @selected((string) request('customer_id') === (string) $customer->id)>{{ $customer->name }}</option>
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
                @if(auth()->user()->hasPermission('customer_receipts.create'))
                    <a href="{{ route('accounting.receivables.receipts.create') }}" class="btn-primary shrink-0">New</a>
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
                    <th>Customer</th>
                    <th>Bank / cash</th>
                    <th>Status</th>
                    <th class="text-right">Amount</th>
                    <th class="text-right">Unallocated</th>
                </tr>
            </thead>
            <tbody>
                @forelse($entries as $receipt)
                    <tr>
                        <td><a href="{{ route('accounting.receivables.receipts.show', $receipt) }}" class="font-mono text-sky-300">{{ $receipt->receipt_number }}</a></td>
                        <td>{{ $receipt->receipt_date?->format('d M Y') }}</td>
                        <td>{{ $receipt->customer?->name }}</td>
                        <td>{{ $receipt->bankAccount?->name }}</td>
                        <td><span class="badge">{{ ucfirst($receipt->status) }}</span></td>
                        <td class="text-right font-mono">{{ number_format((float) $receipt->amount, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $receipt->unallocatedAmount(), 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-ss-muted">No receipts.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $entries->links() }}</div>
</div>
@endsection
