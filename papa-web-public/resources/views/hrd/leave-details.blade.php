@extends('layouts.app-hrd')

@section('title', 'Rincian Cuti')

@section('main')
    @php
        $user = auth()->user();
        $user?->loadMissing('profiles');
        $profile = $user?->profiles;

        $latestPosition = null;
        if ($user?->id) {
            $latestPosition = \App\Models\Position::query()
                ->with('masterPosition:id_master_position,position_name')
                ->where('id_user', $user->id)
                ->orderByDesc('entry_date')
                ->orderByDesc('id_position')
                ->first();
        }

        $roleLabels = [
            'karyawan' => 'Karyawan',
            'project manager' => 'Project Manager',
            'pm' => 'Project Manager',
            'hrd' => 'HRD',
            'direktur' => 'Direktur',
            'director' => 'Direktur',
        ];
        $employmentLabels = [
            'tetap' => 'Karyawan Tetap',
            'freelance' => 'Freelance',
            // Legacy support for existing records before normalization.
            'online' => 'Karyawan Tetap',
            'offline' => 'Karyawan Tetap',
        ];

        $roleKey = strtolower((string) ($user?->role ?? ''));
        $employmentKey = strtolower((string) ($profile?->type_of_employment ?? ''));

        $employeeName = $profile?->name ?: ($user?->name ?? '-');
        $employeePosition = $latestPosition?->masterPosition?->position_name
            ?: ($roleLabels[$roleKey] ?? ($roleKey !== '' ? ucfirst($roleKey) : '-'));
        $employeeWorkUnit = $employmentLabels[$employmentKey] ?? '-';
        $leaveId = request()->query('id');
        $from = strtolower((string) request()->query('from', 'history'));
        $isFromApproval = $from === 'approval';
        $backRoute = $isFromApproval ? route('leave-approval-hrd') : route('leave-histories-hrd');
        $backLabel = $isFromApproval ? 'Persetujuan Cuti' : 'Riwayat Cuti';
    @endphp

    <div class="main-content leave-detail-page" id="leaveDetailHrdPage"
        data-role="hrd"
        data-leave-id="{{ $leaveId ? e((string) $leaveId) : '' }}"
        data-history-url="{{ $backRoute }}"
        data-approve-template="{{ url('/api/hrd/leaves/{id}/approve') }}"
        data-reject-template="{{ url('/api/hrd/leaves/{id}/reject') }}">
        <section class="section">
            <div class="section-header">
                <h1>Rincian Cuti</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('hrd.dashboard') }}">Dashboard</a></div>
                    <div class="breadcrumb-item active"><a href="{{ $backRoute }}">{{ $backLabel }}</a></div>
                    <div class="breadcrumb-item">Rincian</div>
                </div>
            </div>

            <div class="section-body">
                <div id="leaveDetailHrdAlert" class="mb-3"></div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <div class="detail-head-clean">
                            <div>
                                <h4 class="mb-1">Rincian Pengajuan Cuti</h4>
                                <p class="text-muted mb-0">Informasi lengkap pengajuan cuti yang kamu pilih.</p>
                            </div>
                            <div class="text-md-right">
                                <span class="detail-small-label">Status Akhir</span>
                                <div id="leaveHrdDisplayStatus" class="mt-1">-</div>
                            </div>
                        </div>

                        <div class="detail-grid-clean">
                            <div class="detail-item-clean">
                                <span class="label">Nama Karyawan</span>
                                <span class="value" id="leaveHrdEmployeeName">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Jabatan</span>
                                <span class="value" id="leaveHrdEmployeePosition">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Unit Kerja</span>
                                <span class="value" id="leaveHrdEmployeeWorkUnit">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Jenis Cuti</span>
                                <span class="value" id="leaveHrdType">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Periode Cuti</span>
                                <span class="value" id="leaveHrdPeriod">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Durasi</span>
                                <span class="value" id="leaveHrdDuration">-</span>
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
                                <span id="leaveHrdHrdStatus">-</span>
                            </div>
                            <div class="approval-row-clean">
                                <span class="role">Direktur</span>
                                <span id="leaveHrdDirectorStatus">-</span>
                            </div>
                            <div class="approval-row-clean current-stage">
                                <span class="role">Tahap Saat Ini</span>
                                <span id="leaveHrdCurrentStage" class="stage-text">-</span>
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
                                <p id="leaveHrdReason">-</p>
                            </div>
                            <div class="note-item">
                                <span class="label">Catatan</span>
                                <p id="leaveHrdNotes">-</p>
                            </div>
                            <div class="note-item">
                                <span class="label">Alamat Selama Cuti</span>
                                <p id="leaveHrdAddress">-</p>
                            </div>
                            <div class="note-item">
                                <span class="label">No. Telepon</span>
                                <p id="leaveHrdPhone">-</p>
                            </div>
                        </div>
                    </div>
                </div>

                @if ($isFromApproval)
                    <div class="card detail-clean-card" id="leaveDecisionCard">
                        <div class="card-body">
                            <h5 class="detail-section-title">Keputusan HRD</h5>
                            <div class="decision-grid-clean" id="leaveDecisionGrid" style="display:none;">
                                <form id="leaveApproveForm" class="decision-box-clean decision-approve-clean">
                                    <div class="form-group mb-3">
                                        <label class="decision-label-clean" for="leaveApproveReason">Alasan Persetujuan</label>
                                        <textarea id="leaveApproveReason" class="form-control decision-textarea-clean" rows="4" maxlength="500"
                                            placeholder="Wajib diisi untuk menjelaskan alasan setujui." required></textarea>
                                        <div class="invalid-feedback">Alasan persetujuan wajib diisi.</div>
                                    </div>
                                    <button type="submit" id="leaveApproveBtn" class="btn btn-success btn-block">
                                        <i class="fas fa-check mr-1"></i>Setujui Cuti
                                    </button>
                                </form>

                                <form id="leaveRejectForm" class="decision-box-clean decision-reject-clean">
                                    <div class="form-group mb-3">
                                        <label class="decision-label-clean" for="leaveRejectReason">Alasan Penolakan</label>
                                        <textarea id="leaveRejectReason" class="form-control decision-textarea-clean" rows="4" maxlength="500"
                                            placeholder="Wajib diisi untuk menjelaskan alasan tolak." required></textarea>
                                        <div class="invalid-feedback">Alasan penolakan wajib diisi.</div>
                                    </div>
                                    <button type="submit" id="leaveRejectBtn" class="btn btn-danger btn-block">
                                        <i class="fas fa-times mr-1"></i>Tolak Cuti
                                    </button>
                                </form>
                            </div>
                            <div class="approval-static-note" id="leaveDecisionStaticNote">
                                Tidak ada aksi approval yang tersedia untuk status saat ini.
                            </div>
                        </div>
                    </div>
                @endif

                <div class="leave-button">
                    <a href="{{ $backRoute }}" class="btn btn-light">Kembali</a>
                    <button type="button" class="btn btn-danger btn-pdf-leave">
                        <i class="fas fa-print mr-1"></i>Cetak
                    </button>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    @include('hrd.pdf-leave-detail')
    <script src="{{ asset('js/leave/hrd-leave-detail.js') }}?v={{ filemtime(public_path('js/leave/hrd-leave-detail.js')) }}"></script>
@endpush
