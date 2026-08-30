@extends('layouts.app-hrd')

@section('title', 'Laporan Rekap Absensi')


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

@push('scripts')
    <script src="{{ asset('js/presence-recap/hrd.js') }}"></script>
@endpush
