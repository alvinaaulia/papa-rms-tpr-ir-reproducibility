<?php

namespace Tests\Unit;

use App\Exceptions\TemporalReplayException;
use App\Models\Payroll\PayrollExecutionManifest;
use App\Models\Payroll\PayrollExecutionOutput;
use App\Services\TemporalReplay\CanonicalJson;
use App\Services\TemporalReplay\ManifestIntegrityValidator;
use App\Services\TemporalReplay\ReplayComparator;
use App\Services\TemporalReplay\ReplayCompatibilityRegistry;
use App\Services\TemporalReplay\VersionApplicabilityEvaluator;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class TemporalPayrollReplayUnitTest extends TestCase
{
    public function test_canonical_json_is_key_order_independent_and_money_is_fixed_six(): void
    {
        $canonical = app(CanonicalJson::class);

        $this->assertSame($canonical->sha256(['b' => 2, 'a' => ['y' => 2, 'x' => 1]]), $canonical->sha256(['a' => ['x' => 1, 'y' => 2], 'b' => 2]));
        $this->assertSame('12.345679', $canonical->money('12.3456785'));
    }

    public function test_artifact_payload_hash_survives_json_persistence(): void
    {
        $canonical = app(CanonicalJson::class);
        $frozen = $canonical->freezeForArtifact([
            'runtime_object' => (object) ['z' => 2, 'a' => 1],
            'zero_fraction' => 1.0,
        ]);
        $expected = $canonical->sha256($frozen);
        $persisted = json_decode($canonical->encodeArtifact($frozen, true), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($expected, $canonical->sha256($persisted));
        $this->assertStringContainsString('1.0', $canonical->encodeArtifact($frozen, true));
    }

    public function test_manifest_integrity_accepts_complete_locked_artifact_and_rejects_corruption(): void
    {
        [$manifest, $validator] = $this->manifestFixture();

        $export = $validator->validate($manifest);
        $this->assertSame('11111111-1111-4111-8111-111111111111', $export['execution_uuid']);

        $manifest->facts_snapshot = ['employee' => ['basic_salary' => '999.000000']];
        $this->expectException(TemporalReplayException::class);
        $this->expectExceptionMessage('SHA-256 integrity verification failed');
        $validator->validate($manifest);
    }

    public function test_comparator_reports_amount_provenance_and_output_hash_differences(): void
    {
        $original = [
            'components' => [['code' => 'BONUS', 'type' => 'EARNING', 'amount' => '10.000000', 'source_rule_id' => 'r1', 'source_rule_version_id' => 1, 'contributor_rule_ids' => ['r1'], 'contributor_rule_version_ids' => [1]]],
            'summary' => ['basic_salary' => '100.000000', 'gross_salary' => '110.000000', 'total_deductions' => '0.000000', 'net_salary' => '110.000000'],
            'provenance' => ['rule_version_ids' => [1], 'rate_version_ids' => [], 'tax_version_ids' => [], 'facts_sha256' => str_repeat('a', 64), 'ruleset_sha256' => str_repeat('b', 64), 'translator_version' => ReplayCompatibilityRegistry::TRANSLATOR_VERSION, 'engine_version' => ReplayCompatibilityRegistry::ENGINE_VERSION, 'request_id' => 'req', 'execution_uuid' => 'exec'],
        ];
        $replayed = $original;
        $replayed['components'][0]['amount'] = '11.000000';
        $replayed['provenance']['rule_version_ids'] = [2];

        $differences = app(ReplayComparator::class)->compare($original, $replayed, str_repeat('c', 64), str_repeat('d', 64));
        $this->assertSame(['AMOUNT_MISMATCH', 'RULE_VERSION_MISMATCH', 'OUTPUT_HASH_MISMATCH'], array_column($differences, 'difference_type'));

        $evidence = app(ReplayComparator::class)->compareWithEvidence($original, $original, str_repeat('c', 64), str_repeat('c', 64));
        $this->assertSame('MATCHED', $evidence['status']);
        $this->assertSame(['matched' => 1, 'total' => 1], $evidence['metrics']['component_amount']);
        $this->assertSame(['matched' => 4, 'total' => 4], $evidence['metrics']['summary']);
    }

    public function test_version_applicability_excludes_manual_tax_override_from_match_denominator(): void
    {
        $manifest = new PayrollExecutionManifest([
            'facts_snapshot' => ['source' => ['tax_mode' => 'manual_override']],
            'rule_version_ids' => [10], 'rate_version_ids' => [20], 'tax_version_ids' => [],
            'version_binding_status' => ['rule' => 'BOUND', 'rate' => 'BOUND', 'tax' => 'NOT_APPLICABLE'],
        ]);
        $results = app(VersionApplicabilityEvaluator::class)->evaluate($manifest, [
            'rule_version_ids' => [10], 'rate_version_ids' => [20], 'tax_version_ids' => [],
        ]);

        $this->assertSame('APPLICABLE_MATCHED', $results['rule_version']['applicability_status']);
        $this->assertTrue($results['rule_version']['comparison_result']);
        $this->assertSame('NOT_APPLICABLE', $results['tax_version']['applicability_status']);
        $this->assertNull($results['tax_version']['comparison_result']);
        $this->assertSame([], $results['tax_version']['expected_ids']);
    }

    public function test_compatibility_registry_fails_closed_for_unknown_versions(): void
    {
        $this->expectException(TemporalReplayException::class);
        $this->expectExceptionMessage('Unsupported engine version');
        app(ReplayCompatibilityRegistry::class)->resolveEngineMode('current-latest');
    }

    private function manifestFixture(): array
    {
        $canonical = app(CanonicalJson::class);
        $validator = app(ManifestIntegrityValidator::class);
        $facts = ['employee' => ['basic_salary' => '100.000000'], 'source' => ['resolved_rate_version_ids' => [], 'resolved_tax_version_ids' => []]];
        $ruleset = ['schema_version' => '1.0', 'default_hit_policy' => 'PRIORITY', 'rounding_policy' => ['scale' => 6, 'mode' => 'HALF_UP'], 'rules' => [['version_id' => 1]]];
        $provenance = [
            'rule_version_ids' => [1], 'rate_version_ids' => [], 'tax_version_ids' => [],
            'facts_sha256' => $canonical->sha256($facts), 'ruleset_sha256' => $canonical->sha256($ruleset),
            'translator_version' => ReplayCompatibilityRegistry::TRANSLATOR_VERSION,
            'engine_version' => ReplayCompatibilityRegistry::ENGINE_VERSION,
            'request_id' => '22222222-2222-4222-8222-222222222222', 'execution_uuid' => '11111111-1111-4111-8111-111111111111',
        ];
        $components = [['code' => 'BONUS', 'type' => 'EARNING', 'amount' => '10.000000', 'source_rule_id' => 'r1', 'source_rule_version_id' => 1, 'contributor_rule_ids' => ['r1'], 'contributor_rule_version_ids' => [1]]];
        $summary = ['basic_salary' => '100.000000', 'gross_salary' => '110.000000', 'total_deductions' => '0.000000', 'net_salary' => '110.000000'];
        $outputHash = $canonical->sha256(['components' => $components, 'summary' => $summary, 'provenance' => $provenance]);
        $output = new PayrollExecutionOutput(['components_snapshot' => $components, 'summary_snapshot' => $summary, 'provenance_snapshot' => $provenance, 'engine_response_snapshot' => [], 'output_sha256' => $outputHash]);
        $instant = CarbonImmutable::parse('2026-08-02T12:00:00+07:00');
        $manifest = new PayrollExecutionManifest([
            'manifest_version' => '1.0', 'execution_uuid' => '11111111-1111-4111-8111-111111111111', 'employee_id' => 'employee-test',
            'payroll_period' => '2026-08', 'period_start' => '2026-08-01', 'period_end' => '2026-08-31',
            'executed_at' => $instant, 'facts_snapshot' => $facts, 'facts_sha256' => $canonical->sha256($facts),
            'ruleset_snapshot' => $ruleset, 'ruleset_sha256' => $canonical->sha256($ruleset), 'component_types_snapshot' => ['BONUS' => 'EARNING'],
            'rule_version_ids' => [1], 'rate_version_ids' => [], 'tax_version_ids' => [],
            'version_binding_status' => ['rule' => 'BOUND', 'rate' => 'NOT_APPLICABLE', 'tax' => 'NOT_APPLICABLE'],
            'tpr_ir_schema_version' => '1.0', 'translator_version' => ReplayCompatibilityRegistry::TRANSLATOR_VERSION,
            'engine_version' => ReplayCompatibilityRegistry::ENGINE_VERSION, 'rounding_policy' => ['scale' => 6, 'mode' => 'HALF_UP'],
            'hit_policy' => 'PRIORITY', 'generated_grl' => 'rule grl', 'generated_grl_sha256' => hash('sha256', 'rule grl'),
            'original_output_sha256' => $outputHash, 'locked_at' => $instant, 'manifest_sha256' => str_repeat('0', 64),
        ]);
        $manifest->setRelation('output', $output);
        $manifest->manifest_sha256 = $validator->manifestHash($validator->export($manifest, $output));

        return [$manifest, $validator];
    }
}
