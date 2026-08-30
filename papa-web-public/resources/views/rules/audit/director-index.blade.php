@extends('layouts.app-director')

@section('title', 'Audit Logs')

@include('rules.audit.partials.index-assets')

@section('main')
    @include('rules.audit.partials.index-content')
@endsection
