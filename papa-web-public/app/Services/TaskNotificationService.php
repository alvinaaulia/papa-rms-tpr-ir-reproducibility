<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectTeam;
use App\Models\Rules\RuleAuditLog;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class TaskNotificationService
{
    /**
     * @return array<int, string>
     */
    public function projectManagerUserIds(string $projectId): array
    {
        $ids = ProjectTeam::query()
            ->where('id_project', $projectId)
            ->where('is_project_manager', true)
            ->pluck('id_user')
            ->map(fn ($id) => (string) $id)
            ->all();

        if (Schema::hasColumn('projects', 'id_project_manager')) {
            $legacyPmId = Project::query()
                ->where('id_project', $projectId)
                ->value('id_project_manager');

            if ($legacyPmId) {
                $ids[] = (string) $legacyPmId;
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    public function logMovedToReview(Request $request, Task $task, User $actor, string $previousStatus): void
    {
        $recipientIds = $this->projectManagerUserIds((string) $task->id_project);
        if ($recipientIds === []) {
            return;
        }

        $task->loadMissing(['employee.user:id,name', 'project:id_project,name']);

        AuditLogger::log(
            $request,
            'TASK_STATUS_REVIEW',
            null,
            ['status' => $previousStatus],
            [
                'task' => $this->buildPayload($task, $recipientIds, [
                    'previous_status' => $previousStatus,
                    'new_status' => 'review',
                    'actor_user_id' => (string) $actor->id,
                    'actor_name' => (string) ($actor->name ?? ''),
                ]),
            ],
            sprintf(
                'Task "%s" dipindahkan ke In Review oleh %s',
                (string) $task->name,
                (string) ($actor->name ?? 'karyawan')
            )
        );
    }

    public function logOverdue(Request $request, Task $task, int $daysOverdue): void
    {
        if ($this->hasOverdueNotificationToday((string) $task->id_task)) {
            return;
        }

        $recipientIds = $this->projectManagerUserIds((string) $task->id_project);
        if ($recipientIds === []) {
            return;
        }

        $task->loadMissing(['employee.user:id,name', 'project:id_project,name']);

        AuditLogger::log(
            $request,
            'TASK_OVERDUE',
            null,
            null,
            [
                'task' => $this->buildPayload($task, $recipientIds, [
                    'days_overdue' => max(1, $daysOverdue),
                ]),
            ],
            sprintf(
                'Task "%s" melewati deadline (%d hari terlambat)',
                (string) $task->name,
                max(1, $daysOverdue)
            )
        );
    }

    public function hasOverdueNotificationToday(string $taskId): bool
    {
        return RuleAuditLog::query()
            ->where('action_type', 'TASK_OVERDUE')
            ->whereDate('action_date', today())
            ->where('after_json->task->id_task', $taskId)
            ->exists();
    }

    /**
     * Hapus notifikasi review yang stale ketika task digeser mundur dari review.
     */
    public function clearReviewNotification(string $taskId): void
    {
        RuleAuditLog::query()
            ->where('action_type', 'TASK_STATUS_REVIEW')
            ->where('after_json->task->id_task', $taskId)
            ->delete();
    }

    /**
     * @param array<int, string> $recipientIds
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    protected function buildPayload(Task $task, array $recipientIds, array $extra = []): array
    {
        $employee = $task->employee;
        $employeeUser = $employee?->user;

        return array_merge([
            'id_task' => (string) $task->id_task,
            'id_project' => (string) $task->id_project,
            'project_name' => (string) ($task->project?->name ?? ''),
            'task_name' => (string) $task->name,
            'status' => (string) $task->status,
            'deadline' => $task->deadline?->format('Y-m-d'),
            'employee_user_id' => $employee?->id_user ? (string) $employee->id_user : null,
            'employee_name' => (string) ($employee?->name ?? $employeeUser?->name ?? 'Belum ditugaskan'),
            'recipient_user_ids' => $recipientIds,
        ], $extra);
    }
}
