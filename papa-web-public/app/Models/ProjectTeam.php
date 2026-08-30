<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectTeam extends Model
{
    use HasFactory;

    protected $table = 'project_team';
    protected $primaryKey = 'id_project_team';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id_project',
        'id_user',
        'role_in_project',
        'is_project_manager',
    ];

    protected $casts = [
        'is_project_manager' => 'boolean',
    ];

    protected static function booted()
    {
        static::creating(function ($model) {
            $model->id_project_team = (string) \Illuminate\Support\Str::uuid();
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'id_project', 'id_project');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id');
    }
}
