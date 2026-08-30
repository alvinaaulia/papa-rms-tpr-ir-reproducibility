@extends('layouts.app-director')

@section('title', 'Detail Data Master Gaji')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/direktur/master-payslip-detail.css') }}?v={{ filemtime(public_path('css/payroll/direktur/master-payslip-detail.css')) }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section salary-detail-page">
            <div class="section-header salary-detail-header d-flex justify-content-between align-items-center flex-wrap">
                <div>
                    <div>
                        <h1 class="mb-0">Detail Data Master Gaji</h1>
                        <div class="page-subtitle" style="margin-top: 1px;">
                            Pusatkan seluruh pengelolaan data master gaji di halaman ini.
                        </div>
                    </div>
                </div>

                <div class="salary-detail-actions" id="detailActionGroup">
                    <a href="{{ route('data-master-payslip') }}" class="btn btn-light">
                        <i class="fas fa-arrow-left mr-1"></i> Kembali
                    </a>
                    <button type="button" class="btn btn-outline-danger" id="toggleStatusButton">
                        <i class="fas fa-power-off"></i> Nonaktifkan
                    </button>
                </div>
            </div>

            <div class="section-body">
                <input type="hidden" id="salaryDetailId" value="{{ $salaryId }}">

                <div id="successMessage" class="alert alert-success alert-dismissible" style="display: none;">
                    <i class="fas fa-check-circle mr-1"></i>
                    <span id="successText"></span>
                    <button type="button" class="close" onclick="masterSalaryDetailManager.hideSuccess()">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>

                <div id="errorMessage" class="alert alert-danger alert-dismissible" style="display: none;">
                    <i class="fas fa-exclamation-circle mr-1"></i>
                    <span id="errorText"></span>
                    <button type="button" class="close" onclick="masterSalaryDetailManager.hideError()">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>

                <div id="loadingIndicator" class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="sr-only">Loading...</span>
                    </div>
                    <p class="mt-2 mb-0 text-muted">Memuat detail data master gaji...</p>
                </div>

                <div id="detailContent" style="display: none;">
                    <div class="card salary-detail-card mb-4">
                        <div class="card-body">
                            <div class="salary-detail-top d-flex justify-content-between align-items-start flex-wrap">
                                <div>
                                    <h3 id="detailEmployeeName" class="salary-employee-name mb-1">-</h3>
                                    <div class="salary-employee-meta">
                                        ID Master: <span id="detailMasterId">-</span>
                                    </div>
                                </div>
                                <div id="detailStatusBadgeWrap"></div>
                            </div>

                            <div class="row mt-3">
                                <div class="col-lg-4 col-md-6 mb-3">
                                    <div class="detail-field">
                                        <label>Kategori Karyawan</label>
                                        <div id="detailCategory">-</div>
                                    </div>
                                </div>
                                <div class="col-lg-4 col-md-6 mb-3">
                                    <div class="detail-field">
                                        <label>Tier/Grade</label>
                                        <div id="detailTierGrade">-</div>
                                    </div>
                                </div>
                                <div class="col-lg-4 col-md-6 mb-3">
                                    <div class="detail-field">
                                        <label>Nominal Gaji Pokok</label>
                                        <div id="detailSalaryAmount" class="is-strong">-</div>
                                    </div>
                                </div>
                                <div class="col-lg-4 col-md-6 mb-3">
                                    <div class="detail-field">
                                        <label>Periode Berlaku</label>
                                        <div id="detailPeriod">-</div>
                                    </div>
                                </div>
                                <div class="col-lg-4 col-md-6 mb-3">
                                    <div class="detail-field">
                                        <label>Skor Evaluasi</label>
                                        <div id="detailEvaluationScore">-</div>
                                    </div>
                                </div>
                                <div class="col-lg-4 col-md-6 mb-3">
                                    <div class="detail-field">
                                        <label>Diperbarui</label>
                                        <div id="detailUpdatedAt">-</div>
                                    </div>
                                </div>
                                <div class="col-12 mb-0">
                                    <div class="detail-field detail-field-notes">
                                        <label>Catatan Assessment</label>
                                        <div id="detailAssessmentNotes" class="assessment-notes-content">-</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <div id="detailEmptyState" class="salary-empty-state" style="display:none;">
                    <div><i class="fas fa-wallet"></i></div>
                    <div class="font-weight-600 mb-1">Data master gaji tidak ditemukan</div>
                    <div>Data mungkin sudah dihapus atau tidak dapat diakses.</div>
                </div>
            </div>
        </section>
    </div>

    <div class="modal fade salary-modal" id="editSalaryModal" tabindex="-1" role="dialog" aria-labelledby="editSalaryModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editSalaryModalTitle">Edit Data Master Gaji</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form id="editSalaryForm">
                    @csrf
                    <div class="modal-body">
                        <input type="hidden" id="edit_id" name="id">
                        <input type="hidden" id="edit_user_id" name="id_user">

                        <div class="form-group">
                            <label>Nama Karyawan</label>
                            <input type="text" class="form-control" id="edit_user_name" readonly>
                        </div>

                        <div class="form-group">
                            <label>Kategori Karyawan</label>
                            <select class="form-control" id="edit_employee_category" name="employee_category">
                                <option value="karyawan_tetap">Karyawan Tetap</option>
                                <option value="freelancer">Freelancer</option>
                            </select>
                            <div class="invalid-feedback" id="edit_employee_category_error"></div>
                        </div>

                        <div class="form-group">
                            <label>Tier/Grade</label>
                            <select class="form-control" id="edit_tier_grade" name="tier_grade">
                                <option value="">Pilih tier/grade</option>
                            </select>
                            <div class="invalid-feedback" id="edit_tier_grade_error"></div>
                        </div>

                        <div class="form-group">
                            <label>Nominal Gaji (Gross)</label>
                            <input type="text" class="form-control rupiah" id="edit_salary_amount" name="salary_amount" required>
                            <div class="invalid-feedback" id="edit_salary_amount_error"></div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Periode Mulai</label>
                                    <input type="date" class="form-control" id="edit_period_start" name="period_start">
                                    <div class="invalid-feedback" id="edit_period_start_error"></div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Periode Selesai</label>
                                    <input type="date" class="form-control" id="edit_period_end" name="period_end">
                                    <div class="invalid-feedback" id="edit_period_end_error"></div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Skor Evaluasi</label>
                                    <input type="number" class="form-control" id="edit_evaluation_score" name="evaluation_score" min="0" max="100" step="0.01">
                                    <div class="invalid-feedback" id="edit_evaluation_score_error"></div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Status</label>
                                    <select class="form-control" id="edit_status" name="status">
                                        <option value="active">Aktif</option>
                                        <option value="inactive">Non Aktif</option>
                                    </select>
                                    <div class="invalid-feedback" id="edit_status_error"></div>
                                </div>
                            </div>
                        </div>

                        <div class="form-group mb-0">
                            <label>Catatan Assessment</label>
                            <textarea class="form-control" id="edit_assessment_notes" name="assessment_notes" rows="3"></textarea>
                            <div class="invalid-feedback" id="edit_assessment_notes_error"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary" id="editSubmitButton">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('customScript')
    <script src="{{ asset('js/salary-master/master-salary-detail.js') }}?v={{ filemtime(public_path('js/salary-master/master-salary-detail.js')) }}"></script>
@endpush

