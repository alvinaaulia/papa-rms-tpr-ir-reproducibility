<?php

namespace App\Models\Payroll;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PayrollExecutionOutput extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'components_snapshot' => 'array',
        'summary_snapshot' => 'array',
        'provenance_snapshot' => 'array',
        'engine_response_snapshot' => 'array',
    ];

    protected static function booted(): void
    {
        $guard = function (self $output): void {
            if ($output->manifest()->whereNotNull('locked_at')->exists()) {
                throw new LogicException('Output of a locked temporal execution is immutable.');
            }
        };
        static::updating($guard);
        static::deleting($guard);
    }

    public function manifest(): BelongsTo
    {
        return $this->belongsTo(PayrollExecutionManifest::class, 'manifest_id');
    }
}
