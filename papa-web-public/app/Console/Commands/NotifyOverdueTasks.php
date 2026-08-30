<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Services\TaskNotificationService;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

class NotifyOverdueTasks extends Command
{
    protected $signature = 'tasks:notify-overdue';

    protected $description = 'Kirim notifikasi keterlambatan task ke Project Manager proyek terkait';

    public function handle(TaskNotificationService $notifications): int
    {
        $today = now()->startOfDay();
        $request = Request::create('/');

        $count = 0;

        Task::query()
            ->whereNotNull('deadline')
            ->whereDate('deadline', '<', $today)
            ->whereIn('status', ['todo', 'progress', 'review'])
            ->with(['employee.user:id,name', 'project:id_project,name'])
            ->orderBy('id_project')
            ->chunkById(100, function ($tasks) use ($notifications, $request, $today, &$count) {
                foreach ($tasks as $task) {
                    $deadline = $task->deadline?->copy()->startOfDay();
                    if (! $deadline) {
                        continue;
                    }

                    if ($notifications->hasOverdueNotificationToday((string) $task->id_task)) {
                        continue;
                    }

                    $daysOverdue = (int) $deadline->diffInDays($today);
                    $notifications->logOverdue($request, $task, $daysOverdue);
                    $count++;
                }
            }, 'id_task');

        $this->info("Notifikasi keterlambatan diproses untuk {$count} task.");

        return self::SUCCESS;
    }
}
