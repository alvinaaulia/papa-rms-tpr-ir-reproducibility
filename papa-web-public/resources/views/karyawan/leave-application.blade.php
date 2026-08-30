@extends('layouts.app')

@section('title', 'Formulir Pengajuan Cuti')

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
    @endphp

    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Pengajuan Cuti</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-employee') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Pengajuan Cuti</div>
                </div>
            </div>

            <div class="section-body">
                <div class="sub-head-leave">
                    <div class="title-leave">
                        <div class="title-lead">Formulir Pengajuan Cuti</div>
                        <div class="sub-head" style="font-size: 1rem; padding-left: 20px;">
                            Lengkapi formulir di bawah ini untuk mengajukan cuti.
                        </div>
                    </div>
                </div>

                <div id="leaveApplicationAlert" class="mb-3"></div>

                <div class="row">
                    <div class="col-12">
                        <form id="leaveApplicationForm" data-history-url="{{ route('leave-histories') }}">
                            <div class="card">
                                <div class="card-header-leave">
                                    <h4>Data Pegawai</h4>
                                </div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-4">
                                            <div class="form-employee">
                                                <label style="font-weight: bold">Nama Karyawan</label>
                                                <input type="text" class="form-control" readonly
                                                    value="{{ $employeeName }}">
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-employee">
                                                <label style="font-weight: bold">Jabatan</label>
                                                <input type="text" class="form-control" readonly
                                                    value="{{ $employeePosition }}">
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-employee">
                                                <label style="font-weight: bold">Unit Kerja</label>
                                                <input type="text" class="form-control" readonly
                                                    value="{{ $employeeWorkUnit }}">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card">
                                <div class="card-header-leave">
                                    <h4>Jenis Cuti Yang Diambil</h4>
                                </div>
                                <div class="card-body">
                                    <div class="form-employee">
                                        <label style="color: #d51c48; font-weight: bold">Pilih Jenis Cuti*</label>
                                        <div class="form-group d-flex flex-wrap"
                                            style="padding: 1rem; gap: 14px 24px; margin-bottom: 0;">
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="radio" name="leave_type"
                                                    id="leaveType1" value="Cuti Tahunan">
                                                <label class="form-check-label" for="leaveType1"
                                                    style="font-weight: normal;">Cuti Tahunan</label>
                                            </div>
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="radio" name="leave_type"
                                                    id="leaveType2" value="Cuti Sakit">
                                                <label class="form-check-label" for="leaveType2"
                                                    style="font-weight: normal;">Cuti Sakit</label>
                                            </div>
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="radio" name="leave_type"
                                                    id="leaveType3" value="Cuti Izin Keperluan Khusus">
                                                <label class="form-check-label" for="leaveType3"
                                                    style="font-weight: normal;">Cuti Izin Keperluan Khusus</label>
                                            </div>
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="radio" name="leave_type"
                                                    id="leaveType4" value="Cuti Tanpa Dibayar">
                                                <label class="form-check-label" for="leaveType4"
                                                    style="font-weight: normal;">Cuti Tanpa Dibayar</label>
                                            </div>
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="radio" name="leave_type"
                                                    id="leaveType5" value="Cuti Bersalin / Mendampingi Persalinan">
                                                <label class="form-check-label" for="leaveType5"
                                                    style="font-weight: normal;">Cuti Bersalin / Mendampingi
                                                    Persalinan</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card">
                                <div class="card-header-leave">
                                    <h4>Alasan Cuti</h4>
                                </div>
                                <div class="card-body">
                                    <div class="form-employee">
                                        <label style="font-weight: bold">Alasan*</label>
                                        <textarea class="form-control" id="leaveReasonInput" name="reason" style="height: 120px;" required></textarea>
                                    </div>
                                </div>
                            </div>

                            <div class="card">
                                <div class="card-header-leave">
                                    <h4>Lama Cuti</h4>
                                </div>
                                <div class="card-body">
                                    <div class="row align-items-center">
                                        <div class="leave-long">
                                            <div class="form-employee">
                                                <label style="font-weight: bold">Selama (Otomatis)</label>
                                                <input type="text" class="form-control" id="totalDays" readonly
                                                    style="background-color: #fff;">
                                            </div>
                                            <div class="form-employee">
                                                <label for="startDate" style="font-weight: bold">Tanggal*</label>
                                                <div class="experience-date">
                                                    <input type="text" id="startDate" class="form-control"
                                                        name="start_of_leave" placeholder="Tanggal mulai" required />
                                                    <input type="text" id="endDate" class="form-control"
                                                        name="end_of_leave" placeholder="Tanggal selesai"
                                                        style="background: #fff" required />
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card">
                                <div class="card-header-leave">
                                    <h4>Catatan Cuti (Opsional)</h4>
                                </div>
                                <div class="card-body">
                                    <div class="form-employee">
                                        <label style="font-weight: bold">Catatan (Opsional)</label>
                                        <textarea class="form-control" name="notes" style="height: 100px;"></textarea>
                                    </div>
                                </div>
                            </div>

                            <div class="card">
                                <div class="card-header-leave">
                                    <h4>Alamat Selama Menjalankan Cuti</h4>
                                </div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-8">
                                            <div class="form-employee">
                                                <label style="font-weight: bold">Alamat*</label>
                                                <textarea class="form-control" name="leave_address" style="height: 100px;" required></textarea>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-employee">
                                                <label style="font-weight: bold">Telepon*</label>
                                                <input type="text" name="phone_number" class="form-control"
                                                    style="background-color: #fff" required>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="leave-button">
                                <a href="{{ route('leave-histories') }}" class="btn btn-light">Kembali</a>
                                <button type="submit" class="btn btn-danger" id="submitLeaveButton">Ajukan Cuti</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('customScript')
    <script src="{{ asset('assets/js/page/forms-advanced-forms.js') }}"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.min.js"></script>
    <script src="{{ asset('js/leave/karyawan-leave-application.js') }}?v={{ filemtime(public_path('js/leave/karyawan-leave-application.js')) }}"></script>
@endpush
