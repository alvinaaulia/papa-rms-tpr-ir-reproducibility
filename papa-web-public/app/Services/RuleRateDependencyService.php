<?php

namespace App\Services;

use App\Models\Rules\PayrollRateSetting;
use Carbon\Carbon;

class RuleRateDependencyService
{
    public function __construct(
        private readonly RateResolverService $rateResolverService
    ) {
    }

    /**
     * @param array<string,mixed> $definition
     * @return array<int,string>
     */
    public function extractRateKeys(array $definition): array
    {
        $usedRateKeys = [];
        $this->collectRateKeysFromMixed($definition, $usedRateKeys);

        return array_values(array_keys($usedRateKeys));
    }

    /**
     * @param array<string,mixed> $definition
     * @return array<int,string>
     */
    public function missingActiveRateKeys(array $definition, ?Carbon $effectiveAt = null): array
    {
        $referencedKeys = $this->extractRateKeys($definition);
        if ($referencedKeys === []) {
            return [];
        }

        $activeRateKeyMap = $this->rateResolverService->activeRateKeyMap($effectiveAt);

        return collect($referencedKeys)
            ->filter(fn (string $rateKey) => !isset($activeRateKeyMap[$rateKey]))
            ->values()
            ->all();
    }

    /**
     * @param array<string,mixed> $definition
     * @return array<string,\App\Models\Rules\PayrollRateSetting>
     */
    public function activeRateVersionsByKey(array $definition, ?Carbon $effectiveAt = null): array
    {
        $referencedKeys = $this->extractRateKeys($definition);
        if ($referencedKeys === []) {
            return [];
        }

        return $this->rateResolverService->currentMapForKeys($referencedKeys, $effectiveAt);
    }

    /**
     * @param array<string,bool> $usedRateKeys
     */
    private function collectRateKeysFromMixed(mixed $value, array &$usedRateKeys): void
    {
        if (is_array($value)) {
            foreach ($value as $nestedValue) {
                $this->collectRateKeysFromMixed($nestedValue, $usedRateKeys);
            }

            return;
        }

        if (!is_string($value) || trim($value) === '') {
            return;
        }

        if (!preg_match_all('/\brates\.([a-z0-9_]+)\b/i', $value, $matches)) {
            return;
        }

        foreach ($matches[1] as $rawRateKey) {
            $normalizedKey = PayrollRateSetting::normalizeRateKey((string) $rawRateKey);
            if ($normalizedKey !== '') {
                $usedRateKeys[$normalizedKey] = true;
            }
        }
    }
}
