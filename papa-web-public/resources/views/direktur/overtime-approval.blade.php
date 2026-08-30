@extends('layouts.app-director')

@section('title', 'Persetujuan Lembur')

@push('style')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('main')
    <div class="main-content leave-approval-page leave-history-page overtime-approval-tax-style" id="overtimeApprovalPage"
        data-role="director"
        data-pending-url="{{ url('/api/director/overtimes/approval-list') }}"
        data-history-url="{{ url('/api/director/overtimes/approval-list') }}"
        data-detail-template="{{ route('overtime-approval-details-director') }}?id={id}"
        data-approve-template="{{ url('/api/director/overtimes/{id}/approve') }}"
        data-reject-template="{{ url('/api/director/overtimes/{id}/reject') }}">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h1 class="mb-0">Persetujuan Lembur</h1>
                    <div class="text-muted mt-1">
                        Antrian approval lembur pada tahap Direktur.
                    </div>
                </div>
                <div class="summary-box mt-2 mt-md-0">
                    <i class="fas fa-clock"></i>
                    <span id="overtimePendingCount">0</span> pengajuan menunggu persetujuan
                </div>
            </div>

            <div class="section-body">
                <div id="overtimeApprovalAlert" class="mb-3"></div>

                <div class="approval-tabs" role="tablist" aria-label="Grup persetujuan lembur">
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
                                    <select id="pendingActionFilter" class="form-control select2">
                                        <option value="">Semua Aksi</option>
                                        <option value="actionable">Bisa Diproses</option>
                                        <option value="waiting">Menunggu Tahap Lain</option>
                                    </select>
                                </div>
                                <div class="history-search-bar">
                                    <label class="history-control-label" for="pendingSearchInput">Search</label>
                                    <input type="text" id="pendingSearchInput" class="form-control"
                                        placeholder="Cari nama, tanggal, jam, durasi, status...">
                                </div>
                            </div>
                        </div>
                        <div class="content-card-body">
                            <div class="table-responsive">
                                <table class="table table-hover approval-table mb-0">
                                    <thead>
                                        <tr>
                                            <th class="text-center" style="width: 5%">No.</th>
                                            <th class="text-center" style="width: 16%">Nama</th>
                                            <th class="text-center" style="width: 14%">Tanggal</th>
                                            <th class="text-center" style="width: 18%">Jam Lembur</th>
                                            <th class="text-center" style="width: 12%">Durasi</th>
                                            <th class="text-center" style="width: 20%">Status Approval</th>
                                            <th class="text-center" style="width: 15%">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="overtimePendingTableBody">
                                        <tr>
                                            <td colspan="7" class="text-center text-muted py-4">Memuat data...</td>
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
                                    Daftar pengajuan lembur yang sudah diproses oleh Direktur.
                                </div>
                            </div>
                        </div>
                        <div class="content-card-body">
                            <div class="table-responsive">
                                <table class="table table-hover approval-table mb-0">
                                    <thead>
                                        <tr>
                                            <th class="text-center" style="width: 5%">No.</th>
                                            <th class="text-center" style="width: 16%">Nama</th>
                                            <th class="text-center" style="width: 14%">Tanggal</th>
                                            <th class="text-center" style="width: 18%">Jam Lembur</th>
                                            <th class="text-center" style="width: 12%">Durasi</th>
                                            <th class="text-center" style="width: 20%">Status Approval</th>
                                            <th class="text-center" style="width: 15%">Aksi</th>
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
        </section>
    </div>

    <div id="overtimeProofModal" class="modal-overlay" aria-hidden="true">
        <div class="modal-delete-box"
            style="width: calc(100% - 2rem); max-width: 920px; margin: 2rem auto; padding: 1.25rem 1.5rem;">
            <div class="d-flex align-items-start justify-content-between gap-3">
                <div>
                    <h5 class="modal-title mb-1" id="overtimeProofModalTitle">Preview Bukti Lembur</h5>
                    <p class="text-muted mb-0" id="overtimeProofModalName">-</p>
                </div>
                <button type="button" class="modal-close" data-overtime-proof-close="1" aria-label="Tutup">
                    &times;
                </button>
            </div>
            <div class="mt-3 text-center">
                <img id="overtimeProofModalImage" src="" alt="Bukti lembur"
                    class="img-fluid rounded shadow-sm d-none" style="max-height: 70vh; object-fit: contain;">
                <iframe id="overtimeProofModalFrame" title="Bukti lembur PDF" class="w-100 d-none"
                    style="min-height: 70vh; border: 0;"></iframe>
                <div id="overtimeProofModalEmpty" class="text-muted d-none">File tidak dapat dipreview.</div>
            </div>
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-3">
                <small class="text-muted" id="overtimeProofModalHint">-</small>
                <div class="d-flex align-items-center gap-2">
                    <a id="overtimeProofModalDownload" href="#" class="btn btn-outline-primary btn-sm" target="_blank"
                        rel="noopener">Buka File</a>
                    <button type="button" class="btn btn-light btn-sm" data-overtime-proof-close="1">Tutup</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/overtime/hrd/approval.js') }}?v={{ filemtime(public_path('js/overtime/hrd/approval.js')) }}"></script>
@endpush
