@extends('layouts.app')
@section('title', 'Credit history — '.$customer->name)
@section('heading', 'Customer credit adjustments')
@section('subheading', $customer->name)
@section('breadcrumb', 'SmartStock / Accounting / Receivables / Credit Notes / History')

@section('content')
<div class="mb-5 grid gap-4 sm:grid-cols-2">
    <x-kpi-card label="Outstanding AR" :value="number_format((float) $outstanding, 2)" icon="hand-coins" tone="info" />
    <x-kpi-card label="Unallocated credit" :value="number_format((float) $creditBalance, 2)" icon="file-minus" tone="success" />
</div>

<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('accounting.receivables.credit-notes.index') }}" class="btn-secondary">All credit notes</a>
        @if(auth()->user()->hasPermission('sales_credit_notes.create'))
            <a href="{{ route('accounting.receivables.credit-notes.create', ['customer_id' => $customer->id]) }}" class="btn-primary">New credit note</a>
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
                    <th>Invoice</th>
                    <th>Status</th>
                    <th class="text-right">Total</th>
                    <th class="text-right">Applied</th>
                </tr>
            </thead>
            <tbody>
                @forelse($notes as $note)
                    <tr>
                        <td><a href="{{ route('accounting.receivables.credit-notes.show', $note) }}" class="font-mono text-sky-300">{{ $note->credit_note_number }}</a></td>
                        <td>{{ $note->credit_note_date?->format('d M Y') }}</td>
                        <td>{{ $note->salesInvoice?->invoice_number ?? '—' }}</td>
                        <td><span class="badge">{{ ucfirst($note->status) }}</span></td>
                        <td class="text-right font-mono">{{ number_format((float) $note->total_amount, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $note->allocated_amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-ss-muted">No credit notes for this customer.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $notes->links() }}</div>
</div>
@endsection
