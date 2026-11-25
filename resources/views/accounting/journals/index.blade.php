@extends('layouts.app')
@section('title', 'Journal Entries')
@section('heading', 'Journal Entries')
@section('subheading', 'Draft, post and reverse double-entry journals')
@section('breadcrumb', 'SmartStock / Accounting / Journals')

@section('content')
<div class="ss-page-toolbar">
    <form method="GET" class="w-full">
        <div class="grid w-full gap-2 sm:grid-cols-5">
            <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Number or memo">
            <select name="status" class="input">
                <option value="">All statuses</option>
                @foreach(['draft','posted','reversed'] as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                @endforeach
            </select>
            <input type="date" name="from" value="{{ request('from') }}" class="input">
            <input type="date" name="to" value="{{ request('to') }}" class="input">
            <div class="flex gap-2">
                <button class="btn-secondary w-full justify-center">Filter</button>
                @if(auth()->user()->hasPermission('journals.create'))
                    <a href="{{ route('accounting.journals.create') }}" class="btn-primary shrink-0">New</a>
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
                    <th>Memo</th>
                    <th>Status</th>
                    <th class="text-right">Debit</th>
                    <th class="text-right">Credit</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($entries as $entry)
                    <tr>
                        <td class="font-mono text-sm">{{ $entry->entry_number }}</td>
                        <td>{{ $entry->entry_date?->format('d M Y') }}</td>
                        <td class="max-w-xs truncate">{{ $entry->memo ?: '—' }}</td>
                        <td><span class="badge">{{ ucfirst($entry->status) }}</span></td>
                        <td class="text-right font-mono">{{ number_format((float) $entry->total_debit, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $entry->total_credit, 2) }}</td>
                        <td><a href="{{ route('accounting.journals.show', $entry) }}" class="font-semibold text-sky-300">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-ss-muted">No journal entries.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $entries->links() }}</div>
</div>
@endsection
