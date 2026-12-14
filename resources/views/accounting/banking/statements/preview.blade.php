@extends('layouts.app')
@section('title', 'Preview Statement')
@section('heading', 'Preview Statement')
@section('subheading', $fileName.' · '.count($preview['lines']).' lines · computed closing '.$preview['computed_closing'])
@section('breadcrumb', 'SmartStock / Accounting / Banking / Statements / Preview')

@section('content')
<div class="mb-4 card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Date</th>
                    <th>Description</th>
                    <th>Reference</th>
                    <th class="text-right">Debit</th>
                    <th class="text-right">Credit</th>
                    <th class="text-right">Running</th>
                </tr>
            </thead>
            <tbody>
                @foreach($preview['lines'] as $i => $line)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $line['transaction_date'] }}</td>
                        <td>{{ $line['description'] ?: '—' }}</td>
                        <td>{{ $line['reference_number'] ?: '—' }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $line['debit_amount'], 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $line['credit_amount'], 2) }}</td>
                        <td class="text-right font-mono">{{ $line['running_balance'] !== null ? number_format((float) $line['running_balance'], 2) : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<form method="POST" action="{{ route('accounting.banking.statements.store') }}" class="flex justify-end gap-2">
    @csrf
    <input type="hidden" name="bank_account_id" value="{{ $meta['bank_account_id'] }}">
    <input type="hidden" name="statement_reference" value="{{ $meta['statement_reference'] }}">
    <input type="hidden" name="statement_start_date" value="{{ $meta['statement_start_date'] }}">
    <input type="hidden" name="statement_end_date" value="{{ $meta['statement_end_date'] }}">
    <input type="hidden" name="opening_balance" value="{{ $meta['opening_balance'] }}">
    <input type="hidden" name="closing_balance" value="{{ $meta['closing_balance'] }}">
    <a href="{{ route('accounting.banking.statements.create') }}" class="btn-secondary">Back</a>
    <button class="btn-primary">Confirm import</button>
</form>
@endsection
