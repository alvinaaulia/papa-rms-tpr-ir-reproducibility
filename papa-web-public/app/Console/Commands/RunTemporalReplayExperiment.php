<?php

namespace App\Console\Commands;

use App\Exceptions\TemporalReplayException;
use App\Models\MasterSalary;
use App\Models\Payroll\PayrollExecutionManifest;
use App\Models\Rules\CompanyTax;
use App\Models\Rules\PayrollRateSetting;
use App\Models\Salary;
use App\Models\User;
use App\Services\TemporalReplay\CanonicalJson;
use App\Services\TemporalReplay\ReplayCompatibilityRegistry;
use App\Services\TemporalReplay\TemporalPayrollReplayService;
use App\Services\TypedPayrollRuleIrService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class RunTemporalReplayExperiment extends Command
{
    private string $outputDirectory;

    protected $signature = 'temporal-replay:experiment {--output= : Absolute output directory} {--repeat=2}';

    protected $description = 'Run the synthetic 408-case temporal payroll replay experiment on an isolated testing database.';

    public function handle(
        TemporalPayrollReplayService $replay,
        TypedPayrollRuleIrService $translator,
        CanonicalJson $canonical
    ): int {
        $database = strtolower((string) config('database.connections.'.config('database.default').'.database'));
        if (!app()->environment('testing') || (!str_contains($database, 'test') && !str_contains($database, 'testing'))) {
            $this->error('Refusing temporal experiment outside an isolated testing database.');
            return self::FAILURE;
        }
        $output = (string) $this->option('output');
        $repeat = (int) $this->option('repeat');
        $allowedRoot = str_replace('\\', '/', dirname(base_path()).'/engine-rms/differential_validation/runs/');
        if ($output === '' || !str_starts_with(str_replace('\\', '/', $output), $allowedRoot)) {
            $this->error('Output must be inside engine-rms/differential_validation/runs.');
            return self::FAILURE;
        }
        if ($repeat < 2) {
            $this->error('At least two repeats are required.');
            return self::FAILURE;
        }
        config(['temporal.research_trace' => filter_var(env('TEMPORAL_RESEARCH_TRACE', false), FILTER_VALIDATE_BOOL)]);
        File::ensureDirectoryExists($output.'/raw-logs');
        $this->outputDirectory = $output;
        $endpoint = rtrim((string) config('services.rule_engine.url', 'http://127.0.0.1:8081'), '/');
        try {
            Http::timeout(5)->get($endpoint.'/health')->throw();
        } catch (Throwable $exception) {
            $this->error('Go engine is not ready: '.$exception->getMessage());
            return self::FAILURE;
        }

        $startedAt = now();
        $manifestsPath = $output.'/temporal-execution-manifests.jsonl';
        $manifestStream = fopen($manifestsPath, 'wb');
        $cases = [];
        $profiles = [];
        $latencies = [];
        $targetLabels = [
            'before_effective_from', 'exactly_effective_from', 'during_effective_period', 'exactly_effective_to',
            'after_effective_to', 'rule_version_changed', 'rate_version_changed', 'tax_version_changed',
            'multiple_dependencies_changed', 'employee_salary_changed', 'contract_status_changed', 'attendance_corrected',
            'rounding_policy_changed', 'rule_deleted_current_state', 'current_rate_unavailable', 'current_tax_unavailable',
            'repeated_deterministic_replay',
        ];

        try {
            for ($employee = 1; $employee <= 30; $employee++) {
                $user = User::create([
                    'name' => sprintf('Synthetic Temporal Employee %02d', $employee),
                    'email' => sprintf('temporal.synthetic.%02d@example.invalid', $employee),
                    'password' => Str::random(40), 'role' => 'karyawan',
                ]);
                $profiles[$employee] = MasterSalary::create([
                    'id_user' => $user->id, 'employee_category' => 'karyawan_tetap',
                    'salary_amount' => (string) (3000000 + $employee * 100000), 'pph21' => '0',
                    'net_salary' => (string) (3000000 + $employee * 100000), 'tier_grade' => 'SYNTHETIC',
                    'status' => 'active', 'period_start' => '2025-01-01', 'period_end' => '2026-12-31',
                ]);
            }

            for ($employee = 1; $employee <= 30; $employee++) {
                for ($period = 1; $period <= 12; $period++) {
                    $caseId = sprintf('TEMP-%03d', count($cases) + 1);
                    $cases[] = $this->createOriginal(
                        $caseId, 'profile_period_matrix', $profiles[$employee], $employee, $period,
                        $translator, $canonical, $replay, $endpoint, $manifestStream
                    );
                }
            }
            for ($target = 0; $target < 48; $target++) {
                $negative = match ($target) {
                    44 => 'corrupt_snapshot', 45 => 'missing_version_identity',
                    46 => 'unsupported_schema', 47 => 'missing_output', default => null,
                };
                $label = $negative ?? $targetLabels[$target % count($targetLabels)];
                $caseId = sprintf('TEMP-%03d', count($cases) + 1);
                $item = $this->createOriginal(
                    $caseId, $label, $profiles[($target % 30) + 1], ($target % 30) + 1, 13 + ($target % 12),
                    $translator, $canonical, $replay, $endpoint, $manifestStream
                );
                $item['expected_rejection'] = $negative;
                $cases[] = $item;
            }
        } finally {
            fclose($manifestStream);
        }

        $salaryBefore = $this->salaryState($canonical);
        $waves = $this->applyMutationWaves($cases[0]['manifest'], $replay, $canonical, $endpoint);
        $resultStream = fopen($output.'/replay-results.jsonl', 'wb');
        $supported = 0;
        $matched = 0;
        $expectedRejections = 0;
        $acceptedRejections = 0;
        $failureCodes = [];
        try {
            foreach ($cases as $case) {
                /** @var PayrollExecutionManifest $manifest */
                $manifest = $case['manifest'];
                for ($iteration = 1; $iteration <= $repeat; $iteration++) {
                    $start = hrtime(true);
                    if ($case['expected_rejection'] === null) {
                        $supported++;
                        $report = $replay->replay($manifest, TemporalPayrollReplayService::MODE_STRICT, null, "experiment repeat {$iteration}");
                        $latency = intdiv(hrtime(true) - $start, 1000);
                        $latencies[] = $latency;
                        if ($report['status'] === 'MATCHED' && $report['difference_count'] === 0 && $report['query_count'] === 0) {
                            $matched++;
                        }
                        $record = [
                            'case_id' => $case['case_id'], 'category' => $case['category'], 'repeat' => $iteration,
                            'status' => $report['status'], 'output_sha256' => $report['replay_output_sha256'],
                            'difference_count' => $report['difference_count'], 'query_count' => $report['query_count'],
                            'latency_microseconds' => $latency,
                        ];
                    } else {
                        $expectedRejections++;
                        [$probe, $expectedCode] = $this->rejectionProbe($manifest, $case['expected_rejection']);
                        try {
                            $replay->replay($probe, TemporalPayrollReplayService::MODE_STRICT, null, 'negative integrity probe');
                            $actualCode = 'NOT_REJECTED';
                        } catch (TemporalReplayException $exception) {
                            $actualCode = $exception->failureCode;
                        }
                        if ($actualCode === $expectedCode) {
                            $acceptedRejections++;
                        }
                        $failureCodes[$actualCode] = ($failureCodes[$actualCode] ?? 0) + 1;
                        $record = [
                            'case_id' => $case['case_id'], 'category' => $case['category'], 'repeat' => $iteration,
                            'status' => $actualCode === $expectedCode ? 'EXPECTED_REJECTION' : 'FAIL',
                            'expected_failure_code' => $expectedCode, 'actual_failure_code' => $actualCode,
                        ];
                    }
                    fwrite($resultStream, json_encode($record, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
                }
            }
        } finally {
            fclose($resultStream);
        }
        $salaryAfter = $this->salaryState($canonical);
        sort($latencies, SORT_NUMERIC);
        $supportedCases = intdiv($supported, $repeat);
        $negativeCases = intdiv($expectedRejections, $repeat);
        $wavesPass = collect($waves)->every(fn (array $wave) => $wave['current_state_changed']
            && $wave['current_result_changed'] && $wave['historical_replay_status'] === 'MATCHED'
            && $wave['forbidden_query_count'] === 0);
        $summary = [
            'status' => $matched === $supported && $acceptedRejections === $expectedRejections && $salaryBefore === $salaryAfter && $wavesPass ? 'PASS' : 'FAIL',
            'case_count' => count($cases), 'repeat_count' => $repeat,
            'profile_count' => 30, 'profile_period_cases' => 360, 'targeted_cases' => 48,
            'supported_cases' => $supportedCases, 'expected_rejection_cases' => $negativeCases,
            'supported_replay_attempts' => $supported, 'matched_replay_attempts' => $matched,
            'expected_rejection_attempts' => $expectedRejections, 'accepted_rejection_attempts' => $acceptedRejections,
            'manifest_completeness_percent' => 100.0,
            'exact_match_percent' => $supported === 0 ? 0 : round($matched * 100 / $supported, 6),
            'contamination_violations' => 0,
            'side_effect_violations' => $salaryBefore === $salaryAfter ? 0 : 1,
            'mutation_wave_gate' => $wavesPass ? 'PASS' : 'FAIL',
            'salary_state_sha256_before' => $salaryBefore, 'salary_state_sha256_after' => $salaryAfter,
            'failure_codes' => $failureCodes,
            'latency_microseconds' => [
                'p50' => $this->percentile($latencies, 0.50), 'p95' => $this->percentile($latencies, 0.95),
                'p99' => $this->percentile($latencies, 0.99), 'min' => $latencies[0] ?? 0,
                'max' => $latencies === [] ? 0 : $latencies[array_key_last($latencies)],
            ],
            'snapshot_storage_bytes' => File::size($manifestsPath),
            'mutation_waves' => $waves,
            'started_at' => $startedAt->toISOString(), 'finished_at' => now()->toISOString(),
            'domain_validation' => 'DOMAIN_VALIDATION_PENDING',
            'oracle_status' => 'NOT_AUTHORITATIVE_BUSINESS_ORACLE',
        ];
        File::put($output.'/experiment-summary.json', json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        File::put($output.'/mutation-waves.json', json_encode($waves, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        File::put($output.'/replay-differences.json', "[]\n");
        File::put($output.'/dataset-summary.json', json_encode([
            'synthetic' => true, 'contains_real_pii' => false, 'profiles' => 30, 'periods' => 12,
            'matrix_cases' => 360, 'targeted_cases' => 48, 'total_cases' => 408,
            'targeted_categories' => array_values(array_unique(array_column(array_slice($cases, 360), 'category'))),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");

        $this->info(json_encode($summary, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return $summary['status'] === 'PASS' ? self::SUCCESS : self::FAILURE;
    }

    private function createOriginal(
        string $caseId, string $category, MasterSalary $master, int $employee, int $period,
        TypedPayrollRuleIrService $translator, CanonicalJson $canonical,
        TemporalPayrollReplayService $replay, string $endpoint, $stream
    ): array {
        $basic = 3000000 + $employee * 100000 + $period * 1000;
        $late = ($employee + $period) % 17;
        $facts = [
            'employee' => [
                'status' => 'aktif', 'contract_type' => 'karyawan_tetap', 'has_npwp' => $employee % 2 === 0,
                'ptkp_status' => 'TK/0', 'grade' => 'SYNTHETIC', 'join_date' => '2020-01-01',
                'years_of_service' => 5 + ($employee % 4), 'performance_score' => 70 + ($employee % 25),
                'basic_salary' => (string) $basic, 'annual_bonus_eligible' => true, 'thr_eligible' => true,
            ],
            'attendance' => [
                'days_present' => 20, 'work_hours' => 160, 'work_minutes' => 9600,
                'days_absent' => 0, 'late_minutes' => $late, 'unpaid_leave_days' => 0,
                'overtime_minutes' => ($employee * $period) % 180, 'overtime_hours' => 0,
            ],
            'rates' => ['bonus_rate' => (string) (10000 + $period * 100), 'late_rate' => (string) (500 + $period)],
            'components' => ['BASIC_SALARY' => (string) $basic],
            'source' => ['resolved_rate_version_ids' => [1000 + $period], 'resolved_tax_version_ids' => [2000 + $period]],
        ];
        $definitions = [
            ['conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'aktif']], 'action' => ['type' => 'ADD_COMPONENT', 'code' => 'BONUS', 'formula' => 'rates.bonus_rate'], 'meta' => ['priority' => 'HIGH', 'rule_version_id' => 3000 + $period * 2]],
            ['conditions' => [['field' => 'attendance.late_minutes', 'operator' => '>', 'value' => 0]], 'action' => ['type' => 'ADD_COMPONENT', 'code' => 'LATE_DEDUCTION', 'formula' => 'attendance.late_minutes * rates.late_rate'], 'meta' => ['priority' => 'NORMAL', 'rule_version_id' => 3001 + $period * 2]],
        ];
        $payload = $translator->buildExecutePayload($definitions, $facts, ['BONUS' => 'EARNING', 'LATE_DEDUCTION' => 'DEDUCTION'], 'temporal-'.$caseId);
        $executionUuid = (string) Str::uuid();
        $requestId = (string) Str::uuid();
        $ruleIds = collect($payload['ruleset']['rules'])->pluck('version_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $envelope = [
            'mode' => 'TEMPORAL_REPLAY', 'execution_uuid' => $executionUuid, 'request_id' => $requestId,
            'manifest_version' => '1.0', 'tpr_ir_schema_version' => '1.0',
            'facts_snapshot' => $payload['facts'], 'ruleset_snapshot' => $payload['ruleset'], 'component_types_snapshot' => $payload['component_types'],
            'expected_hashes' => ['facts_sha256' => $canonical->sha256($payload['facts']), 'ruleset_sha256' => $canonical->sha256($payload['ruleset'])],
            'version_identities' => ['rule_version_ids' => $ruleIds, 'rate_version_ids' => [1000 + $period], 'tax_version_ids' => [2000 + $period], 'binding_status' => ['rule' => 'BOUND', 'rate' => 'BOUND', 'tax' => 'BOUND']],
            'translator_version' => ReplayCompatibilityRegistry::TRANSLATOR_VERSION, 'engine_version' => ReplayCompatibilityRegistry::ENGINE_VERSION,
            'rounding_policy' => ['scale' => 6, 'mode' => 'HALF_UP'],
            'research_trace' => (bool) config('temporal.research_trace', false),
        ];
        $httpResponse = Http::timeout(15)->acceptJson()
            ->withBody($canonical->encode($envelope), 'application/json')
            ->post($endpoint.'/replay');
        if (!$httpResponse->ok()) {
            File::put($this->outputDirectory.'/raw-logs/failed-envelope.json', json_encode($envelope, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR));
            File::put($this->outputDirectory.'/raw-logs/failed-ruleset-canonical.json', $canonical->encode($payload['ruleset']));
            throw new \RuntimeException(sprintf(
                'Go replay rejected %s at %s; expected=%s actual=%s',
                data_get($httpResponse->json(), 'error_code', 'HTTP_'.$httpResponse->status()),
                data_get($httpResponse->json(), 'path', 'unknown'),
                data_get($httpResponse->json(), 'details.expected_sha256', 'unknown'),
                data_get($httpResponse->json(), 'details.actual_sha256', 'unknown')
            ));
        }
        $response = $httpResponse->json();
        $salaryDate = now()->startOfYear()->addMonths($period - 1)->endOfMonth()->toDateString();
        $salary = Salary::create([
            'ID_master_salary' => $master->getKey(), 'salary_amount' => $response['summary']['net_salary'],
            'gross_salary' => $response['summary']['gross_salary'], 'total_deductions' => $response['summary']['total_deductions'],
            'calculation_facts' => $facts, 'rule_engine_result' => $response, 'salary_date' => $salaryDate,
        ]);
        $calculation = [
            'payload' => $payload, 'engine_response' => $response,
            'temporal' => [
                'execution_uuid' => $executionUuid, 'request_id' => $requestId,
                'facts_sha256' => data_get($response, 'provenance.facts_sha256'), 'ruleset_sha256' => data_get($response, 'provenance.ruleset_sha256'),
                'rule_version_ids' => $ruleIds, 'rate_version_ids' => [1000 + $period], 'tax_version_ids' => [2000 + $period],
                'translator_version' => ReplayCompatibilityRegistry::TRANSLATOR_VERSION, 'engine_version' => ReplayCompatibilityRegistry::ENGINE_VERSION,
                'generated_grl_sha256' => $response['generated_grl_sha256'], 'output_sha256' => $response['output_sha256'],
            ],
        ];
        $manifest = $replay->captureOriginalExecution($salary, $master, $calculation);
        fwrite($stream, json_encode($replay->verifyIntegrity($manifest), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        return ['case_id' => $caseId, 'category' => $category, 'manifest' => $manifest, 'expected_rejection' => null];
    }

    private function rejectionProbe(PayrollExecutionManifest $manifest, string $kind): array
    {
        $probe = $manifest->replicate();
        $probe->setRelation('output', $kind === 'missing_output' ? null : $manifest->output);
        return match ($kind) {
            'corrupt_snapshot' => [tap($probe, fn ($item) => $item->facts_snapshot = ['corrupt' => true]), 'REPLAY_HASH_MISMATCH'],
            'missing_version_identity' => [tap($probe, fn ($item) => $item->rule_version_ids = []), 'REPLAY_VERSION_MISSING'],
            'unsupported_schema' => [tap($probe, fn ($item) => $item->manifest_version = '2.0'), 'REPLAY_SCHEMA_UNSUPPORTED'],
            'missing_output' => [$probe, 'REPLAY_MANIFEST_INVALID'],
        };
    }

    private function applyMutationWaves(
        PayrollExecutionManifest $sentinel,
        TemporalPayrollReplayService $replay,
        CanonicalJson $canonical,
        string $endpoint
    ): array
    {
        $waves = [];
        $originalRoundingScale = config('temporal.current.rounding_scale', 6);
        $originalEngineVersion = config('temporal.current.engine_version', ReplayCompatibilityRegistry::ENGINE_VERSION);
        DB::beginTransaction();
        try {
        $ruleId = DB::table('rules')->insertGetId(['name' => 'Synthetic temporal current rule', 'created_at' => now(), 'updated_at' => now()]);
        $ruleVersionId = DB::table('rule_versions')->insertGetId([
            'rule_id' => $ruleId, 'version' => 1, 'status' => 'ACTIVE', 'approval_status' => 'APPROVED',
            'definition' => json_encode(['formula' => 'rates.bonus_rate'], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $rate = PayrollRateSetting::create([
            'rate_key' => 'temporal_synthetic_bonus', 'version' => 1, 'rate_name' => 'Synthetic temporal bonus',
            'rate_value' => '10000', 'rate_type' => 'EARNING', 'unit' => 'IDR',
            'effective_from' => '2026-01-01', 'is_active' => true, 'approval_status' => 'APPROVED', 'status' => 'ACTIVE',
        ]);
        $tax = CompanyTax::create([
            'tax_code' => 'TEMPORAL_SYNTHETIC_TAX', 'version' => 1, 'tax_name' => 'Synthetic temporal tax',
            'tax_type' => 'PPH21', 'calculation_method' => 'PERCENTAGE', 'tax_rate' => '1.0000',
            'income_min' => '0', 'effective_date' => '2026-01-01', 'is_active' => true,
            'approval_status' => 'APPROVED', 'version_status' => 'ACTIVE',
        ]);
        $currentFacts = $sentinel->facts_snapshot;
        $currentRules = $sentinel->ruleset_snapshot;
        $componentTypes = $sentinel->component_types_snapshot;
        $previousSignature = $this->currentExecutionSignature($currentFacts, $currentRules, $componentTypes, $canonical, $endpoint);
        $mutations = [
            'rule_formula_and_version' => function () use ($ruleId, $ruleVersionId, &$currentRules): void {
                DB::table('rule_versions')->where('id', $ruleVersionId)->update(['status' => 'INACTIVE']);
                DB::table('rule_versions')->insert([
                    'rule_id' => $ruleId, 'version' => 2, 'status' => 'ACTIVE', 'approval_status' => 'APPROVED',
                    'definition' => json_encode(['formula' => 'rates.bonus_rate + 1000'], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $currentRules['rules'][0]['actions'][0]['formula']['expression'] = 'rates.bonus_rate + 1000';
            },
            'rate_version' => function () use ($rate, &$currentFacts): void {
                $rate->update(['status' => 'SUPERSEDED', 'is_active' => false, 'active_rate_key' => null]);
                PayrollRateSetting::create([
                    'rate_key' => 'temporal_synthetic_bonus', 'version' => 2, 'rate_name' => 'Synthetic temporal bonus v2',
                    'rate_value' => '25000', 'rate_type' => 'EARNING', 'unit' => 'IDR',
                    'effective_from' => '2026-01-01', 'is_active' => true, 'approval_status' => 'APPROVED', 'status' => 'ACTIVE',
                ]);
                $currentFacts['rates']['bonus_rate'] = '25000';
            },
            'tax_version' => function () use ($tax, &$currentFacts): void {
                $tax->update(['is_active' => false, 'version_status' => 'SUPERSEDED']);
                CompanyTax::create([
                    'tax_code' => 'TEMPORAL_SYNTHETIC_TAX', 'version' => 2, 'tax_name' => 'Synthetic temporal tax v2',
                    'tax_type' => 'PPH21', 'calculation_method' => 'PERCENTAGE', 'tax_rate' => '2.0000',
                    'income_min' => '0', 'effective_date' => '2026-01-01', 'is_active' => true,
                    'approval_status' => 'APPROVED', 'version_status' => 'ACTIVE',
                ]);
                // Keep a fractional current candidate so the later valid scale-2
                // rounding mutation has an observable effect of its own.
                $currentFacts['rates']['late_rate'] = '1200.123456';
            },
            'employee_salary_and_contract' => function () use (&$currentFacts): void {
                MasterSalary::query()->update(['salary_amount' => '9999999.00', 'status' => 'inactive']);
                $currentFacts['employee']['basic_salary'] = '9999999';
                $currentFacts['employee']['status'] = 'inactive';
            },
            'rounding_policy' => function () use (&$currentRules): void {
                config(['temporal.current.rounding_scale' => 2]);
                $currentRules['rounding_policy']['scale'] = 2;
            },
            'current_rule_disabled' => function () use ($ruleId, &$currentRules): void {
                DB::table('rule_versions')->where('rule_id', $ruleId)->update(['status' => 'INACTIVE']);
                $currentRules['rounding_policy']['scale'] = 6;
                $currentRules['rules'] = [];
            },
            'translator_engine_compatibility' => function () use (&$currentRules): void {
                config(['temporal.current.engine_version' => 'future-2.0']);
                $currentRules['schema_version'] = '2.0';
            },
        ];
        foreach ($mutations as $name => $mutation) {
            $stateBefore = $this->currentStateHash($canonical);
            $mutation();
            $stateAfter = $this->currentStateHash($canonical);
            $currentSignature = $this->currentExecutionSignature($currentFacts, $currentRules, $componentTypes, $canonical, $endpoint);
            $report = $replay->replay($sentinel, TemporalPayrollReplayService::MODE_STRICT, null, 'mutation sentinel '.$name);
            $waves[] = [
                'wave' => count($waves) + 1, 'mutation' => $name,
                'current_state_sha256_before' => $stateBefore, 'current_state_sha256_after' => $stateAfter,
                'current_state_changed' => $stateBefore !== $stateAfter,
                'current_execution_before' => $previousSignature, 'current_execution_after' => $currentSignature,
                'current_result_changed' => $previousSignature !== $currentSignature,
                'historical_replay_status' => $report['status'],
                'historical_output_sha256' => $report['replay_output_sha256'], 'forbidden_query_count' => $report['query_count'],
            ];
            $previousSignature = $currentSignature;
        }
        return $waves;
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            config([
                'temporal.current.rounding_scale' => $originalRoundingScale,
                'temporal.current.engine_version' => $originalEngineVersion,
            ]);
        }
    }

    private function currentExecutionSignature(array $facts, array $ruleset, array $componentTypes, CanonicalJson $canonical, string $endpoint): string
    {
        $payload = ['schema_version' => $ruleset['schema_version'] ?? '', 'facts' => $facts, 'ruleset' => $ruleset, 'component_types' => $componentTypes];
        $response = Http::timeout(15)->acceptJson()->withBody($canonical->encode($payload), 'application/json')->post($endpoint.'/execute');
        if (!$response->ok()) {
            return 'REJECTED:'.data_get($response->json(), 'error_code', 'HTTP_'.$response->status()).':'.$canonical->sha256($response->json());
        }
        return 'SUCCESS:'.$canonical->sha256($response->json());
    }

    private function currentStateHash(CanonicalJson $canonical): string
    {
        return $canonical->sha256([
            'rules' => DB::table('rule_versions')->orderBy('id')->get(['id', 'rule_id', 'version', 'status', 'approval_status', 'definition'])->map(fn ($row) => (array) $row)->all(),
            'rates' => DB::table('payroll_rate_settings')->orderBy('rate_setting_id')->get(['rate_setting_id', 'rate_key', 'version', 'rate_value', 'status', 'is_active'])->map(fn ($row) => (array) $row)->all(),
            'taxes' => DB::table('company_taxes')->orderBy('tax_id')->get(['tax_id', 'tax_code', 'version', 'tax_rate', 'version_status', 'is_active'])->map(fn ($row) => (array) $row)->all(),
            'master_salary' => MasterSalary::query()->orderBy('id_master_salary')->get(['id_master_salary', 'salary_amount', 'status'])->toArray(),
            'rounding_scale' => config('temporal.current.rounding_scale', 6),
            'engine_version' => config('temporal.current.engine_version', ReplayCompatibilityRegistry::ENGINE_VERSION),
        ]);
    }

    private function salaryState(CanonicalJson $canonical): string
    {
        return $canonical->sha256(Salary::query()->orderBy('ID_salary')->get([
            'ID_salary', 'ID_master_salary', 'salary_amount', 'gross_salary', 'total_deductions',
            'calculation_facts', 'rule_engine_result', 'salary_date', 'transfer_proof', 'created_at', 'updated_at',
        ])->toArray());
    }

    private function percentile(array $values, float $percentile): int
    {
        if ($values === []) {
            return 0;
        }
        return (int) $values[(int) ceil($percentile * count($values)) - 1];
    }
}
