@extends('layouts.app')
@section('title', 'General Ledger')
@section('heading', 'General Ledger')
@section('subheading', 'Posted journal lines only — drafts never affect balances')
@section('breadcrumb', 'SmartStock / Accounting / General Ledger')

@section('content')
<form method="GET" class="ss-page-toolbar mb-4">
    <div class="grid w-full gap-2 sm:grid-cols-5">
        <select name="account_id" class="input">
            <option value="">Select account</option>
            @foreach($accounts as $account)
                <option value="{{ $account->id }}" @selected((string) request('account_id') === (string) $account->id)>
                    {{ $account->code }} — {{ $account->name }}
                </option>
            @endforeach
        </select>
        <input type="date" name="from" value="{{ request('from') }}" class="input" placeholder="From">
        <input type="date" name="to" value="{{ request('to') }}" class="input" placeholder="To">
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="trial_balance" value="1" @checked(request()->boolean('trial_balance'))> Trial balance</label>
        <button class="btn-secondary">Apply</button>
    </div>
</form>

@if($ledger)
    <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-kpi-card label="Opening" :value="number_format((float) $ledger['opening_balance'], 2)" icon="circle-dot" tone="secondary" />
        <x-kpi-card label="Period debit" :value="number_format((float) $ledger['period_debit'], 2)" icon="arrow-down-left" tone="info" />
        <x-kpi-card label="Period credit" :value="number_format((float) $ledger['period_credit'], 2)" icon="arrow-up-right" tone="info" />
        <x-kpi-card label="Closing" :value="number_format((float) $ledger['closing_balance'], 2)" icon="landmark" tone="primary" />
    </div>

    <div class="card overflow-hidden mb-6">
        <div class="border-b border-white/10 px-4 py-3 font-semibold">{{ $ledger['account']->code }} — {{ $ledger['account']->name }}</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Journal</th>
                        <th>Memo</th>
                        <th class="text-right">Debit</th>
                        <th class="text-right">Credit</th>
                        <th class="text-right">Running</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($ledger['lines'] as $line)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($line->entry_date)->format('d M Y') }}</td>
                            <td><a href="{{ route('accounting.journals.show', $line->journal_entry_id) }}" class="font-mono text-sky-300">{{ $line->entry_number }}</a></td>
                            <td>{{ $line->line_memo ?: $line->entry_memo ?: '—' }}</td>
                            <td class="text-right font-mono">{{ (float) $line->debit > 0 ? number_format((float) $line->debit, 2) : '' }}</td>
                            <td class="text-right font-mono">{{ (float) $line->credit > 0 ? number_format((float) $line->credit, 2) : '' }}</td>
                            <td class="text-right font-mono">{{ number_format((float) ($line->running_balance ?? 0), 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-ss-muted">No posted lines in range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $ledger['lines']->links() }}</div>
    </div>
@endif

@if($trialBalance)
    <div class="card overflow-hidden">
        <div class="border-b border-white/10 px-4 py-3 font-semibold">Trial balance (posted only)</div>
        <div class="table-wrap border-0">
            <table class="data">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Account</th>
                        <th>Nature</th>
                        <th class="text-right">Debit</th>
                        <th class="text-right">Credit</th>
                        <th class="text-right">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($trialBalance as $row)
                        <tr>
                            <td class="font-mono">{{ $row->code }}</td>
                            <td>{{ $row->name }}</td>
                            <td>{{ ucfirst($row->nature) }}</td>
                            <td class="text-right font-mono">{{ number_format((float) $row->debit_total, 2) }}</td>
                            <td class="text-right font-mono">{{ number_format((float) $row->credit_total, 2) }}</td>
                            <td class="text-right font-mono">{{ number_format((float) $row->balance, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
