@extends('layouts.app')
@section('title', $recon->reconciliation_number)
@section('heading', $recon->reconciliation_number)
@section('subheading', ($recon->bankAccount?->name ?? '—').' · '.ucfirst($recon->status))
@section('breadcrumb', 'SmartStock / Accounting / Banking / Reconciliation')

@section('content')
<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('accounting.banking.reconciliation.index') }}" class="btn-secondary">History</a>
        <a href="{{ route('accounting.banking.statements.show', $recon->statement) }}" class="btn-secondary">Statement</a>
        @if($recon->isDraft() && auth()->user()->hasPermission('bank_reconciliation.match'))
            <form method="POST" action="{{ route('accounting.banking.reconciliation.auto-match', $recon) }}">
                @csrf
                <button class="btn-secondary">Auto-match</button>
            </form>
        @endif
        @if($recon->canBeCompleted() && auth()->user()->hasPermission('bank_reconciliation.complete'))
            <form method="POST" action="{{ route('accounting.banking.reconciliation.complete', $recon) }}" onsubmit="return confirm('Complete only if difference is zero and all lines are matched/excluded.')">
                @csrf
                <button class="btn-primary">Complete</button>
            </form>
        @endif
        @if($recon->canBeReversed() && auth()->user()->hasPermission('bank_reconciliation.reverse'))
            <form method="POST" action="{{ route('accounting.banking.reconciliation.reverse', $recon) }}" onsubmit="return confirm('Reopen this reconciliation? Matches will be cleared.')">
                @csrf
                <button class="btn-secondary">Reopen</button>
            </form>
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

<div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-kpi-card label="Statement closing" :value="number_format((float) $summary['statement_closing'], 2)" icon="file-text" tone="primary" />
    <x-kpi-card label="Adjusted book" :value="number_format((float) $summary['adjusted_book'], 2)" icon="wallet" tone="info" />
    <x-kpi-card label="Difference" :value="number_format((float) $summary['difference'], 2)" icon="scale" tone="info" />
    <x-kpi-card label="Matched / Unmatched / Book open" :value="$summary['matched_count'].' / '.$summary['unmatched_statement_count'].' / '.$summary['unmatched_book_count']" icon="check-circle" tone="secondary" />
</div>

<div class="mb-6 card grid gap-4 p-5 sm:grid-cols-2">
    <div><div class="text-xs text-ss-muted">Opening book</div><div class="font-mono">{{ number_format((float) $summary['opening_book'], 2) }}</div></div>
    <div><div class="text-xs text-ss-muted">Closing book</div><div class="font-mono">{{ number_format((float) $summary['book_closing'], 2) }}</div></div>
    <div><div class="text-xs text-ss-muted">Outstanding deposits</div><div class="font-mono">{{ number_format((float) $summary['outstanding_deposits'], 2) }}</div></div>
    <div><div class="text-xs text-ss-muted">Outstanding withdrawals</div><div class="font-mono">{{ number_format((float) $summary['outstanding_withdrawals'], 2) }}</div></div>
</div>

<div class="mb-6 card overflow-hidden">
    <div class="border-b border-white/10 px-4 py-3 font-semibold">Statement lines</div>
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Date</th>
                    <th>Description</th>
                    <th class="text-right">Amount</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($recon->statement->lines as $line)
                    @php $match = $recon->matches->firstWhere('bank_statement_line_id', $line->id); @endphp
                    <tr>
                        <td>{{ $line->line_number }}</td>
                        <td>{{ $line->transaction_date?->format('d M Y') }}</td>
                        <td>{{ $line->description ?: '—' }} @if($line->reference_number)<span class="text-ss-muted">({{ $line->reference_number }})</span>@endif</td>
                        <td class="text-right font-mono">{{ $line->isCredit() ? '+' : '-' }}{{ number_format((float) $line->amount(), 2) }}</td>
                        <td>
                            <span class="badge">{{ ucfirst($line->match_status) }}</span>
                            @if($match)
                                <div class="text-xs text-ss-muted">{{ $match->bankTransaction?->transaction_number }} · {{ $match->match_type }}</div>
                            @endif
                        </td>
                        <td>
                            @if($recon->isDraft() && auth()->user()->hasPermission('bank_reconciliation.match'))
                                <div class="flex flex-wrap gap-1">
                                    @if($line->match_status === 'matched')
                                        <form method="POST" action="{{ route('accounting.banking.reconciliation.unmatch', [$recon, $line]) }}">@csrf<button class="btn-secondary text-xs">Unmatch</button></form>
                                    @elseif($line->match_status === 'excluded')
                                        <form method="POST" action="{{ route('accounting.banking.reconciliation.include', [$recon, $line]) }}">@csrf<button class="btn-secondary text-xs">Include</button></form>
                                    @else
                                        <form method="POST" action="{{ route('accounting.banking.reconciliation.exclude', [$recon, $line]) }}">@csrf<button class="btn-secondary text-xs">Exclude</button></form>
                                        @if($line->isDebit())
                                            <form method="POST" action="{{ route('accounting.banking.reconciliation.adjust', [$recon, $line]) }}">@csrf<input type="hidden" name="kind" value="bank_charge"><button class="btn-secondary text-xs">Post charge</button></form>
                                        @else
                                            <form method="POST" action="{{ route('accounting.banking.reconciliation.adjust', [$recon, $line]) }}">@csrf<input type="hidden" name="kind" value="interest"><button class="btn-secondary text-xs">Post interest</button></form>
                                        @endif
                                    @endif
                                </div>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

