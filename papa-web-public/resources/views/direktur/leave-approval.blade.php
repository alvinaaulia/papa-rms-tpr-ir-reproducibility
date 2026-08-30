@extends('layouts.app-director')

@section('title', 'Persetujuan Cuti')

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h1 class="mb-0">Persetujuan Cuti</h1>
                    <div class="text-muted mt-1">
                        Antrian dan riwayat cuti pada tahap Direktur.
                    </div>
                </div>
                <div class="summary-box mt-2 mt-md-0">
                    <i class="fas fa-clock"></i>
                    <span id="leavePendingCount">0</span> pengajuan menunggu persetujuan
                </div>
            </div>

            <div class="section-body leave-approval-page leave-history-page" id="leaveApprovalPage"
                data-role="director"
                data-pending-url="{{ url('/api/director/leaves') }}"
                data-history-url="{{ url('/api/director/leaves/approval-history') }}"
                data-approve-template="{{ url('/api/director/leaves/{id}/approve') }}"
                data-reject-template="{{ url('/api/director/leaves/{id}/reject') }}"
                data-detail-template="{{ route('leave-details-director') }}?id={id}&from=approval">
                <div id="leaveApprovalAlert" class="mb-3"></div>

                <div class="approval-tabs" role="tablist" aria-label="Grup persetujuan cuti">
                    <button type="button" class="approval-tab active" data-panel-target="pendingPanel" role="tab"
                        aria-selected="true">
                        Menunggu Persetujuan <span class="tab-count" id="pendingTabCount">0</span>
                    </button>
                    <button type="button" class="approval-tab" data-panel-target="historyPanel" role="tab"
                        aria-selected="false">
                        Riwayat Persetujuan
                    </button>
                </div>

                <div id="pendingPanel" class="tab-panel active" role="tabpanel">
                    <div class="approval-card">
                        <div class="content-card-header">
                            <div class="history-toolbar w-100">
                                <div class="history-filter-bar">
                                    <label class="history-control-label" for="pendingActionFilter">Filter</label>
                                    <select id="pendingActionFilter" class="form-control">
                                        <option value="">Semua Aksi</option>
                                        <option value="actionable">Bisa Diproses</option>
                                        <option value="waiting">Menunggu Tahap Lain</option>
                                    </select>
                                </div>
                                <div class="history-search-bar">
                                    <label class="history-control-label" for="pendingSearchInput">Search</label>
                                    <input type="text" id="pendingSearchInput" class="form-control"
                                        placeholder="Cari nama, jenis cuti, alasan, catatan, alamat, telepon...">
                                </div>
                            </div>
                        </div>
                        <div class="content-card-body">
                            <div class="table-responsive">
                                <table class="table approval-table mb-0">
                                    <thead>
                                        <tr>
                                            <th class="text-center" style="width: 5%">No.</th>
                                            <th class="text-center" style="width: 16%">Nama</th>
                                            <th class="text-center">Detail</th>
                                            <th class="text-center" style="width: 22%">Status Approval</th>
                                            <th class="text-center" style="width: 14%">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="leavePendingTableBody">
                                        <tr>
                                            <td colspan="5" class="text-center text-muted py-4">Memuat data...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="historyPanel" class="tab-panel" role="tabpanel">
                    <div class="approval-card">
                        <div class="content-card-header">
                            <div>
                                <h3 class="content-card-title">Riwayat Persetujuan</h3>
                                <div class="content-card-subtitle">
                                    Daftar pengajuan yang sudah diproses oleh Direktur.
                                </div>
                            </div>
                        </div>
                        <div class="content-card-body">
                            <div class="table-responsive">
                                <table class="table approval-table mb-0">
                                    <thead>
                                        <tr>
                                            <th class="text-center" style="width: 5%">No.</th>
                                            <th class="text-center" style="width: 16%">Nama</th>
                                            <th class="text-center">Detail</th>
                                            <th class="text-center" style="width: 22%">Status Approval</th>
                                            <th class="text-center" style="width: 14%">Aksi</th>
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
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/leave/leave-approval-workflow.js') }}?v={{ filemtime(public_path('js/leave/leave-approval-workflow.js')) }}"></script>
@endpush
