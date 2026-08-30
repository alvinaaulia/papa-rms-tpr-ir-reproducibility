<?php

namespace App\Models\Payroll;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollReplayDifference extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'original_value' => 'array',
        'replayed_value' => 'array',
    ];

    public function replayRun(): BelongsTo
    {
        return $this->belongsTo(PayrollReplayRun::class, 'replay_run_id');
    }
}
