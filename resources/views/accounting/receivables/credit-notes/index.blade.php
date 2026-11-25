@extends('layouts.app')
@section('title', 'Sales Credit Notes')
@section('heading', 'Sales Credit Notes')
@section('subheading', 'Draft, post, apply and reverse customer credit notes')
@section('breadcrumb', 'SmartStock / Accounting / Receivables / Credit Notes')

@section('content')
<div class="ss-page-toolbar">
    <form method="GET" class="w-full">
        <div class="grid w-full gap-2 sm:grid-cols-5">
            <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Number / reason">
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
                @if(auth()->user()->hasPermission('sales_credit_notes.create'))
                    <a href="{{ route('accounting.receivables.credit-notes.create') }}" class="btn-primary shrink-0">New</a>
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
                    <th>Invoice</th>
                    <th>Status</th>
                    <th class="text-right">Total</th>
                    <th class="text-right">Unallocated</th>
                </tr>
            </thead>
            <tbody>
                @forelse($entries as $note)
                    <tr>
                        <td><a href="{{ route('accounting.receivables.credit-notes.show', $note) }}" class="font-mono text-sky-300">{{ $note->credit_note_number }}</a></td>
                        <td>{{ $note->credit_note_date?->format('d M Y') }}</td>
                        <td>
                            <a class="text-sky-300" href="{{ route('accounting.receivables.credit-notes.history', $note->customer_id) }}">{{ $note->customer?->name }}</a>
                        </td>
                        <td>{{ $note->salesInvoice?->invoice_number ?? '—' }}</td>
                        <td><span class="badge">{{ ucfirst($note->status) }}</span></td>
                        <td class="text-right font-mono">{{ number_format((float) $note->total_amount, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $note->unallocatedAmount(), 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-ss-muted">No credit notes.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $entries->links() }}</div>
</div>
@endsection
