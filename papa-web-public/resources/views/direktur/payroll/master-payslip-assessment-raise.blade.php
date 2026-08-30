@extends('layouts.app-director')

@section('title', 'Form Penilaian Kenaikan Gaji')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/direktur/master-payslip-assessment.css') }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section assessment-page">
            <div class="section-header">
                <h1>Form Penentuan Gaji Skema Kenaikan</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-director') }}">Dashboard</a></div>
                    <div class="breadcrumb-item"><a href="{{ route('data-master-payslip') }}">Data Master Gaji</a></div>
                    <div class="breadcrumb-item">Assessment Kenaikan</div>
                </div>
            </div>

            <div class="section-body">
                <div id="assessmentError" class="alert alert-danger" style="display: none;"></div>
                <div id="assessmentInfo" class="alert alert-info" style="display: none;"></div>

                <div class="row assessment-grid">
                    <div class="col-xl-8 col-lg-7">
                        <div class="card assessment-card">
                            <div class="card-header">
                                <h4>Form Assessment Kinerja</h4>
                            </div>
                            <div class="card-body">
                                <form id="salaryRaiseAssessmentForm" class="assessment-form">
                                    <div class="assessment-form-section">
                                        <h6 class="assessment-section-title">Profil Karyawan</h6>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="id_user">Karyawan</label>
                                                    <select class="form-control select2" id="id_user" name="id_user" required>
                                                        <option value="">Pilih karyawan</option>
                                                    </select>
                                                    <div class="invalid-feedback" id="id_user_error"></div>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="employee_category_display">Kategori Karyawan</label>
                                                    <input type="hidden" id="employee_category" name="employee_category">
                                                    <input
                                                        type="text"
                                                        class="form-control"
                                                        id="employee_category_display"
                                                        placeholder="Otomatis dari status karyawan"
                                                        readonly>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="current_position">Jabatan Saat Ini</label>
                                                    <input
                                                        type="text"
                                                        class="form-control"
                                                        id="current_position"
                                                        name="current_position"
                                                        placeholder="Contoh: Backend Developer"
                                                        required>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="assessment_period">Periode Assessment</label>
                                                    <input
                                                        type="month"
                                                        class="form-control"
                                                        id="assessment_period"
                                                        name="assessment_period"
                                                        required>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="assessment-form-section">
                                        <h6 class="assessment-section-title">Penilaian Kinerja (Nilai 1 - 5)</h6>
                                        <div class="row assessment-score-grid">
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="score_skill">1. Penguasaan Skill/Teknis Pekerjaan</label>
                                                    <select class="form-control score-input select2" id="score_skill" name="score_skill" required>
                                                        <option value="">Pilih nilai</option>
                                                        <option value="1">1 - Sangat Kurang</option>
                                                        <option value="2">2 - Kurang</option>
                                                        <option value="3">3 - Cukup</option>
                                                        <option value="4">4 - Baik</option>
                                                        <option value="5">5 - Sangat Baik</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="score_work_quality">2. Kualitas Hasil Kerja</label>
                                                    <select class="form-control score-input select2" id="score_work_quality" name="score_work_quality" required>
                                                        <option value="">Pilih nilai</option>
                                                        <option value="1">1 - Sangat Kurang</option>
                                                        <option value="2">2 - Kurang</option>
                                                        <option value="3">3 - Cukup</option>
                                                        <option value="4">4 - Baik</option>
                                                        <option value="5">5 - Sangat Baik</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="score_productivity">3. Produktivitas Kerja</label>
                                                    <select class="form-control score-input select2" id="score_productivity" name="score_productivity" required>
                                                        <option value="">Pilih nilai</option>
                                                        <option value="1">1 - Sangat Kurang</option>
                                                        <option value="2">2 - Kurang</option>
                                                        <option value="3">3 - Cukup</option>
                                                        <option value="4">4 - Baik</option>
                                                        <option value="5">5 - Sangat Baik</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="score_discipline">4. Kedisiplinan</label>
                                                    <select class="form-control score-input select2" id="score_discipline" name="score_discipline" required>
                                                        <option value="">Pilih nilai</option>
                                                        <option value="1">1 - Sangat Kurang</option>
                                                        <option value="2">2 - Kurang</option>
                                                        <option value="3">3 - Cukup</option>
                                                        <option value="4">4 - Baik</option>
                                                        <option value="5">5 - Sangat Baik</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="score_honesty">5. Kejujuran</label>
                                                    <select class="form-control score-input select2" id="score_honesty" name="score_honesty" required>
                                                        <option value="">Pilih nilai</option>
                                                        <option value="1">1 - Sangat Kurang</option>
                                                        <option value="2">2 - Kurang</option>
                                                        <option value="3">3 - Cukup</option>
                                                        <option value="4">4 - Baik</option>
                                                        <option value="5">5 - Sangat Baik</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="score_integrity">6. Integritas</label>
                                                    <select class="form-control score-input select2" id="score_integrity" name="score_integrity" required>
                                                        <option value="">Pilih nilai</option>
                                                        <option value="1">1 - Sangat Kurang</option>
                                                        <option value="2">2 - Kurang</option>
                                                        <option value="3">3 - Cukup</option>
                                                        <option value="4">4 - Baik</option>
                                                        <option value="5">5 - Sangat Baik</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="score_responsibility">7. Tanggung Jawab</label>
                                                    <select class="form-control score-input select2" id="score_responsibility" name="score_responsibility" required>
                                                        <option value="">Pilih nilai</option>
                                                        <option value="1">1 - Sangat Kurang</option>
                                                        <option value="2">2 - Kurang</option>
                                                        <option value="3">3 - Cukup</option>
                                                        <option value="4">4 - Baik</option>
                                                        <option value="5">5 - Sangat Baik</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="score_teamwork">8. Kerja Sama Tim</label>
                                                    <select class="form-control score-input select2" id="score_teamwork" name="score_teamwork" required>
                                                        <option value="">Pilih nilai</option>
                                                        <option value="1">1 - Sangat Kurang</option>
                                                        <option value="2">2 - Kurang</option>
                                                        <option value="3">3 - Cukup</option>
                                                        <option value="4">4 - Baik</option>
                                                        <option value="5">5 - Sangat Baik</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="score_communication">9. Komunikasi</label>
                                                    <select class="form-control score-input select2" id="score_communication" name="score_communication" required>
                                                        <option value="">Pilih nilai</option>
                                                        <option value="1">1 - Sangat Kurang</option>
                                                        <option value="2">2 - Kurang</option>
                                                        <option value="3">3 - Cukup</option>
                                                        <option value="4">4 - Baik</option>
                                                        <option value="5">5 - Sangat Baik</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="score_initiative">10. Inisiatif & Problem Solving</label>
                                                    <select class="form-control score-input select2" id="score_initiative" name="score_initiative" required>
                                                        <option value="">Pilih nilai</option>
                                                        <option value="1">1 - Sangat Kurang</option>
                                                        <option value="2">2 - Kurang</option>
                                                        <option value="3">3 - Cukup</option>
                                                        <option value="4">4 - Baik</option>
                                                        <option value="5">5 - Sangat Baik</option>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="form-group mb-0">
                                            <label for="performance_summary">Ringkasan Kinerja (Opsional)</label>
                                            <textarea class="form-control" id="performance_summary" name="performance_summary" rows="3" placeholder="Tuliskan ringkasan pencapaian, kontribusi, atau catatan kinerja karyawan"></textarea>
                                        </div>
                                    </div>

                                    <div class="assessment-form-section">
                                        <div class="form-group mb-0">
                                            <label for="assessment_note">Catatan Penilaian Tambahan (Opsional)</label>
                                            <textarea class="form-control" id="assessment_note" name="assessment_note" rows="3" placeholder="Tambahkan catatan khusus untuk keputusan kenaikan gaji"></textarea>
                                        </div>
                                    </div>

                                    <div class="assessment-actions text-right">
                                        <button type="submit" class="btn btn-danger" id="assessmentSubmitButton">
                                            Lanjut ke Konfirmasi
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-4 col-lg-5">
                        <div class="assessment-preview-wrap">
                            <div class="card assessment-preview-card">
                                <div class="card-header">
                                    <h4>Hasil Sementara</h4>
                                </div>
                                <div class="card-body">
                                    <div class="preview-grid">
                                        <div class="preview-item preview-item-wide">
                                            <small class="text-muted">Kategori Karyawan</small>
                                            <div class="preview-value" id="previewCategory">-</div>
                                        </div>
                                        <div class="preview-item">
                                            <small class="text-muted">Total Skor (0-100)</small>
                                            <div class="preview-score" id="previewScore">-</div>
                                        </div>
                                        <div class="preview-item">
                                            <small class="text-muted">Tier/Grade Rekomendasi</small>
                                            <div class="preview-value" id="previewGrade">-</div>
                                        </div>
                                        <div class="preview-item preview-item-wide">
                                            <small class="text-muted">Gaji Dasar Grade</small>
                                            <div class="preview-salary" id="previewSalary">-</div>
                                        </div>
                                    </div>

                                    <div class="preview-breakdown-box mt-3">
                                        <small class="text-muted d-block mb-2">Detail Skor</small>
                                        <div id="previewBreakdown">-</div>
                                    </div>

                                    <div class="alert alert-light mb-0 mt-3">
                                        Komponen penentuan grade untuk skema kenaikan gaji diambil dari 10 indikator
                                        penilaian kinerja dengan skala nilai 1 sampai 5.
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
    <script src="{{ asset('js/salary-master/master-salary-assessment-raise.js') }}?v={{ filemtime(public_path('js/salary-master/master-salary-assessment-raise.js')) }}"></script>
@endpush
