@extends('layouts.app')
@section('title', 'Purchase Debit Notes')
@section('heading', 'Purchase Debit Notes')
@section('subheading', 'Draft, post, apply and reverse supplier debit notes')
@section('breadcrumb', 'SmartStock / Accounting / Payables / Debit Notes')

@section('content')
<div class="ss-page-toolbar">
    <form method="GET" class="w-full">
        <div class="grid w-full gap-2 sm:grid-cols-5">
            <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Number / reason">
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
                @if(auth()->user()->hasPermission('purchase_debit_notes.create'))
                    <a href="{{ route('accounting.payables.debit-notes.create') }}" class="btn-primary shrink-0">New</a>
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
                    <th>Bill</th>
                    <th>Status</th>
                    <th class="text-right">Total</th>
                    <th class="text-right">Unallocated</th>
                </tr>
            </thead>
            <tbody>
                @forelse($entries as $note)
                    <tr>
                        <td><a href="{{ route('accounting.payables.debit-notes.show', $note) }}" class="font-mono text-sky-300">{{ $note->debit_note_number }}</a></td>
                        <td>{{ $note->debit_note_date?->format('d M Y') }}</td>
                        <td>
                            <a class="text-sky-300" href="{{ route('accounting.payables.debit-notes.history', $note->supplier_id) }}">{{ $note->supplier?->name }}</a>
                        </td>
                        <td>{{ $note->supplierBill?->bill_number ?? '—' }}</td>
                        <td><span class="badge">{{ ucfirst($note->status) }}</span></td>
                        <td class="text-right font-mono">{{ number_format((float) $note->total_amount, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $note->unallocatedAmount(), 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-ss-muted">No debit notes.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $entries->links() }}</div>
</div>
@endsection
