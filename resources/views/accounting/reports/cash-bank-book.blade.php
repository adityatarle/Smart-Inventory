@extends('layouts.app')
@section('title', ucfirst($type).' Book')
@section('heading', ucfirst($type).' Book')
@section('subheading', 'Posted bank/cash transactions reconciled to linked GL accounts')
@section('breadcrumb', 'SmartStock / Accounting / Reports / '.ucfirst($type).' Book')

@section('content')
<form method="GET" class="ss-page-toolbar mb-4">
    <div class="grid w-full gap-2 sm:grid-cols-5">
        <select name="bank_account_id" class="input">
            <option value="">All {{ $type }} accounts</option>
            @foreach($accountOptions as $account)
                <option value="{{ $account->id }}" @selected((string) request('bank_account_id') === (string) $account->id)>{{ $account->name }}</option>
            @endforeach
        </select>
        <input type="date" name="from" value="{{ request('from') }}" class="input">
        <input type="date" name="to" value="{{ request('to') }}" class="input">
        <select name="transaction_type" class="input">
            <option value="">All types</option>
            @foreach($types as $txnType)
                <option value="{{ $txnType }}" @selected(request('transaction_type') === $txnType)>{{ $txnType }}</option>
            @endforeach
        </select>
        <div class="flex gap-2">
            <button class="btn-secondary">Apply</button>
            @if(auth()->user()?->hasPermission('financial_reports.export'))
                <a class="btn-secondary" href="{{ route('accounting.reports.'.$type.'-book.export', request()->query()) }}">CSV</a>
            @endif
            <a class="btn-secondary" target="_blank" href="{{ route('accounting.reports.'.$type.'-book.print', request()->query()) }}">Print</a>
        </div>
    </div>
</form>

<div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
    <x-kpi-card label="Opening" :value="number_format((float) $report['opening_balance'], 2)" icon="circle-dot" tone="secondary" />
    <x-kpi-card label="Deposits" :value="number_format((float) $report['deposits'], 2)" icon="arrow-down-left" tone="info" />
    <x-kpi-card label="Withdrawals" :value="number_format((float) $report['withdrawals'], 2)" icon="arrow-up-right" tone="info" />
    <x-kpi-card label="Closing" :value="number_format((float) $report['closing_balance'], 2)" icon="wallet" tone="primary" />
    <x-kpi-card label="vs GL diff" :value="number_format((float) $report['gl_difference'], 2)" icon="scale" tone="secondary" />
</div>

<div class="card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Number</th>
                    <th>Account</th>
                    <th>Type</th>
                    <th class="text-right">In</th>
                    <th class="text-right">Out</th>
                    <th class="text-right">Running</th>
                    <th>Journal</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['lines'] as $line)
                    <tr class="{{ !empty($line->is_reversal_flag) ? 'opacity-60' : '' }}">
                        <td>{{ $line->transaction_date?->format('d M Y') }}</td>
                        <td class="font-mono"><a class="text-sky-300" href="{{ route('accounting.banking.transactions.show', $line) }}">{{ $line->transaction_number }}</a></td>
                        <td>{{ $line->bankAccount?->name }}</td>
                        <td>{{ $line->transaction_type }}@if(!empty($line->is_reversal_flag)) <span class="text-xs text-amber-300">(rev)</span>@endif</td>
                        <td class="text-right font-mono">{{ $line->direction === 'in' ? number_format((float) $line->amount, 2) : '' }}</td>
                        <td class="text-right font-mono">{{ $line->direction === 'out' ? number_format((float) $line->amount, 2) : '' }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $line->running_balance, 2) }}</td>
                        <td>
                            @if($line->journal_entry_id)
                                <a class="font-mono text-sky-300" href="{{ route('accounting.journals.show', $line->journal_entry_id) }}">{{ $line->journalEntry?->entry_number }}</a>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-ss-muted">No posted transactions.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if(method_exists($report['lines'], 'links'))
        <div class="p-3">{{ $report['lines']->links() }}</div>
    @endif
</div>
@endsection
