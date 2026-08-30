@extends('layouts.app-pm')

@section('title', 'Laporan Rekap Absensi')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/presence-recap-shared.css') }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Laporan Rekap Absensi</h1>
            </div>

            <div class="section-body">
                @include('shared.presence-recap-filter', [
                    'showEmployeeFilter' => false,
                    'printLabel' => 'Cetak Halaman',
                ])
                @include('shared.presence-recap-table', ['summaryId' => 'presenceRecapSummary'])
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/presence-recap/presence-recap-ui.js') }}"></script>
    <script src="{{ asset('js/presence-recap/employee.js') }}"></script>
@endpush
