<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Weight extends Model
{
    protected $table = 'weights';
    protected $primaryKey = 'id_weight';
    protected $keyType = 'string';
    public $incrementing = false;
    protected $fillable = ['id_weight', 'name', 'score'];

    protected static function booted()
    {
        static::creating(function ($model) {
            $model->id_weight = (string) \Illuminate\Support\Str::uuid();
        });
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'id_weight', 'id_weight');
    }
}
