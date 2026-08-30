@extends('layouts.app-director')

@section('title', 'Konfirmasi Kenaikan Gaji')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/direktur/master-payslip-confirmation.css') }}?v=20260515-1">
@endpush

@section('main')
    <div class="main-content">
        <section class="section confirmation-page">
            <div class="section-header">
                <h1>Konfirmasi Skema Kenaikan Gaji</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-director') }}">Dashboard</a></div>
                    <div class="breadcrumb-item"><a href="{{ route('data-master-payslip') }}">Data Master Gaji</a></div>
                    <div class="breadcrumb-item">Konfirmasi</div>
                </div>
            </div>

            <div class="section-body">
                <div id="confirmationError" class="alert alert-danger" style="display: none;"></div>
                <div id="confirmationSuccess" class="alert alert-success" style="display: none;"></div>

                <div class="row">
                    <div class="col-lg-12">
                        <div class="card confirmation-summary-card">
                            <div class="card-header confirmation-header">
                                <div class="confirmation-header-copy">
                                    <h4>Hasil Penilaian Kinerja</h4>
                                    <p>Periksa ringkasan penilaian kinerja sebelum dikonfirmasi ke Data Master Gaji.</p>
                                </div>
                                <div class="confirmation-header-actions">
                                    <a href="{{ route('data-master-payslip-assessment-raise') }}" class="btn btn-light border confirmation-top-btn">
                                        <i class="fas fa-arrow-left"></i> Kembali
                                    </a>
                                    <button type="button" class="btn btn-danger confirmation-top-btn js-save-master-salary-trigger">
                                        <i class="fas fa-check-circle"></i> Konfirmasi & Simpan
                                    </button>
                                </div>
                            </div>
                            <div class="card-body">
                                <table class="table table-sm table-borderless mb-3 confirmation-summary-table">
                                    <tr>
                                        <td class="summary-label">Karyawan</td>
                                        <td class="summary-separator">:</td>
                                        <td id="summaryEmployee" class="summary-value">-</td>
                                    </tr>
                                    <tr>
                                        <td class="summary-label">Kategori Karyawan</td>
                                        <td class="summary-separator">:</td>
                                        <td id="summaryEmployeeCategory" class="summary-value">-</td>
                                    </tr>
                                    <tr>
                                        <td class="summary-label">Jabatan Saat Ini</td>
                                        <td class="summary-separator">:</td>
                                        <td id="summaryCurrentPosition" class="summary-value">-</td>
                                    </tr>
                                    <tr>
                                        <td class="summary-label">Periode Assessment</td>
                                        <td class="summary-separator">:</td>
                                        <td id="summaryAssessmentPeriod" class="summary-value">-</td>
                                    </tr>
                                    <tr>
                                        <td class="summary-label">Skor Total</td>
                                        <td class="summary-separator">:</td>
                                        <td id="summaryScore" class="summary-value">-</td>
                                    </tr>
                                    <tr>
                                        <td class="summary-label">Rata-rata Nilai</td>
                                        <td class="summary-separator">:</td>
                                        <td id="summaryAverageScore" class="summary-value">-</td>
                                    </tr>
                                    <tr>
                                        <td class="summary-label">Tier/Grade</td>
                                        <td class="summary-separator">:</td>
                                        <td id="summaryGrade" class="summary-value">-</td>
                                    </tr>
                                    <tr>
                                        <td class="summary-label">Gaji Dasar Grade</td>
                                        <td class="summary-separator">:</td>
                                        <td id="summaryBaseSalary" class="summary-value">-</td>
                                    </tr>
                                </table>

                                <h6 class="confirmation-subtitle">Detail Penilaian Kinerja</h6>
                                <div class="table-responsive">
                                    <table class="table table-bordered table-sm confirmation-criteria-table">
                                        <thead>
                                            <tr>
                                                <th>Kriteria</th>
                                                <th class="text-center" style="width: 20%;">Nilai</th>
                                                <th class="text-center" style="width: 20%;">Bobot</th>
                                            </tr>
                                        </thead>
                                        <tbody id="criteriaSummaryBody"></tbody>
                                    </table>
                                </div>

                                <div class="mt-2 summary-content-box">
                                    <small class="text-muted">Ringkasan Kinerja</small>
                                    <div id="summaryPerformanceSummary" class="mt-1">-</div>
                                </div>

                                <div class="mt-2 summary-content-box" id="summaryNoteWrapper" style="display: none;">
                                    <small class="text-muted">Catatan Penilaian</small>
                                    <div id="summaryNote" class="mt-1"></div>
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
    <script src="{{ asset('js/salary-master/master-salary-confirmation-raise.js') }}?v={{ filemtime(public_path('js/salary-master/master-salary-confirmation-raise.js')) }}"></script>
@endpush
