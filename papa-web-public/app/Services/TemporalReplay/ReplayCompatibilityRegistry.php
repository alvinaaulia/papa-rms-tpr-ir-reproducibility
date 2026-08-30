<?php

namespace App\Services\TemporalReplay;

use App\Exceptions\TemporalReplayException;

class ReplayCompatibilityRegistry
{
    public const MANIFEST_VERSION = '1.0';
    public const TPR_IR_VERSION = '1.0';
    public const TRANSLATOR_VERSION = 'laravel-go-tpr-translator-1.0';
    public const ENGINE_VERSION = 'go-grule-tpr-engine-1.0';

    public function supportsManifestVersion(string $version): bool
    {
        return $version === self::MANIFEST_VERSION;
    }

    public function supportsTprIrVersion(string $version): bool
    {
        return $version === self::TPR_IR_VERSION;
    }

    public function resolveTranslator(string $version): string
    {
        if ($version !== self::TRANSLATOR_VERSION) {
            throw new TemporalReplayException('REPLAY_SCHEMA_UNSUPPORTED', "Unsupported translator version: {$version}", 'translator_version');
        }

        return self::TRANSLATOR_VERSION;
    }

    public function resolveEngineMode(string $version): string
    {
        if ($version !== self::ENGINE_VERSION) {
            throw new TemporalReplayException('REPLAY_SCHEMA_UNSUPPORTED', "Unsupported engine version: {$version}", 'engine_version');
        }

        return 'SNAPSHOT_ONLY';
    }

    public function migrateSnapshotForReadOnlyReplay(array $snapshot, string $fromVersion): array
    {
        if (!$this->supportsTprIrVersion($fromVersion)) {
            throw new TemporalReplayException('REPLAY_SCHEMA_UNSUPPORTED', "Unsupported TPR-IR version: {$fromVersion}", 'tpr_ir_schema_version');
        }

        return [
            'derived_snapshot' => $snapshot,
            'derived_from_version' => $fromVersion,
            'migration_applied' => false,
        ];
    }
}
