@extends('layouts.app')
@section('title', 'Edit Journal')
@section('heading', 'Edit '.$journal->entry_number)
@section('subheading', 'Draft journals only')
@section('breadcrumb', 'SmartStock / Accounting / Journals / Edit')

@section('content')
<form method="POST" action="{{ route('accounting.journals.update', $journal) }}" class="space-y-4">
    @csrf
    @method('PUT')
    <div class="card grid gap-4 p-5 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm">Entry date</label>
            <input type="date" name="entry_date" class="input" value="{{ old('entry_date', $journal->entry_date->toDateString()) }}" required>
            @error('entry_date')<p class="mt-1 text-sm text-rose-300">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2">
            <label class="mb-1 block text-sm">Memo</label>
            <textarea name="memo" class="input" rows="2">{{ old('memo', $journal->memo) }}</textarea>
        </div>
    </div>

    <div class="card p-5">
        <div class="mb-3 font-semibold">Lines</div>
        @error('lines')<p class="mb-2 text-sm text-rose-300">{{ $message }}</p>@enderror
        @include('accounting.partials.journal-lines-form')
    </div>

    <div class="flex justify-end gap-2">
        <a href="{{ route('accounting.journals.show', $journal) }}" class="btn-secondary">Cancel</a>
        <button class="btn-primary">Update draft</button>
    </div>
</form>
@endsection
