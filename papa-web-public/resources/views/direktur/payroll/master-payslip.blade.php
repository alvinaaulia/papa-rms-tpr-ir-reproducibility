@extends('layouts.app-director')

@section('title', 'Data Master Gaji')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/direktur/master-payslip.css') }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="mb-0">Data Master Gaji</h1>
                    <div class="page-subtitle" style="margin-top: 1px;">
                        Kelola data master gaji, kategori karyawan, tier/grade, dan periode gaji agar proses payroll lebih konsisten.
                    </div>
                </div>
            </div>

            <div class="section-body">
                <div class="card salary-card mb-4">
                    <div class="card-body pb-1">
                        <div class="row salary-stats mb-0">
                            <div class="col-lg-3 col-md-6 mb-3">
                                <div class="salary-stat-card">
                                    <div class="salary-stat-label">Total Data</div>
                                    <div class="salary-stat-value" id="salaryTotalCount">0</div>
                                    <div class="salary-stat-note">Master gaji tersimpan</div>
                                </div>
                            </div>
                            <div class="col-lg-3 col-md-6 mb-3">
                                <div class="salary-stat-card">
                                    <div class="salary-stat-label">Status Aktif</div>
                                    <div class="salary-stat-value is-active" id="salaryActiveCount">0</div>
                                    <div class="salary-stat-note">Dipakai pada payroll</div>
                                </div>
                            </div>
                            <div class="col-lg-3 col-md-6 mb-3">
                                <div class="salary-stat-card">
                                    <div class="salary-stat-label">Status Non Aktif</div>
                                    <div class="salary-stat-value is-inactive" id="salaryInactiveCount">0</div>
                                    <div class="salary-stat-note">Arsip historis</div>
                                </div>
                            </div>
                            <div class="col-lg-3 col-md-6 mb-3">
                                <div class="salary-stat-card">
                                    <div class="salary-stat-label">Update Terakhir</div>
                                    <div class="salary-stat-value" id="salaryLatestUpdate">-</div>
                                    <div class="salary-stat-note">Berdasarkan data terbaru</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card salary-card">
                    <div class="card-body">
                        <div class="salary-tools">
                            <div class="salary-filter-bar">
                                <label for="salaryStatusFilter" class="mb-1 font-weight-600">Filter Status</label>
                                <select class="form-control select2" id="salaryStatusFilter">
                                    <option value="all">Semua Status</option>
                                    <option value="active">Aktif</option>
                                    <option value="inactive">Non Aktif</option>
                                </select>
                            </div>

                            <div class="salary-category-filter">
                                <label for="salaryCategoryFilter" class="mb-1 font-weight-600">Kategori Karyawan</label>
                                <select class="form-control select2" id="salaryCategoryFilter">
                                    <option value="all">Semua Kategori</option>
                                    <option value="karyawan_tetap">Karyawan Tetap</option>
                                    <option value="freelancer">Freelancer</option>
                                </select>
                            </div>

                            <div class="salary-search-bar">
                                <label for="salarySearchInput" class="mb-1 font-weight-600">Cari Data</label>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="salarySearchInput"
                                    placeholder="Cari nama karyawan, kategori, atau grade">
                            </div>

                            <div class="salary-refresh-action">
                                <button class="btn btn-light" id="refreshButton" type="button">
                                    <i class="fas fa-sync-alt"></i> Refresh
                                </button>
                                <a href="{{ route('data-master-payslip-assessment') }}" class="btn btn-primary">
                                    <i class="fas fa-user-plus"></i> Form Gaji Biasa
                                </a>
                                <a href="{{ route('data-master-payslip-assessment-raise') }}" class="btn btn-danger">
                                    <i class="fas fa-chart-line"></i> Form Kenaikan Gaji
                                </a>
                            </div>
                        </div>

                        <div id="successMessage" class="alert alert-success alert-dismissible" style="display: none;">
                            <i class="fas fa-check-circle mr-1"></i>
                            <span id="successText"></span>
                            <button type="button" class="close" onclick="salaryManager.hideSuccess()">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>

                        <div id="errorMessage" class="alert alert-danger alert-dismissible" style="display: none;">
                            <i class="fas fa-exclamation-circle mr-1"></i>
                            <span id="errorText"></span>
                            <button type="button" class="close" onclick="salaryManager.hideError()">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover salary-table mb-0" id="salaryTable">
                                <thead>
                                    <tr>
                                        <th>No.</th>
                                        <th>Nama Karyawan</th>
                                        <th>Kategori</th>
                                        <th>Tier/Grade</th>
                                        <th>Nominal Gaji</th>
                                        <th>Periode</th>
                                        <th>Status</th>
                                        <th class="action-col">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="salariesTableBody"></tbody>
                            </table>
                        </div>

                        <div id="emptyState" class="salary-empty-state" style="display: none;">
                            <div><i class="fas fa-wallet"></i></div>
                            <div class="font-weight-600 mb-1">Belum ada data master gaji yang cocok</div>
                            <div>Coba ubah filter atau tambahkan data master baru.</div>
                        </div>

                        <div id="loadingIndicator" class="text-center py-4" style="display: none;">
                            <div class="spinner-border text-primary" role="status">
                                <span class="sr-only">Loading...</span>
                            </div>
                            <p class="mt-2 mb-0 text-muted">Memuat data master gaji...</p>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap">
                            <div class="salary-footer-meta" id="salaryTableMeta">
                                Menampilkan 0 data master gaji
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>

@endsection

@push('customScript')
    <script>
        window.masterSalaryListConfig = {
            detailBaseUrl: "{{ url('/director/data-master-payslip') }}"
        };
    </script>
    <script src="{{ asset('js/salary-master/master-salary.js') }}"></script>
@endpush
