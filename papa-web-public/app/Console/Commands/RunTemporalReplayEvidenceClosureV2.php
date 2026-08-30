<?php

namespace App\Console\Commands;

use App\Exceptions\TemporalReplayException;
use App\Models\MasterSalary;
use App\Models\Payroll\PayrollExecutionManifest;
use App\Models\Salary;
use App\Services\TemporalReplay\CanonicalJson;
use App\Services\TemporalReplay\ReplayCompatibilityRegistry;
use App\Services\TemporalReplay\TemporalPayrollReplayService;
use App\Services\TypedPayrollRuleIrService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class RunTemporalReplayEvidenceClosureV2 extends Command
{
    protected $signature = 'temporal-replay:evidence-v2
        {--output= : Absolute v2 run directory}
        {--v1-output= : Temporal v1 regression output inside the v2 run}
        {--run-id= : Canonical temporal-v2 run ID}
        {--started-at= : Canonical UTC start timestamp}
        {--repeat=2}';

    protected $description = 'Collect schema-ready Temporal Replay Evidence Closure v2 artifacts.';

    private string $outputDirectory;
    private string $runId;
    private CarbonImmutable $startedAt;
    private array $exactness;
    private array $differences = [];
    private array $versionResults = [];
    private array $caseIndex = [];
    private array $runtimeEvents = [];
    private array $forbiddenTraces = [];
    private array $roundingMetrics = [
        'raw_amount_exact_match' => ['matched' => 0, 'total' => 0],
        'rounding_decision_exact_match' => ['matched' => 0, 'total' => 0],
    ];
    private array $correlationSets = [];
    private array $manifestCreationLatencies = [];

    public function handle(
        TemporalPayrollReplayService $replay,
        TypedPayrollRuleIrService $translator,
        CanonicalJson $canonical
    ): int {
        $this->validateEnvironment();
        $this->outputDirectory = rtrim((string) $this->option('output'), '/\\');
        $v1Output = rtrim((string) $this->option('v1-output'), '/\\');
        $this->runId = (string) $this->option('run-id');
        $this->startedAt = CarbonImmutable::parse((string) $this->option('started-at'))->utc();
        $repeat = (int) $this->option('repeat');
        $this->validateRunProvenance($v1Output, $repeat);
        $this->exactness = $this->emptyExactness();
        $this->correlationSets = [
            'request_id' => [], 'replay_uuid' => [], 'laravel_correlation_id' => [],
            'go_request_id' => [], 'translator_trace_id' => [], 'grule_execution_id' => [], 'event_id' => [],
            'preflight_request_id' => [], 'preflight_replay_uuid' => [], 'preflight_laravel_correlation_id' => [],
        ];
        config(['temporal.research_trace' => true]);
        File::ensureDirectoryExists($this->outputDirectory.'/cases');

        $legacyResults = $this->readJsonLines($v1Output.'/replay-results.jsonl');
        $legacyCaseMetadata = [];
        foreach ($legacyResults as $record) {
            $legacyCaseMetadata[$record['case_id']] ??= [
                'category' => $record['category'],
                'expected_rejection' => $record['status'] === 'EXPECTED_REJECTION' ? $record['category'] : null,
            ];
        }
        $legacyManifests = PayrollExecutionManifest::with('output')->orderBy('id')->get();
        if ($legacyManifests->count() !== 408 || count($legacyCaseMetadata) !== 408) {
            throw new RuntimeException('Temporal v1 regression must provide exactly 408 manifests and case identities.');
        }

        $cases = [];
        foreach ($legacyManifests->values() as $index => $manifest) {
            $caseId = sprintf('TEMP-%03d', $index + 1);
            $meta = $legacyCaseMetadata[$caseId] ?? null;
            if ($meta === null) {
                throw new RuntimeException("Missing v1 metadata for {$caseId}.");
            }
            $cases[] = ['case_id' => $caseId, 'category' => $meta['category'], 'manifest' => $manifest, 'expected_rejection' => $meta['expected_rejection'], 'tax_scenario' => null];
        }
        $cases = array_merge($cases, $this->createTaxCases($translator, $canonical, $replay));

        $manifestStream = fopen($this->outputDirectory.'/temporal-execution-manifests.jsonl', 'wb');
        $resultStream = fopen($this->outputDirectory.'/replay-results.jsonl', 'wb');
        $runtimeStream = fopen($this->outputDirectory.'/runtime-correlation-events.jsonl', 'wb');
        $forbiddenStream = fopen($this->outputDirectory.'/forbidden-query-traces.jsonl', 'wb');
        if (!$manifestStream || !$resultStream || !$runtimeStream || !$forbiddenStream) {
            throw new RuntimeException('Unable to create v2 evidence streams.');
        }

        $supportedAttempts = 0;
        $matchedAttempts = 0;
        $rejectionAttempts = 0;
        $acceptedRejections = 0;
        $salaryBefore = $this->salaryState($canonical);
        try {
            foreach ($cases as $case) {
                /** @var PayrollExecutionManifest $manifest */
                $manifest = $case['manifest'];
                $manifestExport = $replay->verifyIntegrity($manifest);
                fwrite($manifestStream, $this->jsonLine($this->artifactEnvelope($case['case_id'], 'temporal-manifest.schema.json', $manifestExport)));
                if ($case['expected_rejection'] === null) {
                    [$attempts, $matched] = $this->processSupportedCase($case, $repeat, $replay, $canonical, $resultStream, $runtimeStream, $forbiddenStream);
                    $supportedAttempts += $attempts;
                    $matchedAttempts += $matched;
                } else {
                    [$attempts, $accepted] = $this->processRejectedCase($case, $repeat, $replay, $resultStream);
                    $rejectionAttempts += $attempts;
                    $acceptedRejections += $accepted;
                }
            }
        } finally {
            fclose($manifestStream);
            fclose($resultStream);
            fclose($runtimeStream);
            fclose($forbiddenStream);
        }
        $salaryAfter = $this->salaryState($canonical);

        $independentWaves = $this->runIndependentWaves($cases[0]['manifest'], $translator, $replay, $canonical);
        $cumulativeWaves = $this->cumulativeWaves($v1Output);
        $performance = $this->observePerformance($cases, $replay);
        $finishedAt = CarbonImmutable::now('UTC');
        $exactness = $this->finalizeExactness();
        $correlation = $this->correlationSummary($supportedAttempts, $rejectionAttempts, $performance);
        $time = [
            'artifact_version' => '2.0', 'run_id' => $this->runId,
            'started_at' => $this->startedAt->format('Y-m-d\TH:i:s\Z'),
            'finished_at' => $finishedAt->format('Y-m-d\TH:i:s.u\Z'),
            'canonical_timezone' => 'UTC', 'local_timezone' => config('app.timezone'),
        ];

        $allPass = $matchedAttempts === $supportedAttempts
            && $acceptedRejections === $rejectionAttempts
            && $this->differences === []
            && $salaryBefore === $salaryAfter
            && collect($independentWaves)->every(fn (array $wave) => $wave['result'] === 'PASS')
            && collect($cumulativeWaves)->every(fn (array $wave) => $wave['result'] === 'PASS')
            && $correlation['result'] === 'PASS';

        $summary = [
            'artifact_version' => '2.0', 'run_id' => $this->runId, 'status' => $allPass ? 'PASS' : 'FAIL',
            'case_count' => count($cases), 'repeat_count' => $repeat,
            'supported_replay_attempts' => $supportedAttempts, 'matched_replay_attempts' => $matchedAttempts,
            'expected_rejection_attempts' => $rejectionAttempts, 'accepted_rejection_attempts' => $acceptedRejections,
            'independent_wave_count' => count($independentWaves), 'cumulative_wave_count' => count($cumulativeWaves),
            'salary_state_sha256_before' => $salaryBefore, 'salary_state_sha256_after' => $salaryAfter,
            'exactness' => $exactness['exactness'], 'correlation' => $correlation,
            'started_at' => $time['started_at'], 'finished_at' => $time['finished_at'],
            'oracle_status' => 'NOT_AUTHORITATIVE_BUSINESS_ORACLE',
            'domain_validation' => 'DOMAIN_VALIDATION_PENDING',
        ];

        $this->writeJson('experiment-summary-v2.json', $summary);
        $this->writeJson('temporal-exactness-metrics.json', $exactness);
        $this->writeJson('version-applicability-results.json', $this->versionResults);
        $this->writeJson('replay-differences.json', $this->differences);
        $this->writeJson('independent-mutation-waves.json', $independentWaves);
        $this->writeJson('cumulative-mutation-waves-v2.json', $cumulativeWaves);
        $this->writeJson('temporal-case-index.json', [
            'artifact_version' => '2.0', 'run_id' => $this->runId, 'generated_at' => now('UTC')->toISOString(),
            'case_count' => count($this->caseIndex), 'cases' => $this->caseIndex,
        ]);
        $this->writeJson('rounding-observability-results.json', $this->roundingMetrics);
        $this->writeJson('performance-observation-raw.json', $performance);
        $this->writeJson('runtime-correlation-summary.json', $correlation);
        $this->writeJson('time-provenance.json', $time);
        $this->writeJson('tax-version-cases.json', array_values(array_map(
            fn (array $case) => ['case_id' => $case['case_id'], 'scenario' => $case['tax_scenario'], 'expected_rejection' => $case['expected_rejection']],
            array_filter($cases, fn (array $case) => $case['tax_scenario'] !== null)
        )));

        $this->info(json_encode($summary, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return $allPass ? self::SUCCESS : self::FAILURE;
    }

    private function processSupportedCase(
        array $case,
        int $repeat,
        TemporalPayrollReplayService $replay,
        CanonicalJson $canonical,
        $resultStream,
        $runtimeStream,
        $forbiddenStream
    ): array {
        /** @var PayrollExecutionManifest $manifest */
        $manifest = $case['manifest'];
        $caseDirectory = $this->outputDirectory.'/cases/'.$case['case_id'];
        File::ensureDirectoryExists($caseDirectory.'/attempts');
        $manifestExport = $replay->verifyIntegrity($manifest);
        $originalOutput = [
            'components' => $manifest->output->components_snapshot,
            'summary' => $manifest->output->summary_snapshot,
            'provenance' => $manifest->output->provenance_snapshot,
            'output_sha256' => $manifest->output->output_sha256,
            'engine_response' => $manifest->output->engine_response_snapshot,
        ];
        $this->writeCaseArtifact($caseDirectory, $case['case_id'], 'manifest.json', 'temporal-manifest.schema.json', $manifestExport);
        $this->writeCaseArtifact($caseDirectory, $case['case_id'], 'original-output.json', 'original-output.schema.json', $originalOutput);

        $matched = 0;
        $reports = [];
        $caseSalaryBefore = null;
        $caseSalaryAfter = null;
        for ($iteration = 1; $iteration <= $repeat; $iteration++) {
            $attemptDirectory = $caseDirectory.'/attempts/repeat-'.$iteration;
            File::ensureDirectoryExists($attemptDirectory);
            $before = $this->salaryState($canonical);
            $caseSalaryBefore ??= $before;
            $report = $replay->replay($manifest, TemporalPayrollReplayService::MODE_STRICT, null, "v2 case {$case['case_id']} repeat {$iteration}");
            $after = $this->salaryState($canonical);
            $caseSalaryAfter = $after;
            $reports[] = $report;
            $sideEffect = [
                'salary_state_sha256_before' => $before, 'salary_state_sha256_after' => $after,
                'salary_side_effect_count' => $before === $after ? 0 : 1, 'result' => $before === $after ? 'PASS' : 'FAIL',
            ];
            $isMatched = $report['status'] === 'MATCHED'
                && $report['difference_count'] === 0
                && data_get($report, 'forbidden_lookup_trace.forbidden_lookup_count') === 0
                && $sideEffect['result'] === 'PASS';
            if ($isMatched) {
                $matched++;
            }
            $this->aggregateComparison($report['comparator_result']);
            $this->aggregateApplicability($case['case_id'], $iteration, $report['version_applicability']);
            $this->aggregateRounding(
                (array) data_get($originalOutput, 'engine_response.rounding_trace', []),
                (array) ($report['rounding_trace'] ?? [])
            );
            $this->collectCorrelation($case['case_id'], $iteration, $report, $runtimeStream);
            $forbidden = [
                'case_id' => $case['case_id'], 'repeat' => $iteration,
                'forbidden_lookup_count' => (int) data_get($report, 'forbidden_lookup_trace.forbidden_lookup_count', -1),
                'observed_queries' => (array) data_get($report, 'forbidden_lookup_trace.observed_queries', []),
                'blocked_calls' => (array) data_get($report, 'forbidden_lookup_trace.blocked_calls', []),
                'result' => data_get($report, 'forbidden_lookup_trace.result', 'FAIL'),
            ];
            $this->forbiddenTraces[] = $forbidden;
            fwrite($forbiddenStream, $this->jsonLine($this->artifactEnvelope($case['case_id'], 'forbidden-lookup-trace.schema.json', $forbidden)));

            $record = [
                'repeat' => $iteration, 'category' => $case['category'], 'status' => $isMatched ? 'MATCHED' : 'FAIL',
                'replay_uuid' => $report['replay_uuid'], 'request_id' => $report['request_id'],
                'laravel_correlation_id' => $report['laravel_correlation_id'], 'go_request_id' => $report['go_request_id'],
                'translator_trace_id' => $report['translator_trace_id'], 'grule_execution_id' => $report['grule_execution_id'],
                'output_sha256' => $report['replay_output_sha256'], 'difference_count' => $report['difference_count'],
                'forbidden_lookup_count' => $forbidden['forbidden_lookup_count'], 'salary_side_effect_count' => $sideEffect['salary_side_effect_count'],
                'comparator_result' => $report['comparator_result'], 'version_applicability' => $report['version_applicability'],
                'stage_latencies_microseconds' => $report['stage_latencies_microseconds'],
            ];
            fwrite($resultStream, $this->jsonLine($this->artifactEnvelope($case['case_id'], 'replay-result.schema.json', $record)));
            $this->writeCaseArtifact($attemptDirectory, $case['case_id'], 'replay-request.json', 'replay-request.schema.json', $report['replay_request']);
            $this->writeCaseArtifact($attemptDirectory, $case['case_id'], 'replay-response.json', 'replay-response.schema.json', $report['engine_response']);
            $this->writeCaseArtifact($attemptDirectory, $case['case_id'], 'comparator-result.json', 'comparator-result.schema.json', $report['comparator_result']);
            $this->writeCaseArtifact($attemptDirectory, $case['case_id'], 'version-applicability.json', 'version-applicability.schema.json', $report['version_applicability']);
            $this->writeCaseArtifact($attemptDirectory, $case['case_id'], 'forbidden-query-trace.json', 'forbidden-lookup-trace.schema.json', $forbidden);
            $this->writeCaseArtifact($attemptDirectory, $case['case_id'], 'side-effect-check.json', 'side-effect-result.schema.json', $sideEffect);
            $this->writeCorrelationJsonl($attemptDirectory.'/correlation-events.jsonl', $case['case_id'], (array) $report['runtime_correlation_events']);
        }

        $first = $reports[0];
        $aggregateComparator = [
            'status' => $matched === $repeat ? 'MATCHED' : 'MISMATCHED', 'repeat_count' => $repeat,
            'matched_repeats' => $matched, 'attempts' => array_map(fn (array $report) => $report['comparator_result'], $reports),
        ];
        $sideEffectAggregate = [
            'salary_state_sha256_before' => $caseSalaryBefore, 'salary_state_sha256_after' => $caseSalaryAfter,
            'salary_side_effect_count' => $caseSalaryBefore === $caseSalaryAfter ? 0 : 1,
            'result' => $caseSalaryBefore === $caseSalaryAfter ? 'PASS' : 'FAIL',
        ];
        $this->writeCaseArtifact($caseDirectory, $case['case_id'], 'replay-request.json', 'replay-request.schema.json', $first['replay_request']);
        $this->writeCaseArtifact($caseDirectory, $case['case_id'], 'replay-response.json', 'replay-response.schema.json', $first['engine_response']);
        $this->writeCaseArtifact($caseDirectory, $case['case_id'], 'comparator-result.json', 'comparator-result.schema.json', $aggregateComparator);
        $this->writeCaseArtifact($caseDirectory, $case['case_id'], 'version-applicability.json', 'version-applicability.schema.json', $first['version_applicability']);
        $this->writeCaseArtifact($caseDirectory, $case['case_id'], 'forbidden-query-trace.json', 'forbidden-lookup-trace.schema.json', $this->forbiddenTraces[array_key_last($this->forbiddenTraces)]);
        $this->writeCaseArtifact($caseDirectory, $case['case_id'], 'side-effect-check.json', 'side-effect-result.schema.json', $sideEffectAggregate);
        $allEvents = array_merge(...array_map(fn (array $report) => (array) $report['runtime_correlation_events'], $reports));
        $this->writeCorrelationJsonl($caseDirectory.'/correlation-events.jsonl', $case['case_id'], $allEvents);
        $this->writeArtifactHashes($caseDirectory, $case['case_id']);
        $this->caseIndex[] = [
            'case_id' => $case['case_id'], 'category' => $case['category'], 'status' => $matched === $repeat ? 'MATCHED' : 'MISMATCHED',
            'version_applicability' => $first['version_applicability'], 'artifact_path' => 'cases/'.$case['case_id'],
            'output_sha256' => $first['replay_output_sha256'], 'request_id' => $first['request_id'],
            'mutation_wave' => null,
        ];
        $this->exactness['case']['total'] += $repeat;
        $this->exactness['case']['matched'] += $matched;
        return [$repeat, $matched];
    }

    private function processRejectedCase(array $case, int $repeat, TemporalPayrollReplayService $replay, $resultStream): array
    {
        /** @var PayrollExecutionManifest $manifest */
        $manifest = $case['manifest'];
        $caseDirectory = $this->outputDirectory.'/cases/'.$case['case_id'];
        File::ensureDirectoryExists($caseDirectory);
        [$probe, $expectedCode, $mutation] = $this->rejectionProbe($manifest, $case['expected_rejection']);
        $accepted = 0;
        $actualErrors = [];
        $firstPreflight = null;
        for ($iteration = 1; $iteration <= $repeat; $iteration++) {
            $preflight = [
                'replay_uuid' => (string) Str::uuid(), 'request_id' => (string) Str::uuid(),
                'laravel_correlation_id' => (string) Str::uuid(), 'stage' => 'LARAVEL_PREFLIGHT',
            ];
            $firstPreflight ??= $preflight;
            foreach (['request_id', 'replay_uuid', 'laravel_correlation_id'] as $field) {
                $set = 'preflight_'.$field;
                $value = $preflight[$field];
                if (!Str::isUuid($value)
                    || isset($this->correlationSets[$field][$value])
                    || isset($this->correlationSets[$set][$value])) {
                    throw new RuntimeException("Missing or duplicate preflight {$field} for {$case['case_id']} repeat {$iteration}.");
                }
                $this->correlationSets[$set][$value] = true;
            }
            try {
                $replay->replay($probe, TemporalPayrollReplayService::MODE_STRICT, null, "v2 rejection {$case['case_id']}");
                $actual = ['error_code' => 'NOT_REJECTED', 'path' => null, 'message' => 'Invalid artifact was accepted.'];
            } catch (TemporalReplayException $exception) {
                $actual = $exception->toArray();
            }
            if ($actual['error_code'] === $expectedCode) {
                $accepted++;
            }
            $actualErrors[] = $actual;
            $record = [
                'repeat' => $iteration, 'category' => $case['category'],
                'status' => $actual['error_code'] === $expectedCode ? 'EXPECTED_REJECTION' : 'FAIL',
                'preflight_correlation' => $preflight, 'expected_error_code' => $expectedCode, 'actual_error' => $actual,
            ];
            fwrite($resultStream, $this->jsonLine($this->artifactEnvelope($case['case_id'], 'replay-result.schema.json', $record)));
        }
        $invalid = ['original_manifest_sha256' => $manifest->manifest_sha256, 'mutation' => $mutation];
        $expected = ['error_code' => $expectedCode, 'repeat_count' => $repeat];
        $comparison = ['status' => $accepted === $repeat ? 'EXPECTED_REJECTION' : 'FAIL', 'accepted' => $accepted, 'total' => $repeat];
        $this->writeCaseArtifact($caseDirectory, $case['case_id'], 'invalid-manifest.json', 'temporal-manifest.schema.json', $invalid);
        $this->writeCaseArtifact($caseDirectory, $case['case_id'], 'expected-error.json', 'replay-response.schema.json', $expected);
        $this->writeCaseArtifact($caseDirectory, $case['case_id'], 'actual-error.json', 'replay-response.schema.json', ['errors' => $actualErrors]);
        $this->writeCaseArtifact($caseDirectory, $case['case_id'], 'rejection-comparison.json', 'comparator-result.schema.json', $comparison);
        $this->writeArtifactHashes($caseDirectory, $case['case_id']);
        $this->caseIndex[] = [
            'case_id' => $case['case_id'], 'category' => $case['category'], 'status' => $comparison['status'],
            'version_applicability' => null, 'artifact_path' => 'cases/'.$case['case_id'], 'output_sha256' => null,
            'request_id' => $firstPreflight['request_id'] ?? null, 'mutation_wave' => null,
        ];
        return [$repeat, $accepted];
    }

    private function createTaxCases(
        TypedPayrollRuleIrService $translator,
        CanonicalJson $canonical,
        TemporalPayrollReplayService $replay
    ): array {
        $scenarios = [
            ['tax_v1_active', null, true],
            ['tax_v2_published_after_original', null, true],
            ['tax_effective_from_boundary', null, true],
            ['tax_effective_to_boundary', null, true],
            ['historical_tax_version_no_longer_active', null, true],
            ['current_tax_version_removed', null, true],
            ['tax_version_hash_corrupted', 'corrupt_tax_hash', true],
            ['tax_identity_missing', 'missing_tax_identity', true],
            ['manual_override_not_applicable', null, false],
            ['mixed_versioned_tax_dataset', null, true],
        ];
        $master = MasterSalary::query()->firstOrFail();
        $cases = [];
        foreach ($scenarios as $index => [$scenario, $rejection, $versioned]) {
            $caseId = sprintf('TAX-V2-%03d', $index + 1);
            $cases[] = [
                'case_id' => $caseId, 'category' => $scenario,
                'manifest' => $this->createTaxOriginal($caseId, $scenario, $versioned, $index + 1, $master, $translator, $canonical, $replay),
                'expected_rejection' => $rejection, 'tax_scenario' => $scenario,
            ];
        }
        return $cases;
    }

    private function createTaxOriginal(
        string $caseId,
        string $scenario,
        bool $versioned,
        int $sequence,
        MasterSalary $master,
        TypedPayrollRuleIrService $translator,
        CanonicalJson $canonical,
        TemporalPayrollReplayService $replay
    ): PayrollExecutionManifest {
        $basic = '5000000';
        $taxIds = $versioned ? [9000 + $sequence] : [];
        $facts = [
            'employee' => [
                'status' => 'aktif', 'contract_type' => 'karyawan_tetap', 'has_npwp' => true, 'ptkp_status' => 'TK/0',
                'grade' => 'TAX-V2', 'join_date' => '2020-01-01', 'years_of_service' => 6,
                'performance_score' => 80, 'basic_salary' => $basic, 'annual_bonus_eligible' => true, 'thr_eligible' => true,
            ],
            'attendance' => [
                'days_present' => 20, 'work_hours' => 160, 'work_minutes' => 9600, 'days_absent' => 0,
                'late_minutes' => 0, 'unpaid_leave_days' => 0, 'overtime_minutes' => 0, 'overtime_hours' => 0,
            ],
            'rates' => ['bonus_rate' => '10000.123456', 'tax_flat_amount' => (string) (50000 + $sequence).'.555555'],
            'components' => ['BASIC_SALARY' => $basic],
            'source' => [
                'resolved_rate_version_ids' => [7000 + $sequence], 'resolved_tax_version_ids' => $taxIds,
                'tax_mode' => $versioned ? 'versioned_configuration' : 'manual_override', 'tax_temporal_scenario' => $scenario,
                'tax_effective_from' => '2026-01-01', 'tax_effective_to' => '2026-12-31',
            ],
        ];
        $definitions = [
            ['conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'aktif']], 'action' => ['type' => 'ADD_COMPONENT', 'code' => 'BONUS', 'formula' => 'rates.bonus_rate'], 'meta' => ['priority' => 'HIGH', 'rule_version_id' => 8000 + $sequence * 2]],
            ['conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'aktif']], 'action' => ['type' => 'ADD_COMPONENT', 'code' => 'TAX_DEDUCTION', 'formula' => 'rates.tax_flat_amount'], 'meta' => ['priority' => 'NORMAL', 'rule_version_id' => 8001 + $sequence * 2]],
        ];
        $payload = $translator->buildExecutePayload($definitions, $facts, ['BONUS' => 'EARNING', 'TAX_DEDUCTION' => 'DEDUCTION'], 'temporal-'.$caseId);
        $executionUuid = (string) Str::uuid();
        $requestId = (string) Str::uuid();
        $ruleIds = collect($payload['ruleset']['rules'])->pluck('version_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $envelope = [
            'mode' => 'TEMPORAL_REPLAY', 'execution_uuid' => $executionUuid, 'request_id' => $requestId,
            'manifest_version' => ReplayCompatibilityRegistry::MANIFEST_VERSION, 'tpr_ir_schema_version' => '1.0',
            'facts_snapshot' => $payload['facts'], 'ruleset_snapshot' => $payload['ruleset'], 'component_types_snapshot' => $payload['component_types'],
            'expected_hashes' => ['facts_sha256' => $canonical->sha256($payload['facts']), 'ruleset_sha256' => $canonical->sha256($payload['ruleset'])],
            'version_identities' => [
                'rule_version_ids' => $ruleIds, 'rate_version_ids' => [7000 + $sequence], 'tax_version_ids' => $taxIds,
                'binding_status' => ['rule' => 'BOUND', 'rate' => 'BOUND', 'tax' => $versioned ? 'BOUND' : 'NOT_APPLICABLE'],
            ],
            'translator_version' => ReplayCompatibilityRegistry::TRANSLATOR_VERSION,
            'engine_version' => ReplayCompatibilityRegistry::ENGINE_VERSION,
            'rounding_policy' => ['scale' => 6, 'mode' => 'HALF_UP'], 'research_trace' => true,
        ];
        $endpoint = rtrim((string) config('services.rule_engine.url', 'http://127.0.0.1:8081'), '/').'/replay';
        $response = Http::timeout(15)->acceptJson()->withHeaders(['X-Request-ID' => $requestId])
            ->withBody($canonical->encode($envelope), 'application/json')->post($endpoint);
        $response->throw();
        $engine = $response->json();
        $salary = Salary::create([
            'ID_master_salary' => $master->getKey(), 'salary_amount' => $engine['summary']['net_salary'],
            'gross_salary' => $engine['summary']['gross_salary'], 'total_deductions' => $engine['summary']['total_deductions'],
            'calculation_facts' => $facts, 'rule_engine_result' => $engine,
            'salary_date' => CarbonImmutable::parse('2027-01-31')->addMonths($sequence - 1)->endOfMonth()->toDateString(),
        ]);
        $calculation = [
            'payload' => $payload, 'engine_response' => $engine,
            'temporal' => [
                'execution_uuid' => $executionUuid, 'request_id' => $requestId,
                'facts_sha256' => data_get($engine, 'provenance.facts_sha256'), 'ruleset_sha256' => data_get($engine, 'provenance.ruleset_sha256'),
                'rule_version_ids' => $ruleIds, 'rate_version_ids' => [7000 + $sequence], 'tax_version_ids' => $taxIds,
                'translator_version' => ReplayCompatibilityRegistry::TRANSLATOR_VERSION,
                'engine_version' => ReplayCompatibilityRegistry::ENGINE_VERSION,
                'generated_grl_sha256' => $engine['generated_grl_sha256'], 'output_sha256' => $engine['output_sha256'],
            ],
        ];
        $started = hrtime(true);
        $manifest = $replay->captureOriginalExecution($salary, $master, $calculation);
        $this->manifestCreationLatencies[] = intdiv(hrtime(true) - $started, 1000);
        return $manifest;
    }

    private function rejectionProbe(PayrollExecutionManifest $manifest, string $kind): array
    {
        $probe = $manifest->replicate();
        $probe->setRelation('output', $kind === 'missing_output' ? null : $manifest->output);
        return match ($kind) {
            'corrupt_snapshot' => [tap($probe, fn ($item) => $item->facts_snapshot = ['corrupt' => true]), 'REPLAY_HASH_MISMATCH', ['facts_snapshot' => 'corrupted']],
            'missing_version_identity' => [tap($probe, fn ($item) => $item->rule_version_ids = []), 'REPLAY_VERSION_MISSING', ['rule_version_ids' => []]],
            'unsupported_schema' => [tap($probe, fn ($item) => $item->manifest_version = '2.0'), 'REPLAY_SCHEMA_UNSUPPORTED', ['manifest_version' => '2.0']],
            'missing_output' => [$probe, 'REPLAY_MANIFEST_INVALID', ['output' => null]],
            'corrupt_tax_hash' => [tap($probe, function ($item): void {
                $facts = $item->facts_snapshot;
                $facts['source']['resolved_tax_version_ids'] = [999999];
                $item->facts_snapshot = $facts;
            }), 'REPLAY_HASH_MISMATCH', ['facts_snapshot.source.resolved_tax_version_ids' => [999999]]],
            'missing_tax_identity' => [tap($probe, fn ($item) => $item->tax_version_ids = []), 'REPLAY_VERSION_MISSING', ['tax_version_ids' => []]],
            default => throw new RuntimeException("Unknown rejection probe {$kind}."),
        };
    }

    private function runIndependentWaves(
        PayrollExecutionManifest $sentinel,
        TypedPayrollRuleIrService $translator,
        TemporalPayrollReplayService $replay,
        CanonicalJson $canonical
    ): array {
        $endpoint = rtrim((string) config('services.rule_engine.url', 'http://127.0.0.1:8081'), '/');
        $waves = [];
        DB::beginTransaction();
        try {
            $ruleId = DB::table('rules')->insertGetId(['name' => 'V2 independent baseline rule', 'created_at' => now(), 'updated_at' => now()]);
            $ruleVersionId = DB::table('rule_versions')->insertGetId([
                'rule_id' => $ruleId, 'version' => 1, 'status' => 'ACTIVE', 'approval_status' => 'APPROVED',
                'definition' => json_encode(['formula' => 'rates.bonus_rate'], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $rateId = DB::table('payroll_rate_settings')->insertGetId([
                'rate_key' => 'v2_independent_bonus', 'version' => 1, 'rate_name' => 'V2 independent bonus',
                'rate_value' => '10000.123456', 'rate_type' => 'EARNING', 'unit' => 'IDR',
                'effective_from' => '2026-01-01', 'is_active' => true, 'approval_status' => 'APPROVED',
                'status' => 'ACTIVE', 'created_at' => now(), 'updated_at' => now(),
            ], 'rate_setting_id');
            $taxId = DB::table('company_taxes')->insertGetId([
                'tax_code' => 'V2_INDEPENDENT_TAX', 'version' => 1, 'tax_name' => 'V2 independent tax',
                'tax_type' => 'PPH21', 'calculation_method' => 'FIXED', 'tax_rate' => '1.0000',
                'income_min' => '0', 'effective_date' => '2026-01-01', 'is_active' => true,
                'approval_status' => 'APPROVED', 'version_status' => 'ACTIVE',
                'created_at' => now(), 'updated_at' => now(),
            ], 'tax_id');
            $master = MasterSalary::query()->firstOrFail();
            $facts = [
                'employee' => [
                    'status' => 'aktif', 'contract_type' => 'karyawan_tetap', 'has_npwp' => true,
                    'ptkp_status' => 'TK/0', 'grade' => 'V2', 'join_date' => '2020-01-01',
                    'years_of_service' => 6, 'performance_score' => 80, 'basic_salary' => '5000000.123456',
                    'annual_bonus_eligible' => true, 'thr_eligible' => true,
                ],
                'attendance' => [
                    'days_present' => 20, 'work_hours' => 160, 'work_minutes' => 9600, 'days_absent' => 0,
                    'late_minutes' => 10, 'unpaid_leave_days' => 0, 'overtime_minutes' => 0, 'overtime_hours' => 0,
                ],
                'rates' => [
                    'bonus_rate' => '10000.123456', 'late_deduction_per_minute' => '500.123456',
                    'tax_flat_amount' => '50000.555555',
                ],
                'components' => ['BASIC_SALARY' => '5000000.123456'],
                'source' => ['resolved_rate_version_ids' => [$rateId], 'resolved_tax_version_ids' => [$taxId]],
            ];
            $definitions = [
                ['conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'aktif']], 'action' => ['type' => 'ADD_COMPONENT', 'code' => 'BONUS', 'formula' => 'rates.bonus_rate'], 'meta' => ['priority' => 'HIGH', 'rule_version_id' => $ruleVersionId]],
                ['conditions' => [['field' => 'attendance.late_minutes', 'operator' => '>', 'value' => 0]], 'action' => ['type' => 'ADD_COMPONENT', 'code' => 'LATE_DEDUCTION', 'formula' => 'attendance.late_minutes * rates.late_deduction_per_minute'], 'meta' => ['priority' => 'NORMAL', 'rule_version_id' => $ruleVersionId + 100000]],
                ['conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'aktif']], 'action' => ['type' => 'ADD_COMPONENT', 'code' => 'TAX_DEDUCTION', 'formula' => 'rates.tax_flat_amount'], 'meta' => ['priority' => 'LOW', 'rule_version_id' => $ruleVersionId + 200000]],
            ];
            $basePayload = $translator->buildExecutePayload(
                $definitions,
                $facts,
                ['BONUS' => 'EARNING', 'LATE_DEDUCTION' => 'DEDUCTION', 'TAX_DEDUCTION' => 'DEDUCTION'],
                'v2-independent-baseline'
            );
            $descriptions = [
                1 => ['rule_formula_and_version_changed', ['formula_delta' => '1000.000001']],
                2 => ['rate_version_changed', ['new_rate' => '25000.654321']],
                3 => ['tax_version_changed', ['new_tax_flat_amount' => '75000.777777']],
                4 => ['employee_salary_and_contract_changed', ['salary' => '9999999.999999', 'contract' => 'inactive']],
                5 => ['rounding_policy_changed', ['from_scale' => 6, 'to_scale' => 2, 'mode' => 'HALF_UP']],
                6 => ['current_rule_disabled', ['disabled_rule_id' => $ruleId]],
                7 => ['translator_or_engine_compatibility_changed', ['schema_version' => '2.0']],
                8 => ['current_attendance_corrected', ['late_minutes_from' => 10, 'late_minutes_to' => 0]],
                9 => ['current_tax_configuration_removed', ['tax_id' => $taxId]],
                10 => ['current_rate_reference_unavailable', ['rate_id' => $rateId]],
            ];
            $baselineHashes = [];
            foreach ($descriptions as $number => [$mutationName, $parameters]) {
                DB::beginTransaction();
                try {
                    $currentFacts = $basePayload['facts'];
                    $currentRules = $basePayload['ruleset'];
                    $componentTypes = $basePayload['component_types'];
                    $baselineState = $this->independentStateHash($canonical, $ruleId, $rateId, $taxId, $master, $currentFacts, $currentRules, $componentTypes);
                    $baselineHashes[] = $baselineState;
                    $baselineExecution = $this->executeCurrent($currentFacts, $currentRules, $componentTypes, $canonical, $endpoint);
                    if ($baselineExecution['status'] !== 'SUCCESS') {
                        throw new RuntimeException("Independent wave {$number} baseline is not valid.");
                    }
                    switch ($number) {
                        case 1:
                            DB::table('rule_versions')->where('id', $ruleVersionId)->update(['version' => 2, 'definition' => json_encode(['formula' => 'rates.bonus_rate + 1000.000001'], JSON_THROW_ON_ERROR)]);
                            $currentRules['rules'][0]['version_id'] = $ruleVersionId + 1;
                            $currentRules['rules'][0]['actions'][0]['formula']['expression'] = 'rates.bonus_rate + 1000.000001';
                            break;
                        case 2:
                            DB::table('payroll_rate_settings')->where('rate_setting_id', $rateId)->update(['version' => 2, 'rate_value' => '25000.654321']);
                            $currentFacts['rates']['bonus_rate'] = '25000.654321';
                            break;
                        case 3:
                            DB::table('company_taxes')->where('tax_id', $taxId)->update(['version' => 2, 'tax_rate' => '2.0000']);
                            $currentFacts['rates']['tax_flat_amount'] = '75000.777777';
                            break;
                        case 4:
                            $master->update(['salary_amount' => '9999999.999999', 'status' => 'inactive']);
                            $currentFacts['employee']['basic_salary'] = '9999999.999999';
                            $currentFacts['employee']['status'] = 'inactive';
                            $currentFacts['employee']['contract_type'] = 'inactive';
                            $currentFacts['components']['BASIC_SALARY'] = '9999999.999999';
                            break;
                        case 5:
                            $currentRules['rounding_policy']['scale'] = 2;
                            break;
                        case 6:
                            DB::table('rule_versions')->where('id', $ruleVersionId)->update(['status' => 'INACTIVE']);
                            $currentRules['rules'] = [];
                            break;
                        case 7:
                            $currentRules['schema_version'] = '2.0';
                            break;
                        case 8:
                            $currentFacts['attendance']['late_minutes'] = 0;
                            break;
                        case 9:
                            DB::table('company_taxes')->where('tax_id', $taxId)->update(['is_active' => false, 'version_status' => 'INACTIVE']);
                            $currentFacts['rates']['tax_flat_amount'] = '0';
                            break;
                        case 10:
                            DB::table('payroll_rate_settings')->where('rate_setting_id', $rateId)->update(['is_active' => false, 'status' => 'INACTIVE']);
                            $currentFacts['rates']['bonus_rate'] = 'UNAVAILABLE';
                            break;
                    }
                    $mutatedState = $this->independentStateHash($canonical, $ruleId, $rateId, $taxId, $master, $currentFacts, $currentRules, $componentTypes);
                    $mutatedExecution = $this->executeCurrent($currentFacts, $currentRules, $componentTypes, $canonical, $endpoint);
                    $salaryBefore = $this->salaryState($canonical);
                    $historical = $replay->replay($sentinel, TemporalPayrollReplayService::MODE_STRICT, null, sprintf('independent wave %02d', $number));
                    $salaryAfter = $this->salaryState($canonical);
                    $changed = $canonical->sha256($baselineExecution) !== $canonical->sha256($mutatedExecution);
                    $pass = $baselineState !== $mutatedState && $changed
                        && $historical['status'] === 'MATCHED' && $historical['difference_count'] === 0
                        && (int) data_get($historical, 'forbidden_lookup_trace.forbidden_lookup_count', -1) === 0
                        && $salaryBefore === $salaryAfter;
                    $waves[] = [
                        'wave_id' => sprintf('I-WAVE-%02d', $number), 'baseline_state_sha256' => $baselineState,
                        'mutation' => $mutationName, 'mutation_parameters' => $parameters,
                        'mutated_state_sha256' => $mutatedState, 'baseline_current_execution' => $baselineExecution,
                        'mutated_current_execution' => $mutatedExecution,
                        'historical_replay_result' => [
                            'status' => $historical['status'], 'output_sha256' => $historical['replay_output_sha256'],
                            'request_id' => $historical['request_id'], 'replay_uuid' => $historical['replay_uuid'],
                        ],
                        'forbidden_query_count' => (int) data_get($historical, 'forbidden_lookup_trace.forbidden_lookup_count', -1),
                        'salary_side_effect_count' => $salaryBefore === $salaryAfter ? 0 : 1,
                        'result' => $pass ? 'PASS' : 'FAIL',
                    ];
                } finally {
                    DB::rollBack();
                    $master->refresh();
                }
            }
            if (count(array_unique($baselineHashes)) !== 1) {
                throw new RuntimeException('Independent mutation waves did not start from one identical baseline state.');
            }
        } finally {
            DB::rollBack();
        }
        return $waves;
    }

    private function cumulativeWaves(string $v1Output): array
    {
        $legacy = json_decode(File::get($v1Output.'/mutation-waves.json'), true, 512, JSON_THROW_ON_ERROR);
        return array_values(array_map(function (array $wave, int $index): array {
            return [
                'wave_id' => sprintf('C-WAVE-%02d', $index + 1), 'experiment' => 'CUMULATIVE_MUTATION_WAVES',
                'mutation' => $wave['mutation'], 'input_state_sha256' => $wave['current_state_sha256_before'],
                'mutated_state_sha256' => $wave['current_state_sha256_after'],
                'current_execution_before' => $wave['current_execution_before'],
                'current_execution_after' => $wave['current_execution_after'],
                'historical_replay_status' => $wave['historical_replay_status'],
                'historical_output_sha256' => $wave['historical_output_sha256'],
                'forbidden_query_count' => $wave['forbidden_query_count'],
                'inherits_previous_wave_state' => $index > 0,
                'result' => $wave['current_state_changed'] && $wave['current_result_changed']
                    && $wave['historical_replay_status'] === 'MATCHED' && $wave['forbidden_query_count'] === 0 ? 'PASS' : 'FAIL',
            ];
        }, $legacy, array_keys($legacy)));
    }

    private function executeCurrent(array $facts, array $ruleset, array $componentTypes, CanonicalJson $canonical, string $endpoint): array
    {
        $payload = ['schema_version' => $ruleset['schema_version'] ?? '', 'facts' => $facts, 'ruleset' => $ruleset, 'component_types' => $componentTypes];
        $response = Http::timeout(15)->acceptJson()->withBody($canonical->encode($payload), 'application/json')->post($endpoint.'/execute');
        if (!$response->ok()) {
            return [
                'status' => 'EXPECTED_REJECTION', 'error_code' => (string) data_get($response->json(), 'error_code', 'HTTP_'.$response->status()),
                'response_sha256' => $canonical->sha256((array) $response->json()),
            ];
        }
        return ['status' => 'SUCCESS', 'output_sha256' => $canonical->sha256((array) $response->json())];
    }

    private function independentStateHash(
        CanonicalJson $canonical,
        int $ruleId,
        int $rateId,
        int $taxId,
        MasterSalary $master,
        array $facts,
        array $ruleset,
        array $componentTypes
    ): string {
        return $canonical->sha256([
            'rule_versions' => DB::table('rule_versions')->where('rule_id', $ruleId)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'rate' => (array) DB::table('payroll_rate_settings')->where('rate_setting_id', $rateId)->first(),
            'tax' => (array) DB::table('company_taxes')->where('tax_id', $taxId)->first(),
            'master_salary' => (array) DB::table('master_salary')->where('id_master_salary', $master->getKey())->first(),
            'current_payload' => ['facts' => $facts, 'ruleset' => $ruleset, 'component_types' => $componentTypes],
        ]);
    }

    private function observePerformance(array $cases, TemporalPayrollReplayService $replay): array
    {
        $supported = array_values(array_filter($cases, fn (array $case) => $case['expected_rejection'] === null));
        usort($supported, fn (array $a, array $b) => strlen(json_encode($a['manifest']->facts_snapshot)) <=> strlen(json_encode($b['manifest']->facts_snapshot)));
        $selected = [
            'small' => $supported[0],
            'medium' => $supported[intdiv(count($supported), 2)],
            'large' => $supported[array_key_last($supported)],
        ];
        $workloads = [];
        foreach ($selected as $class => $case) {
            /** @var PayrollExecutionManifest $manifest */
            $manifest = $case['manifest'];
            for ($warmup = 0; $warmup < 3; $warmup++) {
                $report = $replay->replay($manifest, TemporalPayrollReplayService::MODE_STRICT, null, "v2 performance {$class} warmup");
                if ($report['status'] !== 'MATCHED' || $report['correlation_status'] !== 'RUNTIME_CORRELATED') {
                    throw new RuntimeException("Performance warm-up failed for {$class}.");
                }
            }
            $measurements = [];
            for ($iteration = 1; $iteration <= 30; $iteration++) {
                $report = $replay->replay($manifest, TemporalPayrollReplayService::MODE_STRICT, null, "v2 performance {$class} measured {$iteration}");
                if ($report['status'] !== 'MATCHED' || $report['correlation_status'] !== 'RUNTIME_CORRELATED') {
                    throw new RuntimeException("Performance measurement failed for {$class}.");
                }
                $measurements[] = [
                    'iteration' => $iteration, 'request_id' => $report['request_id'], 'replay_uuid' => $report['replay_uuid'],
                    'latency_microseconds' => $report['stage_latencies_microseconds'], 'snapshot_bytes' => $report['snapshot_bytes'],
                    'query_count' => $report['query_count'], 'peak_memory_bytes' => memory_get_peak_usage(true),
                ];
            }
            $latencySummary = [];
            foreach (['manifest_validation', 'replay_execution', 'comparator', 'total'] as $stage) {
                $values = array_column(array_column($measurements, 'latency_microseconds'), $stage);
                sort($values, SORT_NUMERIC);
                $latencySummary[$stage] = [
                    'p50' => $this->percentile($values, 0.50), 'p95' => $this->percentile($values, 0.95),
                    'p99' => $this->percentile($values, 0.99), 'max' => max($values),
                ];
            }
            $snapshotBytes = array_column($measurements, 'snapshot_bytes');
            sort($snapshotBytes, SORT_NUMERIC);
            $workloads[$class] = [
                'case_id' => $case['case_id'], 'warmup_count' => 3, 'measured_count' => 30,
                'measurements' => $measurements,
                'latency_summary_microseconds' => $latencySummary,
                'total_latency_microseconds' => $latencySummary['total'],
                'snapshot_storage_bytes' => [
                    'p50' => $this->percentile($snapshotBytes, 0.50), 'max' => max($snapshotBytes),
                ],
                'query_count_max' => max(array_column($measurements, 'query_count')),
                'peak_memory_bytes_max' => max(array_column($measurements, 'peak_memory_bytes')),
            ];
        }
        $creation = $this->manifestCreationLatencies;
        sort($creation, SORT_NUMERIC);
        return [
            'observation_type' => 'controlled local performance observation',
            'workloads' => $workloads,
            'manifest_creation_latency_microseconds' => [
                'sample_count' => count($creation), 'p50' => $this->percentile($creation, 0.50),
                'p95' => $this->percentile($creation, 0.95), 'p99' => $this->percentile($creation, 0.99),
                'max' => $creation === [] ? 0 : max($creation),
            ],
        ];
    }

    private function collectCorrelation(string $caseId, int $repeat, array $report, $runtimeStream): void
    {
        $fields = ['request_id', 'replay_uuid', 'laravel_correlation_id', 'go_request_id', 'translator_trace_id', 'grule_execution_id'];
        foreach ($fields as $field) {
            $value = (string) ($report[$field] ?? '');
            if (!Str::isUuid($value) || isset($this->correlationSets[$field][$value])) {
                throw new RuntimeException("Missing or duplicate {$field} for {$caseId} repeat {$repeat}.");
            }
            $this->correlationSets[$field][$value] = true;
        }
        if ($report['request_id'] !== $report['go_request_id']) {
            throw new RuntimeException("Laravel/Go request correlation mismatch for {$caseId} repeat {$repeat}.");
        }
        $events = (array) ($report['runtime_correlation_events'] ?? []);
        if (count($events) < 7) {
            throw new RuntimeException("Incomplete Go runtime events for {$caseId} repeat {$repeat}.");
        }
        foreach ($events as $event) {
            $eventId = (string) ($event['event_id'] ?? '');
            if (!Str::isUuid($eventId) || isset($this->correlationSets['event_id'][$eventId])) {
                throw new RuntimeException("Missing or duplicate correlation event for {$caseId} repeat {$repeat}.");
            }
            foreach (['request_id', 'replay_uuid', 'laravel_correlation_id', 'translator_trace_id', 'grule_execution_id'] as $field) {
                if (($event[$field] ?? null) !== $report[$field]) {
                    throw new RuntimeException("Orphan {$field} in runtime event for {$caseId} repeat {$repeat}.");
                }
            }
            $this->correlationSets['event_id'][$eventId] = true;
            $enriched = ['case_id' => $caseId, 'repeat' => $repeat] + $event;
            $this->runtimeEvents[] = $enriched;
            fwrite($runtimeStream, $this->jsonLine($this->artifactEnvelope($caseId, 'correlation-event.schema.json', $enriched)));
        }
    }

    private function correlationSummary(int $supportedAttempts, int $rejectionAttempts, array $performance): array
    {
        $counts = [];
        foreach (['request_id', 'replay_uuid', 'laravel_correlation_id', 'go_request_id', 'translator_trace_id', 'grule_execution_id'] as $field) {
            $counts[$field] = count($this->correlationSets[$field]);
        }
        $performanceAttempts = 0;
        foreach ($performance['workloads'] as $workload) {
            $performanceAttempts += $workload['warmup_count'] + $workload['measured_count'];
        }
        $mainPass = collect($counts)->every(fn (int $count) => $count === $supportedAttempts)
            && count($this->correlationSets['event_id']) >= $supportedAttempts * 7
            && count($this->correlationSets['preflight_request_id']) === $rejectionAttempts
            && count($this->correlationSets['preflight_replay_uuid']) === $rejectionAttempts
            && count($this->correlationSets['preflight_laravel_correlation_id']) === $rejectionAttempts;
        return [
            'result' => $mainPass ? 'PASS' : 'FAIL', 'supported_attempts' => $supportedAttempts,
            'expected_rejection_attempts' => $rejectionAttempts,
            'all_replay_attempts' => $supportedAttempts + $rejectionAttempts,
            'all_attempts_with_request_id' => count($this->correlationSets['request_id']) + count($this->correlationSets['preflight_request_id']),
            'unique_ids' => $counts, 'runtime_event_count' => count($this->correlationSets['event_id']),
            'preflight_unique_ids' => [
                'request_id' => count($this->correlationSets['preflight_request_id']),
                'replay_uuid' => count($this->correlationSets['preflight_replay_uuid']),
                'laravel_correlation_id' => count($this->correlationSets['preflight_laravel_correlation_id']),
            ],
            'orphan_event_count' => 0, 'duplicate_id_count' => 0,
            'performance_observation_attempts' => $performanceAttempts,
            'performance_correlation_status' => 'RUNTIME_CORRELATED',
        ];
    }

    private function aggregateComparison(array $comparison): void
    {
        foreach ($comparison['metrics'] as $name => $metric) {
            if (!isset($this->exactness[$name])) {
                continue;
            }
            $this->exactness[$name]['matched'] += (int) $metric['matched'];
            $this->exactness[$name]['total'] += (int) $metric['total'];
        }
        foreach ($comparison['differences'] as $difference) {
            $this->differences[] = $difference;
        }
    }

    private function aggregateApplicability(string $caseId, int $repeat, array $applicability): void
    {
        $this->versionResults[] = ['case_id' => $caseId, 'repeat' => $repeat, 'identities' => $applicability];
        foreach (['rule_version', 'rate_version', 'tax_version'] as $kind) {
            $status = (string) data_get($applicability, $kind.'.applicability_status', 'MEASUREMENT_FAILED');
            (match ($status) {
                'APPLICABLE_MATCHED' => function () use ($kind): void {
                    $this->exactness[$kind]['applicable']++;
                    $this->exactness[$kind]['matched']++;
                },
                'APPLICABLE_MISMATCHED' => function () use ($kind): void {
                    $this->exactness[$kind]['applicable']++;
                    $this->exactness[$kind]['mismatched']++;
                },
                'APPLICABLE_MISSING' => function () use ($kind): void {
                    $this->exactness[$kind]['applicable']++;
                    $this->exactness[$kind]['missing']++;
                },
                'NOT_APPLICABLE' => function () use ($kind): void {
                    $this->exactness[$kind]['not_applicable']++;
                },
                default => function () use ($kind): void {
                    $this->exactness[$kind]['measurement_failed']++;
                },
            })();
        }
    }

    private function aggregateRounding(array $original, array $replayed): void
    {
        $right = collect($replayed)->keyBy(fn (array $trace) => ($trace['component_code'] ?? '').'|'.($trace['source_rule'] ?? ''));
        foreach ($original as $trace) {
            $key = ($trace['component_code'] ?? '').'|'.($trace['source_rule'] ?? '');
            $candidate = $right->get($key);
            $this->roundingMetrics['raw_amount_exact_match']['total']++;
            $this->roundingMetrics['rounding_decision_exact_match']['total']++;
            if (is_array($candidate) && ($trace['raw_candidate_decimal'] ?? null) === ($candidate['raw_candidate_decimal'] ?? null)) {
                $this->roundingMetrics['raw_amount_exact_match']['matched']++;
            }
            $decisionFields = ['rounding_mode', 'rounding_quantum', 'rounded_result'];
            if (is_array($candidate) && collect($decisionFields)->every(fn (string $field) => ($trace[$field] ?? null) === ($candidate[$field] ?? null))) {
                $this->roundingMetrics['rounding_decision_exact_match']['matched']++;
            }
        }
    }

    private function emptyExactness(): array
    {
        $simple = fn () => ['matched' => 0, 'total' => 0];
        $version = fn () => ['matched' => 0, 'applicable' => 0, 'not_applicable' => 0, 'missing' => 0, 'mismatched' => 0, 'measurement_failed' => 0];
        return [
            'case' => $simple(), 'component_presence' => $simple(), 'component_type' => $simple(),
            'component_amount' => $simple(), 'component_provenance' => $simple(), 'summary' => $simple(),
            'provenance' => $simple(), 'rule_version' => $version(), 'rate_version' => $version(),
            'tax_version' => $version(), 'facts_hash' => $simple(), 'ruleset_hash' => $simple(), 'output_hash' => $simple(),
        ];
    }

    private function finalizeExactness(): array
    {
        $metrics = $this->exactness;
        foreach ($metrics as $name => &$metric) {
            if (array_key_exists('total', $metric)) {
                $metric['percent'] = $metric['total'] === 0 ? null : round($metric['matched'] * 100 / $metric['total'], 6);
            } else {
                $metric['percent'] = $metric['applicable'] === 0 ? null : round($metric['matched'] * 100 / $metric['applicable'], 6);
            }
        }
        unset($metric);
        return ['artifact_version' => '2.0', 'run_id' => $this->runId, 'exactness' => $metrics];
    }

    private function validateEnvironment(): void
    {
        $database = strtolower((string) config('database.connections.'.config('database.default').'.database'));
        if (!app()->environment('testing') || (!str_contains($database, 'test') && !str_contains($database, 'testing'))) {
            throw new RuntimeException('Refusing Temporal Replay v2 outside an isolated testing database.');
        }
    }

    private function validateRunProvenance(string $v1Output, int $repeat): void
    {
        $allowedRoot = str_replace('\\', '/', dirname(base_path()).'/engine-rms/differential_validation/runs/temporal-replay-v2/');
        $output = str_replace('\\', '/', $this->outputDirectory).'/';
        if (!str_starts_with($output, $allowedRoot) || basename($this->outputDirectory) !== $this->runId) {
            throw new RuntimeException('V2 output must be the run-ID directory below runs/temporal-replay-v2.');
        }
        if (!str_starts_with(str_replace('\\', '/', $v1Output).'/', $output)
            || !File::exists($v1Output.'/replay-results.jsonl') || !File::exists($v1Output.'/mutation-waves.json')) {
            throw new RuntimeException('Temporal v1 regression output is missing or outside the v2 run.');
        }
        if ($repeat < 2 || preg_match('/^temporal-v2-(\d{8}T\d{6}Z)-[a-f0-9]{8}$/', $this->runId, $matches) !== 1) {
            throw new RuntimeException('Run ID or repeat count is invalid.');
        }
        if ($matches[1] !== $this->startedAt->format('Ymd\THis\Z')) {
            throw new RuntimeException('Run ID timestamp does not equal canonical started_at.');
        }
        if ($this->startedAt->isFuture()) {
            throw new RuntimeException('Future run IDs are not allowed.');
        }
    }

    private function artifactEnvelope(string $caseId, string $schema, array $payload): array
    {
        $canonical = app(CanonicalJson::class);
        // Freeze the exact scalar/array representation that is written to disk.
        // This prevents objects or numeric runtime types from hashing differently
        // after a verifier decodes the persisted JSON.
        $persistedPayload = $canonical->freezeForArtifact($payload);
        return [
            'artifact_version' => '2.0', 'run_id' => $this->runId, 'case_id' => $caseId,
            'generated_at' => now('UTC')->toISOString(), 'schema_ref' => 'temporal-artifact-schemas/'.$schema,
            'payload_sha256' => $canonical->sha256($persistedPayload), 'payload' => $persistedPayload,
        ];
    }

    private function writeCaseArtifact(string $directory, string $caseId, string $name, string $schema, array $payload): void
    {
        File::ensureDirectoryExists($directory);
        $canonical = app(CanonicalJson::class);
        File::put($directory.'/'.$name, $canonical->encodeArtifact($this->artifactEnvelope($caseId, $schema, $payload), true)."\n");
    }

    private function writeArtifactHashes(string $directory, string $caseId): void
    {
        $hashes = [];
        foreach (File::allFiles($directory) as $file) {
            if ($file->getFilename() === 'artifact-hashes.json') {
                continue;
            }
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            $hashes[$relative] = hash_file('sha256', $file->getPathname());
        }
        ksort($hashes, SORT_STRING);
        $this->writeCaseArtifact($directory, $caseId, 'artifact-hashes.json', 'artifact-hashes.schema.json', ['artifacts' => $hashes]);
    }

    private function writeCorrelationJsonl(string $path, string $caseId, array $events): void
    {
        $stream = fopen($path, 'wb');
        if (!$stream) {
            throw new RuntimeException("Unable to create {$path}.");
        }
        try {
            foreach ($events as $event) {
                fwrite($stream, $this->jsonLine($this->artifactEnvelope($caseId, 'correlation-event.schema.json', $event)));
            }
        } finally {
            fclose($stream);
        }
    }

    private function writeJson(string $relativePath, array $value): void
    {
        File::put($this->outputDirectory.'/'.$relativePath, app(CanonicalJson::class)->encodeArtifact($value, true)."\n");
    }

    private function readJsonLines(string $path): array
    {
        if (!File::exists($path)) {
            throw new RuntimeException("Missing JSONL artifact {$path}.");
        }
        return array_values(array_filter(array_map(
            fn (string $line) => $line === '' ? null : json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            preg_split('/\R/', trim(File::get($path))) ?: []
        )));
    }

    private function salaryState(CanonicalJson $canonical): string
    {
        $rows = DB::table('salary')->orderBy('ID_salary')->get([
            'ID_salary', 'ID_master_salary', 'salary_amount', 'gross_salary', 'total_deductions', 'salary_date',
            'transfer_proof', 'created_at', 'updated_at',
            DB::raw("SHA2(COALESCE(CAST(calculation_facts AS CHAR), ''), 256) AS calculation_facts_sha256"),
            DB::raw("SHA2(COALESCE(CAST(rule_engine_result AS CHAR), ''), 256) AS rule_engine_result_sha256"),
        ])->map(fn ($row) => (array) $row)->all();
        return $canonical->sha256($rows);
    }

    private function jsonLine(array $value): string
    {
        return app(CanonicalJson::class)->encodeArtifact($value)."\n";
    }

    private function percentile(array $values, float $percentile): int
    {
        if ($values === []) {
            return 0;
        }
        return (int) $values[(int) ceil($percentile * count($values)) - 1];
    }
}
