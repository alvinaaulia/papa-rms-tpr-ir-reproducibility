<?php

namespace App\Models\Payroll;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollReplayRun extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'started_at' => 'immutable_datetime',
        'finished_at' => 'immutable_datetime',
        'runtime_correlation_events' => 'array',
        'forbidden_lookup_trace' => 'array',
        'rounding_trace' => 'array',
    ];

    public function manifest(): BelongsTo
    {
        return $this->belongsTo(PayrollExecutionManifest::class, 'manifest_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function differences(): HasMany
    {
        return $this->hasMany(PayrollReplayDifference::class, 'replay_run_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(PayrollReplayAuditLog::class, 'replay_run_id');
    }
}
