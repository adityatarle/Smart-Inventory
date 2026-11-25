@extends('layouts.app')
@section('title', 'Customer Statements')
@section('heading', 'Customer Statements')
@section('subheading', 'Invoice, receipt and running balance history')
@section('breadcrumb', 'SmartStock / Accounting / Receivables / Statements')

@section('content')
<div class="card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Customer</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($customers as $customer)
                    <tr>
                        <td class="font-mono">{{ $customer->code }}</td>
                        <td>{{ $customer->name }}</td>
                        <td class="text-right">
                            <a href="{{ route('accounting.receivables.statements.show', $customer) }}" class="btn-secondary">Open statement</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-ss-muted">No customers.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
