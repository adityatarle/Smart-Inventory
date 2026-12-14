@extends('layouts.app')
@section('title', 'Financial Reports')
@section('heading', 'Financial Reports')
@section('subheading', 'Posted journals only — Phase 6.8 reporting hub')
@section('breadcrumb', 'SmartStock / Accounting / Reports')

@section('content')
<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
    @foreach($links as $link)
        @if(! $link['permission'] || auth()->user()?->hasPermission($link['permission']))
            <a href="{{ route($link['route']) }}" class="card p-4 hover:border-sky-400/40 transition">
                <div class="font-semibold">{{ $link['label'] }}</div>
                <div class="text-sm text-ss-muted mt-1">Open report</div>
            </a>
        @endif
    @endforeach
</div>
@endsection
