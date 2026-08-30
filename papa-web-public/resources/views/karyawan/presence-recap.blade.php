@extends('layouts.app')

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

            <div class="section-body" data-presence-recap-pdf-url="{{ route('presence-recap-pdf-karyawan') }}">
                @include('shared.presence-recap-filter', [
                    'showEmployeeFilter' => false,
                    'printLabel' => 'Cetak PDF',
                ])
                @include('shared.presence-recap-table', ['summaryId' => 'presenceRecapSummary'])
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/presence-recap/employee.js') }}"></script>
@endpush
