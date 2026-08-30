<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MasterSalary extends Model
{
    use HasFactory;

    protected $table = 'master_salary';
    protected $primaryKey = 'id_master_salary';
    public $incrementing = true;

    protected $fillable = [
        'id_user',
        'employee_category',
        'salary_amount',
        'pph21',
        'net_salary',
        'tier_grade',
        'evaluation_score',
        'period_start',
        'period_end',
        'assessment_notes',
        'status'
    ];

    protected $casts = [
        'salary_amount' => 'string',
        'pph21' => 'string',
        'net_salary' => 'string',
        'evaluation_score' => 'string',
        'period_start' => 'date',
        'period_end' => 'date',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'id_user', 'id');
    }

    public function salaries()
    {
        return $this->hasMany(Salary::class, 'ID_master_salary', 'id_master_salary');
    }
}
