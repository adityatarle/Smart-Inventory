@extends('layouts.app')
@section('title', $journal->entry_number)
@section('heading', $journal->entry_number)
@section('subheading', ucfirst($journal->status).' · '.$journal->entry_date->format('d M Y'))
@section('breadcrumb', 'SmartStock / Accounting / Journals')

@section('content')
<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('accounting.journals.index') }}" class="btn-secondary">Back</a>
        <a href="{{ route('accounting.journals.print', $journal) }}" class="btn-secondary" target="_blank">Print</a>
        @if($journal->isDraft() && auth()->user()->hasPermission('journals.update'))
            <a href="{{ route('accounting.journals.edit', $journal) }}" class="btn-secondary">Edit</a>
            <x-confirm-delete :action="route('accounting.journals.destroy', $journal)" title="Delete draft?" message="Delete this draft journal?" />
        @endif
        @if($journal->canBePosted() && auth()->user()->hasPermission('journals.post'))
            <form method="POST" action="{{ route('accounting.journals.post', $journal) }}" onsubmit="return confirm('Post this journal? Posted journals are immutable.')">
                @csrf
                <button class="btn-primary">Post</button>
            </form>
        @endif
        @if($journal->canBeReversed() && auth()->user()->hasPermission('journals.reverse'))
            <form method="POST" action="{{ route('accounting.journals.reverse', $journal) }}" onsubmit="return confirm('Create an equal-and-opposite reversal entry?')">
                @csrf
                <button class="btn-secondary">Reverse</button>
            </form>
        @endif
    </div>
</div>

@if($errors->any())
    <div class="mb-4 rounded-lg border border-rose-500/40 bg-rose-500/10 p-3 text-sm text-rose-200">
        <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<div class="mb-4 grid gap-4 lg:grid-cols-3">
    <div class="card space-y-2 p-4 lg:col-span-2">
        <div class="grid gap-3 sm:grid-cols-2">
            <div><div class="text-xs text-ss-muted">Fiscal year</div><div>{{ $journal->fiscalYear?->name }}</div></div>
            <div><div class="text-xs text-ss-muted">Period</div><div>{{ $journal->period?->name }}</div></div>
            <div><div class="text-xs text-ss-muted">Created by</div><div>{{ $journal->creator?->name ?? '—' }}</div></div>
            <div><div class="text-xs text-ss-muted">Posted by</div><div>{{ $journal->poster?->name ?? '—' }} @if($journal->posted_at)<span class="text-ss-muted">· {{ $journal->posted_at->format('d M Y H:i') }}</span>@endif</div></div>
        </div>
        <div><div class="text-xs text-ss-muted">Memo</div><div>{{ $journal->memo ?: '—' }}</div></div>
        @if($journal->reverses_id)
            <div class="text-sm">Reverses <a class="text-sky-300" href="{{ route('accounting.journals.show', $journal->reverses_id) }}">original</a></div>
        @endif
        @if($journal->reversed_by_id)
            <div class="text-sm">Reversed by <a class="text-sky-300" href="{{ route('accounting.journals.show', $journal->reversed_by_id) }}">{{ $journal->reversedBy?->entry_number ?? 'entry' }}</a></div>
        @endif
    </div>
    <div class="card space-y-2 p-4">
        <div class="flex justify-between"><span class="text-ss-muted">Total debit</span><span class="font-mono">{{ number_format((float) $journal->total_debit, 2) }}</span></div>
        <div class="flex justify-between"><span class="text-ss-muted">Total credit</span><span class="font-mono">{{ number_format((float) $journal->total_credit, 2) }}</span></div>
    </div>
</div>

<div class="card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Account</th>
                    <th>Memo</th>
                    <th class="text-right">Debit</th>
                    <th class="text-right">Credit</th>
                </tr>
            </thead>
            <tbody>
                @foreach($journal->lines as $line)
                    <tr>
                        <td>{{ $line->line_no }}</td>
                        <td><span class="font-mono text-xs text-ss-muted">{{ $line->account?->code }}</span> {{ $line->account?->name }}</td>
                        <td>{{ $line->memo ?: '—' }}</td>
                        <td class="text-right font-mono">{{ (float) $line->debit > 0 ? number_format((float) $line->debit, 2) : '' }}</td>
                        <td class="text-right font-mono">{{ (float) $line->credit > 0 ? number_format((float) $line->credit, 2) : '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
