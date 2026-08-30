@extends('layouts.app-hrd')

@section('title', 'Absensi-HRD')

@push('style')
    <link rel="stylesheet" href="{{ asset('library/jqvmap/dist/jqvmap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('library/summernote/dist/summernote-bs4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('library/bootstrap-daterangepicker/daterangepicker.css') }}">
    <link rel="stylesheet" href="{{ asset('css/hrd/presence.css') }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Absensi</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="#">Dashboard</a></div>
                    <div class="breadcrumb-item">Absensi Karyawan</div>
                </div>
            </div>

            <div class="section-body">
                <div class="row align-items-center mb-3">
                    <div class="col-md-6">
                        {{-- <h2 class="section-title-absensi">Absensi Karyawan</h2>
                        <p class="section-lead-absensi">Daftar Absensi Masuk Dan Pulang</p> --}}
                    </div>
                    <div class="col-md-6 text-md-right">
                        <div class="d-inline-flex" style="gap: 12px;">
                            <button type="button" class="btn btn-success px-3 mr-2" id="openImportModal"
                                data-toggle="modal" data-target="#importPresenceModal" style="border-radius: 30px;">
                                <i class="fas fa-file-import"></i> Import Excel
                            </button>
                            <button type="button" class="btn btn-filter px-3 mr-3" id="applyFilter" data-toggle="modal"
                                data-target="#staticBackdrop" style="border-radius: 30px;">
                                <i class="fas fa-filter"></i> Filter
                            </button>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h4>Tabel Absen Masuk & Pulang</h4>
                            </div>
                            <hr class="mt-0 mb-0" style="border-color: #D51C48">
                            <div class="card-body">
                                <div class="table-responsive presence-table-scroll mt-3">
                                    <table class="table table-bordered" id="kegiatanTable">
                                        <thead>
                                            <tr>
                                                <th class="text-dark text-center align-middle">No.</th>
                                                <th class="text-dark text-center align-middle">Tanggal</th>
                                                <th class="text-dark text-center align-middle">Nama Karyawan</th>
                                                <th class="text-dark text-center align-middle presence-time-col">Jam Masuk</th>
                                                <th class="text-dark text-center align-middle presence-time-col">Jam Pulang</th>
                                                <th class="text-dark text-center align-middle presence-time-col">Jumlah Jam</th>
                                                <th class="text-dark text-center align-middle">Info Masuk</th>
                                                <th class="text-dark text-center align-middle">Info Pulang</th>
                                                <th class="text-dark text-center align-middle">Status</th>
                                                <th class="text-dark text-center align-middle">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <td colspan="10" class="text-center py-4">
                                                    <div class="d-flex justify-content-center align-items-center">
                                                        <div class="spinner-border text-primary" role="status">
                                                            <span class="visually-hidden">Loading...</span>
                                                        </div>
                                                        <span class="ms-2">Memuat data absensi...</span>
                                                    </div>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <div class="card-footer text-center">
                                <nav class="d-inline-block">
                                    <ul class="pagination mb-0"></ul>
                                </nav>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <!-- Modal Import Excel -->
    <div class="modal fade" id="importPresenceModal" tabindex="-1" role="dialog"
        aria-labelledby="importPresenceModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header border-0">
                    <h5 class="modal-title font-weight-semibold" id="importPresenceModalLabel">Import Data Absensi</h5>
                    <button type="button" class="close ml-auto" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p class="text-muted mb-3">
                        Unggah file Excel (.xlsx) atau CSV. Pastikan kolom header sesuai template.
                    </p>
                    <div class="mb-3">
                        <a href="/api/presence/import-template" class="btn btn-outline-info btn-sm" id="downloadImportTemplate">
                            <i class="fas fa-download"></i> Unduh Template
                        </a>
                    </div>
                    <form id="importPresenceForm">
                        <div class="form-group">
                            <label for="presenceImportFile" class="font-weight-bold">File Excel / CSV</label>
                            <input type="file" class="form-control" id="presenceImportFile" name="file"
                                accept=".xlsx,.csv" required style="border: 1.5px solid #D51C48;">
                            <small class="form-text text-muted">
                                Format kolom: No., Tanggal, Nama Karyawan, Jam Masuk, Jam Pulang, Jumlah Jam, Info Masuk, Info Pulang, Status
                            </small>
                        </div>
                        <div id="importResult" class="d-none"></div>
                    </form>
                </div>
                <div class="modal-footer border-0 justify-content-between">
                    <button type="button" class="btn btn-danger" style="width: 120px" data-dismiss="modal">
                        <i class="fas fa-times"></i> Batal
                    </button>
                    <button type="button" class="btn btn-success" id="submitPresenceImport" style="width: 140px">
                        <i class="fas fa-upload"></i> Import
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Filter -->
    <div class="modal fade" id="staticBackdrop" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1"
        aria-labelledby="staticBackdropLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header border-0">
                    <h5 class="modal-title font-weight-semibold" id="filterModalLabel">Filter By:</h5>
                    <button type="button" class="close ml-auto" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form id="filterFormModal">
                        <div class="form-group">
                            <div class="row align-items-center">
                                <div class="col-12 d-flex justify-content-between">
                                    <h5 class="font-weight-bold mb-2">Rentang Tanggal</h5>
                                    <a href="#" class="text-danger text-decoration-none" id="resetFilter">Reset</a>
                                </div>
                            </div>
                            <small class="mt-2">From</small>
                            <div class="d-flex align-items-center">
                                <input type="date" class="form-control" id="fromDate">
                                <span class="mx-2">-</span>
                                <input type="date" class="form-control" id="toDate">
                            </div>
                            {{-- <div class="form-group mt-4">
                                <h5 class="font-weight-bold mb-2">Nama Karyawan</h5>
                                <input type="text" class="form-control" id="employeeName"
                                    placeholder="Masukkan nama karyawan" style="border: 1px solid #D51C48;">
                            </div> --}}
                            <div class="form-group mt-4">
                                @include('shared.presence-employee-select', [
                                    'selectId' => 'presenceEmployee',
                                ])
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer border-0 justify-content-between">
                    <button type="button" class="btn btn-danger" style="width: 120px" data-dismiss="modal">
                        <i class="fas fa-times"></i> Batal
                    </button>
                    <div id="presence-pdf-config" data-pdf-url="{{ route('pdf-presence-hrd') }}"
                        data-needs-employee="1" hidden></div>
                    <a href="#" class="btn btn-info me-2 js-print-presence-pdf" style="width: 120px">
                        <i class="fas fa-print"></i> Cetak
                    </a>
                    <button type="button" class="btn btn-success" id="applyFilterModal" style="width: 120px">
                        <i class="fas fa-filter"></i> Filter
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="OpenFotoModal" tabindex="-1" role="dialog" aria-labelledby="OpenFotoModalLabel"
        aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="OpenFotoModal">Foto</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body" id="modal-body"></div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('library/simpleweather/jquery.simpleWeather.min.js') }}"></script>
    <script src="{{ asset('library/chart.js/dist/Chart.min.js') }}"></script>
    <script src="{{ asset('library/jqvmap/dist/jquery.vmap.min.js') }}"></script>
    <script src="{{ asset('library/jqvmap/dist/maps/jquery.vmap.world.js') }}"></script>
    <script src="{{ asset('library/summernote/dist/summernote-bs4.min.js') }}"></script>
    <script src="{{ asset('library/chocolat/dist/js/jquery.chocolat.min.js') }}"></script>
    <script src="{{ asset('library/bootstrap-daterangepicker/daterangepicker.js') }}"></script>
    <script src="{{ asset('js/presence/hrd/presence.js') }}"></script>
    <script src="{{ asset('js/presence/presence-pdf-print.js') }}"></script>
@endpush
