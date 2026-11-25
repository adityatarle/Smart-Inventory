@extends('layouts.app')
@section('title', 'Edit '.$quotation->quotation_number)
@section('heading', 'Edit '.$quotation->quotation_number)
@section('subheading', 'Draft only')
@section('breadcrumb', 'SmartStock / Sales / Quotations / Edit')

@section('content')
@include('sales.quotations._form', [
    'action' => route('quotations.update', $quotation),
    'method' => 'PUT',
    'quotation' => $quotation,
])
@endsection
