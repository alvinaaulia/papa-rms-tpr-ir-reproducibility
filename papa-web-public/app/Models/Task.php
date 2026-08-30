<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    protected $table = 'tasks';

    protected $primaryKey = 'id_task';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id_project',
        'id_source_task',
        'id_employee',
        'id_weight',
        'id_priority',
        'name',
        'description',
        'deadline',
        'is_verified',
        'is_bug',
        'status',
        'assigned_at',
        'finished_at',
        'completed_at',
    ];

    protected $casts = [
        'deadline' => 'date',
        'is_verified' => 'boolean',
        'is_bug' => 'boolean',
        'assigned_at' => 'datetime',
        'finished_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($model) {
            if (empty($model->id_task)) {
                $model->id_task = (string) \Illuminate\Support\Str::uuid();
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'id_project', 'id_project');
    }

    public function sourceTask(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'id_source_task', 'id_task');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'id_employee', 'id_employee');
    }

    public function weight(): BelongsTo
    {
        return $this->belongsTo(Weight::class, 'id_weight', 'id_weight');
    }

    public function priority(): BelongsTo
    {
        return $this->belongsTo(Priority::class, 'id_priority', 'id_priority');
    }
}
