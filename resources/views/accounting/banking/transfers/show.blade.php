@extends('layouts.app')
@section('title', 'Transfer')
@section('heading', 'Transfer')
@section('subheading', 'Group '.$groupId)
@section('breadcrumb', 'SmartStock / Accounting / Transfers')

@section('content')
<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('accounting.banking.transfers.index') }}" class="btn-secondary">Back</a>
        @if($out && $out->isDraft() && auth()->user()->hasPermission('bank_transactions.post'))
            <form method="POST" action="{{ route('accounting.banking.transfers.post', $groupId) }}" onsubmit="return confirm('Post this transfer?')">
                @csrf
                <button class="btn-primary">Post transfer</button>
            </form>
        @endif
        @if($out && $out->isPosted() && ! $out->reversed_by_id && auth()->user()->hasPermission('bank_transactions.reverse'))
            <form method="POST" action="{{ route('accounting.banking.transfers.reverse', $groupId) }}" onsubmit="return confirm('Reverse this transfer? Both legs and the journal will be reversed.')">
                @csrf
                <button class="btn-secondary">Reverse transfer</button>
            </form>
        @endif
    </div>
</div>

@if($errors->any())
    <div class="mb-4 rounded-lg border border-rose-500/40 bg-rose-500/10 p-3 text-sm text-rose-200">
        <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<div class="card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Leg</th>
                    <th>Number</th>
                    <th>Account</th>
                    <th>Direction</th>
                    <th>Status</th>
                    <th class="text-right">Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach($legs as $leg)
                    <tr>
                        <td>{{ str_replace('_', ' ', $leg->transaction_type) }}</td>
                        <td class="font-mono text-sm">{{ $leg->transaction_number }}</td>
                        <td>{{ $leg->bankAccount?->name }}</td>
                        <td>{{ $leg->direction }}</td>
                        <td><span class="badge">{{ ucfirst($leg->status) }}</span></td>
                        <td class="text-right font-mono">{{ number_format((float) $leg->amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if($out?->journalEntry)
        <div class="border-t border-white/10 px-4 py-3 text-sm">
            Journal:
            <a class="text-sky-300" href="{{ route('accounting.journals.show', $out->journalEntry) }}">{{ $out->journalEntry->entry_number }}</a>
        </div>
    @endif
</div>
@endsection
