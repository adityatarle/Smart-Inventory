@extends('layouts.app')
@section('title', $note->credit_note_number)
@section('heading', $note->credit_note_number)
@section('subheading', ($note->customer?->name ?? '—').' · '.ucfirst($note->status))
@section('breadcrumb', 'SmartStock / Accounting / Receivables / Credit Notes')

@section('content')
<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('accounting.receivables.credit-notes.index') }}" class="btn-secondary">Back</a>
        <a href="{{ route('accounting.receivables.credit-notes.history', $note->customer_id) }}" class="btn-secondary">Customer history</a>
        @if($note->canBePosted() && auth()->user()->hasPermission('sales_credit_notes.post'))
            <form method="POST" action="{{ route('accounting.receivables.credit-notes.post', $note) }}" onsubmit="return confirm('Post this credit note? AR and GL will update once.')">
                @csrf
                <button class="btn-primary">Post</button>
            </form>
        @endif
        @if($note->canBeReversed() && auth()->user()->hasPermission('sales_credit_notes.reverse'))
            <form method="POST" action="{{ route('accounting.receivables.credit-notes.reverse', $note) }}" onsubmit="return confirm('Reverse this credit note?')">
                @csrf
                <input type="hidden" name="memo" value="Reversal of {{ $note->credit_note_number }}">
                <button class="btn-secondary">Reverse</button>
            </form>
        @endif
        @if($note->isDraft() && auth()->user()->hasPermission('sales_credit_notes.update'))
            <x-confirm-delete :action="route('accounting.receivables.credit-notes.destroy', $note)" title="Delete draft?" message="Delete this draft credit note?" />
        @endif
    </div>
</div>

@if($errors->any())
    <div class="mb-4 rounded-lg border border-rose-500/40 bg-rose-500/10 p-3 text-sm text-rose-200">
        <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
@if(session('success'))
    <div class="mb-4 rounded-lg border border-emerald-500/40 bg-emerald-500/10 p-3 text-sm text-emerald-100">{{ session('success') }}</div>
@endif

<div class="mb-6 card grid gap-4 p-5 sm:grid-cols-2">
    <div><div class="text-xs text-ss-muted">Customer</div><div>{{ $note->customer?->name }}</div></div>
    <div><div class="text-xs text-ss-muted">Date</div><div>{{ $note->credit_note_date?->format('d M Y') }}</div></div>
    <div><div class="text-xs text-ss-muted">Invoice</div>
        <div>
            @if($note->salesInvoice)
                <a class="text-sky-300" href="{{ route('sales-invoices.show', $note->salesInvoice) }}">{{ $note->salesInvoice->invoice_number }}</a>
            @else — @endif
        </div>
    </div>
    <div><div class="text-xs text-ss-muted">Sales return</div><div>{{ $note->salesReturn?->return_number ?? ($note->sales_return_id ? '#'.$note->sales_return_id : '—') }}</div></div>
    <div><div class="text-xs text-ss-muted">Subtotal / Tax / Total</div>
        <div class="font-mono">{{ number_format((float) $note->subtotal, 2) }} / {{ number_format((float) $note->tax_amount, 2) }} / {{ number_format((float) $note->total_amount, 2) }}</div>
    </div>
    <div><div class="text-xs text-ss-muted">Allocated / Unallocated</div>
        <div class="font-mono">{{ number_format((float) $note->allocated_amount, 2) }} / {{ number_format((float) $note->unallocatedAmount(), 2) }}</div>
    </div>
    <div><div class="text-xs text-ss-muted">Customer credit balance</div><div class="font-mono">{{ number_format((float) $creditBalance, 2) }}</div></div>
    <div><div class="text-xs text-ss-muted">Journal</div>
        <div>
            @if($note->journalEntry)
                <a class="text-sky-300" href="{{ route('accounting.journals.show', $note->journalEntry) }}">{{ $note->journalEntry->entry_number }}</a>
            @else — @endif
        </div>
    </div>
    <div class="sm:col-span-2"><div class="text-xs text-ss-muted">Reason / Description</div><div>{{ $note->reason ?: '—' }} · {{ $note->description ?: '—' }}</div></div>
</div>

<div class="mb-6 card overflow-hidden">
    <div class="border-b border-white/10 px-4 py-3 font-semibold">Lines</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Description</th>
                    <th class="text-right">Qty</th>
                    <th class="text-right">Price</th>
                    <th class="text-right">Tax</th>
                    <th class="text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($note->items as $item)
                    <tr>
                        <td>{{ $item->description ?: ($item->product?->name ?? '—') }}</td>
                        <td class="text-right font-mono">{{ $item->quantity }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $item->unit_price, 4) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $item->tax_amount, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $item->line_total, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="mb-6 card overflow-hidden">
    <div class="border-b border-white/10 px-4 py-3 font-semibold">Applications</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Invoice</th>
                    <th class="text-right">Applied</th>
                </tr>
            </thead>
            <tbody>
                @forelse($note->applications as $app)
                    <tr>
                        <td>
                            @if($app->invoice)
                                <a class="text-sky-300" href="{{ route('sales-invoices.show', $app->invoice) }}">{{ $app->invoice->invoice_number }}</a>
                            @else — @endif
                        </td>
                        <td class="text-right font-mono">{{ number_format((float) $app->applied_amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="2" class="text-ss-muted">No applications.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if($note->isPosted() && (float) $note->unallocatedAmount() > 0 && auth()->user()->hasPermission('sales_credit_notes.update') && $openInvoices->isNotEmpty())
    <form method="POST" action="{{ route('accounting.receivables.credit-notes.apply', $note) }}" class="card mx-auto max-w-3xl space-y-4 p-5">
        @csrf
        <div class="font-semibold">Apply unallocated credit ({{ number_format((float) $note->unallocatedAmount(), 2) }})</div>
        <div class="space-y-2">
            @foreach($openInvoices as $i => $invoice)
                <div class="grid gap-2 sm:grid-cols-3 items-end">
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs text-ss-muted">{{ $invoice->invoice_number }} · outstanding {{ number_format((float) $invoice->outstandingAmount(), 2) }}</label>
                        <input type="hidden" name="applications[{{ $i }}][sales_invoice_id]" value="{{ $invoice->id }}">
                    </div>
                    <div>
                        <input type="number" step="0.01" min="0" name="applications[{{ $i }}][amount]" class="input" placeholder="0.00">
                    </div>
                </div>
            @endforeach
        </div>
        <div class="flex justify-end">
            <button class="btn-primary">Apply</button>
        </div>
    </form>
@endif
@endsection
