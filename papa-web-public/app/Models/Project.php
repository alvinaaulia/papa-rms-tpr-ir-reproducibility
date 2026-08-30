<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    protected $table = 'projects';
    protected $keyType = 'string';
    public $incrementing = false;
    protected $primaryKey = 'id_project';
    protected $fillable = [
        'name',
        'description',
        'start_date',
        'end_date',
        'deadline',
        'status',
        'id_project_manager',
        'project_manager',
    ];

    protected static function booted()
    {
        static::creating(function ($model) {
            $model->id_project = (string) \Illuminate\Support\Str::uuid();
        });
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'id_project', 'id_project');
    }

    public function dailyActivityProjects(): HasMany
    {
        return $this->hasMany(DailyActivityProject::class, 'id_project');
    }

    public function projectTeams(): HasMany
    {
        return $this->hasMany(ProjectTeam::class, 'id_project', 'id_project');
    }

    public function projectManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_project_manager', 'id');
    }
}
