<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Priority extends Model
{
    protected $table = 'priorities';
    protected $primaryKey = 'id_priority';
    protected $keyType = 'string';
    public $incrementing = false;
    protected $fillable = ['id_priority', 'name', 'score'];
    protected static function booted()
    {
        static::creating(function ($model) {
            $model->id_priority = (string) \Illuminate\Support\Str::uuid();
        });
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'id_priority', 'id');
    }
}
