<div class="modal fade" id="notificationModal" tabindex="-1" role="dialog" aria-labelledby="notificationModalLabel"
    aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="notificationModalLabel">Notifikasi Penting</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<div class="navbar-bg"></div>
@php
    $authUser = auth()->user();
    $authDisplayName = trim((string) ($authUser->name ?? ''));
    if ($authDisplayName === '') {
        $authDisplayName = 'User';
    }
    $authRole = strtolower((string) ($authUser->role ?? ''));
    $isDirector = $authUser && in_array($authRole, ['direktur', 'director'], true);
    $isHrd = $authUser && $authRole === 'hrd';
    $isPm = $authUser && (
        in_array($authRole, ['pm', 'project manager'], true) ||
        \App\Models\ProjectTeam::where('id_user', $authUser->id)
            ->where('is_project_manager', true)
            ->exists()
    );
    $isEmployee = $authUser && $authRole === 'karyawan' && !$isPm;
    $hasNotificationAccess = $authUser && ($isDirector || $isHrd || $isPm || $isEmployee);
    $notifications = collect();
    $notificationLimit = 8;
    $notificationActionTypes = [
        'RULE_VERSION_SUBMIT',
        'RULE_VERSION_APPROVE',
        'RULE_VERSION_REJECT',
        'TAX_SUBMIT',
        'TAX_APPROVE',
        'TAX_REJECT',
        'PAYROLL_RATE_SUBMIT',
        'PAYROLL_RATE_APPROVE',
        'PAYROLL_RATE_REJECT',
        'LEAVE_SUBMIT',
        'LEAVE_PM_APPROVE',
        'LEAVE_PM_REJECT',
        'LEAVE_HRD_APPROVE',
        'LEAVE_HRD_REJECT',
        'LEAVE_DIRECTOR_APPROVE',
        'LEAVE_DIRECTOR_REJECT',
    ];

    if ($isPm) {
        $notificationActionTypes = array_merge($notificationActionTypes, [
            'TASK_STATUS_REVIEW',
            'TASK_OVERDUE',
        ]);
    }

    $roleMatchesApprover = function (string $role, ?string $approverRole): bool {
        return match ($approverRole) {
            'pm' => false,
            'hrd' => $role === 'hrd',
            'director' => in_array($role, ['direktur', 'director'], true),
            default => false,
        };
    };

    $approverRouteByRole = function (string $role): string {
        return match ($role) {
            'pm', 'project manager' => route('leave-histories-pm'),
            'hrd' => route('leave-approval-hrd'),
            'direktur', 'director' => route('leave-approval-director'),
            default => '#',
        };
    };

    $requesterRouteByRole = function (string $role): string {
        return match ($role) {
            'karyawan' => route('leave-histories'),
            'pm', 'project manager' => route('leave-histories-pm'),
            'hrd' => route('leave-histories-hrd'),
            'direktur', 'director' => route('leave-list-director'),
            default => '#',
        };
    };

    $resolveApproverLabel = function (?string $approverRole): string {
        return match ($approverRole) {
            'pm' => 'Project Manager',
            'hrd' => 'HRD',
            'director' => 'Direktur',
            default => 'Approver',
        };
    };

    if ($hasNotificationAccess) {
        $cacheKey = sprintf('navbar:notifications:%s:%s:v4', (string) $authUser->id, $authRole);

        $notifications = \Illuminate\Support\Facades\Cache::remember($cacheKey, now()->addSeconds(30), function () use (
            $authUser,
            $authRole,
            $isDirector,
            $isHrd,
            $isPm,
            $notificationActionTypes,
            $roleMatchesApprover,
            $notificationLimit,
        ) {
            $candidates = \App\Models\Rules\RuleAuditLog::query()->with([
                'user:id,name,role',
                'ruleVersion.rule:id,name',
            ]);

            return $candidates
                ->whereIn('action_type', $notificationActionTypes)
                ->orderByDesc('action_date')
                ->orderByDesc('audit_log_id')
                ->limit(max($notificationLimit * 8, 64))
                ->get()
                ->filter(function ($notification) use (
                    $authUser,
                    $authRole,
                    $isDirector,
                    $isHrd,
                    $isPm,
                    $roleMatchesApprover,
                ) {
                    $actionType = (string) $notification->action_type;
                    $actorRole = strtolower((string) data_get($notification, 'user.role', ''));
                    $afterJson = is_array($notification->after_json) ? $notification->after_json : [];
                    $leavePayload = is_array(data_get($afterJson, 'leave')) ? data_get($afterJson, 'leave') : [];
                    $recipientIds = collect(data_get($leavePayload, 'recipient_user_ids', []))
                        ->map(fn($id) => (string) $id)
                        ->filter()
                        ->values()
                        ->all();

                    if (in_array((string) $authUser->id, $recipientIds, true)) {
                        return true;
                    }

                    if (
                        $isDirector &&
                        in_array($actionType, ['RULE_VERSION_SUBMIT', 'TAX_SUBMIT', 'PAYROLL_RATE_SUBMIT'], true)
                    ) {
                        return $actorRole === 'hrd';
                    }

                    if (
                        $isHrd &&
                        in_array(
                            $actionType,
                            [
                                'RULE_VERSION_APPROVE',
                                'RULE_VERSION_REJECT',
                                'TAX_APPROVE',
                                'TAX_REJECT',
                                'PAYROLL_RATE_APPROVE',
                                'PAYROLL_RATE_REJECT',
                            ],
                            true,
                        )
                    ) {
                        return in_array($actorRole, ['direktur', 'director'], true);
                    }

                    if (str_starts_with($actionType, 'LEAVE_')) {
                        $nextApproverRole = data_get($leavePayload, 'next_approver_role');
                        return $roleMatchesApprover($authRole, is_string($nextApproverRole) ? $nextApproverRole : null);
                    }

                    if (in_array($actionType, ['TASK_STATUS_REVIEW', 'TASK_OVERDUE'], true)) {
                        if (! $isPm) {
                            return false;
                        }
                        $taskPayload = is_array(data_get($afterJson, 'task')) ? data_get($afterJson, 'task') : [];
                        $recipientIds = collect(data_get($taskPayload, 'recipient_user_ids', []))
                            ->map(fn ($id) => (string) $id)
                            ->filter()
                            ->values()
                            ->all();

                        return in_array((string) $authUser->id, $recipientIds, true);
                    }

                    return false;
                })
                ->take($notificationLimit)
                ->values();
        });
    }

    $notifCount = $notifications->count();
    $emptyNotificationMessage = match (true) {
        $isDirector => 'Belum ada pengajuan approval baru dari HRD.',
        $isHrd => 'Belum ada notifikasi approval atau cuti.',
        $isPm => 'Belum ada notifikasi cuti atau task.',
        $isEmployee => 'Belum ada notifikasi update pengajuan cuti.',
        default => 'Belum ada notifikasi.',
    };

    $notificationFooterLink = '#';
    $notificationFooterLabel = 'Notifikasi';
    if ($isDirector) {
        $notificationFooterLink = route('leave-approval-director');
        $notificationFooterLabel = 'Lihat Antrian Approval';
    } elseif ($isHrd) {
        $notificationFooterLink = route('leave-approval-hrd');
        $notificationFooterLabel = 'Lihat Approval HRD';
    } elseif ($isPm) {
        $notificationFooterLink = route('projects-pm');
        $notificationFooterLabel = 'Lihat Proyek & Task';
    } elseif ($isEmployee) {
        $notificationFooterLink = route('leave-histories');
        $notificationFooterLabel = 'Lihat Riwayat Cuti';
    }
