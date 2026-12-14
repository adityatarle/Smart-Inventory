@extends('layouts.app')
@section('title', 'Financial Reconciliation')
@section('heading', 'Financial Reconciliation Centre')
@section('subheading', 'Subledger vs GL checks — differences are never silently adjusted')
@section('breadcrumb', 'SmartStock / Accounting / Reports / Reconciliation')

@section('content')
<form method="GET" class="ss-page-toolbar mb-4">
    <div class="flex flex-wrap gap-2">
        <input type="date" name="as_of" value="{{ request('as_of', $report['as_of']) }}" class="input">
        <button class="btn-secondary">Apply</button>
    </div>
</form>

<div class="space-y-3">
    @foreach($report['checks'] as $check)
        @php
            $tone = match($check['status']) {
                'verified' => 'border-emerald-500/40 bg-emerald-500/10',
                'not_supported' => 'border-amber-500/40 bg-amber-500/10',
                default => 'border-rose-500/40 bg-rose-500/10',
            };
        @endphp
        <div class="card p-4 {{ $tone }}">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <div class="font-semibold">{{ $check['label'] }}</div>
                    <div class="text-xs uppercase tracking-wide mt-1 opacity-80">{{ str_replace('_', ' ', $check['status']) }}</div>
                </div>
                <div class="text-sm font-mono text-right">
                    @if($check['subledger'] !== null)<div>Book/sub: {{ is_numeric($check['subledger']) ? number_format((float) $check['subledger'], 2) : $check['subledger'] }}</div>@endif
                    @if($check['gl'] !== null)<div>GL: {{ number_format((float) $check['gl'], 2) }}</div>@endif
                    @if($check['difference'] !== null)<div>Diff: {{ number_format((float) $check['difference'], 2) }}</div>@endif
                </div>
            </div>
            <div class="text-sm text-ss-muted mt-2">{{ $check['note'] }}</div>
            @if(!empty($check['details']))
                <pre class="mt-2 text-xs opacity-80 overflow-auto">{{ json_encode($check['details'], JSON_PRETTY_PRINT) }}</pre>
            @endif
            @if(!empty($check['items']) && count($check['items']))
                <ul class="mt-2 text-sm list-disc pl-5">
                    @foreach($check['items'] as $item)
                        <li>{{ $item->code }} — {{ $item->name }} ({{ $item->nature }})</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endforeach
</div>
@endsection
