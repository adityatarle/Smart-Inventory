@extends('layouts.app')
@section('title', 'Supplier Statements')
@section('heading', 'Supplier Statements')
@section('subheading', 'Bills, payments and running balance')
@section('breadcrumb', 'SmartStock / Accounting / Payables / Statements')

@section('content')
<div class="card overflow-hidden">
    <div class="table-wrap border-0">
        <table class="data">
            <thead><tr><th>Code</th><th>Supplier</th><th></th></tr></thead>
            <tbody>
                @forelse($suppliers as $supplier)
                    <tr>
                        <td class="font-mono">{{ $supplier->code }}</td>
                        <td>{{ $supplier->name }}</td>
                        <td class="text-right"><a href="{{ route('accounting.payables.statements.show', $supplier) }}" class="btn-secondary">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-ss-muted">No suppliers.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
