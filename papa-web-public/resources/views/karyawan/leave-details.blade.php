@extends('layouts.app')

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
    @endphp

    <div class="main-content leave-detail-page" id="leaveDetailPage"
        data-leave-id="{{ $leaveId ? e((string) $leaveId) : '' }}" data-history-url="{{ route('leave-histories') }}">
        <section class="section">
            <div class="section-header">
                <h1>Rincian Cuti</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-employee') }}">Dashboard</a></div>
                    <div class="breadcrumb-item active"><a href="{{ route('leave-histories') }}">Riwayat Cuti</a></div>
                    <div class="breadcrumb-item">Rincian</div>
                </div>
            </div>

            <div class="section-body">
                <div id="leaveDetailAlert" class="mb-3"></div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <div class="detail-head-clean">
                            <div>
                                <h4 class="mb-1">Rincian Pengajuan Cuti</h4>
                                <p class="text-muted mb-0">Informasi lengkap pengajuan cuti yang kamu pilih.</p>
                            </div>
                            <div class="text-md-right">
                                <span class="detail-small-label">Status Akhir</span>
                                <div id="leaveDisplayStatus" class="mt-1">-</div>
                            </div>
                        </div>

                        <div class="detail-grid-clean">
                            <div class="detail-item-clean">
                                <span class="label">Nama Karyawan</span>
                                <span class="value" id="leaveEmployeeName">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Jabatan</span>
                                <span class="value" id="leaveEmployeePosition">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Unit Kerja</span>
                                <span class="value" id="leaveEmployeeWorkUnit">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Jenis Cuti</span>
                                <span class="value" id="leaveType">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Periode Cuti</span>
                                <span class="value" id="leavePeriod">-</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Durasi</span>
                                <span class="value" id="leaveDuration">-</span>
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
                                <span id="leaveHrdStatus">-</span>
                            </div>
                            <div class="approval-row-clean">
                                <span class="role">Direktur</span>
                                <span id="leaveDirectorStatus">-</span>
                            </div>
                            <div class="approval-row-clean current-stage">
                                <span class="role">Tahap Saat Ini</span>
                                <span id="leaveCurrentStage" class="stage-text">-</span>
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
                                <p id="leaveReason">-</p>
                            </div>
                            <div class="note-item">
                                <span class="label">Catatan</span>
                                <p id="leaveNotes">-</p>
                            </div>
                            <div class="note-item">
                                <span class="label">Alamat Selama Cuti</span>
                                <p id="leaveAddress">-</p>
                            </div>
                            <div class="note-item">
                                <span class="label">No. Telepon</span>
                                <p id="leavePhone">-</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="leave-button">
                    <a href="{{ route('leave-histories') }}" class="btn btn-light">Kembali</a>
                    <button type="button" class="btn btn-danger btn-pdf-leave">
                        <i class="fas fa-print mr-1"></i>Cetak
                    </button>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    @include('karyawan.pdf-leave')
    <script src="{{ asset('js/leave/karyawan-leave-detail.js') }}?v={{ filemtime(public_path('js/leave/karyawan-leave-detail.js')) }}"></script>
@endpush
