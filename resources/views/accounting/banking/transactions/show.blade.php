@extends('layouts.app')
@section('title', $txn->transaction_number)
@section('heading', $txn->transaction_number)
@section('subheading', ucfirst(str_replace('_', ' ', $txn->transaction_type)).' · '.ucfirst($txn->status))
@section('breadcrumb', 'SmartStock / Accounting / Bank Transactions')

@section('content')
<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('accounting.banking.transactions.index') }}" class="btn-secondary">Back</a>
        @if($txn->transfer_group_id)
            <a href="{{ route('accounting.banking.transfers.show', $txn->transfer_group_id) }}" class="btn-secondary">View transfer</a>
        @endif
        @if($txn->canBePosted() && auth()->user()->hasPermission('bank_transactions.post'))
            <form method="POST" action="{{ route('accounting.banking.transactions.post', $txn) }}" onsubmit="return confirm('Post this transaction? Posted records are immutable.')">
                @csrf
                <button class="btn-primary">Post</button>
            </form>
        @endif
        @if($txn->canBeReversed() && ! $txn->transfer_group_id && auth()->user()->hasPermission('bank_transactions.reverse'))
            <form method="POST" action="{{ route('accounting.banking.transactions.reverse', $txn) }}" onsubmit="return confirm('Create a reversal entry?')">
                @csrf
                <button class="btn-secondary">Reverse</button>
            </form>
        @endif
        @if($txn->isDraft() && ! $txn->transfer_group_id && auth()->user()->hasPermission('bank_transactions.update'))
            <x-confirm-delete :action="route('accounting.banking.transactions.destroy', $txn)" title="Delete draft?" message="Delete this draft transaction?" />
        @endif
    </div>
</div>

@if($errors->any())
    <div class="mb-4 rounded-lg border border-rose-500/40 bg-rose-500/10 p-3 text-sm text-rose-200">
        <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<div class="card grid gap-4 p-5 sm:grid-cols-2">
    <div><div class="text-xs text-ss-muted">Account</div><div>{{ $txn->bankAccount?->name }}</div></div>
    <div><div class="text-xs text-ss-muted">Date</div><div>{{ $txn->transaction_date?->format('d M Y') }}</div></div>
    <div><div class="text-xs text-ss-muted">Amount</div><div class="font-mono">{{ number_format((float) $txn->amount, 2) }} ({{ $txn->direction }})</div></div>
    <div><div class="text-xs text-ss-muted">Contra GL</div><div>{{ $txn->contraAccount?->code }} {{ $txn->contraAccount?->name }}</div></div>
    <div><div class="text-xs text-ss-muted">Reference</div><div>{{ $txn->reference_number ?: '—' }}</div></div>
    <div><div class="text-xs text-ss-muted">Journal</div>
        <div>
            @if($txn->journalEntry)
                <a class="text-sky-300" href="{{ route('accounting.journals.show', $txn->journalEntry) }}">{{ $txn->journalEntry->entry_number }}</a>
            @else
                —
            @endif
        </div>
    </div>
    <div class="sm:col-span-2"><div class="text-xs text-ss-muted">Description</div><div>{{ $txn->description ?: '—' }}</div></div>
</div>
@endsection
