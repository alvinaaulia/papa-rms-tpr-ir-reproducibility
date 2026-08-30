@extends('layouts.app-director')

@section('title', 'Laporan Kinerja')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/director/performance-report.css') }}">
@endpush

@section('main')
    <div class="main-content performance-summary-page">
        <section class="section">
            <div class="section-header no-print">
                <h1>Laporan Kinerja</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-director') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Ringkasan Kinerja</div>
                </div>
            </div>

            <div class="section-body">
                <div class="row align-items-start mb-3">
                    <div class="col-lg-6">
                        <!-- <h2 class="title-report-director">Laporan Kinerja</h2>
                        <p class="subtitle-report-director mb-0">laporan kinerja per karyawan</p> -->
                    </div>
                    <div class="col-lg-6 text-lg-right mt-3 mt-lg-0">
                        <a href="{{ route('performance-report-pdf-director', ['autoprint' => 1]) }}"
                            id="perf-pdf-link"
                            class="btn btn-cetak-laporan no-print"
                            target="_blank"
                            rel="noopener noreferrer">
                            <i class="fas fa-file-pdf"></i>
                            <span>Cetak PDF</span>
                        </a>
                    </div>
                </div>

                <div class="card card-performance-summary border-0 shadow-sm">
                    <div class="card-body p-4">
                        <div class="performance-toolbar no-print">
                            <div class="toolbar-block toolbar-length">
                                <span class="toolbar-label">Show</span>
                                <select id="perf-page-length" class="form-control form-control-sm perf-select" aria-label="Jumlah baris per halaman">
                                    <option value="10" selected>10</option>
                                    <option value="25">25</option>
                                    <option value="50">50</option>
                                    <option value="100">100</option>
                                </select>
                                <span class="toolbar-suffix">entries</span>
                            </div>
                            <div class="toolbar-block toolbar-filters">
                                <select id="perf-filter-employee" class="form-control form-control-sm perf-select presence-recap-select presence-employee-select" aria-label="Filter karyawan">
                                    <option value="">Semua Karyawan</option>
                                </select>
                                <select id="perf-filter-month" class="form-control form-control-sm perf-select" aria-label="Filter bulan">
                                    <option value="">Bulan</option>
                                    <option value="Januari">Januari</option>
                                    <option value="Februari">Februari</option>
                                    <option value="Maret">Maret</option>
                                    <option value="April">April</option>
                                    <option value="Mei">Mei</option>
                                    <option value="Juni">Juni</option>
                                    <option value="Juli">Juli</option>
                                    <option value="Agustus">Agustus</option>
                                    <option value="September">September</option>
                                    <option value="Oktober">Oktober</option>
                                    <option value="November">November</option>
                                    <option value="Desember">Desember</option>
                                </select>
                                @php
                                    $currentYear = (int) now()->format('Y');
                                @endphp
                                <select id="perf-filter-year" class="form-control form-control-sm perf-select" aria-label="Filter tahun">
                                    <option value="">Tahun</option>
                                    @for ($y = $currentYear; $y >= $currentYear - 5; $y--)
                                        <option value="{{ $y }}">{{ $y }}</option>
                                    @endfor
                                </select>
                            </div>
                            <div class="toolbar-block toolbar-search-menu">
                                <div class="perf-search-wrap">
                                    <i class="fas fa-search" aria-hidden="true"></i>
                                    <input type="search" id="perf-search" class="form-control form-control-sm" placeholder="Cari" autocomplete="off" aria-label="Cari nama karyawan">
                                </div>
                                <div class="dropdown perf-menu-dropdown">
                                    <button class="btn btn-icon-menu" type="button" id="perf-menu-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" aria-label="Menu">
                                        <i class="fas fa-bars"></i>
                                    </button>
                                    <div class="dropdown-menu dropdown-menu-right" aria-labelledby="perf-menu-toggle">
                                        <button type="button" class="dropdown-item" id="perf-reset-filters">Reset filter</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive perf-table-wrap">
                            <table class="table table-performance-summary mb-0">
                                <thead>
                                    <tr>
                                        <th scope="col" class="sortable" data-sort-key="employee_name" tabindex="0" role="button">
                                            NAMA KARYAWAN
                                            <i class="fas fa-sort perf-sort-icon" aria-hidden="true"></i>
                                        </th>
                                        <th scope="col">BULAN</th>
                                        <th scope="col" class="text-right">NILAI TASK</th>
                                        <th scope="col" class="text-right">NILAI ABSENSI</th>
                                        <th scope="col" class="text-right">NILAI LEMBUR</th>
                                        <th scope="col" class="text-right">FINAL SKOR</th>
                                    </tr>
                                </thead>
                                <tbody id="perf-table-body">
                                    <tr class="perf-loading-row">
                                        <td colspan="6" class="text-center text-muted py-5">Memuat data…</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="perf-table-footer no-print d-flex flex-wrap justify-content-between align-items-center mt-3">
                            <p class="mb-0 text-muted small" id="perf-table-info"></p>
                            <nav aria-label="Navigasi halaman tabel">
                                <ul class="pagination pagination-sm mb-0" id="perf-pagination"></ul>
                            </nav>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/performance-report/director/performance-report.js') }}"></script>
@endpush
