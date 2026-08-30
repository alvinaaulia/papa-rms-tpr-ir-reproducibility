<?php

namespace App\Services\TemporalReplay;

use App\Exceptions\TemporalReplayException;
use App\Models\Payroll\PayrollExecutionManifest;
use App\Models\Payroll\PayrollExecutionOutput;
use Illuminate\Support\Str;

class ManifestIntegrityValidator
{
    public function __construct(
        private readonly CanonicalJson $canonical,
        private readonly ReplayCompatibilityRegistry $compatibility
    ) {
    }

    public function validate(PayrollExecutionManifest $manifest): array
    {
        $manifest->loadMissing('output');
        $output = $manifest->output;
        if (!$output instanceof PayrollExecutionOutput) {
            $this->fail('REPLAY_MANIFEST_INVALID', 'output', 'Execution output artifact is missing.');
        }
        if ($manifest->locked_at === null || blank($manifest->manifest_sha256)) {
            $this->fail('REPLAY_MANIFEST_INVALID', 'locked_at', 'Execution manifest is not locked.');
        }
        if (!$this->compatibility->supportsManifestVersion((string) $manifest->manifest_version)) {
            $this->fail('REPLAY_SCHEMA_UNSUPPORTED', 'manifest_version', 'Manifest version is unsupported.');
        }
        if (!$this->compatibility->supportsTprIrVersion((string) $manifest->tpr_ir_schema_version)) {
            $this->fail('REPLAY_SCHEMA_UNSUPPORTED', 'tpr_ir_schema_version', 'TPR-IR version is unsupported.');
        }
        $this->compatibility->resolveTranslator((string) $manifest->translator_version);
        $this->compatibility->resolveEngineMode((string) $manifest->engine_version);
        if (!Str::isUuid((string) $manifest->execution_uuid)) {
            $this->fail('REPLAY_MANIFEST_INVALID', 'execution_uuid', 'Execution UUID is invalid.');
        }

        $this->assertHash($manifest->facts_sha256, $this->canonical->sha256($manifest->facts_snapshot), 'facts_sha256');
        $this->assertHash($manifest->ruleset_sha256, $this->canonical->sha256($manifest->ruleset_snapshot), 'ruleset_sha256');
        $this->assertHash($manifest->generated_grl_sha256, hash('sha256', (string) $manifest->generated_grl), 'generated_grl_sha256');

        foreach (['rule', 'rate', 'tax'] as $kind) {
            $field = $kind . '_version_ids';
            $ids = $this->versionIds((array) $manifest->{$field}, $field);
            $status = (string) data_get($manifest->version_binding_status, $kind, '');
            if ($status === 'BOUND' && $ids === []) {
                $this->fail('REPLAY_VERSION_MISSING', $field, strtoupper($kind) . ' version identity is required.');
            }
            if ($status === 'NOT_APPLICABLE' && $ids !== []) {
                $this->fail('REPLAY_MANIFEST_INVALID', $field, 'NOT_APPLICABLE binding cannot contain version IDs.');
            }
            if (!in_array($status, ['BOUND', 'NOT_APPLICABLE'], true) || ($kind === 'rule' && $status !== 'BOUND')) {
                $this->fail('REPLAY_VERSION_MISSING', "version_binding_status.{$kind}", 'Version binding status is invalid.');
            }
        }

        if ((int) data_get($manifest->rounding_policy, 'scale') !== 6
            || data_get($manifest->rounding_policy, 'mode') !== 'HALF_UP') {
            $this->fail('REPLAY_SCHEMA_UNSUPPORTED', 'rounding_policy', 'Only scale 6 HALF_UP is supported.');
        }
        if (!in_array((string) $manifest->hit_policy, ['UNIQUE', 'FIRST', 'PRIORITY', 'COLLECT_SUM'], true)
            || (string) data_get($manifest->ruleset_snapshot, 'default_hit_policy') !== (string) $manifest->hit_policy) {
            $this->fail('REPLAY_MANIFEST_INVALID', 'hit_policy', 'Hit policy is invalid or does not match the ruleset snapshot.');
        }
        if ((string) $manifest->generated_grl === '') {
            $this->fail('REPLAY_MANIFEST_INVALID', 'generated_grl', 'Generated GRL is missing.');
        }
        $this->assertMoneyArtifacts((array) $output->components_snapshot, (array) $output->summary_snapshot);
        $provenance = (array) $output->provenance_snapshot;
        if (data_get($provenance, 'execution_uuid') !== (string) $manifest->execution_uuid
            || !Str::isUuid((string) data_get($provenance, 'request_id'))
            || data_get($provenance, 'facts_sha256') !== (string) $manifest->facts_sha256
            || data_get($provenance, 'ruleset_sha256') !== (string) $manifest->ruleset_sha256
            || data_get($provenance, 'translator_version') !== (string) $manifest->translator_version
            || data_get($provenance, 'engine_version') !== (string) $manifest->engine_version
            || data_get($provenance, 'rule_version_ids') !== $manifest->rule_version_ids
            || data_get($provenance, 'rate_version_ids') !== $manifest->rate_version_ids
            || data_get($provenance, 'tax_version_ids') !== $manifest->tax_version_ids) {
            $this->fail('REPLAY_MANIFEST_INVALID', 'original_provenance', 'Original correlation provenance is invalid.');
        }
        $calculatedOutputHash = $this->outputHash($output);
        $this->assertHash($output->output_sha256, $calculatedOutputHash, 'output.output_sha256');
        $this->assertHash($manifest->original_output_sha256, $calculatedOutputHash, 'original_output_sha256');

        $export = $this->export($manifest, $output);
        $calculatedManifestHash = $this->manifestHash($export);
        $this->assertHash($manifest->manifest_sha256, $calculatedManifestHash, 'manifest_sha256');
        return $export;
    }

