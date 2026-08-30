@extends('layouts.app-pm')

@section('title', 'Dashboard PM')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/dashboard-PM.css') }}">
@endpush

@section('main')
    @php
        $stats = data_get($dashboardData, 'stats', []);
        $latestReviewTasks = data_get($dashboardData, 'latest.review_tasks', collect());
        $latestPendingLeaves = data_get($dashboardData, 'latest.pending_leaves', collect());
        $latestPendingOvertimes = data_get($dashboardData, 'latest.pending_overtimes', collect());
        $monthLabel = data_get($dashboardData, 'meta.month_label', now()->translatedFormat('F Y'));
        $generatedAt = data_get($dashboardData, 'meta.generated_at', now()->format('d M Y H:i'));
        $attentionCount = (int) data_get($stats, 'attention_count', 0);
        $hasActivities = $latestReviewTasks->isNotEmpty() || $latestPendingLeaves->isNotEmpty() || $latestPendingOvertimes->isNotEmpty();
    @endphp

    <div class="main-content pm-dashboard">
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
                <h3>Selamat Datang PM, {{ auth()->user()->name }} 👋</h3>
                <p>Semoga hari Anda produktif. Berikut ringkasan aktivitas dan pekerjaan Anda saat ini.</p>
            </div>

            @if ($attentionCount > 0)
                <div class="dashboard-alert">
                    <i class="fas fa-exclamation-triangle"></i>
                    <div>
                        <strong>Ada {{ number_format($attentionCount) }} item yang memerlukan tindakan Anda</strong>
                        <div class="alert-sub">
                            @if ((int) data_get($stats, 'tasks_review', 0) > 0)
                                Task review: {{ number_format((int) data_get($stats, 'tasks_review', 0)) }}
                            @endif
                            @if ((int) data_get($stats, 'pending_approvals', 0) > 0)
                                &middot; Persetujuan: {{ number_format((int) data_get($stats, 'pending_approvals', 0)) }}
                            @endif
                            @if ((int) data_get($stats, 'tasks_overdue', 0) > 0)
                                &middot; Task terlambat: {{ number_format((int) data_get($stats, 'tasks_overdue', 0)) }}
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
                            <span class="stat-badge green">PM</span>
                        </div>
                        <div class="stat-value">{{ number_format((int) data_get($stats, 'projects_total', 0)) }}</div>
                        <div class="stat-label">Proyek Dikelola</div>
                        <a href="{{ route('projects-pm') }}" class="stat-link"><i class="fas fa-arrow-right"></i> Lihat Proyek</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon emerald"><i class="fas fa-users"></i></span>
                            <span class="stat-badge blue">Tim</span>
                        </div>
                        <div class="stat-value">{{ number_format((int) data_get($stats, 'team_members', 0)) }}</div>
                        <div class="stat-label">Anggota Tim</div>
                        <div class="stat-sub">Total anggota di proyek yang Anda kelola</div>
                        <a href="{{ route('projects-pm') }}" class="stat-link"><i class="fas fa-arrow-right"></i> Kelola Tim</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon violet"><i class="fas fa-tasks"></i></span>
                            <span class="stat-badge violet">{{ $monthLabel }}</span>
                        </div>
                        <div class="stat-value">{{ number_format((int) data_get($stats, 'tasks_total', 0)) }}</div>
                        <div class="stat-label">Total Task Proyek</div>
                        <div class="stat-sub">
                            Todo: {{ number_format((int) data_get($stats, 'tasks_todo', 0)) }}
                            &middot; Progress: {{ number_format((int) data_get($stats, 'tasks_progress', 0)) }}
                            &middot; Done: {{ number_format((int) data_get($stats, 'tasks_done', 0)) }}
                        </div>
                        <a href="{{ route('projects-pm') }}" class="stat-link"><i class="fas fa-arrow-right"></i> Board Task</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon orange"><i class="fas fa-clipboard-check"></i></span>
                            <span class="stat-badge orange">Review</span>
                        </div>
                        <div class="stat-value">{{ number_format((int) data_get($stats, 'tasks_review', 0)) }}</div>
                        <div class="stat-label">Task Menunggu Validasi</div>
                        <div class="stat-sub">Task yang perlu disetujui menjadi selesai</div>
                        <a href="{{ route('projects-pm') }}" class="stat-link"><i class="fas fa-arrow-right"></i> Validasi Task</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon teal"><i class="fas fa-exclamation-triangle"></i></span>
                            <span class="stat-badge orange">Terlambat</span>
                        </div>
                        <div class="stat-value">{{ number_format((int) data_get($stats, 'tasks_overdue', 0)) }}</div>
                        <div class="stat-label">Task Terlambat</div>
                        <div class="stat-sub">Task tim melewati deadline</div>
                        <a href="{{ route('projects-pm') }}" class="stat-link"><i class="fas fa-arrow-right"></i> Lihat Task</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon blue"><i class="fas fa-stamp"></i></span>
                            <span class="stat-badge orange">Perlu Tindakan</span>
                        </div>
                        <div class="stat-value">{{ number_format((int) data_get($stats, 'pending_approvals', 0)) }}</div>
                        <div class="stat-label">Persetujuan Menunggu</div>
                        <div class="stat-sub">
                            Cuti: {{ number_format((int) data_get($stats, 'leave_pending_approval', 0)) }}
                            &middot; Lembur: {{ number_format((int) data_get($stats, 'overtime_pending_approval', 0)) }}
                        </div>
                        <a href="{{ route('leave-approval-pm') }}" class="stat-link"><i class="fas fa-arrow-right"></i> Lihat Persetujuan</a>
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
                                <p>Data aktivitas akan muncul setelah ada task review atau pengajuan cuti/lembur dari tim.</p>
                            </div>
                        </div>
                    @endif

                    @foreach ($latestReviewTasks as $task)
                        <div class="activity-item">
                            <span class="activity-icon orange"><i class="fas fa-clipboard-check"></i></span>
                            <div class="activity-content">
                                <strong>Task "{{ $task->name }}" menunggu validasi</strong>
                                <p>{{ $task->employee?->user?->name ?? 'Karyawan' }} &middot; {{ $task->project?->name ?? 'Proyek' }} &middot; {{ optional($task->updated_at)->diffForHumans() ?? '-' }}</p>
                            </div>
                        </div>
                    @endforeach

                    @foreach ($latestPendingLeaves as $leave)
                        <div class="activity-item">
                            <span class="activity-icon violet"><i class="fas fa-plane-departure"></i></span>
                            <div class="activity-content">
                                <strong>Pengajuan cuti dari {{ $leave->user?->name ?? 'karyawan' }}</strong>
                                <p>{{ optional($leave->start_of_leave)->format('d M Y') ?? '-' }} s/d {{ optional($leave->end_of_leave)->format('d M Y') ?? '-' }} &middot; {{ optional($leave->created_at)->diffForHumans() ?? '-' }}</p>
                            </div>
                        </div>
                    @endforeach

                    @foreach ($latestPendingOvertimes as $overtime)
                        <div class="activity-item">
                            <span class="activity-icon teal"><i class="fas fa-clock"></i></span>
                            <div class="activity-content">
                                <strong>Pengajuan lembur dari {{ $overtime->user?->name ?? 'karyawan' }}</strong>
                                <p>{{ optional($overtime->date)->format('d M Y') ?? '-' }} &middot; {{ optional($overtime->created_at)->diffForHumans() ?? '-' }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    </div>
@endsection
