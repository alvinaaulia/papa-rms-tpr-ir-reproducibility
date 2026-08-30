@extends('layouts.app-pm')

@section('title', 'Tambah Kegiatan Harian PM')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/pm/add-daily-activities-pm.css') }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Tambah Kegiatan Harian PM</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-PM') }}">Dashboard</a></div>
                    <div class="breadcrumb-item"><a href="{{ route('add-daily-activities-pm') }}">Kegiatan Harian PM</a></div>
                    <div class="breadcrumb-item">Tambah Kegiatan Harian PM</div>
                </div>
            </div>

            <div class="section-body">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <h2 class="form-main-title-pm">Tambah Kegiatan Harian PM</h2>
                        <p class="form-subtitle-pm">Lengkapi form kegiatan harian</p>
                    </div>
                </div>
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body">
                                <div class="form-container">
                                    <div id="daily-activity-form" class="daily-activity-form"
                                        data-store-url="{{ url('/api/pm/daily-activities') }}"
                                        data-redirect-url="{{ route('daily-activity-history-pm') }}"
                                        data-user-id="{{ auth()->id() }}">
                                        <div class="form-section-pm">
                                            <h3 class="section-title-pm">Tanggal</h3>
                                            <div class="date-input-container">
                                                <input type="date" class="form-control date-input" id="activity-date"
                                                    value="{{ date('Y-m-d') }}">
                                            </div>
                                        </div>

                                        <div class="form-section">
                                            <h3 class="section-title-pm">Daftar Kegiatan Harian</h3>
                                            <div class="activities-container">
                                                <div class="activity-items" id="activity-items-container"></div>
                                            </div>
                                        </div>

                                        <div class="form-actions">
                                            <button type="button" class="btn btn-filter" id="btn-save-daily-activities">Simpan</button>
                                        </div>
                                    </div>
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
    <script src="{{ asset('js/daily-activity/pm/add-daily-activities-pm.js') }}"></script>
@endpush
