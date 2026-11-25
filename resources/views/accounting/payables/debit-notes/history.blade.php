@extends('layouts.app')
@section('title', 'Debit history — '.$supplier->name)
@section('heading', 'Supplier debit adjustments')
@section('subheading', $supplier->name)
@section('breadcrumb', 'SmartStock / Accounting / Payables / Debit Notes / History')

@section('content')
<div class="mb-5 grid gap-4 sm:grid-cols-2">
    <x-kpi-card label="Outstanding AP" :value="number_format((float) $outstanding, 2)" icon="landmark" tone="info" />
    <x-kpi-card label="Unallocated debit" :value="number_format((float) $debitBalance, 2)" icon="file-plus" tone="success" />
</div>

<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('accounting.payables.debit-notes.index') }}" class="btn-secondary">All debit notes</a>
        @if(auth()->user()->hasPermission('purchase_debit_notes.create'))
            <a href="{{ route('accounting.payables.debit-notes.create', ['supplier_id' => $supplier->id]) }}" class="btn-primary">New debit note</a>
        @endif
    </div>
</div>

<div class="card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Number</th>
                    <th>Date</th>
                    <th>Bill</th>
                    <th>Status</th>
                    <th class="text-right">Total</th>
                    <th class="text-right">Applied</th>
                </tr>
            </thead>
            <tbody>
                @forelse($notes as $note)
                    <tr>
                        <td><a href="{{ route('accounting.payables.debit-notes.show', $note) }}" class="font-mono text-sky-300">{{ $note->debit_note_number }}</a></td>
                        <td>{{ $note->debit_note_date?->format('d M Y') }}</td>
                        <td>{{ $note->supplierBill?->bill_number ?? '—' }}</td>
                        <td><span class="badge">{{ ucfirst($note->status) }}</span></td>
                        <td class="text-right font-mono">{{ number_format((float) $note->total_amount, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $note->allocated_amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-ss-muted">No debit notes for this supplier.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $notes->links() }}</div>
</div>
@endsection
