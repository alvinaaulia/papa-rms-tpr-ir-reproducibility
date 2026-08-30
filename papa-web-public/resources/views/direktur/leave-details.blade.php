@extends('layouts.app-director')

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
            'online' => 'Online',
            'offline' => 'Offline',
            'freelance' => 'Freelance',
        ];

        $roleKey = strtolower((string) ($user?->role ?? ''));
        $employmentKey = strtolower((string) ($profile?->type_of_employment ?? ''));

        $employeeName = $profile?->name ?: ($user?->name ?? '-');
        $employeePosition = $latestPosition?->masterPosition?->position_name
            ?: ($roleLabels[$roleKey] ?? ($roleKey !== '' ? ucfirst($roleKey) : '-'));
        $employeeWorkUnit = $employmentLabels[$employmentKey] ?? '-';
        $leaveId = request()->query('id');
        $from = strtolower((string) request()->query('from', 'approval'));
        $isFromList = in_array($from, ['list', 'history'], true);
        $backRoute = $isFromList ? route('leave-list-director') : route('leave-approval-director');
        $backLabel = $isFromList ? 'Daftar Cuti' : 'Persetujuan Cuti';
    @endphp

    <div class="main-content leave-detail-page" id="leaveDetailDirectorPage"
        data-role="director"
        data-leave-id="{{ $leaveId ? e((string) $leaveId) : '' }}"
        data-history-url="{{ $backRoute }}"
        data-approve-template="{{ url('/api/director/leaves/{id}/approve') }}"
        data-reject-template="{{ url('/api/director/leaves/{id}/reject') }}">
        <section class="section">
            <div class="section-header">
                <h1>Rincian Cuti</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-director') }}">Dashboard</a></div>
                    <div class="breadcrumb-item active"><a href="{{ $backRoute }}">{{ $backLabel }}</a></div>
                    <div class="breadcrumb-item">Rincian</div>
                </div>
            </div>

            <div class="section-body">
                <div id="leaveDetailDirectorAlert" class="mb-3"></div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <div class="detail-head-clean">
                            <div>
                                <h4 class="mb-1">Rincian Pengajuan Cuti</h4>
                                <p class="text-muted mb-0">Informasi lengkap pengajuan cuti yang kamu pilih.</p>
                            </div>
                            <div class="text-md-right">
                                <span class="detail-small-label">Status Akhir</span>
                                <div id="leaveDirectorDisplayStatus" class="mt-1">-</div>
                            </div>
                        </div>

                        <div class="detail-grid-clean">
                            <div class="detail-item-clean">
                                <span class="label">Nama Karyawan</span>
                                <span class="value" id="leaveDirectorEmployeeName">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Jabatan</span>
                                <span class="value" id="leaveDirectorEmployeePosition">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Unit Kerja</span>
                                <span class="value" id="leaveDirectorEmployeeWorkUnit">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Jenis Cuti</span>
                                <span class="value" id="leaveDirectorType">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Periode Cuti</span>
                                <span class="value" id="leaveDirectorPeriod">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Durasi</span>
                                <span class="value" id="leaveDirectorDuration">-</span>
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
                                <span id="leaveDirectorHrdStatus">-</span>
                            </div>
                            <div class="approval-row-clean">
                                <span class="role">Direktur</span>
                                <span id="leaveDirectorDirectorStatus">-</span>
                            </div>
                            <div class="approval-row-clean current-stage">
                                <span class="role">Tahap Saat Ini</span>
                                <span id="leaveDirectorCurrentStage" class="stage-text">-</span>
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
                                <p id="leaveDirectorReason">-</p>
                            </div>
                            <div class="note-item">
                                <span class="label">Catatan</span>
                                <p id="leaveDirectorNotes">-</p>
                            </div>
                            <div class="note-item">
                                <span class="label">Alamat Selama Cuti</span>
                                <p id="leaveDirectorAddress">-</p>
                            </div>
                            <div class="note-item">
                                <span class="label">No. Telepon</span>
                                <p id="leaveDirectorPhone">-</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card" id="leaveDecisionCard">
                    <div class="card-body">
                        <h5 class="detail-section-title">Keputusan Direktur</h5>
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

                <div class="leave-button">
                    <a href="{{ $backRoute }}" class="btn btn-light">Kembali</a>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/leave/director-leave-detail.js') }}?v={{ filemtime(public_path('js/leave/director-leave-detail.js')) }}"></script>
@endpush
