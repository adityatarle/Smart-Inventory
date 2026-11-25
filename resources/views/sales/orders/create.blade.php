@extends('layouts.app')
@section('title', 'New Sales Order')
@section('heading', 'New Sales Order')
@section('subheading', 'Draft → submit for approval')
@section('breadcrumb', 'SmartStock / Sales / Orders / New')

@section('content')
@include('sales.orders._form', [
    'action' => route('sales-orders.store'),
    'method' => null,
    'salesOrder' => null,
])
@endsection
