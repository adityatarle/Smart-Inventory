@extends('layouts.app')
@section('title', $account->code)
@section('heading', $account->code.' — '.$account->name)
@section('subheading', ucfirst($account->nature).' · '.($account->group?->name ?? '—'))
@section('breadcrumb', 'SmartStock / Accounting / Accounts')

@section('content')
@php
    $canManage = auth()->user()->hasPermission('accounts.manage') || auth()->user()->hasPermission('accounts.update');
@endphp

<div class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('accounting.accounts.index') }}" class="btn-secondary">Back</a>
        <a href="{{ route('accounting.general-ledger.index', ['account_id' => $account->id]) }}" class="btn-secondary">Ledger</a>
        @if($canManage)
            <a href="{{ route('accounting.accounts.edit', $account) }}" class="btn-primary">Edit</a>
            @unless($account->is_system)
                <x-confirm-delete :action="route('accounting.accounts.destroy', $account)" title="Delete account?" :message="'Delete '.$account->code.'?'" />
            @endunless
        @endif
    </div>
</div>

<div class="grid gap-4 lg:grid-cols-3">
    <div class="card space-y-2 p-4 lg:col-span-2">
        <div class="grid gap-3 sm:grid-cols-2">
            <div><div class="text-xs text-ss-muted">Code</div><div class="font-mono">{{ $account->code }}</div></div>
            <div><div class="text-xs text-ss-muted">Parent</div><div>{{ $account->parent?->code ?? '—' }}</div></div>
            <div><div class="text-xs text-ss-muted">Group</div><div>{{ $account->group?->name }}</div></div>
            <div><div class="text-xs text-ss-muted">Journal lines</div><div>{{ number_format($journalCount) }}</div></div>
        </div>
        <div class="flex flex-wrap gap-2 pt-2 text-xs">
            @if($account->is_group)<span class="badge">Group</span>@endif
            @if($account->is_postable)<span class="badge">Postable</span>@endif
            @if($account->is_system)<span class="badge">System</span>@endif
            @if($account->is_bank_or_cash)<span class="badge">Bank/Cash</span>@endif
            <span class="badge">{{ $account->is_active ? 'Active' : 'Inactive' }}</span>
        </div>
    </div>
    <div class="card p-4">
        <div class="mb-2 font-semibold">Children</div>
        @forelse($account->children as $child)
            <div class="flex justify-between py-1 text-sm">
                <span class="font-mono text-ss-muted">{{ $child->code }}</span>
                <a href="{{ route('accounting.accounts.show', $child) }}" class="text-sky-300">{{ $child->name }}</a>
            </div>
        @empty
            <p class="text-sm text-ss-muted">No child accounts.</p>
        @endforelse
    </div>
</div>
@endsection