@endphp
<nav class="navbar navbar-expand-lg main-navbar">
    <form class="form-inline mr-auto">
        <ul class="navbar-nav mr-3">
            <li><a href="#" data-toggle="sidebar" class="nav-link nav-link-lg"><i class="fas fa-bars"></i></a>
            </li>
            <li><a href="#" data-toggle="search" class="nav-link nav-link-lg d-sm-none"><i
                        class="fas fa-search"></i></a></li>
        </ul>

    </form>
    <ul class="navbar-nav navbar-right">
        <li class="nav-item d-flex align-items-center mr-3">
            <span id="realtime-clock" style="font-weight: bold; font-size: 16px; color: white;"></span>
        </li>

        <li class="dropdown dropdown-list-toggle">
            <a href="#" data-toggle="dropdown"
                class="nav-link notification-toggle nav-link-lg {{ $notifCount > 0 ? 'beep' : '' }}">
                <i class="fas fa-bell"></i>
            </a>
            <div class="dropdown-menu dropdown-list dropdown-menu-right">
                <div class="dropdown-header">Notifikasi
                    <div class="float-right text-muted" style="font-size: 12px;">{{ $notifCount }} terbaru</div>
                </div>
                <div class="dropdown-list-content dropdown-list-icons">
                    @if (!$hasNotificationAccess)
                        <a href="#" class="dropdown-item dropdown-item-unread">
                            <div class="dropdown-item-desc">Notifikasi belum tersedia untuk role ini.</div>
                        </a>
                    @elseif ($notifications->isEmpty())
                        <a href="#" class="dropdown-item dropdown-item-unread">
                            <div class="dropdown-item-desc">
                                {{ $emptyNotificationMessage }}
                            </div>
                        </a>
                    @else
                        @foreach ($notifications as $notification)
                            @php
                                $actionType = (string) $notification->action_type;
                                $actionDate = $notification->action_date ?? $notification->created_at;
                                $timeLabel = $actionDate ? $actionDate->diffForHumans() : '-';
                                $link = '#';
                                $title = 'Notifikasi';
                                $description = (string) ($notification->notes ?? '');
                                $afterJson = is_array($notification->after_json) ? $notification->after_json : [];
                                $leavePayload = is_array(data_get($afterJson, 'leave'))
                                    ? data_get($afterJson, 'leave')
                                    : [];

                                if ($actionType === 'RULE_VERSION_SUBMIT') {
                                    $ruleName = (string) data_get(
                                        $notification,
                                        'ruleVersion.rule.name',
                                        'Rule payroll',
                                    );
                                    $version = (string) data_get($notification, 'ruleVersion.version', '');
                                    $title = 'Pengajuan approval rule';
                                    $description =
                                        $version !== ''
                                            ? "HRD mengajukan {$ruleName} versi {$version} untuk approval."
                                            : "HRD mengajukan {$ruleName} untuk approval.";

                                    if ($notification->rule_version_id) {
                                        $link = route('rule-approval-detail-director', $notification->rule_version_id);
                                    } else {
                                        $link = route('rule-approval-director');
                                    }
                                } elseif ($actionType === 'TAX_SUBMIT') {
                                    $taxCode = (string) data_get($notification->after_json, 'tax.tax_code', 'pajak');
                                    $taxId = data_get($notification->after_json, 'tax.tax_id');
                                    $title = 'Pengajuan approval pajak';
                                    $description = "HRD mengajukan {$taxCode} untuk approval direktur.";

                                    $link = $taxId ? route('director-tax-detail', $taxId) : route('director-tax');
                                } elseif ($actionType === 'PAYROLL_RATE_SUBMIT') {
                                    $rateName = (string) data_get(
                                        $notification->after_json,
                                        'rate_setting.rate_name',
                                        'tarif',
                                    );
                                    $rateId = data_get($notification->after_json, 'rate_setting.rate_setting_id');
                                    $title = 'Pengajuan approval tarif';
                                    $description = "HRD mengajukan {$rateName} untuk approval direktur.";
                                    $link = $rateId
                                        ? route('director-rate-settings.detail', $rateId)
                                        : route('director-rate-settings');
                                } elseif ($actionType === 'RULE_VERSION_APPROVE') {
                                    $ruleName = (string) data_get(
                                        $notification,
                                        'ruleVersion.rule.name',
                                        'Rule payroll',
                                    );
                                    $version = (string) data_get($notification, 'ruleVersion.version', '');
                                    $title = 'Rule disetujui Direktur';
                                    $description =
                                        $version !== ''
                                            ? "{$ruleName} versi {$version} telah di-approve oleh Direktur."
                                            : "{$ruleName} telah di-approve oleh Direktur.";
                                    $link = $notification->rule_version_id
                                        ? route('hrd.rules.show', $notification->rule_version_id)
                                        : route('hrd.rules');
                                } elseif ($actionType === 'RULE_VERSION_REJECT') {
                                    $ruleName = (string) data_get(
                                        $notification,
                                        'ruleVersion.rule.name',
                                        'Rule payroll',
                                    );
                                    $version = (string) data_get($notification, 'ruleVersion.version', '');
                                    $notes = (string) ($notification->notes ?? '');
                                    $title = 'Rule ditolak Direktur';
                                    $description =
                                        $version !== ''
                                            ? "{$ruleName} versi {$version} ditolak oleh Direktur."
                                            : "{$ruleName} ditolak oleh Direktur.";
                                    if ($notes !== '') {
                                        $description .= " Catatan: {$notes}";
                                    }
                                    $link = $notification->rule_version_id
                                        ? route('hrd.rules.show', $notification->rule_version_id)
                                        : route('hrd.rules');
                                } elseif ($actionType === 'TAX_APPROVE' || $actionType === 'TAX_REJECT') {
                                    $taxCode = (string) data_get($notification->after_json, 'tax.tax_code', 'pajak');
                                    $taxId = data_get($notification->after_json, 'tax.tax_id');
                                    $isApprove = $actionType === 'TAX_APPROVE';
                                    $title = $isApprove ? 'Pajak disetujui Direktur' : 'Pajak ditolak Direktur';
                                    $description = $isApprove
                                        ? "{$taxCode} telah di-approve oleh Direktur."
                                        : "{$taxCode} ditolak oleh Direktur.";
                                    $link = $taxId ? route('hrd.tax.detail', $taxId) : route('hrd.tax');
                                } elseif (
                                    $actionType === 'PAYROLL_RATE_APPROVE' ||
                                    $actionType === 'PAYROLL_RATE_REJECT'
                                ) {
                                    $rateName = (string) data_get(
                                        $notification->after_json,
                                        'rate_setting.rate_name',
                                        'tarif',
                                    );
                                    $rateId = data_get($notification->after_json, 'rate_setting.rate_setting_id');
                                    $isApprove = $actionType === 'PAYROLL_RATE_APPROVE';
                                    $title = $isApprove ? 'Tarif disetujui Direktur' : 'Tarif ditolak Direktur';
                                    $description = $isApprove
                                        ? "{$rateName} telah di-approve oleh Direktur."
                                        : "{$rateName} ditolak oleh Direktur.";
                                    $link = $rateId
                                        ? route('hrd.rate-settings.detail', $rateId)
                                        : route('hrd.rate-settings');
                                } elseif ($actionType === 'TASK_STATUS_REVIEW') {
                                    $taskPayload = is_array(data_get($afterJson, 'task')) ? data_get($afterJson, 'task') : [];
                                    $taskName = (string) data_get($taskPayload, 'task_name', 'task');
                                    $projectName = (string) data_get($taskPayload, 'project_name', 'proyek');
                                    $actorName = (string) data_get($taskPayload, 'actor_name', 'karyawan');
                                    $employeeName = (string) data_get($taskPayload, 'employee_name', '');
                                    $projectId = (string) data_get($taskPayload, 'id_project', '');
                                    $title = 'Task menunggu review';
                                    $assigneeLabel = $employeeName !== '' && $employeeName !== 'Belum ditugaskan'
                                        ? " ({$employeeName})"
                                        : '';
                                    $description = "{$actorName} memindahkan \"{$taskName}\"{$assigneeLabel} ke In Review pada proyek {$projectName}.";
                                    $link = $projectId !== '' ? route('tasks-pm', $projectId) : route('projects-pm');
                                } elseif ($actionType === 'TASK_OVERDUE') {
                                    $taskPayload = is_array(data_get($afterJson, 'task')) ? data_get($afterJson, 'task') : [];
                                    $taskName = (string) data_get($taskPayload, 'task_name', 'task');
                                    $projectName = (string) data_get($taskPayload, 'project_name', 'proyek');
                                    $deadline = (string) data_get($taskPayload, 'deadline', '-');
                                    $daysOverdue = (int) data_get($taskPayload, 'days_overdue', 1);
                                    $employeeName = (string) data_get($taskPayload, 'employee_name', '');
                                    $projectId = (string) data_get($taskPayload, 'id_project', '');
                                    $title = 'Task terlambat';
                                    $lateLabel = $daysOverdue > 1 ? "{$daysOverdue} hari" : '1 hari';
                                    $description = "\"{$taskName}\" pada {$projectName} melewati deadline ({$deadline}) — terlambat {$lateLabel}.";
                                    if ($employeeName !== '' && $employeeName !== 'Belum ditugaskan') {
                                        $description .= " Penanggung jawab: {$employeeName}.";
                                    }
                                    $link = $projectId !== '' ? route('tasks-pm', $projectId) : route('projects-pm');
                                } elseif (str_starts_with($actionType, 'LEAVE_')) {
                                    $leaveType = (string) data_get($leavePayload, 'leave_type', 'cuti');
                                    $employeeName = (string) data_get($leavePayload, 'employee_name', 'pegawai');
                                    $employeeUserId = (string) data_get($leavePayload, 'employee_user_id', '');
                                    $decisionStage = (string) data_get($leavePayload, 'decision_stage', '');
                                    $decision = (string) data_get($leavePayload, 'decision', '');
                                    $nextApproverRole = data_get($leavePayload, 'next_approver_role');
                                    $nextApproverRole = is_string($nextApproverRole) ? $nextApproverRole : null;
                                    $isRequester = $employeeUserId !== '' && $employeeUserId === (string) $authUser->id;
                                    $stageLabel = $resolveApproverLabel($decisionStage !== '' ? $decisionStage : null);
                                    $nextApproverLabel = $resolveApproverLabel($nextApproverRole);

                                    if ($actionType === 'LEAVE_SUBMIT') {
                                        $title = 'Pengajuan cuti baru';
                                        $description = "{$employeeName} mengajukan {$leaveType} dan menunggu persetujuan {$nextApproverLabel}.";
                                        $link = $approverRouteByRole($authRole);
                                    } elseif ($isRequester) {
                                        $decisionLabel = $decision === 'approved' ? 'disetujui' : 'ditolak';
                                        $title = "Pengajuan cuti {$decisionLabel}";
                                        $description = "Pengajuan {$leaveType} Anda {$decisionLabel} oleh {$stageLabel}.";
                                        $link = $requesterRouteByRole($authRole);
                                    } elseif ($nextApproverRole && $roleMatchesApprover($authRole, $nextApproverRole)) {
                                        $decisionLabel = $decision === 'approved' ? 'disetujui' : 'ditolak';
                                        $title = 'Menunggu persetujuan Anda';
                                        $description = "Pengajuan {$leaveType} dari {$employeeName} sudah {$decisionLabel} oleh {$stageLabel}.";
                                        $link = $approverRouteByRole($authRole);
                                    } else {
                                        $title = 'Update pengajuan cuti';
                                        $description = "Status pengajuan {$leaveType} dari {$employeeName} diperbarui.";
                                        $link = $requesterRouteByRole($authRole);
                                    }
                                }
                            @endphp
                            <a href="{{ $link }}" class="dropdown-item dropdown-item-unread">
                                <div class="dropdown-item-icon bg-info text-white">
                                    <i class="fas fa-bell"></i>
                                </div>
                                <div class="dropdown-item-desc">
                                    <strong>{{ $title }}</strong><br>
                                    {{ $description }}
                                    <div class="time text-primary">{{ $timeLabel }}</div>
                                </div>
                            </a>
                        @endforeach
                    @endif
                </div>
                <div class="dropdown-footer text-center">
                    <a href="{{ $notificationFooterLink }}">{{ $notificationFooterLabel }} <i
                            class="fas fa-chevron-right"></i></a>
                </div>
            </div>
        </li>
        <li class="dropdown"><a href="#" data-toggle="dropdown"
                class="nav-link dropdown-toggle nav-link-lg nav-link-user">
                <img alt="image" src="{{ asset('images/avatar-1.png') }}" class="rounded-circle mr-1">
                <div class="d-sm-none d-lg-inline-block">Hi, {{ Auth::user()?->name ?? 'User' }}</div>
            </a>
            <div class="dropdown-menu dropdown-menu-right">
                <div class="dropdown-title">Logged in
                    {{ \Carbon\Carbon::parse(session('login_time', now()))->diffForHumans() }}</div>
                <div class="dropdown-divider"></div>
                @auth
                    @php
                        $u = auth()->user();
                        $roleLower = strtolower((string) ($u->role ?? ''));
                        $canPmPortal =
                            $u &&
                            (in_array($roleLower, ['pm', 'project manager'], true) ||
                                \App\Models\ProjectTeam::where('id_user', $u->id)
                                    ->where('is_project_manager', true)
                                    ->exists());
                        $onPmArea = request()->is('pm') || request()->is('pm/*');
                    @endphp
                    @if ($canPmPortal && !$onPmArea)
                        <a href="{{ route('dashboard-PM') }}" class="dropdown-item has-icon">
                            <i class="fas fa-user-tie"></i> Portal Project Manager
                        </a>
                        <div class="dropdown-divider"></div>
                    @elseif ($onPmArea)
                        <a href="{{ route('dashboard-employee') }}" class="dropdown-item has-icon">
                            <i class="fas fa-users"></i> Portal Karyawan
                        </a>
                        <div class="dropdown-divider"></div>
                    @endif
                @endauth
                <a href="#" class="dropdown-item has-icon text-danger"
                    onclick="event.preventDefault(); window.logoutViaNavbar ? window.logoutViaNavbar() : (localStorage.removeItem('auth_token'), document.getElementById('logout-form').submit()); return false;">

                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
                <form id="logout-form" action="/logout" method="POST" style="display: none;">
                    @csrf
                </form>
            </div>
        </li>
    </ul>
</nav>
