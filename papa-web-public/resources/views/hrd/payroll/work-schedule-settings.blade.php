@extends('layouts.app-hrd')

@section('title', 'Pengaturan Jam Kerja')

@php
    $days = $days ?? [];
    $weeklySchedule = $weeklySchedule ?? [];
    $defaultWorkStart = $defaultWorkStart ?? '08:00';
    $defaultWorkEnd = $defaultWorkEnd ?? '17:00';
@endphp

@push('style')
    <style>
        .work-setting-table th,
        .work-setting-table td {
            vertical-align: middle;
        }

        .work-day-name {
            color: #1f2937;
            font-weight: 700;
            min-width: 120px;
        }

        .work-duration {
            color: #374151;
            font-weight: 600;
            white-space: nowrap;
        }

        .work-effective-date {
            color: #374151;
            font-weight: 600;
            white-space: nowrap;
        }

        .work-empty {
            color: #9ca3af;
        }

        .work-status {
            display: inline-flex;
            align-items: center;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            padding: 5px 9px;
        }

        .work-status-active {
            background: #e8f5e9;
            color: #1b5e20;
        }

        .work-status-off {
            background: #fff3cd;
            color: #856404;
        }

        .work-status-empty {
            background: #f3f4f6;
            color: #6b7280;
        }

        @media (max-width: 768px) {
            .work-setting-table {
                min-width: 760px;
            }
        }
    </style>
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Pengaturan Jam Kerja</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('hrd.dashboard') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Pengaturan Jam Kerja</div>
                </div>
            </div>

            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="section-body">
                <div class="card">
                    <div class="card-header">
                        <h4>Jam Kerja Per Hari</h4>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered work-setting-table">
                                <thead>
                                    <tr>
                                        <th>Hari</th>
                                        <th>Status</th>
                                        <th>Jam Masuk</th>
                                        <th>Jam Pulang</th>
                                        <th>Durasi Aktif</th>
                                        <th>Berlaku Sejak</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($days as $dayOfWeek => $dayName)
                                        @php
                                            $schedule = $weeklySchedule[$dayOfWeek] ?? null;
                                            $hasSchedule = $schedule !== null;
                                            $isWorkingDay = (bool) data_get($schedule, 'is_working_day', true);
                                            $workStart = data_get($schedule, 'work_start');
                                            $workEnd = data_get($schedule, 'work_end');
                                            $effectiveDate = data_get($schedule, 'effective_date');
                                            $durationMinutes = (int) data_get($schedule, 'work_duration_minutes', 0);
                                            $durationText = $durationMinutes > 0
                                                ? intdiv($durationMinutes, 60) . ' jam ' . ($durationMinutes % 60) . ' menit'
                                                : '-';
                                            $modalId = 'workScheduleModal' . $dayOfWeek;
                                        @endphp
                                        <tr>
                                            <td class="work-day-name">{{ $dayName }}</td>
                                            <td>
                                                @if (!$hasSchedule)
                                                    <span class="work-status work-status-empty">Belum diatur</span>
                                                @elseif ($isWorkingDay)
                                                    <span class="work-status work-status-active">Masuk</span>
                                                @else
                                                    <span class="work-status work-status-off">Libur</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($hasSchedule && $isWorkingDay)
                                                    {{ $workStart }}
                                                @else
                                                    <span class="work-empty">-</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($hasSchedule && $isWorkingDay)
                                                    {{ $workEnd }}
                                                @else
                                                    <span class="work-empty">-</span>
                                                @endif
                                            </td>
                                            <td class="work-duration">
                                                @if ($hasSchedule && $isWorkingDay)
                                                    {{ $durationText }}
                                                @else
                                                    <span class="work-empty">-</span>
                                                @endif
                                            </td>
                                            <td class="work-effective-date">
                                                @if ($hasSchedule && $effectiveDate)
                                                    {{ \Carbon\Carbon::parse($effectiveDate)->format('d/m/Y') }}
                                                @elseif ($hasSchedule)
                                                    <span class="work-empty">Selalu berlaku</span>
                                                @else
                                                    <span class="work-empty">-</span>
                                                @endif
                                            </td>
                                            <td>
                                                <button type="button" class="btn btn-sm btn-primary" data-toggle="modal"
                                                    data-target="#{{ $modalId }}">
                                                    <i class="fas fa-clock"></i> Atur
                                                </button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    @foreach ($days as $dayOfWeek => $dayName)
        @php
            $schedule = $weeklySchedule[$dayOfWeek] ?? null;
            $workStart = data_get($schedule, 'work_start');
            $workEnd = data_get($schedule, 'work_end');
            $effectiveDate = data_get($schedule, 'effective_date');
            $modalStart = old('day_of_week') == $dayOfWeek
                ? old('work_start', $defaultWorkStart)
                : ($workStart ?: $defaultWorkStart);
            $modalEnd = old('day_of_week') == $dayOfWeek
                ? old('work_end', $defaultWorkEnd)
                : ($workEnd ?: $defaultWorkEnd);
            $modalIsWorking = old('day_of_week') == $dayOfWeek
                ? (bool) old('is_working_day', 1)
                : (bool) data_get($schedule, 'is_working_day', true);
            $modalEffectiveDate = old('day_of_week') == $dayOfWeek
                ? old('effective_date', now()->toDateString())
                : ($effectiveDate ?: now()->toDateString());
            $modalId = 'workScheduleModal' . $dayOfWeek;
        @endphp

        <div class="modal fade" id="{{ $modalId }}" tabindex="-1" role="dialog"
            aria-labelledby="{{ $modalId }}Label" aria-hidden="true">
            <div class="modal-dialog" role="document">
                <form method="POST" action="{{ route('hrd.work-schedule-settings.update') }}" class="modal-content">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="day_of_week" value="{{ $dayOfWeek }}">

                    <div class="modal-header">
                        <h5 class="modal-title" id="{{ $modalId }}Label">Atur Jam Kerja {{ $dayName }}</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="form-group">
                            <label class="font-weight-bold d-block">Status Hari</label>
                            <div class="custom-control custom-radio custom-control-inline">
                                <input type="radio" id="working_day_{{ $dayOfWeek }}" name="is_working_day"
                                    value="1" class="custom-control-input" {{ $modalIsWorking ? 'checked' : '' }}>
                                <label class="custom-control-label" for="working_day_{{ $dayOfWeek }}">Tetap masuk</label>
                            </div>
                            <div class="custom-control custom-radio custom-control-inline">
                                <input type="radio" id="off_day_{{ $dayOfWeek }}" name="is_working_day"
                                    value="0" class="custom-control-input" {{ !$modalIsWorking ? 'checked' : '' }}>
                                <label class="custom-control-label" for="off_day_{{ $dayOfWeek }}">Libur</label>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="work_start_{{ $dayOfWeek }}" class="font-weight-bold">Jam Masuk</label>
                                    <input type="time" id="work_start_{{ $dayOfWeek }}" name="work_start"
                                        class="form-control" value="{{ $modalStart }}" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="work_end_{{ $dayOfWeek }}" class="font-weight-bold">Jam Pulang</label>
                                    <input type="time" id="work_end_{{ $dayOfWeek }}" name="work_end"
                                        class="form-control" value="{{ $modalEnd }}" required>
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="effective_date_{{ $dayOfWeek }}" class="font-weight-bold">Tanggal Berlaku</label>
                            <input type="date" id="effective_date_{{ $dayOfWeek }}" name="effective_date"
                                class="form-control"
                                value="{{ $modalEffectiveDate }}">
                            <small class="form-text text-muted">
                                Jadwal baru mulai dipakai sejak tanggal ini. Payroll sebelum tanggal tersebut tetap memakai jadwal lama.
                            </small>
                        </div>

                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endforeach

    @if ($errors->any() && old('day_of_week'))
        @push('scripts')
            <script>
                $(function () {
                    $('#workScheduleModal{{ old('day_of_week') }}').modal('show');
                });
            </script>
        @endpush
    @endif
@endsection
