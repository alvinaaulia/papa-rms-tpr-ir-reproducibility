<?php

namespace App\Models\Payroll;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PayrollReplayAuditLog extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'metadata' => 'array',
        'occurred_at' => 'immutable_datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Replay audit logs are append-only.'));
        static::deleting(fn () => throw new LogicException('Replay audit logs are append-only.'));
    }

    public function replayRun(): BelongsTo
    {
        return $this->belongsTo(PayrollReplayRun::class, 'replay_run_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
