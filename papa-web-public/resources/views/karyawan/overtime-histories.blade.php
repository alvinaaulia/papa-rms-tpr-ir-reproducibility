@extends('layouts.app')

@section('title', 'Riwayat Lembur')

@section('main')
    <div class="main-content leave-history-page">
        <section class="section">
            <div class="section-header">
                <h1>Riwayat Lembur</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-employee') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Riwayat Lembur</div>
                </div>
            </div>

            <div class="section-body" id="overtimeHistoryPage"
                data-detail-base-url="{{ route('overtime-details') }}">
                <div class="row">
                    <div class="col-12">
                        <div id="overtimeHistoryAlert" class="mb-3"></div>

                        <div class="card leave-history-clean-card">
                            <div class="header-histories">
                                <div class="history-toolbar">
                                    <div class="history-filter-bar">
                                        <label for="overtimeStatusFilter" class="history-control-label">Filter Status</label>
                                        <select id="overtimeStatusFilter" class="form-control select2">
                                            <option value="">Semua Status</option>
                                            <option value="pending">Menunggu</option>
                                            <option value="approved">Disetujui</option>
                                            <option value="rejected">Ditolak</option>
                                        </select>
                                    </div>
                                    <div class="history-search-bar">
                                        <label for="overtimeHistorySearchInput" class="history-control-label">Cari Pengajuan</label>
                                        <input type="text" id="overtimeHistorySearchInput" class="form-control"
                                            placeholder="Cari uraian atau tanggal lembur..." autocomplete="off">
                                    </div>
                                </div>
                                <div class="header-histories-action">
                                    <a href="{{ route('overtime-application') }}" class="btn btn-danger history-add-btn">
                                        <i class="fas fa-plus mr-1"></i> Ajukan Lembur
                                    </a>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table leave-history-table">
                                        <thead class="leave-history-table-head">
                                            <tr>
                                                <th class="text-center" style="width: 6%">No.</th>
                                                <th class="text-center" style="width: 15%">Tanggal</th>
                                                <th class="text-center" style="width: 16%">Jam Lembur</th>
                                                <th class="text-center" style="width: 12%">Durasi</th>
                                                <th class="text-center" style="width: 34%">Uraian Kegiatan</th>
                                                <th class="text-center" style="width: 9%">Status</th>
                                                <th class="text-center" style="width: 8%">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody id="overtimeHistoryTableBody">
                                            <tr>
                                                <td colspan="7" class="text-center text-muted py-4">Memuat data...</td>
                                            </tr>
                                        </tbody>
                                    </table>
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

@push('scripts')
    <script src="{{ asset('js/overtime/employee/history.js') }}?v={{ filemtime(public_path('js/overtime/employee/history.js')) }}"></script>
@endpush
