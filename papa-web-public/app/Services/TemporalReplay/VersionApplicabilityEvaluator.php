<?php

namespace App\Services\TemporalReplay;

use App\Models\Payroll\PayrollExecutionManifest;

class VersionApplicabilityEvaluator
{
    public function evaluate(PayrollExecutionManifest $manifest, array $replayedProvenance): array
    {
        $results = [];
        foreach (['rule', 'rate', 'tax'] as $kind) {
            $identityType = $kind.'_version';
            $idsField = $kind.'_version_ids';
            $binding = (string) data_get($manifest->version_binding_status, $kind, '');
            $expected = array_values((array) $manifest->{$idsField});
            $resolved = array_values((array) ($replayedProvenance[$idsField] ?? []));

            if ($binding === 'NOT_APPLICABLE') {
                $results[$identityType] = [
                    'identity_type' => $identityType,
                    'applicability_status' => 'NOT_APPLICABLE',
                    'reason' => $this->notApplicableReason($kind, $manifest),
                    'expected_ids' => [],
                    'resolved_ids' => [],
                    'source' => 'locked_manifest_and_facts_snapshot',
                    'comparison_result' => null,
                ];
                continue;
            }

            $status = match (true) {
                $expected === [] || $resolved === [] => 'APPLICABLE_MISSING',
                $expected === $resolved => 'APPLICABLE_MATCHED',
                default => 'APPLICABLE_MISMATCHED',
            };
            $results[$identityType] = [
                'identity_type' => $identityType,
                'applicability_status' => $status,
                'reason' => 'Versioned dependency was frozen in the execution manifest and resolved from the replay snapshot.',
                'expected_ids' => $expected,
                'resolved_ids' => $resolved,
                'source' => 'locked_manifest_and_replay_provenance',
                'comparison_result' => $status === 'APPLICABLE_MATCHED',
            ];
        }

        return $results;
    }

    private function notApplicableReason(string $kind, PayrollExecutionManifest $manifest): string
    {
        if ($kind === 'tax' && data_get($manifest->facts_snapshot, 'source.tax_mode') === 'manual_override') {
            return 'Manual tax override was frozen directly in the facts snapshot.';
        }

        return 'The original execution did not use a versioned '.$kind.' dependency.';
    }
}
