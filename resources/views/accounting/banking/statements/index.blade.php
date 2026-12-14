@extends('layouts.app')
@section('title', 'Bank Statements')
@section('heading', 'Bank Statements')
@section('subheading', 'Imported external bank statement register')
@section('breadcrumb', 'SmartStock / Accounting / Banking / Statements')

@section('content')
<div class="ss-page-toolbar">
    <form method="GET" class="w-full">
        <div class="grid w-full gap-2 sm:grid-cols-5">
            <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Reference / file">
            <select name="bank_account_id" class="input">
                <option value="">All accounts</option>
                @foreach($accounts as $account)
                    <option value="{{ $account->id }}" @selected((string) request('bank_account_id') === (string) $account->id)>{{ $account->name }}</option>
                @endforeach
            </select>
            <select name="status" class="input">
                <option value="">All statuses</option>
                @foreach(['imported','reconciling','reconciled','cancelled'] as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                @endforeach
            </select>
            <div class="flex gap-2 sm:col-span-2">
                <button class="btn-secondary w-full justify-center">Filter</button>
                @if(auth()->user()->hasPermission('bank_statements.import'))
                    <a href="{{ route('accounting.banking.statements.create') }}" class="btn-primary shrink-0">Import</a>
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
                    <th>Reference</th>
                    <th>Account</th>
                    <th>Period</th>
                    <th>Status</th>
                    <th class="text-right">Opening</th>
                    <th class="text-right">Closing</th>
                </tr>
            </thead>
            <tbody>
                @forelse($entries as $statement)
                    <tr>
                        <td><a href="{{ route('accounting.banking.statements.show', $statement) }}" class="font-mono text-sky-300">{{ $statement->statement_reference }}</a></td>
                        <td>{{ $statement->bankAccount?->name }}</td>
                        <td>{{ $statement->statement_start_date?->format('d M Y') }} – {{ $statement->statement_end_date?->format('d M Y') }}</td>
                        <td><span class="badge">{{ ucfirst($statement->status) }}</span></td>
                        <td class="text-right font-mono">{{ number_format((float) $statement->opening_balance, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $statement->closing_balance, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-ss-muted">No statements.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $entries->links() }}</div>
</div>
@endsection
