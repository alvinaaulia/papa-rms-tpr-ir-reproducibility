<?php

namespace App\Services\TemporalReplay;

use App\Exceptions\TemporalReplayException;
use App\Models\MasterSalary;
use App\Models\Payroll\PayrollExecutionManifest;
use App\Models\Payroll\PayrollExecutionOutput;
use App\Models\Payroll\PayrollReplayAuditLog;
use App\Models\Payroll\PayrollReplayDifference;
use App\Models\Payroll\PayrollReplayRun;
use App\Models\Salary;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class TemporalPayrollReplayService
{
    public const MODE_SEMANTIC = 'VERIFICATION_SEMANTIC';
    public const MODE_STRICT = 'VERIFICATION_STRICT';
    public const MODE_DRY_RUN = 'DRY_RUN';

    public function __construct(
        private readonly CanonicalJson $canonical,
        private readonly ManifestIntegrityValidator $integrity,
        private readonly ReplayComparator $comparator,
        private readonly ReplayCompatibilityRegistry $compatibility,
        private readonly CurrentStateLookupGuard $lookupGuard,
        private readonly VersionApplicabilityEvaluator $versionApplicability
    ) {
    }

    public function captureOriginalExecution(
        Salary $salary,
        MasterSalary $masterSalary,
        array $calculation,
        ?CarbonImmutable $executedAt = null
    ): PayrollExecutionManifest {
        $temporal = (array) ($calculation['temporal'] ?? []);
        $response = (array) ($calculation['engine_response'] ?? []);
        $payload = (array) ($calculation['payload'] ?? []);
        if ($temporal === [] || $response === [] || $payload === []) {
            throw new TemporalReplayException(
                'REPLAY_MANIFEST_INVALID',
                'Temporal engine artifacts are required before salary persistence.',
                'calculation.temporal'
            );
        }

        $facts = (array) ($payload['facts'] ?? []);
        $ruleset = (array) ($payload['ruleset'] ?? []);
        $componentTypes = (array) ($payload['component_types'] ?? []);
        $components = (array) ($response['components'] ?? []);
        $summary = (array) ($response['summary'] ?? []);
        $provenance = (array) ($response['provenance'] ?? []);
        $generatedGrl = (string) ($response['generated_grl'] ?? '');
        $outputHash = $this->canonical->sha256([
            'components' => $components,
            'summary' => $summary,
            'provenance' => $provenance,
        ]);
        $this->assertEqualHash($outputHash, (string) ($response['output_sha256'] ?? ''), 'output_sha256');
        $this->assertEqualHash($this->canonical->sha256($facts), (string) ($temporal['facts_sha256'] ?? ''), 'facts_sha256');
        $this->assertEqualHash($this->canonical->sha256($ruleset), (string) ($temporal['ruleset_sha256'] ?? ''), 'ruleset_sha256');
        $this->assertEqualHash(hash('sha256', $generatedGrl), (string) ($temporal['generated_grl_sha256'] ?? ''), 'generated_grl_sha256');

        $ruleIds = $this->canonicalVersionIds((array) ($temporal['rule_version_ids'] ?? []));
        $rateIds = $this->canonicalVersionIds((array) ($temporal['rate_version_ids'] ?? []));
        $taxIds = $this->canonicalVersionIds((array) ($temporal['tax_version_ids'] ?? []));
        $executedAt ??= CarbonImmutable::now()->startOfSecond();
        $salaryDate = CarbonImmutable::parse($salary->salary_date);

        $manifest = PayrollExecutionManifest::create([
            'execution_uuid' => (string) ($temporal['execution_uuid'] ?? ''),
            'salary_id' => $salary->getKey(),
            'employee_id' => (string) $masterSalary->id_user,
            'payroll_period' => $salaryDate->format('Y-m'),
            'period_start' => $salaryDate->startOfMonth()->toDateString(),
            'period_end' => $salaryDate->endOfMonth()->toDateString(),
            'manifest_version' => ReplayCompatibilityRegistry::MANIFEST_VERSION,
            'tpr_ir_schema_version' => (string) ($payload['schema_version'] ?? ''),
            'translator_version' => (string) ($temporal['translator_version'] ?? ''),
            'engine_version' => (string) ($temporal['engine_version'] ?? ''),
            'facts_snapshot' => $facts,
            'facts_sha256' => (string) $temporal['facts_sha256'],
            'ruleset_snapshot' => $ruleset,
            'ruleset_sha256' => (string) $temporal['ruleset_sha256'],
            'component_types_snapshot' => $componentTypes,
            'rule_version_ids' => $ruleIds,
            'rate_version_ids' => $rateIds,
            'tax_version_ids' => $taxIds,
            'version_binding_status' => [
                'rule' => 'BOUND',
                'rate' => $rateIds === [] ? 'NOT_APPLICABLE' : 'BOUND',
                'tax' => $taxIds === [] ? 'NOT_APPLICABLE' : 'BOUND',
            ],
            'rounding_policy' => (array) ($ruleset['rounding_policy'] ?? []),
            'hit_policy' => (string) ($ruleset['default_hit_policy'] ?? ''),
            'generated_grl' => $generatedGrl,
            'generated_grl_sha256' => (string) $temporal['generated_grl_sha256'],
            'original_output_sha256' => $outputHash,
            'executed_at' => $executedAt,
        ]);

        $output = $manifest->output()->create([
            'components_snapshot' => $components,
            'summary_snapshot' => $summary,
            'provenance_snapshot' => $provenance,
            'engine_response_snapshot' => $response,
            'output_sha256' => $outputHash,
        ]);

        return $this->lock($manifest, $output, $executedAt);
    }

    public function verifyIntegrity(PayrollExecutionManifest $manifest): array
    {
        return $this->integrity->validate($manifest);
    }

    public function replay(
        PayrollExecutionManifest $manifest,
        string $mode = self::MODE_STRICT,
        ?string $actorId = null,
        ?string $reason = null
    ): array {
        $replayCalledAt = hrtime(true);
        if (!in_array($mode, [self::MODE_SEMANTIC, self::MODE_STRICT, self::MODE_DRY_RUN], true)) {
            throw new TemporalReplayException('REPLAY_MANIFEST_INVALID', 'Unsupported verification mode.', 'mode');
        }

        $export = $this->verifyIntegrity($manifest);
        $manifestValidationMicroseconds = intdiv(hrtime(true) - $replayCalledAt, 1000);
        $output = $manifest->output;
        $replayUuid = (string) Str::uuid();
        $requestId = (string) Str::uuid();
        $laravelCorrelationId = (string) Str::uuid();
        $run = PayrollReplayRun::create([
            'replay_uuid' => $replayUuid,
            'request_id' => $requestId,
            'laravel_correlation_id' => $laravelCorrelationId,
            'manifest_id' => $manifest->getKey(),
            'mode' => $mode,
            'requested_by' => $actorId,
            'reason' => $reason,
            'status' => 'RUNNING',
            'original_output_sha256' => $manifest->original_output_sha256,
            'started_at' => now(),
            'snapshot_bytes' => strlen($this->canonical->encode($export)),
        ]);
        $this->audit($run, $actorId, 'REPLAY_STARTED', [
            'mode' => $mode,
            'request_id' => $requestId,
            'execution_uuid' => (string) $manifest->execution_uuid,
            'replay_uuid' => $replayUuid,
        ]);

        $started = hrtime(true);
        try {
            $researchTrace = (bool) config('temporal.research_trace', false);
            $envelope = $this->replayEnvelope(
                $manifest,
                $output->provenance_snapshot,
                $replayUuid,
                $requestId,
                $laravelCorrelationId,
                $researchTrace
            );
            $this->lookupGuard->begin();
            try {
                $engineStartedAt = hrtime(true);
                $response = $this->postReplay($envelope, $requestId);
                $engineMicroseconds = intdiv(hrtime(true) - $engineStartedAt, 1000);
                $guardReport = $this->lookupGuard->finish();
            } catch (Throwable $exception) {
                $this->lookupGuard->abort();
                throw $exception;
            }

            $replayed = [
                'components' => (array) ($response['components'] ?? []),
                'summary' => (array) ($response['summary'] ?? []),
                'provenance' => (array) ($response['provenance'] ?? []),
            ];
            $replayHash = $this->canonical->sha256($replayed);
            $this->assertEqualHash($replayHash, (string) ($response['output_sha256'] ?? ''), 'replay.output_sha256');
            if ($mode === self::MODE_STRICT) {
                $this->assertEqualHash((string) $manifest->generated_grl_sha256, (string) ($response['generated_grl_sha256'] ?? ''), 'replay.generated_grl_sha256');
            }

            $original = [
                'components' => $output->components_snapshot,
                'summary' => $output->summary_snapshot,
                'provenance' => $output->provenance_snapshot,
            ];
            $comparatorStartedAt = hrtime(true);
            $comparison = $this->comparator->compareWithEvidence(
                $original,
                $replayed,
                (string) $manifest->original_output_sha256,
                $replayHash
            );
            $comparatorMicroseconds = intdiv(hrtime(true) - $comparatorStartedAt, 1000);
            $differences = $comparison['differences'];
            $applicability = $this->versionApplicability->evaluate($manifest, $replayed['provenance']);
            if ($mode !== self::MODE_DRY_RUN) {
                foreach ($differences as $difference) {
                    PayrollReplayDifference::create(['replay_run_id' => $run->getKey()] + $difference);
                }
            }

            $status = $differences === [] ? 'MATCHED' : 'MISMATCHED';
            $run->update([
                'status' => $status,
                'replay_output_sha256' => $replayHash,
                'difference_count' => count($differences),
                'failure_code' => $status === 'MISMATCHED' ? 'REPLAY_OUTPUT_MISMATCH' : null,
                'failure_message' => $status === 'MISMATCHED' ? 'Replay output differs from the locked original output.' : null,
                'finished_at' => now(),
                'latency_microseconds' => intdiv(hrtime(true) - $started, 1000),
                'query_count' => (int) ($guardReport['query_count'] ?? 0),
                'go_request_id' => (string) ($response['request_id'] ?? ''),
                'translator_trace_id' => (string) ($response['translator_trace_id'] ?? ''),
                'grule_execution_id' => (string) ($response['grule_execution_id'] ?? ''),
                'correlation_status' => 'RUNTIME_CORRELATED',
                'runtime_correlation_events' => (array) ($response['correlation_events'] ?? []),
                'forbidden_lookup_trace' => $guardReport,
                'rounding_trace' => (array) ($response['rounding_trace'] ?? []),
            ]);
            $this->audit($run, $actorId, 'REPLAY_FINISHED', [
                'status' => $status,
                'difference_count' => count($differences),
                'request_id' => $requestId,
                'translator_trace_id' => (string) ($response['translator_trace_id'] ?? ''),
                'grule_execution_id' => (string) ($response['grule_execution_id'] ?? ''),
            ]);

            $report = $this->report($run->fresh(['differences', 'auditLogs']), $differences, $response);
            $report['comparator_result'] = $comparison;
            $report['version_applicability'] = $applicability;
            $report['replay_request'] = $envelope;
            $report['stage_latencies_microseconds'] = [
                'manifest_validation' => $manifestValidationMicroseconds,
                'replay_execution' => $engineMicroseconds,
                'comparator' => $comparatorMicroseconds,
                'total' => intdiv(hrtime(true) - $replayCalledAt, 1000),
            ];
            return $report;
        } catch (Throwable $exception) {
            $failure = $exception instanceof TemporalReplayException
                ? $exception
                : new TemporalReplayException('REPLAY_EXECUTION_FAILED', $exception->getMessage(), 'replay');
            $run->update([
                'status' => 'FAILED',
                'failure_code' => $failure->failureCode,
                'failure_message' => $failure->getMessage(),
                'finished_at' => now(),
                'latency_microseconds' => intdiv(hrtime(true) - $started, 1000),
            ]);
            $this->audit($run, $actorId, 'REPLAY_FAILED', $failure->toArray());
            throw $failure;
        }
    }

    public function report(PayrollReplayRun $run, ?array $differences = null, ?array $response = null): array
    {
        $run->loadMissing(['manifest', 'differences', 'auditLogs']);
        return [
            'replay_uuid' => $run->replay_uuid,
            'execution_uuid' => $run->manifest->execution_uuid,
            'mode' => $run->mode,
            'status' => $run->status,
            'original_output_sha256' => $run->original_output_sha256,
            'replay_output_sha256' => $run->replay_output_sha256,
            'difference_count' => $run->difference_count,
            'differences' => $differences ?? $run->differences->map->only(['path', 'difference_type', 'original_value', 'replayed_value', 'severity'])->all(),
            'failure' => $run->failure_code === null ? null : ['code' => $run->failure_code, 'message' => $run->failure_message],
            'latency_microseconds' => $run->latency_microseconds,
            'snapshot_bytes' => $run->snapshot_bytes,
            'query_count' => $run->query_count,
            'request_id' => $run->request_id,
            'laravel_correlation_id' => $run->laravel_correlation_id,
            'go_request_id' => $run->go_request_id,
            'translator_trace_id' => $run->translator_trace_id,
            'grule_execution_id' => $run->grule_execution_id,
            'correlation_status' => $run->correlation_status,
            'runtime_correlation_events' => $run->runtime_correlation_events ?? [],
            'forbidden_lookup_trace' => $run->forbidden_lookup_trace,
            'rounding_trace' => $run->rounding_trace ?? [],
            'engine_response' => $response,
        ];
    }

    private function lock(PayrollExecutionManifest $manifest, PayrollExecutionOutput $output, CarbonImmutable $lockedAt): PayrollExecutionManifest
    {
        $manifest->setRelation('output', $output);
        $manifest->locked_at = $lockedAt;
        $manifest->manifest_sha256 = str_repeat('0', 64);
        $export = $this->integrity->export($manifest, $output);
        $manifest->manifest_sha256 = $this->integrity->manifestHash($export);
        $manifest->save();

        $locked = $manifest->fresh('output');
        $this->assertEqualHash($this->canonical->sha256($locked->facts_snapshot), (string) $locked->facts_sha256, 'persisted.facts_sha256');
        $this->assertEqualHash($this->canonical->sha256($locked->ruleset_snapshot), (string) $locked->ruleset_sha256, 'persisted.ruleset_sha256');
        $this->integrity->validate($locked);
        return $locked;
    }

    private function replayEnvelope(
        PayrollExecutionManifest $manifest,
        array $provenance,
        string $replayUuid,
        string $requestId,
        string $laravelCorrelationId,
        bool $researchTrace
    ): array
    {
        $this->compatibility->migrateSnapshotForReadOnlyReplay($manifest->ruleset_snapshot, (string) $manifest->tpr_ir_schema_version);
        return [
            'mode' => 'TEMPORAL_REPLAY',
            'execution_uuid' => (string) $manifest->execution_uuid,
            'replay_uuid' => $replayUuid,
            'request_id' => $requestId,
            'original_request_id' => (string) ($provenance['request_id'] ?? ''),
            'laravel_correlation_id' => $laravelCorrelationId,
            'manifest_version' => (string) $manifest->manifest_version,
            'tpr_ir_schema_version' => (string) $manifest->tpr_ir_schema_version,
            'facts_snapshot' => $manifest->facts_snapshot,
            'ruleset_snapshot' => $manifest->ruleset_snapshot,
            'component_types_snapshot' => $manifest->component_types_snapshot,
            'expected_hashes' => [
                'facts_sha256' => (string) $manifest->facts_sha256,
                'ruleset_sha256' => (string) $manifest->ruleset_sha256,
                'generated_grl_sha256' => (string) $manifest->generated_grl_sha256,
                'original_output_sha256' => (string) $manifest->original_output_sha256,
            ],
            'version_identities' => [
                'rule_version_ids' => $manifest->rule_version_ids,
                'rate_version_ids' => $manifest->rate_version_ids,
                'tax_version_ids' => $manifest->tax_version_ids,
                'binding_status' => $manifest->version_binding_status,
            ],
            'translator_version' => (string) $manifest->translator_version,
            'engine_version' => (string) $manifest->engine_version,
            'rounding_policy' => $manifest->rounding_policy,
            'research_trace' => $researchTrace,
        ];
    }

    private function postReplay(array $envelope, string $requestId): array
    {
        $endpoint = rtrim((string) config('services.rule_engine.url', 'http://localhost:8081'), '/') . '/replay';
        $timeout = max((int) config('services.rule_engine.replay_timeout_seconds', 45), 1);
        $response = Http::timeout($timeout)->acceptJson()->withHeaders(['X-Request-ID' => $requestId])
            ->withBody($this->canonical->encode($envelope), 'application/json')
            ->post($endpoint);
        if (!$response->ok()) {
            $this->throwEngineFailure($response);
        }
        $decoded = $response->json();
        if (!is_array($decoded)) {
            throw new TemporalReplayException('REPLAY_EXECUTION_FAILED', 'Temporal engine returned invalid JSON.', 'response');
        }
        $correlations = [
            'response_header' => (string) $response->header('X-Request-ID'),
            'request_id' => (string) ($decoded['request_id'] ?? ''),
            'replay_uuid' => (string) ($decoded['replay_uuid'] ?? ''),
            'execution_uuid' => (string) ($decoded['execution_uuid'] ?? ''),
            'laravel_correlation_id' => (string) ($decoded['laravel_correlation_id'] ?? ''),
            'translator_trace_id' => (string) ($decoded['translator_trace_id'] ?? ''),
            'grule_execution_id' => (string) ($decoded['grule_execution_id'] ?? ''),
        ];
        if ($correlations['response_header'] !== $requestId
            || $correlations['request_id'] !== $requestId
            || $correlations['replay_uuid'] !== (string) ($envelope['replay_uuid'] ?? '')
            || $correlations['execution_uuid'] !== (string) ($envelope['execution_uuid'] ?? '')
            || $correlations['laravel_correlation_id'] !== (string) ($envelope['laravel_correlation_id'] ?? '')
            || !Str::isUuid($correlations['translator_trace_id'])
            || !Str::isUuid($correlations['grule_execution_id'])
            || (array) ($decoded['correlation_events'] ?? []) === []) {
            throw new TemporalReplayException(
                'REPLAY_EXECUTION_FAILED',
                'Temporal engine runtime correlation evidence is incomplete.',
                'response.correlation',
                $correlations
            );
        }
        return $decoded;
    }

    private function throwEngineFailure(Response $response): never
    {
        $body = $response->json();
        $code = (string) data_get($body, 'error.error_code', data_get($body, 'error_code', 'REPLAY_EXECUTION_FAILED'));
        $message = (string) data_get($body, 'error.message', data_get($body, 'message', 'Temporal engine rejected the replay.'));
        $path = (string) data_get($body, 'error.path', data_get($body, 'path', 'engine'));
        $allowed = ['REPLAY_MANIFEST_INVALID', 'REPLAY_HASH_MISMATCH', 'REPLAY_SCHEMA_UNSUPPORTED', 'REPLAY_VERSION_MISSING', 'REPLAY_EXECUTION_FAILED'];
        throw new TemporalReplayException(in_array($code, $allowed, true) ? $code : 'REPLAY_EXECUTION_FAILED', $message, $path, ['http_status' => $response->status()]);
    }

    private function canonicalVersionIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids, SORT_NUMERIC);
        if ($ids === [] || $ids[0] > 0) {
            return $ids;
        }
        throw new TemporalReplayException('REPLAY_VERSION_MISSING', 'Version IDs must be positive.', 'version_identities');
    }

    private function assertEqualHash(string $actual, string $expected, string $path): void
    {
        if (preg_match('/^[a-f0-9]{64}$/', $expected) !== 1 || !hash_equals($expected, $actual)) {
            throw new TemporalReplayException('REPLAY_HASH_MISMATCH', 'SHA-256 integrity verification failed.', $path, [
                'expected_sha256' => $expected,
                'actual_sha256' => $actual,
            ]);
        }
    }

    private function audit(PayrollReplayRun $run, ?string $actorId, string $action, array $metadata): void
    {
        PayrollReplayAuditLog::create([
            'replay_run_id' => $run->getKey(),
            'actor_id' => $actorId,
            'correlation_id' => $run->laravel_correlation_id,
            'action' => $action,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }
}
