<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WorkScheduleSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'day_of_week',
        'is_working_day',
        'work_start',
        'work_end',
        'effective_date',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'day_of_week' => 'integer',
        'is_working_day' => 'boolean',
        'effective_date' => 'date',
        'is_active' => 'boolean',
    ];
}
