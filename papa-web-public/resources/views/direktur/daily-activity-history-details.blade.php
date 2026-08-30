@extends('layouts.app-director')

@section('title', 'Detail Kegiatan Harian PM')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/pm/daily-activity-details.css') }}">
@endpush

@section('main')
    <div class="main-content daily-activity-details-page"
        data-api-url="{{ url('/api/supervisor/pm-daily-activities/by-date') }}"
        data-history-url="{{ route('daily-activity-history-director') }}">
        <section class="section">
            <div class="section-header">
                <h1>Detail Kegiatan Harian PM</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-director') }}">Dashboard</a></div>
                    <div class="breadcrumb-item"><a href="{{ route('daily-activity-history-director', request()->only('pm_id')) }}">Riwayat Kegiatan Harian PM</a></div>
                    <div class="breadcrumb-item">Detail Kegiatan Harian</div>
                </div>
            </div>

            <div class="section-body">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <h2 class="page-title-details">Detail Kegiatan Harian PM</h2>
                        <p class="page-subtitle-details">Detail Kegiatan Harian</p>
                        <p class="text-muted mb-0">PM: <strong id="pmNameLabel">-</strong></p>
                    </div>
                </div>

                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h4>Tabel Kegiatan Harian</h4>
                            </div>
                            <hr class="mt-0 mb-0" style="border-color: #D51C48">
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-bordered">
                                        <thead>
                                            <tr>
                                                <th class="text-center" width="5%">No.</th>
                                                <th class="text-center" width="15%">Tanggal</th>
                                                <th class="text-center" width="45%">List Kegiatan Harian</th>
                                                <th class="text-center" width="20%">Status</th>
                                                <th class="text-center" width="15%">Prioritas</th>
                                                <th class="text-center" width="20%">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody id="dailyActivityDetailBody"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('customScript')
    <script src="{{ asset('js/daily-activity/supervisor/daily-activity-details.js') }}"></script>
@endpush
