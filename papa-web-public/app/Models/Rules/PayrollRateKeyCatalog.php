<?php

namespace App\Models\Rules;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayrollRateKeyCatalog extends Model
{
    use HasFactory;

    protected $table = 'payroll_rate_key_catalog';

    protected $fillable = [
        'rate_key',
        'label',
        'unit',
        'rate_type',
        'is_system',
        'is_active',
        'description',
    ];

    protected $casts = [
        'is_system' => 'boolean',
        'is_active' => 'boolean',
    ];
}