    public function outputHash(PayrollExecutionOutput $output): string
    {
        return $this->canonical->sha256([
            'components' => $output->components_snapshot,
            'summary' => $output->summary_snapshot,
            'provenance' => $output->provenance_snapshot,
        ]);
    }

    public function manifestHash(array $export): string
    {
        unset($export['manifest_sha256']);
        return $this->canonical->sha256($export);
    }

    public function export(PayrollExecutionManifest $manifest, PayrollExecutionOutput $output): array
    {
        return [
            'manifest_version' => (string) $manifest->manifest_version,
            'execution_uuid' => (string) $manifest->execution_uuid,
            'employee_id' => (string) $manifest->employee_id,
            'payroll_period' => [
                'start' => $manifest->period_start->toDateString(),
                'end' => $manifest->period_end->toDateString(),
            ],
            'executed_at' => $manifest->executed_at->toISOString(),
            'facts_snapshot' => $manifest->facts_snapshot,
            'facts_sha256' => (string) $manifest->facts_sha256,
            'ruleset_snapshot' => $manifest->ruleset_snapshot,
            'ruleset_sha256' => (string) $manifest->ruleset_sha256,
            'component_types_snapshot' => $manifest->component_types_snapshot,
            'rule_version_ids' => $this->versionIds((array) $manifest->rule_version_ids, 'rule_version_ids'),
            'rate_version_ids' => $this->versionIds((array) $manifest->rate_version_ids, 'rate_version_ids'),
            'tax_version_ids' => $this->versionIds((array) $manifest->tax_version_ids, 'tax_version_ids'),
            'version_binding_status' => $manifest->version_binding_status,
            'tpr_ir_schema_version' => (string) $manifest->tpr_ir_schema_version,
            'translator_version' => (string) $manifest->translator_version,
            'engine_version' => (string) $manifest->engine_version,
            'rounding_policy' => $manifest->rounding_policy,
            'hit_policy' => (string) $manifest->hit_policy,
            'generated_grl' => (string) $manifest->generated_grl,
            'generated_grl_sha256' => (string) $manifest->generated_grl_sha256,
            'original_components' => $output->components_snapshot,
            'original_summary' => $output->summary_snapshot,
            'original_provenance' => $output->provenance_snapshot,
            'original_output_sha256' => (string) $manifest->original_output_sha256,
            'locked_at' => $manifest->locked_at->toISOString(),
            'manifest_sha256' => (string) $manifest->manifest_sha256,
        ];
    }

    private function versionIds(array $values, string $path): array
    {
        $ids = array_map('intval', $values);
        if (array_filter($ids, fn (int $id) => $id <= 0) !== []) {
            $this->fail('REPLAY_VERSION_MISSING', $path, 'Version IDs must be positive integers.');
        }
        $sorted = $ids;
        sort($sorted, SORT_NUMERIC);
        if ($ids !== $sorted || count($ids) !== count(array_unique($ids))) {
            $this->fail('REPLAY_MANIFEST_INVALID', $path, 'Version IDs must be unique and canonically sorted.');
        }
        return $ids;
    }

    private function assertMoneyArtifacts(array $components, array $summary): void
    {
        foreach ($components as $index => $component) {
            if (preg_match('/^[A-Z][A-Z0-9_]*$/', (string) data_get($component, 'code')) !== 1
                || !in_array(data_get($component, 'type'), ['EARNING', 'DEDUCTION'], true)
                || (int) data_get($component, 'source_rule_version_id', 0) <= 0) {
                $this->fail('REPLAY_MANIFEST_INVALID', "original_components.{$index}", 'Component identity, type, or rule version is invalid.');
            }
            $this->assertMoney(data_get($component, 'amount'), "original_components.{$index}.amount");
        }
        foreach (['basic_salary', 'gross_salary', 'total_deductions', 'net_salary'] as $field) {
            $this->assertMoney($summary[$field] ?? null, "original_summary.{$field}");
        }
    }

    private function assertMoney(mixed $value, string $path): void
    {
        if (!is_string($value) || preg_match('/^-?(0|[1-9][0-9]*)\.[0-9]{6}$/', $value) !== 1) {
            $this->fail('REPLAY_MANIFEST_INVALID', $path, 'Money must be a canonical scale-6 decimal string.');
        }
    }

    private function assertHash(?string $expected, string $actual, string $path): void
    {
        if (!is_string($expected) || preg_match('/^[a-f0-9]{64}$/', $expected) !== 1 || !hash_equals($expected, $actual)) {
            $this->fail('REPLAY_HASH_MISMATCH', $path, 'SHA-256 integrity verification failed.');
        }
    }

    private function fail(string $code, string $path, string $message): never
    {
        throw new TemporalReplayException($code, $message, $path);
    }
}
