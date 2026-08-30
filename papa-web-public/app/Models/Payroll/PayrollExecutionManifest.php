<?php

namespace App\Models\Payroll;

use App\Casts\CanonicalJsonArray;
use App\Models\Concerns\GuardsLockedTemporalRecord;
use App\Models\Salary;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PayrollExecutionManifest extends Model
{
    use GuardsLockedTemporalRecord;

    protected $guarded = ['id'];

    protected $casts = [
        'facts_snapshot' => CanonicalJsonArray::class,
        'ruleset_snapshot' => CanonicalJsonArray::class,
        'component_types_snapshot' => 'array',
        'rule_version_ids' => 'array',
        'rate_version_ids' => 'array',
        'tax_version_ids' => 'array',
        'version_binding_status' => 'array',
        'rounding_policy' => 'array',
        'period_start' => 'date',
        'period_end' => 'date',
        'executed_at' => 'immutable_datetime',
        'locked_at' => 'immutable_datetime',
    ];

    public function salary(): BelongsTo
    {
        return $this->belongsTo(Salary::class, 'salary_id', 'ID_salary');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    public function output(): HasOne
    {
        return $this->hasOne(PayrollExecutionOutput::class, 'manifest_id');
    }

    public function replayRuns(): HasMany
    {
        return $this->hasMany(PayrollReplayRun::class, 'manifest_id');
    }
}
