<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    protected $table = 'employees';

    protected $primaryKey = 'id_employee';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['id_user', 'name', 'type'];

    protected static function booted()
    {
        static::creating(function ($model) {
            if (empty($model->id_employee)) {
                $model->id_employee = (string) \Illuminate\Support\Str::uuid();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'id_employee', 'id_employee');
    }

    public function performanceSummaries(): HasMany
    {
        return $this->hasMany(PerformanceSummary::class, 'id_employee', 'id_employee');
    }
}
