<?php

namespace App\Services\TemporalReplay;

class ReplayComparator
{
    public function compare(array $original, array $replayed, string $originalHash, string $replayedHash): array
    {
        return $this->compareWithEvidence($original, $replayed, $originalHash, $replayedHash)['differences'];
    }

    public function compareWithEvidence(array $original, array $replayed, string $originalHash, string $replayedHash): array
    {
        $differences = [];
        $originalComponents = collect($original['components'] ?? [])->keyBy('code');
        $replayedComponents = collect($replayed['components'] ?? [])->keyBy('code');
        $componentCodes = $originalComponents->keys()->merge($replayedComponents->keys())->unique()->sort()->values();
        $metrics = [
            'component_presence' => ['matched' => 0, 'total' => $componentCodes->count()],
            'component_type' => ['matched' => 0, 'total' => $originalComponents->count()],
            'component_amount' => ['matched' => 0, 'total' => $originalComponents->count()],
            'component_provenance' => ['matched' => 0, 'total' => $originalComponents->count() * 4],
            'summary' => ['matched' => 0, 'total' => 4],
            'provenance' => ['matched' => 0, 'total' => 9],
            'facts_hash' => ['matched' => 0, 'total' => 1],
            'ruleset_hash' => ['matched' => 0, 'total' => 1],
            'output_hash' => ['matched' => 0, 'total' => 1],
        ];
        foreach ($componentCodes as $code) {
            if ($originalComponents->has($code) && $replayedComponents->has($code)) {
                $metrics['component_presence']['matched']++;
            }
        }
        foreach ($originalComponents->keys()->diff($replayedComponents->keys())->sort()->values() as $code) {
            $differences[] = $this->difference("components.{$code}", 'COMPONENT_MISSING', $originalComponents[$code], null);
        }
        foreach ($replayedComponents->keys()->diff($originalComponents->keys())->sort()->values() as $code) {
            $differences[] = $this->difference("components.{$code}", 'COMPONENT_UNEXPECTED', null, $replayedComponents[$code]);
        }
        foreach ($originalComponents->keys()->intersect($replayedComponents->keys())->sort()->values() as $code) {
            $left = $originalComponents[$code];
            $right = $replayedComponents[$code];
            foreach (['amount' => 'AMOUNT_MISMATCH', 'type' => 'COMPONENT_TYPE_MISMATCH'] as $field => $type) {
                if (($left[$field] ?? null) !== ($right[$field] ?? null)) {
                    $differences[] = $this->difference("components.{$code}.{$field}", $type, $left[$field] ?? null, $right[$field] ?? null);
                } else {
                    $metrics[$field === 'amount' ? 'component_amount' : 'component_type']['matched']++;
                }
            }
            foreach (['source_rule_id', 'source_rule_version_id', 'contributor_rule_ids', 'contributor_rule_version_ids'] as $field) {
                if (($left[$field] ?? null) !== ($right[$field] ?? null)) {
                    $differences[] = $this->difference("components.{$code}.{$field}", 'PROVENANCE_MISMATCH', $left[$field] ?? null, $right[$field] ?? null);
                } else {
                    $metrics['component_provenance']['matched']++;
                }
            }
        }
        foreach (['basic_salary', 'gross_salary', 'total_deductions', 'net_salary'] as $field) {
            if (data_get($original, "summary.{$field}") !== data_get($replayed, "summary.{$field}")) {
                $differences[] = $this->difference("summary.{$field}", 'SUMMARY_MISMATCH', data_get($original, "summary.{$field}"), data_get($replayed, "summary.{$field}"));
            } else {
                $metrics['summary']['matched']++;
            }
        }
        $provenanceTypes = [
            'rule_version_ids' => 'RULE_VERSION_MISMATCH', 'rate_version_ids' => 'RATE_VERSION_MISMATCH',
            'tax_version_ids' => 'TAX_VERSION_MISMATCH', 'facts_sha256' => 'FACTS_HASH_MISMATCH',
            'ruleset_sha256' => 'RULESET_HASH_MISMATCH', 'translator_version' => 'PROVENANCE_MISMATCH',
            'engine_version' => 'PROVENANCE_MISMATCH', 'request_id' => 'PROVENANCE_MISMATCH',
            'execution_uuid' => 'PROVENANCE_MISMATCH',
        ];
        foreach ($provenanceTypes as $field => $type) {
            if (data_get($original, "provenance.{$field}") !== data_get($replayed, "provenance.{$field}")) {
                $differences[] = $this->difference("provenance.{$field}", $type, data_get($original, "provenance.{$field}"), data_get($replayed, "provenance.{$field}"));
            } else {
                $metrics['provenance']['matched']++;
                if ($field === 'facts_sha256') {
                    $metrics['facts_hash']['matched']++;
                }
                if ($field === 'ruleset_sha256') {
                    $metrics['ruleset_hash']['matched']++;
                }
            }
        }
        if ($originalHash !== $replayedHash) {
            $differences[] = $this->difference('output_sha256', 'OUTPUT_HASH_MISMATCH', $originalHash, $replayedHash);
        } else {
            $metrics['output_hash']['matched']++;
        }
        return [
            'status' => $differences === [] ? 'MATCHED' : 'MISMATCHED',
            'metrics' => $metrics,
            'differences' => $differences,
        ];
    }

    private function difference(string $path, string $type, mixed $original, mixed $replayed): array
    {
        return ['path' => $path, 'difference_type' => $type, 'original_value' => $original, 'replayed_value' => $replayed, 'severity' => 'ERROR'];
    }
}
