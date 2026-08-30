<?php

namespace App\Services;

use App\Models\ProjectTeam;
use App\Models\Rules\RuleAuditLog;
use App\Models\User;
use Illuminate\Support\Collection;

class NavbarNotificationService
{
    /** @var list<string> */
    private const TASK_ACTION_TYPES = [
        'TASK_STATUS_REVIEW',
        'TASK_OVERDUE',
    ];

    public function userCanReceiveTaskToasts(User $user): bool
    {
        $role = strtolower((string) ($user->role ?? ''));

        if (in_array($role, ['pm', 'project manager'], true)) {
            return true;
        }

        return ProjectTeam::query()
            ->where('id_user', $user->id)
            ->where('is_project_manager', true)
            ->exists();
    }

    /**
     * Notifikasi task (In Review & terlambat) untuk PM penerima.
     *
     * @return list<array<string, mixed>>
     */
    public function getTaskToastsForUser(User $user, int $limit = 10): array
    {
        return $this->queryTaskLogsForUser($user, $limit)
            ->map(fn (RuleAuditLog $log) => $this->formatTaskToast($log, $user))
            ->values()
            ->all();
    }

    private function queryTaskLogsForUser(User $user, int $limit): Collection
    {
        $userId = (string) $user->id;

        return RuleAuditLog::query()
            ->whereIn('action_type', self::TASK_ACTION_TYPES)
            ->orderByDesc('action_date')
            ->orderByDesc('audit_log_id')
            ->limit(max($limit * 8, 32))
            ->get()
            ->filter(function (RuleAuditLog $log) use ($userId) {
                $afterJson = is_array($log->after_json) ? $log->after_json : [];
                $taskPayload = is_array(data_get($afterJson, 'task')) ? data_get($afterJson, 'task') : [];
                $recipientIds = collect(data_get($taskPayload, 'recipient_user_ids', []))
                    ->map(fn ($id) => (string) $id)
                    ->filter()
                    ->values()
                    ->all();

                return in_array($userId, $recipientIds, true);
            })
            ->take($limit)
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatTaskToast(RuleAuditLog $notification, User $user): array
    {
        $actionType = (string) $notification->action_type;
        $afterJson = is_array($notification->after_json) ? $notification->after_json : [];
        $taskPayload = is_array(data_get($afterJson, 'task')) ? data_get($afterJson, 'task') : [];
        $actionDate = $notification->action_date ?? $notification->created_at;

        $title = 'Notifikasi task';
        $message = (string) ($notification->notes ?? '');
        $variant = 'info';
        $projectId = (string) data_get($taskPayload, 'id_project', '');
        $link = $this->taskBoardLinkForUser($user, $projectId);

        if ($actionType === 'TASK_STATUS_REVIEW') {
            $taskName = (string) data_get($taskPayload, 'task_name', 'task');
            $projectName = (string) data_get($taskPayload, 'project_name', 'proyek');
            $actorName = (string) data_get($taskPayload, 'actor_name', 'karyawan');
            $employeeName = (string) data_get($taskPayload, 'employee_name', '');
            $title = 'Task menunggu review';
            $assigneeLabel = $employeeName !== '' && $employeeName !== 'Belum ditugaskan'
                ? " ({$employeeName})"
                : '';
            $message = "{$actorName} memindahkan \"{$taskName}\"{$assigneeLabel} ke In Review pada proyek {$projectName}.";
            $variant = 'info';
        } elseif ($actionType === 'TASK_OVERDUE') {
            $taskName = (string) data_get($taskPayload, 'task_name', 'task');
            $projectName = (string) data_get($taskPayload, 'project_name', 'proyek');
            $deadline = (string) data_get($taskPayload, 'deadline', '-');
            $daysOverdue = (int) data_get($taskPayload, 'days_overdue', 1);
            $employeeName = (string) data_get($taskPayload, 'employee_name', '');
            $title = 'Task terlambat';
            $lateLabel = $daysOverdue > 1 ? "{$daysOverdue} hari" : '1 hari';
            $message = "\"{$taskName}\" pada {$projectName} melewati deadline ({$deadline}) — terlambat {$lateLabel}.";
            if ($employeeName !== '' && $employeeName !== 'Belum ditugaskan') {
                $message .= " Penanggung jawab: {$employeeName}.";
            }
            $variant = 'warning';
        }

        return [
            'id' => (int) $notification->audit_log_id,
            'action_type' => $actionType,
            'title' => $title,
            'message' => $message,
            'link' => $link,
            'variant' => $variant,
            'time_label' => $actionDate ? $actionDate->diffForHumans() : null,
            'action_date' => $actionDate?->toIso8601String(),
        ];
    }

    private function taskBoardLinkForUser(User $user, string $projectId): string
    {
        if ($projectId === '') {
            $role = strtolower((string) ($user->role ?? ''));

            return in_array($role, ['pm', 'project manager'], true)
                ? route('projects-pm')
                : route('projects-employee');
        }

        $role = strtolower((string) ($user->role ?? ''));

        if (in_array($role, ['pm', 'project manager'], true)) {
            return route('tasks-pm', $projectId);
        }

        if ($role === 'karyawan') {
            return route('tasks-employee', $projectId);
        }

        return route('tasks-pm', $projectId);
    }
}
