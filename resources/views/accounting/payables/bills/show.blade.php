@extends('layouts.app')
@section('title', $bill->bill_number)
@section('heading', $bill->bill_number)
@section('subheading', ($bill->supplier?->name ?? '—').' · '.str_replace('_',' ', $bill->status))
@section('breadcrumb', 'SmartStock / Accounting / Payables / Bills')

@section('content')
<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('accounting.payables.bills.index') }}" class="btn-secondary">Back</a>
        @if($bill->canBePosted() && auth()->user()->hasPermission('supplier_bills.post'))
            <form method="POST" action="{{ route('accounting.payables.bills.post', $bill) }}" onsubmit="return confirm('Post this bill?')">
                @csrf<button class="btn-primary">Post</button>
            </form>
        @endif
        @if($bill->canBeReversed() && auth()->user()->hasPermission('supplier_bills.reverse'))
            <form method="POST" action="{{ route('accounting.payables.bills.reverse', $bill) }}" onsubmit="return confirm('Reverse this bill?')">
                @csrf<button class="btn-secondary">Reverse</button>
            </form>
        @endif
        @if($bill->isDraft() && auth()->user()->hasPermission('supplier_bills.update'))
            <x-confirm-delete :action="route('accounting.payables.bills.destroy', $bill)" title="Delete draft?" message="Delete this draft bill?" />
        @endif
        @if($bill->canReceivePayment() && auth()->user()->hasPermission('supplier_payments.create'))
            <a href="{{ route('accounting.payables.payments.create', ['supplier_id' => $bill->supplier_id, 'supplier_bill_id' => $bill->id]) }}" class="btn-secondary">Record payment</a>
        @endif
    </div>
</div>

@if($errors->any())
    <div class="mb-4 rounded-lg border border-rose-500/40 bg-rose-500/10 p-3 text-sm text-rose-200">
        <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<div class="mb-6 card grid gap-4 p-5 sm:grid-cols-2">
    <div><div class="text-xs text-ss-muted">Supplier invoice</div><div>{{ $bill->supplier_invoice_number ?: '—' }}</div></div>
    <div><div class="text-xs text-ss-muted">Dates</div><div>{{ $bill->bill_date?->format('d M Y') }} · due {{ $bill->due_date?->format('d M Y') ?: '—' }}</div></div>
    <div><div class="text-xs text-ss-muted">PO / GRN</div><div>{{ $bill->purchaseOrder?->order_number ?: '—' }} / {{ $bill->goodsReceipt?->document_number ?: '—' }}</div></div>
    <div><div class="text-xs text-ss-muted">Totals</div><div class="font-mono">{{ number_format((float) $bill->total_amount, 2) }} (paid {{ number_format((float) $bill->amount_paid, 2) }}, due {{ number_format((float) $bill->outstandingAmount(), 2) }})</div></div>
    <div><div class="text-xs text-ss-muted">Journal</div>
        <div>@if($bill->journalEntry)<a class="text-sky-300" href="{{ route('accounting.journals.show', $bill->journalEntry) }}">{{ $bill->journalEntry->entry_number }}</a>@else—@endif</div>
    </div>
</div>

<div class="card overflow-hidden">
    <div class="border-b border-white/10 px-4 py-3 font-semibold">Lines</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead><tr><th>Description</th><th>Type</th><th class="text-right">Qty</th><th class="text-right">Price</th><th class="text-right">Line total</th></tr></thead>
            <tbody>
                @foreach($bill->items as $item)
                    <tr>
                        <td>{{ $item->description ?: ($item->product?->name ?: '—') }}</td>
                        <td>{{ $item->line_type }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $item->quantity, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $item->unit_price, 4) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $item->line_total, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
