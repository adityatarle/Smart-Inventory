@extends('layouts.app')
@section('title', $payment->payment_number)
@section('heading', $payment->payment_number)
@section('subheading', ($payment->supplier?->name ?? '—').' · '.ucfirst($payment->status))
@section('breadcrumb', 'SmartStock / Accounting / Payables / Payments')

@section('content')
<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('accounting.payables.payments.index') }}" class="btn-secondary">Back</a>
        @if($payment->canBePosted() && auth()->user()->hasPermission('supplier_payments.post'))
            <form method="POST" action="{{ route('accounting.payables.payments.post', $payment) }}" onsubmit="return confirm('Post this payment?')">
                @csrf<button class="btn-primary">Post</button>
            </form>
        @endif
        @if($payment->canBeReversed() && auth()->user()->hasPermission('supplier_payments.reverse'))
            <form method="POST" action="{{ route('accounting.payables.payments.reverse', $payment) }}" onsubmit="return confirm('Reverse this payment?')">
                @csrf<button class="btn-secondary">Reverse</button>
            </form>
        @endif
        @if($payment->isDraft() && auth()->user()->hasPermission('supplier_payments.update'))
            <x-confirm-delete :action="route('accounting.payables.payments.destroy', $payment)" title="Delete draft?" message="Delete this draft payment?" />
        @endif
    </div>
</div>

@if($errors->any())
    <div class="mb-4 rounded-lg border border-rose-500/40 bg-rose-500/10 p-3 text-sm text-rose-200">
        <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<div class="mb-6 card grid gap-4 p-5 sm:grid-cols-2">
    <div><div class="text-xs text-ss-muted">Bank</div><div>{{ $payment->bankAccount?->name }}</div></div>
    <div><div class="text-xs text-ss-muted">Date</div><div>{{ $payment->payment_date?->format('d M Y') }}</div></div>
    <div><div class="text-xs text-ss-muted">Amount</div><div class="font-mono">{{ number_format((float) $payment->amount, 2) }}</div></div>
    <div><div class="text-xs text-ss-muted">Allocated / Unallocated</div><div class="font-mono">{{ number_format((float) $payment->allocated_amount, 2) }} / {{ number_format((float) $payment->unallocatedAmount(), 2) }}</div></div>
    <div><div class="text-xs text-ss-muted">Journal</div>
        <div>@if($payment->journalEntry)<a class="text-sky-300" href="{{ route('accounting.journals.show', $payment->journalEntry) }}">{{ $payment->journalEntry->entry_number }}</a>@else—@endif</div>
    </div>
    <div><div class="text-xs text-ss-muted">Bank txn</div>
        <div>@if($payment->bankTransaction)<a class="text-sky-300" href="{{ route('accounting.banking.transactions.show', $payment->bankTransaction) }}">{{ $payment->bankTransaction->transaction_number }}</a>@else—@endif</div>
    </div>
</div>

<div class="mb-6 card overflow-hidden">
    <div class="border-b border-white/10 px-4 py-3 font-semibold">Allocations</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead><tr><th>Bill</th><th class="text-right">Allocated</th></tr></thead>
            <tbody>
                @forelse($payment->allocations as $alloc)
                    <tr>
                        <td>@if($alloc->bill)<a class="text-sky-300" href="{{ route('accounting.payables.bills.show', $alloc->bill) }}">{{ $alloc->bill->bill_number }}</a>@else—@endif</td>
                        <td class="text-right font-mono">{{ number_format((float) $alloc->allocated_amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="2" class="text-ss-muted">No allocations.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if($payment->isPosted() && (float) $payment->unallocatedAmount() > 0 && auth()->user()->hasPermission('supplier_payments.allocate') && $openBills->isNotEmpty())
    <form method="POST" action="{{ route('accounting.payables.payments.allocate', $payment) }}" class="card mx-auto max-w-3xl space-y-4 p-5">
        @csrf
        <div class="font-semibold">Allocate unallocated ({{ number_format((float) $payment->unallocatedAmount(), 2) }})</div>
        @foreach($openBills as $i => $bill)
            <div class="grid gap-2 sm:grid-cols-3 items-end">
                <div class="sm:col-span-2 text-xs text-ss-muted">
                    {{ $bill->bill_number }} · outstanding {{ number_format((float) $bill->outstandingAmount(), 2) }}
                    <input type="hidden" name="allocations[{{ $i }}][supplier_bill_id]" value="{{ $bill->id }}">
                </div>
                <input type="number" step="0.01" min="0" name="allocations[{{ $i }}][amount]" class="input" placeholder="0.00">
            </div>
        @endforeach
        <div class="flex justify-end"><button class="btn-primary">Apply allocations</button></div>
    </form>
@endif
@endsection
