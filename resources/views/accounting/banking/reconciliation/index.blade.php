@extends('layouts.app')
@section('title', 'Reconciliation History')
@section('heading', 'Reconciliation History')
@section('subheading', 'Draft and completed bank reconciliations')
@section('breadcrumb', 'SmartStock / Accounting / Banking / Reconciliation')

@section('content')
<div class="ss-page-toolbar">
    <form method="GET" class="w-full">
        <div class="grid w-full gap-2 sm:grid-cols-4">
            <input type="search" name="search" value="{{ request('search') }}" class="input" placeholder="Number">
            <select name="status" class="input">
                <option value="">All statuses</option>
                @foreach(['draft','completed','reversed'] as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                @endforeach
            </select>
            <div class="flex gap-2 sm:col-span-2">
                <button class="btn-secondary w-full justify-center">Filter</button>
                <a href="{{ route('accounting.banking.reconciliation.dashboard') }}" class="btn-secondary shrink-0">Dashboard</a>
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
                    <th>Account</th>
                    <th>Period</th>
                    <th>Status</th>
                    <th class="text-right">Difference</th>
                </tr>
            </thead>
            <tbody>
                @forelse($entries as $recon)
                    <tr>
                        <td><a href="{{ route('accounting.banking.reconciliation.show', $recon) }}" class="font-mono text-sky-300">{{ $recon->reconciliation_number }}</a></td>
                        <td>{{ $recon->bankAccount?->name }}</td>
                        <td>{{ $recon->period_start?->format('d M Y') }} – {{ $recon->period_end?->format('d M Y') }}</td>
                        <td><span class="badge">{{ ucfirst($recon->status) }}</span></td>
                        <td class="text-right font-mono">{{ number_format((float) $recon->difference, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-ss-muted">No reconciliations.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $entries->links() }}</div>
</div>
@endsection
