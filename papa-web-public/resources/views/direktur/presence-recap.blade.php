@extends('layouts.app-director')

@section('title', 'Laporan Rekap Absensi')

@push('style')
    <style>
        @media print {
            .main-sidebar,
            .navbar,
            .section-header {
                display: none !important;
            }
            .presence-recap-table-wrap {
                display: block !important;
            }
            .main-content {
                padding: 0 !important;
            }
        }
    </style>
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Laporan Rekap Absensi</h1>
            </div>

            <div class="section-body">
                @include('shared.presence-recap-filter', ['showEmployeeFilter' => true])
                @include('shared.presence-recap-table', ['summaryId' => 'presenceRecapSummaryWrap'])
            </div>
        </section>
    </div>
@endsection

@push('customScript')
    <script src="{{ asset('js/presence-recap/director.js') }}"></script>
@endpush
