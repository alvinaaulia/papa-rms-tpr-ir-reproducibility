<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PerformanceSummary extends Model
{
    protected $table = 'performance_summary';

    protected $primaryKey = 'id_performance';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id_employee',
        'periode_month',
        'periode_year',
        'task_score',
        'attendance_score',
        'overtime_score',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->id_performance)) {
                $model->id_performance = (string) \Illuminate\Support\Str::uuid();
            }
        });
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'id_employee', 'id_employee');
    }

    /**
     * Baris laporan kinerja (skor tertimbang) untuk API / PDF direktur.
     *
     * @return array<string, mixed>
     */
    public function toReportRow(): array
    {
        $task = (float) $this->task_score;
        $att = (float) $this->attendance_score;
        $ot = (float) $this->overtime_score;

        $taskWeighted = round($task * 0.60, 2);
        $attWeighted = round($att * 0.25, 2);
        $otWeighted = round($ot * 0.15, 2);
        $final = round($taskWeighted + $attWeighted + $otWeighted, 2);

        return [
            'id_performance' => $this->id_performance,
            'id_employee' => $this->id_employee,
            'employee_name' => $this->employee?->name ?? '—',
            'periode_month' => $this->periode_month,
            'periode_year' => $this->periode_year,
            'task_score' => $taskWeighted,
            'attendance_score' => $attWeighted,
            'overtime_score' => $otWeighted,
            'final_score' => $final,
        ];
    }
}
