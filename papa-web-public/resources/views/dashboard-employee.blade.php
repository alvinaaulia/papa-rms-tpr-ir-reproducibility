@extends('layouts.app')

@section('title', 'Dashboard Karyawan')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/dashboard-employee.css') }}">
@endpush

@section('main')
    @php
        $stats = data_get($dashboardData, 'stats', []);
        $latestTasks = data_get($dashboardData, 'latest.tasks', collect());
        $latestLeaves = data_get($dashboardData, 'latest.leaves', collect());
        $latestPresences = data_get($dashboardData, 'latest.presences', collect());
        $latestPayslip = data_get($dashboardData, 'latest.payslip');
        $monthLabel = data_get($dashboardData, 'meta.month_label', now()->translatedFormat('F Y'));
        $generatedAt = data_get($dashboardData, 'meta.generated_at', now()->format('d M Y H:i'));
        $attentionCount = (int) data_get($stats, 'attention_count', 0);
        $hasActivities = $latestTasks->isNotEmpty() || $latestLeaves->isNotEmpty() || $latestPresences->isNotEmpty() || $latestPayslip;
    @endphp

    <div class="main-content employee-dashboard">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap: 12px;">
                <h1 class="mb-0">Dashboard</h1>
                <div class="d-flex align-items-center" style="gap: 10px;">
                    <span class="dashboard-period">
                        <i class="fas fa-calendar-alt"></i>
                        <span>Periode: {{ $monthLabel }}</span>
                    </span>
                    <span class="dashboard-updated">Update: {{ $generatedAt }}</span>
                </div>
            </div>

            <div class="dashboard-welcome">
                <h3>Selamat Datang Karyawan, {{ auth()->user()->name }} 👋</h3>
                <p>Semoga hari Anda produktif. Berikut ringkasan aktivitas dan pekerjaan Anda saat ini.</p>
            </div>

            @if ($attentionCount > 0)
                <div class="dashboard-alert">
                    <i class="fas fa-exclamation-triangle"></i>
                    <div>
                        <strong>Ada {{ number_format($attentionCount) }} item yang perlu perhatian Anda</strong>
                        <div class="alert-sub">
                            @if ((int) data_get($stats, 'tasks_overdue', 0) > 0)
                                Task terlambat: {{ number_format((int) data_get($stats, 'tasks_overdue', 0)) }}
                            @endif
                            @if ((int) data_get($stats, 'leave_pending', 0) > 0)
                                &middot; Cuti menunggu: {{ number_format((int) data_get($stats, 'leave_pending', 0)) }}
                            @endif
                            @if ((int) data_get($stats, 'contract_needs_action', 0) > 0)
                                &middot; Kontrak perlu tindakan: {{ number_format((int) data_get($stats, 'contract_needs_action', 0)) }}
                            @endif
                        </div>
                    </div>
                </div>
            @endif

            <div class="row dashboard-stats-grid">
                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon blue"><i class="fas fa-project-diagram"></i></span>
                            <span class="stat-badge green">Aktif</span>
                        </div>
                        <div class="stat-value">{{ number_format((int) data_get($stats, 'projects_total', 0)) }}</div>
                        <div class="stat-label">Proyek Saya</div>
                        <a href="{{ route('projects-employee') }}" class="stat-link"><i class="fas fa-arrow-right"></i> Lihat Proyek</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon emerald"><i class="fas fa-tasks"></i></span>
                            <span class="stat-badge blue">{{ number_format((int) data_get($stats, 'tasks_active', 0)) }} aktif</span>
                        </div>
                        <div class="stat-value">{{ number_format((int) data_get($stats, 'tasks_total', 0)) }}</div>
                        <div class="stat-label">Task Ditugaskan</div>
                        <div class="stat-sub">
                            Todo: {{ number_format((int) data_get($stats, 'tasks_todo', 0)) }}
                            &middot; Progress: {{ number_format((int) data_get($stats, 'tasks_progress', 0)) }}
                            &middot; Review: {{ number_format((int) data_get($stats, 'tasks_review', 0)) }}
                        </div>
                        <a href="{{ route('projects-employee') }}" class="stat-link"><i class="fas fa-arrow-right"></i> Kelola Task</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon orange"><i class="fas fa-exclamation-triangle"></i></span>
                            <span class="stat-badge orange">Perhatian</span>
                        </div>
                        <div class="stat-value">{{ number_format((int) data_get($stats, 'tasks_overdue', 0)) }}</div>
                        <div class="stat-label">Task Terlambat</div>
                        <div class="stat-sub">Task belum selesai melewati deadline</div>
                        <a href="{{ route('projects-employee') }}" class="stat-link"><i class="fas fa-arrow-right"></i> Lihat Task</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon teal"><i class="fas fa-user-check"></i></span>
                            <span class="stat-badge neutral">{{ $monthLabel }}</span>
                        </div>
                        <div class="stat-value">{{ number_format((int) data_get($stats, 'presence_this_month', 0)) }}</div>
                        <div class="stat-label">Kehadiran Bulan Ini</div>
                        <div class="stat-sub">Total hari hadir tercatat</div>
                        <a href="{{ route('presence') }}" class="stat-link"><i class="fas fa-arrow-right"></i> Lihat Absensi</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon violet"><i class="fas fa-plane-departure"></i></span>
                            <span class="stat-badge violet">Cuti</span>
                        </div>
                        <div class="stat-value">{{ number_format((int) data_get($stats, 'leave_pending', 0)) }}</div>
                        <div class="stat-label">Pengajuan Cuti Menunggu</div>
                        <a href="{{ route('leave-histories') }}" class="stat-link"><i class="fas fa-arrow-right"></i> Riwayat Cuti</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon blue"><i class="fas fa-file-invoice"></i></span>
                            <span class="stat-badge neutral">{{ $monthLabel }}</span>
                        </div>
                        <div class="stat-value">Rp {{ number_format((float) data_get($stats, 'latest_payslip_net', 0), 0, ',', '.') }}</div>
                        <div class="stat-label">Slip Gaji Terbaru</div>
                        <div class="stat-sub">{{ number_format((int) data_get($stats, 'payslips_total', 0)) }} slip tersedia</div>
                        <a href="{{ route('payslip') }}" class="stat-link"><i class="fas fa-arrow-right"></i> Lihat Slip Gaji</a>
                    </div>
                </div>
            </div>

            <div class="dashboard-activity">
                <div class="activity-head">
                    <h4 style="font-size: 1rem;">Aktivitas Terbaru</h4>
                </div>
                <div class="activity-list">
                    @if (!$hasActivities)
                        <div class="activity-item">
                            <span class="activity-icon neutral"><i class="fas fa-info"></i></span>
                            <div class="activity-content">
                                <strong>Belum ada aktivitas terbaru</strong>
                                <p>Data aktivitas akan muncul setelah Anda mulai mengerjakan task atau mengajukan cuti.</p>
                            </div>
                        </div>
                    @endif

                    @foreach ($latestTasks as $task)
                        <div class="activity-item">
                            <span class="activity-icon orange"><i class="fas fa-tasks"></i></span>
                            <div class="activity-content">
                                <strong>Task "{{ $task->name }}" &mdash; {{ ucfirst($task->status) }}</strong>
                                <p>{{ $task->project?->name ?? 'Proyek' }} &middot; {{ optional($task->updated_at)->diffForHumans() ?? '-' }}</p>
                            </div>
                        </div>
                    @endforeach

                    @foreach ($latestLeaves as $leave)
                        <div class="activity-item">
                            <span class="activity-icon violet"><i class="fas fa-plane-departure"></i></span>
                            <div class="activity-content">
                                <strong>Pengajuan cuti {{ $leave->leave_type ?? 'cuti' }}</strong>
                                <p>{{ optional($leave->start_of_leave)->format('d M Y') ?? '-' }} s/d {{ optional($leave->end_of_leave)->format('d M Y') ?? '-' }} &middot; {{ optional($leave->created_at)->diffForHumans() ?? '-' }}</p>
                            </div>
                        </div>
                    @endforeach

                    @foreach ($latestPresences as $presence)
                        <div class="activity-item">
                            <span class="activity-icon green"><i class="fas fa-user-check"></i></span>
                            <div class="activity-content">
                                <strong>Absensi tercatat</strong>
                                <p>{{ optional($presence->date)->format('d M Y') ?? '-' }} &middot; {{ optional($presence->updated_at)->diffForHumans() ?? '-' }}</p>
                            </div>
                        </div>
                    @endforeach

                    @if ($latestPayslip)
                        <div class="activity-item">
                            <span class="activity-icon green"><i class="fas fa-check"></i></span>
                            <div class="activity-content">
                                <strong>Slip gaji periode {{ optional($latestPayslip->salary_date)->translatedFormat('F Y') ?? $monthLabel }}</strong>
                                <p>Net: Rp {{ number_format((float) ($latestPayslip->salary_amount ?? 0), 0, ',', '.') }} &middot; {{ optional($latestPayslip->updated_at)->diffForHumans() ?? '-' }}</p>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </section>
    </div>
@endsection
