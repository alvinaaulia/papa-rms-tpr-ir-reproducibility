@extends('layouts.app-director')

@section('title', 'Riwayat Kegiatan Harian PM')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/pm/daily-activity-history.css') }}">
@endpush

@section('main')
    <div class="main-content daily-activity-history-page"
        data-api-url="{{ url('/api/supervisor/pm-daily-activities/history') }}"
        data-pm-users-url="{{ url('/api/supervisor/pm-users') }}"
        data-detail-url="{{ url('/director/daily-activity-history-details') }}">
        <section class="section">
            <div class="section-header">
                <h1>Riwayat Kegiatan Harian PM</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-director') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Riwayat Kegiatan Harian PM</div>
                </div>
            </div>

            <div class="section-body">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <h2 class="section-title-daily-activity-pm">Riwayat Kegiatan Harian PM</h2>
                        <p class="section-lead-daily-activity-pm">Lihat histori kegiatan harian per Project Manager</p>
                    </div>
                </div>

                <div class="card shadow-sm border-0 mb-3">
                    <div class="card-body">
                        <div class="row align-items-end">
                            <div class="col-md-5">
                                <label for="pmUserSelect" class="font-weight-bold">Pilih Project Manager</label>
                                <select id="pmUserSelect" class="form-control">
                                    <option value="">Memuat daftar PM...</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <p class="mb-1 text-muted small">PM terpilih</p>
                                <p class="mb-0 font-weight-semibold" id="selectedPmName">-</p>
                            </div>
                            <div class="col-md-3 text-md-right mt-3 mt-md-0">
                                <div class="daily-activity-btn-group">
                                    <button type="button" class="btn btn-filter px-4" id="btnLoadPmHistory">
                                        <i class="fas fa-search"></i> Tampilkan
                                    </button>
                                    <button type="button" class="btn btn-filter px-3" data-toggle="modal"
                                        data-target="#staticBackdrop">
                                        <i class="fas fa-filter"></i> Filter
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h4>Tabel Kegiatan Harian</h4>
                            </div>
                            <hr class="mt-0 mb-0">
                            <div class="card-body">
                                <div class="table-responsive mt-2">
                                    <table class="table table-bordered" id="kegiatanTable">
                                        <thead class="thead-dark">
                                            <tr>
                                                <th class="text-center" width="30%">No.</th>
                                                <th class="text-center" width="35%">Tanggal</th>
                                                <th class="text-center" width="35%">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody id="kegiatanTableBody">
                                            <tr>
                                                <td colspan="3" class="text-center py-4 text-muted">Pilih PM terlebih dahulu</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>

                                <nav aria-label="Page navigation" class="mt-4">
                                    <ul class="pagination justify-content-center" id="historyPagination"></ul>
                                </nav>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <div class="modal fade" id="staticBackdrop" tabindex="-1" aria-labelledby="filterModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header border-0">
                    <h5 class="modal-title font-weight-semibold" id="filterModalLabel">Filter By:</h5>
                    <button type="button" class="close ml-auto" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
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
                    </div>
                </div>
                <div class="modal-footer border-0 justify-content-between">
                    <button type="button" class="btn btn-danger border" data-dismiss="modal" style="width: 120px">
                        <i class="fas fa-xmark"></i> Batal
                    </button>
                    <button type="button" class="btn btn-success" id="applyFilterModal" style="width: 120px">
                        <i class="fas fa-filter"></i> Filter
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('customScript')
    <script src="{{ asset('js/daily-activity/supervisor/daily-activity-history.js') }}"></script>
@endpush
