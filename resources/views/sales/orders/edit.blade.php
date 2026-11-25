@extends('layouts.app')
@section('title', 'Edit '.$salesOrder->order_number)
@section('heading', 'Edit '.$salesOrder->order_number)
@section('subheading', 'Draft or rejected orders only')
@section('breadcrumb', 'SmartStock / Sales / Orders / Edit')

@section('content')
@include('sales.orders._form', [
    'action' => route('sales-orders.update', $salesOrder),
    'method' => 'PUT',
    'salesOrder' => $salesOrder,
])
@endsection