@if($recon->isDraft() && auth()->user()->hasPermission('bank_reconciliation.match'))
    <div class="mb-6 card overflow-hidden">
        <div class="border-b border-white/10 px-4 py-3 font-semibold">Suggested matches</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead><tr><th>Line</th><th>Candidates</th><th></th></tr></thead>
                <tbody>
                    @forelse($suggestions as $row)
                        @if($row['line']->isUnmatched())
                            <tr>
                                <td>#{{ $row['line']->line_number }} · {{ number_format((float) $row['line']->amount(), 2) }}</td>
                                <td>
                                    @forelse($row['candidates'] as $c)
                                        <div class="mb-1 text-sm">
                                            {{ $c['transaction']->transaction_number }} · {{ number_format((float) $c['transaction']->amount, 2) }}
                                            · confidence {{ $c['confidence'] }}%
                                            <span class="text-ss-muted">({{ implode(', ', $c['reasons']) }})</span>
                                            @if(count($row['candidates']) === 1 || $c['confidence'] >= 80)
                                                <form method="POST" action="{{ route('accounting.banking.reconciliation.match', $recon) }}" class="inline">
                                                    @csrf
                                                    <input type="hidden" name="bank_statement_line_id" value="{{ $row['line']->id }}">
                                                    <input type="hidden" name="bank_transaction_id" value="{{ $c['transaction']->id }}">
                                                    <button class="btn-secondary text-xs">Match</button>
                                                </form>
                                            @endif
                                        </div>
                                    @empty
                                        <span class="text-ss-muted">No candidates</span>
                                    @endforelse
                                </td>
                                <td></td>
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="3" class="text-ss-muted">No unmatched suggestions.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mb-6 card overflow-hidden">
        <div class="border-b border-white/10 px-4 py-3 font-semibold">Unmatched book transactions</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead><tr><th>Number</th><th>Date</th><th>Type</th><th>Reference</th><th class="text-right">Amount</th></tr></thead>
                <tbody>
                    @forelse($unmatchedBook as $txn)
                        <tr>
                            <td><a class="font-mono text-sky-300" href="{{ route('accounting.banking.transactions.show', $txn) }}">{{ $txn->transaction_number }}</a></td>
                            <td>{{ $txn->transaction_date?->format('d M Y') }}</td>
                            <td>{{ $txn->transaction_type }} / {{ $txn->direction }}</td>
                            <td>{{ $txn->reference_number ?: '—' }}</td>
                            <td class="text-right font-mono">{{ number_format((float) $txn->amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-ss-muted">No unmatched book transactions in period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <form method="POST" action="{{ route('accounting.banking.reconciliation.match', $recon) }}" class="card mx-auto max-w-3xl space-y-4 p-5">
        @csrf
        <div class="font-semibold">Manual match</div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="mb-1 block text-sm">Statement line ID</label>
                <select name="bank_statement_line_id" class="input" required>
                    <option value="">Select unmatched line</option>
                    @foreach($recon->statement->lines->where('match_status', 'unmatched') as $line)
                        <option value="{{ $line->id }}">#{{ $line->line_number }} · {{ number_format((float) $line->amount(), 2) }} · {{ $line->description }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-sm">Book transaction ID</label>
                <select name="bank_transaction_id" class="input" required>
                    <option value="">Select book txn</option>
                    @foreach($unmatchedBook as $txn)
                        <option value="{{ $txn->id }}">{{ $txn->transaction_number }} · {{ $txn->direction }} · {{ number_format((float) $txn->amount, 2) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="flex justify-end"><button class="btn-primary">Match</button></div>
    </form>
@endif
@endsection
