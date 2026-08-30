@extends('layouts.app')

@section('title', 'Riwayat Cuti')

@section('main')
    <div class="main-content leave-history-page">
        <section class="section">
            <div class="section-header">
                <h1>Riwayat Cuti</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-employee') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Riwayat Cuti</div>
                </div>
            </div>

            <div class="section-body">
                <div class="row">
                    <div class="col-12">
                        <div id="leaveHistoryAlert" class="mb-3"></div>

                        <div class="card leave-history-clean-card">
                            <div class="header-histories">
                                <div class="history-toolbar">
                                    <div class="history-filter-bar">
                                        <label for="leaveStatusFilter" class="history-control-label">Filter Status</label>
                                        <select id="leaveStatusFilter" class="form-control select2">
                                            <option value="">Semua Status</option>
                                            <option value="pending">Menunggu</option>
                                            <option value="approved">Disetujui</option>
                                            <option value="rejected">Ditolak</option>
                                        </select>
                                    </div>
                                    <div class="history-search-bar">
                                        <label for="leaveHistorySearchInput" class="history-control-label">Cari Pengajuan</label>
                                        <input type="text" id="leaveHistorySearchInput" class="form-control"
                                            placeholder="Cari nama atau ringkasan pengajuan..." autocomplete="off">
                                    </div>
                                </div>
                                <div class="header-histories-action">
                                    <a href="{{ route('leave-application') }}" class="btn btn-danger history-add-btn">
                                        <i class="fas fa-plus mr-1"></i> Ajukan Cuti
                                    </a>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table leave-history-table">
                                        <thead class="leave-history-table-head">
                                            <tr>
                                                <th class="text-center" style="width: 6%">No.</th>
                                                <th class="text-center" style="width: 17%">Nama</th>
                                                <th class="text-center" style="width: 39%">Ringkasan Pengajuan</th>
                                                <th class="text-center" style="width: 25%">Progres Approval</th>
                                                <th class="text-center" style="width: 13%">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody id="leaveHistoryTableBody">
                                            <tr>
                                                <td colspan="5" class="text-center text-muted py-4">Memuat data...</td>
                                            </tr>
                                        </tbody>
                                    </table>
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
    <script src="{{ asset('js/leave/karyawan-leave-histories.js') }}?v={{ filemtime(public_path('js/leave/karyawan-leave-histories.js')) }}"></script>
@endpush
