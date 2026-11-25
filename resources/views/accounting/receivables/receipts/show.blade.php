@extends('layouts.app')
@section('title', $receipt->receipt_number)
@section('heading', $receipt->receipt_number)
@section('subheading', ($receipt->customer?->name ?? '—').' · '.ucfirst($receipt->status))
@section('breadcrumb', 'SmartStock / Accounting / Receivables / Receipts')

@section('content')
<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('accounting.receivables.receipts.index') }}" class="btn-secondary">Back</a>
        @if($receipt->canBePosted() && auth()->user()->hasPermission('customer_receipts.post'))
            <form method="POST" action="{{ route('accounting.receivables.receipts.post', $receipt) }}" onsubmit="return confirm('Post this receipt? Journal and bank book will update.')">
                @csrf
                <button class="btn-primary">Post</button>
            </form>
        @endif
        @if($receipt->canBeReversed() && auth()->user()->hasPermission('customer_receipts.reverse'))
            <form method="POST" action="{{ route('accounting.receivables.receipts.reverse', $receipt) }}" onsubmit="return confirm('Reverse this receipt? Allocations and bank/journal will reverse.')">
                @csrf
                <input type="hidden" name="memo" value="Reversal of {{ $receipt->receipt_number }}">
                <button class="btn-secondary">Reverse</button>
            </form>
        @endif
        @if($receipt->isDraft() && auth()->user()->hasPermission('customer_receipts.update'))
            <x-confirm-delete :action="route('accounting.receivables.receipts.destroy', $receipt)" title="Delete draft?" message="Delete this draft receipt?" />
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
    <div><div class="text-xs text-ss-muted">Customer</div><div>{{ $receipt->customer?->name }}</div></div>
    <div><div class="text-xs text-ss-muted">Bank / cash</div><div>{{ $receipt->bankAccount?->name }}</div></div>
    <div><div class="text-xs text-ss-muted">Date</div><div>{{ $receipt->receipt_date?->format('d M Y') }}</div></div>
    <div><div class="text-xs text-ss-muted">Method</div><div>{{ str_replace('_', ' ', $receipt->payment_method) }}</div></div>
    <div><div class="text-xs text-ss-muted">Amount</div><div class="font-mono">{{ number_format((float) $receipt->amount, 2) }}</div></div>
    <div><div class="text-xs text-ss-muted">Allocated / Unallocated</div>
        <div class="font-mono">{{ number_format((float) $receipt->allocated_amount, 2) }} / {{ number_format((float) $receipt->unallocatedAmount(), 2) }}</div>
    </div>
    <div><div class="text-xs text-ss-muted">Reference</div><div>{{ $receipt->reference_number ?: '—' }}</div></div>
    <div><div class="text-xs text-ss-muted">Journal</div>
        <div>
            @if($receipt->journalEntry)
                <a class="text-sky-300" href="{{ route('accounting.journals.show', $receipt->journalEntry) }}">{{ $receipt->journalEntry->entry_number }}</a>
            @else
                —
            @endif
        </div>
    </div>
    <div><div class="text-xs text-ss-muted">Bank txn</div>
        <div>
            @if($receipt->bankTransaction)
                <a class="text-sky-300" href="{{ route('accounting.banking.transactions.show', $receipt->bankTransaction) }}">{{ $receipt->bankTransaction->transaction_number }}</a>
            @else
                —
            @endif
        </div>
    </div>
    <div class="sm:col-span-2"><div class="text-xs text-ss-muted">Description</div><div>{{ $receipt->description ?: '—' }}</div></div>
</div>

<div class="mb-6 card overflow-hidden">
    <div class="border-b border-white/10 px-4 py-3 font-semibold">Allocations</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Invoice</th>
                    <th>Due</th>
                    <th class="text-right">Allocated</th>
                </tr>
            </thead>
            <tbody>
                @forelse($receipt->allocations as $alloc)
                    <tr>
                        <td>
                            @if($alloc->invoice)
                                <a class="text-sky-300" href="{{ route('sales-invoices.show', $alloc->invoice) }}">{{ $alloc->invoice->invoice_number }}</a>
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ optional($alloc->invoice?->due_date)->toDateString() ?? '—' }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $alloc->allocated_amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-ss-muted">No allocations.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if($receipt->isPosted() && (float) $receipt->unallocatedAmount() > 0 && auth()->user()->hasPermission('customer_receipts.allocate') && $openInvoices->isNotEmpty())
    <form method="POST" action="{{ route('accounting.receivables.receipts.allocate', $receipt) }}" class="card mx-auto max-w-3xl space-y-4 p-5">
        @csrf
        <div class="font-semibold">Allocate unallocated balance ({{ number_format((float) $receipt->unallocatedAmount(), 2) }})</div>
        <div class="space-y-2">
            @foreach($openInvoices as $i => $invoice)
                <div class="grid gap-2 sm:grid-cols-3 items-end">
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs text-ss-muted">{{ $invoice->invoice_number }} · outstanding {{ number_format((float) $invoice->outstandingAmount(), 2) }}</label>
                        <input type="hidden" name="allocations[{{ $i }}][sales_invoice_id]" value="{{ $invoice->id }}">
                    </div>
                    <div>
                        <input type="number" step="0.01" min="0" name="allocations[{{ $i }}][amount]" class="input" placeholder="0.00">
                    </div>
                </div>
            @endforeach
        </div>
        <div class="flex justify-end">
            <button class="btn-primary">Apply allocations</button>
        </div>
    </form>
@endif
@endsection
