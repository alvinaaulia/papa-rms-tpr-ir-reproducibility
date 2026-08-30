<?php

namespace App\Services\Performance;

use App\Models\Task;
use Carbon\Carbon;

class TaskScoreCalculator
{
    /**
     * Hitung skor task bulanan (0-100) berdasarkan finished_at.
     *
     * Rumus:
     * - skor_keterlambatan = max(0, selisih_hari(finished_at - deadline)) * 3
     * - skor_task_aktual = (skor_urgensi - skor_keterlambatan) + skor_bobot
     * - skor_task_bulanan = (total_aktual / total_maksimal) * 100
     *   dengan total_maksimal per task = skor_urgensi + skor_bobot
     */
    public function monthlyScoreForEmployee(string $idEmployee, Carbon $periodStart, Carbon $periodEndExclusive): float
    {
        $tasks = Task::query()
            ->where('id_employee', $idEmployee)
            ->whereNotNull('finished_at')
            ->whereIn('status', ['review', 'done'])
            ->where('is_bug', false)
            ->whereBetween('finished_at', [$periodStart, $periodEndExclusive])
            ->with(['weight:id_weight,score', 'priority:id_priority,score'])
            ->get(['id_task', 'deadline', 'finished_at', 'id_weight', 'id_priority']);

        $totalActual = 0.0;
        $totalMax = 0.0;

        foreach ($tasks as $task) {
            $urgency = (int) ($task->priority?->score ?? 0);
            $weight = (int) ($task->weight?->score ?? 0);

            $lateDays = 0;
            if ($task->deadline && $task->finished_at) {
                $deadline = Carbon::parse($task->deadline)->startOfDay();
                $finished = Carbon::parse($task->finished_at)->startOfDay();
                if ($finished->greaterThan($deadline)) {
                    $lateDays = $deadline->diffInDays($finished);
                }
            }

            $lateScore = $lateDays * 3;
            $actual = ($urgency - $lateScore) + $weight;
            if ($actual < 0) {
                $actual = 0;
            }

            $max = $urgency + $weight;

            $totalActual += $actual;
            $totalMax += $max;
        }

        if ($totalMax <= 0) {
            return 0.0;
        }

        $score = round(($totalActual / $totalMax) * 100, 6);
        if ($score < 0) {
            $score = 0.0;
        }
        if ($score > 100) {
            $score = 100.0;
        }

        return $score;
    }
}

