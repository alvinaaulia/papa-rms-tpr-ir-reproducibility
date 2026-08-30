@extends('layouts.app-director')

@section('title', 'Detail Audit Trail')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/audit/detail.css') }}?v={{ filemtime(public_path('css/payroll/rules/audit/detail.css')) }}">
@endpush

@section('main')
    @include('rules.audit.partials.detail-content')
@endsection
