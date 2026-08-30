@extends('layouts.app-director')

@section('title', 'Rincian Persetujuan Lembur')

@push('style')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('main')
    @php
        $overtimeId = request()->query('id');
    @endphp

    <div class="main-content leave-detail-page" id="overtimeDetailPage"
        data-overtime-id="{{ $overtimeId ? e((string) $overtimeId) : '' }}"
        data-approval-role="director"
        data-approval-label="Direktur"
        data-approve-template="{{ url('/api/director/overtimes/{id}/approve') }}"
        data-reject-template="{{ url('/api/director/overtimes/{id}/reject') }}"
        data-history-url="{{ route('overtime-approval-director') }}">
        <section class="section">
            <div class="section-header">
                <h1>Rincian Persetujuan Lembur</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-director') }}">Dashboard</a></div>
                    <div class="breadcrumb-item active"><a href="{{ route('overtime-approval-director') }}">Persetujuan
                            Lembur</a></div>
                    <div class="breadcrumb-item">Rincian</div>
                </div>
            </div>

            <div class="section-body">
                <div id="overtimeDetailAlert" class="mb-3"></div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <div class="detail-head-clean">
                            <div>
                                <h4 class="mb-1">Rincian Pengajuan Lembur</h4>
                                <p class="text-muted mb-0">Informasi lengkap pengajuan lembur untuk monitoring direktur.</p>
                            </div>
                            <div class="text-md-right">
                                <span class="detail-small-label">Status Akhir</span>
                                <div id="overtimeDisplayStatus" class="mt-1">-</div>
                            </div>
                        </div>

                        <div class="detail-grid-clean overtime-detail-meta-grid">
                            <div class="detail-item-clean">
                                <span class="label">Nama Karyawan</span>
                                <span class="value" id="overtimeEmployeeName">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Tanggal Lembur</span>
                                <span class="value" id="overtimeDate">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Jam Lembur</span>
                                <span class="value" id="overtimeTimeRange">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Durasi</span>
                                <span class="value" id="overtimeDuration">-</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <h5 class="detail-section-title">Bukti Lembur</h5>
                        <div id="overtimeProofObject" class="mt-3">-</div>
                    </div>
                </div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <h5 class="detail-section-title">Progres Approval</h5>
                        <div class="approval-track-clean">
                            <div class="approval-row-clean">
                                <span class="role">HRD</span>
                                <span id="overtimeHrdStatus">-</span>
                            </div>
                            <div class="approval-row-clean">
                                <span class="role">Direktur</span>
                                <span id="overtimeDirectorStatus">-</span>
                            </div>
                            <div class="approval-row-clean current-stage">
                                <span class="role">Tahap Saat Ini</span>
                                <span id="overtimeCurrentStage" class="stage-text">-</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <h5 class="detail-section-title">Uraian Kegiatan</h5>
                        <div class="detail-note-grid-clean">
                            <div class="note-item note-item-full">
                                <span class="label">Deskripsi</span>
                                <p id="overtimeDescription">-</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card" id="overtimeApprovalDecisionCard">
                    <div class="card-body">
                        <h5 class="detail-section-title" id="overtimeApprovalDecisionTitle">Keputusan Direktur</h5>
                        <div id="overtimeApprovalDecisionGrid" class="d-flex flex-wrap gap-2" style="display:none;">
                            <button type="button" id="overtimeApprovalApproveBtn" class="btn btn-success">
                                <i class="fas fa-check mr-1"></i>Setujui
                            </button>
                            <button type="button" id="overtimeApprovalRejectBtn" class="btn btn-danger">
                                <i class="fas fa-times mr-1"></i>Tolak
                            </button>
                        </div>
                        <div class="approval-static-note mt-3" id="overtimeApprovalDecisionStaticNote">
                            Tidak ada aksi approval yang tersedia untuk status saat ini.
                        </div>
                    </div>
                </div>

                <div class="leave-button">
                    <a href="{{ route('overtime-approval-director') }}" class="btn btn-light">Kembali</a>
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
    <script src="{{ asset('js/overtime/employee/detail.js') }}?v={{ filemtime(public_path('js/overtime/employee/detail.js')) }}"></script>
@endpush
