@extends('layouts.app-pm')

@section('title', 'Rincian Persetujuan Cuti')

@section('main')
    @php
        $leaveId = request()->query('id');
        $from = strtolower((string) request()->query('from', 'approval'));
        $isFromHistory = $from === 'history';
        $backRoute = $isFromHistory ? route('leave-histories-pm') : route('leave-approval-pm');
        $backLabel = $isFromHistory ? 'Riwayat Cuti' : 'Persetujuan Cuti';
    @endphp

    <div class="main-content leave-detail-page" id="leaveApprovalDetailPmPage"
        data-role="pm"
        data-leave-id="{{ $leaveId ? e((string) $leaveId) : '' }}"
        data-history-url="{{ $backRoute }}"
        data-approve-template="{{ url('/api/pm/leaves/{id}/approve') }}"
        data-reject-template="{{ url('/api/pm/leaves/{id}/reject') }}">
        <section class="section">
            <div class="section-header">
                <h1>Rincian Persetujuan Cuti</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-PM') }}">Dashboard</a></div>
                    <div class="breadcrumb-item active"><a href="{{ $backRoute }}">{{ $backLabel }}</a></div>
                    <div class="breadcrumb-item">Rincian</div>
                </div>
            </div>

            <div class="section-body">
                <div id="leaveApprovalDetailPmAlert" class="mb-3"></div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <div class="detail-head-clean">
                            <div>
                                <h4 class="mb-1">Rincian Pengajuan Cuti</h4>
                                <p class="text-muted mb-0">Informasi lengkap pengajuan cuti karyawan yang siap diproses.</p>
                            </div>
                            <div class="text-md-right">
                                <span class="detail-small-label">Status Akhir</span>
                                <div id="leaveApprovalPmDisplayStatus" class="mt-1">-</div>
                            </div>
                        </div>

                        <div class="detail-grid-clean">
                            <div class="detail-item-clean">
                                <span class="label">Nama Karyawan</span>
                                <span class="value" id="leaveApprovalPmEmployeeName">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Jabatan</span>
                                <span class="value" id="leaveApprovalPmEmployeePosition">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Unit Kerja</span>
                                <span class="value" id="leaveApprovalPmEmployeeWorkUnit">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Jenis Cuti</span>
                                <span class="value" id="leaveApprovalPmType">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Periode Cuti</span>
                                <span class="value" id="leaveApprovalPmPeriod">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Durasi</span>
                                <span class="value" id="leaveApprovalPmDuration">-</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <h5 class="detail-section-title">Progres Approval</h5>
                        <div class="approval-track-clean">
                            <div class="approval-row-clean">
                                <span class="role">HRD</span>
                                <span id="leaveApprovalPmStatusHrd">-</span>
                            </div>
                            <div class="approval-row-clean">
                                <span class="role">Direktur</span>
                                <span id="leaveApprovalPmStatusDirector">-</span>
                            </div>
                            <div class="approval-row-clean current-stage">
                                <span class="role">Tahap Saat Ini</span>
                                <span id="leaveApprovalPmCurrentStage" class="stage-text">-</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <h5 class="detail-section-title">Keterangan Cuti</h5>
                        <div class="detail-note-grid-clean">
                            <div class="note-item">
                                <span class="label">Alasan</span>
                                <p id="leaveApprovalPmReason">-</p>
                            </div>
                            <div class="note-item">
                                <span class="label">Catatan</span>
                                <p id="leaveApprovalPmNotes">-</p>
                            </div>
                            <div class="note-item">
                                <span class="label">Alamat Selama Cuti</span>
                                <p id="leaveApprovalPmAddress">-</p>
                            </div>
                            <div class="note-item">
                                <span class="label">No. Telepon</span>
                                <p id="leaveApprovalPmPhone">-</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card" id="leaveApprovalDecisionCard">
                    <div class="card-body">
                        <h5 class="detail-section-title">Keputusan Project Manager</h5>
                        <div class="decision-grid-clean" id="leaveApprovalDecisionGrid" style="display:none;">
                            <form id="leaveApprovalApproveForm" class="decision-box-clean decision-approve-clean">
                                <div class="form-group mb-3">
                                    <label class="decision-label-clean" for="leaveApprovalApproveReason">Alasan Persetujuan</label>
                                    <textarea id="leaveApprovalApproveReason" class="form-control decision-textarea-clean" rows="4" maxlength="500"
                                        placeholder="Wajib diisi untuk menjelaskan alasan setujui." required></textarea>
                                    <div class="invalid-feedback">Alasan persetujuan wajib diisi.</div>
                                </div>
                                <button type="submit" id="leaveApprovalApproveBtn" class="btn btn-success btn-block">
                                    <i class="fas fa-check mr-1"></i>Setujui Cuti
                                </button>
                            </form>

                            <form id="leaveApprovalRejectForm" class="decision-box-clean decision-reject-clean">
                                <div class="form-group mb-3">
                                    <label class="decision-label-clean" for="leaveApprovalRejectReason">Alasan Penolakan</label>
                                    <textarea id="leaveApprovalRejectReason" class="form-control decision-textarea-clean" rows="4" maxlength="500"
                                        placeholder="Wajib diisi untuk menjelaskan alasan tolak." required></textarea>
                                    <div class="invalid-feedback">Alasan penolakan wajib diisi.</div>
                                </div>
                                <button type="submit" id="leaveApprovalRejectBtn" class="btn btn-danger btn-block">
                                    <i class="fas fa-times mr-1"></i>Tolak Cuti
                                </button>
                            </form>
                        </div>
                        <div class="approval-static-note" id="leaveApprovalDecisionStaticNote">
                            Tidak ada aksi approval yang tersedia untuk status saat ini.
                        </div>
                    </div>
                </div>

                <div class="leave-button">
                    <a href="{{ $backRoute }}" class="btn btn-light">Kembali</a>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/leave/pm-approval-detail.js') }}?v={{ filemtime(public_path('js/leave/pm-approval-detail.js')) }}"></script>
@endpush
