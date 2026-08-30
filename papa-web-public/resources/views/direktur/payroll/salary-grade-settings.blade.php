@extends('layouts.app-director')

@section('title', 'Tier/Grade Gaji')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/direktur/salary-grade-settings.css') }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="mb-0">Tier/Grade Gaji</h1>
                    <div class="page-subtitle" style="margin-top: 1px;">
                        Kelola struktur grade berdasarkan kategori karyawan untuk mendukung penetapan gaji.
                    </div>
                </div>
            </div>

            <div class="section-body">
                <div class="card grade-card mb-4">
                    <div class="card-body pb-1">
                        <div class="row grade-stats mb-0">
                            <div class="col-lg-3 col-md-6 mb-3">
                                <div class="grade-stat-card">
                                    <div class="grade-stat-label">Total Grade</div>
                                    <div class="grade-stat-value" id="gradeTotalCount">0</div>
                                    <div class="grade-stat-note">Semua tier terdaftar</div>
                                </div>
                            </div>
                            <div class="col-lg-3 col-md-6 mb-3">
                                <div class="grade-stat-card">
                                    <div class="grade-stat-label">Grade Aktif</div>
                                    <div class="grade-stat-value is-active" id="gradeActiveCount">0</div>
                                    <div class="grade-stat-note">Dipakai pada penilaian</div>
                                </div>
                            </div>
                            <div class="col-lg-3 col-md-6 mb-3">
                                <div class="grade-stat-card">
                                    <div class="grade-stat-label">Cakupan Skor Aktif</div>
                                    <div class="grade-stat-value" id="gradeCoverage">-</div>
                                    <div class="grade-stat-note">Rentang skor minimum sampai maksimum aktif</div>
                                </div>
                            </div>
                            <div class="col-lg-3 col-md-6 mb-3">
                                <div class="grade-stat-card">
                                    <div class="grade-stat-label">Rata-rata Gaji Dasar</div>
                                    <div class="grade-stat-value" id="gradeAverageSalary">-</div>
                                    <div class="grade-stat-note">Berdasarkan data tier/grade yang sedang tampil</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card grade-card">
                    <div class="card-body">
                        <div class="grade-tools">
                            <div class="grade-filter-bar">
                                <label for="gradeStatusFilter" class="mb-1 font-weight-600">Filter Status</label>
                                <select class="form-control select2" id="gradeStatusFilter">
                                    <option value="all">Semua Status</option>
                                    <option value="active">Aktif</option>
                                    <option value="inactive">Non Aktif</option>
                                </select>
                            </div>
                            <div class="grade-category-filter">
                                <label for="gradeCategoryFilter" class="mb-1 font-weight-600">Kategori Karyawan</label>
                                <select class="form-control select2" id="gradeCategoryFilter">
                                    <option value="all">Semua Kategori</option>
                                    <option value="karyawan_tetap">Karyawan Tetap</option>
                                    <option value="freelancer">Freelancer</option>
                                </select>
                            </div>
                            <div class="grade-search-bar">
                                <label for="gradeSearchInput" class="mb-1 font-weight-600">Cari Grade</label>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="gradeSearchInput"
                                    placeholder="Cari kode atau nama grade">
                            </div>
                            <div class="grade-action">
                                <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#addGradeModal">
                                    <i class="fas fa-plus"></i> Tambah Tier/Grade
                                </button>
                            </div>
                        </div>
                        <div id="successMessage" class="alert alert-success alert-dismissible" style="display: none;">
                            <i class="fas fa-check-circle mr-1"></i>
                            <span id="successText"></span>
                            <button type="button" class="close" onclick="salaryGradeManager.hideSuccess()">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>

                        <div id="errorMessage" class="alert alert-danger alert-dismissible" style="display: none;">
                            <i class="fas fa-exclamation-circle mr-1"></i>
                            <span id="errorText"></span>
                            <button type="button" class="close" onclick="salaryGradeManager.hideError()">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover grade-table mb-0">
                                <thead>
                                    <tr>
                                        <th>No.</th>
                                        <th>Kode Tier</th>
                                        <th>Nama Grade</th>
                                        <th>Kategori</th>
                                        <th>Rentang Skor</th>
                                        <th>Gaji Dasar</th>
                                        <th>Status</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="gradesTableBody"></tbody>
                            </table>
                        </div>

                        <div id="emptyState" class="grade-empty-state" style="display: none;">
                            <div><i class="fas fa-layer-group"></i></div>
                            <div class="font-weight-600 mb-1">Belum ada tier/grade yang cocok</div>
                            <div>Coba ubah filter atau tambahkan tier/grade baru.</div>
                        </div>

                        <div id="loadingIndicator" class="text-center py-4" style="display: none;">
                            <div class="spinner-border text-primary" role="status">
                                <span class="sr-only">Loading...</span>
                            </div>
                            <p class="mt-2 mb-0 text-muted">Memuat data tier/grade...</p>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap">
                            <div class="grade-footer-meta" id="gradeTableMeta">
                                Menampilkan 0 tier/grade
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <div id="deleteModal" class="modal-overlay">
        <div class="modal-delete-box">
            <div class="modal-icons">
                <div class="modal-trash">
                    <div class="trash-circle"></div>
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-trash-fill" viewBox="0 0 16 16">
                        <path d="M2.5 1a1 1 0 0 0-1 1v1a1 1 0 0 0 1 1H3v9a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2V4h.5a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1H10a1 1 0 0 0-1-1H7a1 1 0 0 0-1 1zm3 4a.5.5 0 0 1 .5.5v7a.5.5 0 0 1-1 0v-7a.5.5 0 0 1 .5-.5M8 5a.5.5 0 0 1 .5.5v7a.5.5 0 0 1-1 0v-7A.5.5 0 0 1 8 5m3 .5v7a.5.5 0 0 1-1 0v-7a.5.5 0 0 1 1 0" />
                    </svg>
                </div>
                <button class="modal-close" onclick="salaryGradeManager.closeDeleteModal()">&times;</button>
            </div>
            <div class="modal-text">
                <h2 class="modal-title">Hapus Tier/Grade</h2>
                <p class="modal-text" style="margin: 0px">
                    Yakin ingin menghapus tier/grade <strong id="deleteGradeName"></strong>?<br>
                    Tindakan ini tidak dapat dibatalkan.
                </p>
            </div>
            <div class="modal-actions" style="gap: 2rem; margin: 2rem 0px 1rem 0px;">
                <button class="btn btn-secondary btn-footer" style="padding: 0.5rem 3rem" onclick="salaryGradeManager.closeDeleteModal()">Batal</button>
                <button class="btn btn-danger btn-footer" style="padding: 0.5rem 3rem" onclick="salaryGradeManager.confirmDelete()">Hapus</button>
            </div>
        </div>
    </div>

    <div class="modal fade grade-modal" id="gradeDetailModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detail Tier/Grade</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <tbody>
                                <tr>
                                    <th style="width: 35%;">Kode Tier</th>
                                    <td id="detailGradeCode">-</td>
                                </tr>
                                <tr>
                                    <th>Nama Grade</th>
                                    <td id="detailGradeName">-</td>
                                </tr>
                                <tr>
                                    <th>Kategori</th>
                                    <td id="detailGradeCategory">-</td>
                                </tr>
                                <tr>
                                    <th>Rentang Skor</th>
                                    <td id="detailGradeScore">-</td>
                                </tr>
                                <tr>
                                    <th>Gaji Dasar</th>
                                    <td id="detailGradeSalary">-</td>
                                </tr>
                                <tr>
                                    <th>Status</th>
                                    <td id="detailGradeStatus">-</td>
                                </tr>
                                <tr>
                                    <th>Dipakai Master Gaji</th>
                                    <td id="detailGradeUsage">-</td>
                                </tr>
                                <tr>
                                    <th>Deskripsi</th>
                                    <td id="detailGradeDescription">-</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="alert alert-info mt-3 mb-0" id="detailGradeRuleInfo" style="display: none;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                    <button type="button" class="btn btn-light" id="detailEditButton">Edit</button>
                    <button type="button" class="btn btn-danger" id="detailDeleteButton">Hapus</button>
                    <button type="button" class="btn btn-warning" id="detailDeactivateButton">Nonaktifkan</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade grade-modal" id="addGradeModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Tambah Tier/Grade Gaji</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form id="addGradeForm">
                    @csrf
                    <div class="modal-body">
                        <div class="grade-form-note mb-3">
                            <i class="fas fa-info-circle"></i>
                            <span>Pastikan rentang skor tidak bertabrakan dengan grade aktif lain pada kategori yang sama.</span>
                        </div>

                        <div class="row">
                            <div class="col-md-5">
                                <div class="form-group">
                                    <label for="add_grade_code">Kode Tier <span class="required-star">*</span></label>
                                    <input
                                        type="text"
                                        class="form-control text-uppercase"
                                        id="add_grade_code"
                                        name="grade_code"
                                        maxlength="30"
                                        pattern="[A-Za-z0-9-]+"
                                        placeholder="Contoh: KT-A"
                                        autocomplete="off"
                                        required>
                                    <small class="grade-form-hint">Gunakan huruf, angka, dan tanda hubung (-).</small>
                                    <div class="invalid-feedback" id="add_grade_code_error"></div>
                                </div>
                            </div>
                            <div class="col-md-7">
                                <div class="form-group">
                                    <label for="add_grade_name">Nama Grade <span class="required-star">*</span></label>
                                    <input
                                        type="text"
                                        class="form-control"
                                        id="add_grade_name"
                                        name="grade_name"
                                        maxlength="100"
                                        placeholder="Contoh: Senior Tetap"
                                        autocomplete="off"
                                        required>
                                    <div class="invalid-feedback" id="add_grade_name_error"></div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-7">
                                <div class="form-group">
                                    <label for="add_employment_category">Kategori Karyawan <span class="required-star">*</span></label>
                                    <select class="form-control" id="add_employment_category" name="employment_category" required>
                                        <option value="karyawan_tetap">Karyawan Tetap</option>
                                        <option value="freelancer">Freelancer</option>
                                    </select>
                                    <div class="invalid-feedback" id="add_employment_category_error"></div>
                                </div>
                            </div>
                            <div class="col-md-5">
                                <div class="form-group">
                                    <label for="add_status">Status <span class="required-star">*</span></label>
                                    <select class="form-control" id="add_status" name="status" required>
                                        <option value="active">Aktif</option>
                                        <option value="inactive">Non Aktif</option>
                                    </select>
                                    <div class="invalid-feedback" id="add_status_error"></div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-6">
                                <div class="form-group">
                                    <label for="add_min_score">Skor Minimum <span class="required-star">*</span></label>
                                    <input
                                        type="number"
                                        class="form-control"
                                        id="add_min_score"
                                        name="min_score"
                                        min="0"
                                        max="100"
                                        step="1"
                                        placeholder="0"
                                        required>
                                    <div class="invalid-feedback" id="add_min_score_error"></div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="form-group">
                                    <label for="add_max_score">Skor Maksimum <span class="required-star">*</span></label>
                                    <input
                                        type="number"
                                        class="form-control"
                                        id="add_max_score"
                                        name="max_score"
                                        min="0"
                                        max="100"
                                        step="1"
                                        placeholder="100"
                                        required>
                                    <div class="invalid-feedback" id="add_max_score_error"></div>
                                </div>
                            </div>
                            <div class="col-12">
                                <small class="grade-form-hint" id="add_score_hint">Rentang skor valid: 0 sampai 100.</small>
                            </div>
                        </div>

                        <div class="form-group mt-2">
                            <label for="add_base_salary">Gaji Dasar (Gross) <span class="required-star">*</span></label>
                            <input
                                type="text"
                                class="form-control"
                                id="add_base_salary"
                                name="base_salary"
                                inputmode="numeric"
                                placeholder="Contoh: 7.500.000"
                                autocomplete="off"
                                required>
                            <small class="grade-form-hint" id="add_base_salary_preview">Nilai tersimpan: Rp0</small>
                            <div class="invalid-feedback" id="add_base_salary_error"></div>
                        </div>

                        <div class="form-group mb-0">
                            <label for="add_description">Deskripsi (Opsional)</label>
                            <textarea class="form-control" id="add_description" name="description" rows="2" maxlength="1000" placeholder="Contoh: Grade untuk karyawan tetap dengan pengalaman menengah."></textarea>
                            <div class="invalid-feedback" id="add_description_error"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary" id="addSubmitButton">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade grade-modal" id="editGradeModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Tier/Grade Gaji</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form id="editGradeForm">
                    @csrf
                    <input type="hidden" id="edit_grade_id" name="id_salary_grade">
                    <div class="modal-body">
                        <div class="form-group">
                            <label>Kode Tier</label>
                            <input type="text" class="form-control" id="edit_grade_code" name="grade_code" required>
                            <div class="invalid-feedback" id="edit_grade_code_error"></div>
                        </div>
                        <div class="form-group">
                            <label>Nama Grade</label>
                            <input type="text" class="form-control" id="edit_grade_name" name="grade_name" required>
                            <div class="invalid-feedback" id="edit_grade_name_error"></div>
                        </div>
                        <div class="form-group">
                            <label>Kategori Karyawan</label>
                            <select class="form-control" id="edit_employment_category" name="employment_category" required>
                                <option value="karyawan_tetap">Karyawan Tetap</option>
                                <option value="freelancer">Freelancer</option>
                            </select>
                            <div class="invalid-feedback" id="edit_employment_category_error"></div>
                        </div>
                        <div class="row">
                            <div class="col-6">
                                <div class="form-group">
                                    <label>Skor Minimum</label>
                                    <input type="number" class="form-control" id="edit_min_score" name="min_score" min="0" max="100" required>
                                    <div class="invalid-feedback" id="edit_min_score_error"></div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="form-group">
                                    <label>Skor Maksimum</label>
                                    <input type="number" class="form-control" id="edit_max_score" name="max_score" min="0" max="100" required>
                                    <div class="invalid-feedback" id="edit_max_score_error"></div>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Gaji Dasar (Gross)</label>
                            <input
                                type="text"
                                class="form-control"
                                id="edit_base_salary"
                                name="base_salary"
                                inputmode="numeric"
                                placeholder="Contoh: 7.500.000"
                                autocomplete="off"
                                required>
                            <small class="grade-form-hint" id="edit_base_salary_preview">Nilai tersimpan: Rp0</small>
                            <div class="invalid-feedback" id="edit_base_salary_error"></div>
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select class="form-control" id="edit_status" name="status" required>
                                <option value="active">Aktif</option>
                                <option value="inactive">Non Aktif</option>
                            </select>
                            <div class="invalid-feedback" id="edit_status_error"></div>
                        </div>
                        <div class="form-group mb-0">
                            <label>Deskripsi (Opsional)</label>
                            <textarea class="form-control" id="edit_description" name="description" rows="2"></textarea>
                            <div class="invalid-feedback" id="edit_description_error"></div>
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
    <script src="{{ asset('js/salary-master/salary-grade-settings.js') }}"></script>
@endpush
