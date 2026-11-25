@extends('layouts.app')
@section('title', 'New Quotation')
@section('heading', 'New Quotation')
@section('subheading', 'Draft customer quotation')
@section('breadcrumb', 'SmartStock / Sales / Quotations / New')

@section('content')
@include('sales.quotations._form', [
    'action' => route('quotations.store'),
    'method' => null,
    'quotation' => null,
])
@endsection
