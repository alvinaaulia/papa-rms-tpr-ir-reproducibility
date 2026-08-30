<?php

namespace App\Models\Concerns;

use LogicException;

trait GuardsLockedTemporalRecord
{
    protected static function bootGuardsLockedTemporalRecord(): void
    {
        static::updating(function ($model): void {
            if ($model->getRawOriginal('locked_at') !== null) {
                throw new LogicException('Locked temporal execution manifests are immutable.');
            }
        });

        static::deleting(function ($model): void {
            if ($model->getRawOriginal('locked_at') !== null) {
                throw new LogicException('Locked temporal execution manifests cannot be deleted.');
            }
        });
    }
}
