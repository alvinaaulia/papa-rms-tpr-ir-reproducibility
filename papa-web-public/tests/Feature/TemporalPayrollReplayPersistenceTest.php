<?php

namespace Tests\Feature;

use App\Models\MasterSalary;
use App\Models\Payroll\PayrollReplayRun;
use App\Models\Salary;
use App\Models\User;
use App\Services\TemporalReplay\CanonicalJson;
use App\Services\TemporalReplay\ReplayCompatibilityRegistry;
use App\Services\TemporalReplay\TemporalPayrollReplayService;
use App\Services\TypedPayrollRuleIrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use LogicException;
use Tests\TestCase;

class TemporalPayrollReplayPersistenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_locked_manifest_replays_without_salary_side_effect_or_current_state_query(): void
    {
        [$salary, $masterSalary] = $this->payrollRecords();
        [$calculation, $engineResponse] = $this->calculationFixture();
        $service = app(TemporalPayrollReplayService::class);
        $manifest = $service->captureOriginalExecution($salary, $masterSalary, $calculation);

        $this->assertNotNull($manifest->locked_at);
        $this->assertSame('VERIFIED', $service->verifyIntegrity($manifest) === [] ? 'INVALID' : 'VERIFIED');
        $salaryCount = Salary::count();
        Http::fake(function ($request) use ($manifest, $engineResponse) {
            $this->assertStringEndsWith('/replay', $request->url());
            $this->assertSame($manifest->facts_sha256, $request['expected_hashes']['facts_sha256']);
            $this->assertSame($manifest->execution_uuid, $request['execution_uuid']);

            $requestId = (string) $request['request_id'];
            $replayUuid = (string) $request['replay_uuid'];
            $laravelCorrelationId = (string) $request['laravel_correlation_id'];
            $translatorTraceId = '55555555-5555-4555-8555-555555555555';
            $gruleExecutionId = '66666666-6666-4666-8666-666666666666';
            $runtime = $engineResponse;
            $runtime['request_id'] = $requestId;
            $runtime['replay_uuid'] = $replayUuid;
            $runtime['laravel_correlation_id'] = $laravelCorrelationId;
            $runtime['translator_trace_id'] = $translatorTraceId;
            $runtime['grule_execution_id'] = $gruleExecutionId;
            $runtime['correlation_events'] = [[
                'event_id' => '77777777-7777-4777-8777-777777777777',
                'occurred_at' => now('UTC')->toISOString(), 'stage' => 'GO_HTTP', 'event' => 'RESPONSE_GENERATED',
                'request_id' => $requestId, 'execution_uuid' => $manifest->execution_uuid,
                'replay_uuid' => $replayUuid, 'laravel_correlation_id' => $laravelCorrelationId,
                'translator_trace_id' => $translatorTraceId, 'grule_execution_id' => $gruleExecutionId,
            ]];

            return Http::response($runtime, 200, ['X-Request-ID' => $requestId]);
        });

        $report = $service->replay($manifest, TemporalPayrollReplayService::MODE_STRICT, null, 'automated persistence verification');

        $this->assertSame('MATCHED', $report['status']);
        $this->assertSame(0, $report['difference_count']);
        $this->assertSame(0, $report['query_count']);
        $this->assertSame('RUNTIME_CORRELATED', $report['correlation_status']);
        $this->assertSame($salaryCount, Salary::count());
        $this->assertDatabaseCount('payroll_replay_runs', 1);
        $this->assertDatabaseCount('payroll_replay_differences', 0);
    }

    public function test_locked_manifest_cannot_be_mutated_and_corruption_fails_before_run_creation(): void
    {
        [$salary, $masterSalary] = $this->payrollRecords();
        [$calculation] = $this->calculationFixture();
        $service = app(TemporalPayrollReplayService::class);
        $manifest = $service->captureOriginalExecution($salary, $masterSalary, $calculation);

        try {
            $manifest->facts_sha256 = str_repeat('0', 64);
            $manifest->save();
            $this->fail('Locked manifest update was not rejected.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        DB::table('payroll_execution_manifests')->where('id', $manifest->getKey())->update(['facts_sha256' => str_repeat('0', 64)]);
        $corrupt = $manifest->fresh('output');
        try {
            $service->replay($corrupt);
            $this->fail('Corrupt manifest replay was not rejected.');
        } catch (\App\Exceptions\TemporalReplayException $exception) {
            $this->assertSame('REPLAY_HASH_MISMATCH', $exception->failureCode);
        }
        $this->assertSame(0, PayrollReplayRun::count());
    }

    public function test_real_go_engine_original_and_replay_match_after_current_salary_mutation(): void
    {
        config()->set('services.rule_engine.url', env('RULE_ENGINE_URL', 'http://127.0.0.1:8081'));
        try {
            if (!Http::timeout(3)->get(config('services.rule_engine.url').'/health')->ok()) {
                $this->markTestSkipped('Go rule engine is not ready.');
            }
        } catch (\Throwable) {
            $this->markTestSkipped('Go rule engine is not reachable.');
        }

        [$salary, $masterSalary] = $this->payrollRecords();
        $facts = [
            'employee' => [
                'status' => 'aktif', 'contract_type' => 'karyawan_tetap', 'has_npwp' => true,
                'ptkp_status' => 'TK/0', 'grade' => 'A', 'join_date' => '2020-01-01',
                'years_of_service' => 6, 'performance_score' => 90, 'basic_salary' => '5000000.00',
                'annual_bonus_eligible' => true, 'thr_eligible' => true,
            ],
            'attendance' => [
                'days_present' => 20, 'work_hours' => 160, 'work_minutes' => 9600,
                'days_absent' => 0, 'late_minutes' => 0, 'unpaid_leave_days' => 0,
                'overtime_minutes' => 0, 'overtime_hours' => 0,
            ],
            'rates' => ['bonus_rate' => '1000.00'],
            'components' => ['BASIC_SALARY' => '5000000.00'],
            'source' => ['resolved_rate_version_ids' => [7], 'resolved_tax_version_ids' => []],
        ];
        $definition = [[
            'conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'aktif']],
            'action' => ['type' => 'ADD_COMPONENT', 'code' => 'BONUS', 'formula' => 'rates.bonus_rate'],
            'meta' => ['priority' => 'HIGH', 'rule_version_id' => 42],
        ]];
        $payload = app(TypedPayrollRuleIrService::class)->buildExecutePayload($definition, $facts, ['BONUS' => 'EARNING'], 'temporal-real-engine-test');
        $canonical = app(CanonicalJson::class);
        $executionUuid = '33333333-3333-4333-8333-333333333333';
        $requestId = '44444444-4444-4444-8444-444444444444';
        $envelope = [
            'mode' => 'TEMPORAL_REPLAY', 'execution_uuid' => $executionUuid, 'request_id' => $requestId,
            'manifest_version' => '1.0', 'tpr_ir_schema_version' => '1.0',
            'facts_snapshot' => $payload['facts'], 'ruleset_snapshot' => $payload['ruleset'],
            'component_types_snapshot' => $payload['component_types'],
            'expected_hashes' => ['facts_sha256' => $canonical->sha256($payload['facts']), 'ruleset_sha256' => $canonical->sha256($payload['ruleset'])],
            'version_identities' => [
                'rule_version_ids' => [42], 'rate_version_ids' => [7], 'tax_version_ids' => [],
                'binding_status' => ['rule' => 'BOUND', 'rate' => 'BOUND', 'tax' => 'NOT_APPLICABLE'],
            ],
            'translator_version' => ReplayCompatibilityRegistry::TRANSLATOR_VERSION,
            'engine_version' => ReplayCompatibilityRegistry::ENGINE_VERSION,
            'rounding_policy' => ['scale' => 6, 'mode' => 'HALF_UP'],
        ];
        $originalResponse = Http::timeout(15)->post(config('services.rule_engine.url').'/replay', $envelope)->throw()->json();
        $calculation = [
            'payload' => $payload,
            'engine_response' => $originalResponse,
            'temporal' => [
                'execution_uuid' => $executionUuid, 'request_id' => $requestId,
                'facts_sha256' => data_get($originalResponse, 'provenance.facts_sha256'),
                'ruleset_sha256' => data_get($originalResponse, 'provenance.ruleset_sha256'),
                'rule_version_ids' => [42], 'rate_version_ids' => [7], 'tax_version_ids' => [],
                'translator_version' => ReplayCompatibilityRegistry::TRANSLATOR_VERSION,
                'engine_version' => ReplayCompatibilityRegistry::ENGINE_VERSION,
                'generated_grl_sha256' => $originalResponse['generated_grl_sha256'],
                'output_sha256' => $originalResponse['output_sha256'],
            ],
        ];
        $service = app(TemporalPayrollReplayService::class);
        $manifest = $service->captureOriginalExecution($salary, $masterSalary, $calculation);

        $masterSalary->update(['salary_amount' => '9999999.00']);
        $report = $service->replay($manifest, TemporalPayrollReplayService::MODE_STRICT, null, 'real engine temporal isolation');

        $this->assertSame('MATCHED', $report['status']);
        $this->assertSame(0, $report['difference_count']);
        $this->assertSame(0, $report['query_count']);
        $this->assertSame('5001000.000000', $report['engine_response']['summary']['net_salary']);
        $this->assertSame('9999999.00', $masterSalary->fresh()->salary_amount);
        $this->assertSame('5001000.00', $salary->fresh()->salary_amount);
    }

    private function payrollRecords(): array
    {
        $user = User::factory()->create(['role' => 'karyawan']);
        $masterSalary = MasterSalary::create(['id_user' => $user->id, 'salary_amount' => '5000000.00', 'status' => 'active']);
        $salary = Salary::create([
            'ID_master_salary' => $masterSalary->getKey(), 'salary_amount' => '5001000.00',
            'gross_salary' => '5001000.00', 'total_deductions' => '0.00', 'salary_date' => '2026-08-25',
            'calculation_facts' => [], 'rule_engine_result' => [],
        ]);

        return [$salary, $masterSalary];
    }

    private function calculationFixture(): array
    {
        $canonical = app(CanonicalJson::class);
        $executionUuid = '11111111-1111-4111-8111-111111111111';
        $requestId = '22222222-2222-4222-8222-222222222222';
        $facts = [
            'employee' => ['basic_salary' => '5000000.00', 'status' => 'active'],
            'rates' => ['bonus_rate' => '1000.00'],
            'source' => ['resolved_rate_version_ids' => [7], 'resolved_tax_version_ids' => []],
        ];
        $ruleset = [
            'schema_version' => '1.0', 'ruleset_id' => 'test', 'default_hit_policy' => 'PRIORITY',
            'rounding_policy' => ['scale' => 6, 'mode' => 'HALF_UP'],
            'field_catalog' => [], 'rules' => [['id' => 'r1', 'version_id' => 42]],
        ];
        $factsHash = $canonical->sha256($facts);
        $rulesHash = $canonical->sha256($ruleset);
        $components = [[
            'code' => 'BONUS', 'type' => 'EARNING', 'amount' => '1000.000000',
            'source_rule_id' => 'r1', 'source_rule_version_id' => 42,
            'contributor_rule_ids' => ['r1'], 'contributor_rule_version_ids' => [42],
        ]];
        $summary = ['basic_salary' => '5000000.000000', 'gross_salary' => '5001000.000000', 'total_deductions' => '0.000000', 'net_salary' => '5001000.000000'];
        $provenance = [
            'rule_version_ids' => [42], 'rate_version_ids' => [7], 'tax_version_ids' => [],
            'ruleset_sha256' => $rulesHash, 'facts_sha256' => $factsHash,
            'translator_version' => ReplayCompatibilityRegistry::TRANSLATOR_VERSION,
            'engine_version' => ReplayCompatibilityRegistry::ENGINE_VERSION,
            'request_id' => $requestId, 'execution_uuid' => $executionUuid,
        ];
        $grl = 'rule temporal_test "replay" salience 1 { when true then Retract("temporal_test"); }';
        $outputHash = $canonical->sha256(['components' => $components, 'summary' => $summary, 'provenance' => $provenance]);
        $engineResponse = [
            'mode' => 'TEMPORAL_REPLAY', 'execution_uuid' => $executionUuid, 'request_id' => $requestId,
            'components' => $components, 'summary' => $summary, 'provenance' => $provenance,
            'generated_grl' => $grl, 'generated_grl_sha256' => hash('sha256', $grl),
            'output_sha256' => $outputHash, 'matches_original_hash' => true,
        ];
        $calculation = [
            'payload' => ['schema_version' => '1.0', 'facts' => $facts, 'ruleset' => $ruleset, 'component_types' => ['BONUS' => 'EARNING']],
            'engine_response' => $engineResponse,
            'temporal' => [
                'execution_uuid' => $executionUuid, 'request_id' => $requestId,
                'facts_sha256' => $factsHash, 'ruleset_sha256' => $rulesHash,
                'rule_version_ids' => [42], 'rate_version_ids' => [7], 'tax_version_ids' => [],
                'translator_version' => ReplayCompatibilityRegistry::TRANSLATOR_VERSION,
                'engine_version' => ReplayCompatibilityRegistry::ENGINE_VERSION,
                'generated_grl' => $grl, 'generated_grl_sha256' => hash('sha256', $grl), 'output_sha256' => $outputHash,
            ],
        ];

        return [$calculation, $engineResponse];
    }
}
