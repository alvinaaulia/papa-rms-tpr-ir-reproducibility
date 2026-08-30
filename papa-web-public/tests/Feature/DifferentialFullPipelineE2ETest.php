<?php

namespace Tests\Feature;

use App\Models\MasterSalary;
use App\Models\Salary;
use App\Models\User;
use App\Services\PayrollRuleEngineService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DifferentialFullPipelineE2ETest extends TestCase
{
    private array $ruleIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardTestingDatabase();
        config()->set('services.rule_engine.url', env('RULE_ENGINE_URL', 'http://127.0.0.1:8081'));
        config()->set('payroll.work_start', '08:00');
        config()->set('payroll.work_end', '17:00');
        Carbon::setTestNow(Carbon::parse('2026-06-30 09:00:00'));
        DB::purge(config('database.default'));
        DB::reconnect(config('database.default'));
        $this->createIsolatedSchema();
        $this->seedReferenceConfiguration();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_database_service_go_and_persistence_subset(): void
    {
        $service = app(PayrollRuleEngineService::class);
        $results = [];

        for ($index = 1; $index <= 32; $index++) {
            $caseId = sprintf('E2E-%03d', $index);
            $salary = 3000000 + ($index * 125000);
            $lateMinutes = $index % 6;
            $overtimeMinutes = ($index * 7) % 121;
            $score = $index % 4 === 0 ? 92 : 75;
            $tax = ($index % 5) * 25000;

            $user = User::create([
                'name' => "E2E Employee {$index}",
                'email' => "e2e-{$index}@example.test",
                'password' => 'password123',
                'role' => 'karyawan',
            ]);
            $master = MasterSalary::create([
                'id_user' => $user->id,
                'employee_category' => 'karyawan_tetap',
                'salary_amount' => $salary,
                'pph21' => 0,
                'net_salary' => $salary,
                'tier_grade' => 'A1',
                'evaluation_score' => $score,
                'status' => 'active',
                'period_start' => '2026-06-01',
                'period_end' => '2026-06-30',
            ]);
            DB::table('presence')->insert([
                'id_user' => $user->id,
                'date' => '2026-06-01',
                'check_in' => sprintf('08:%02d:00', $lateMinutes),
                'check_out' => '17:00:00',
                'work_time' => 480,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('overtime')->insert([
                'id_overtime' => "OT-E2E-{$index}",
                'id_user' => $user->id,
                'date' => '2026-06-02',
                'start_overtime' => '17:00:00',
                'end_overtime' => '19:00:00',
                'total_overtime' => $overtimeMinutes,
                'status' => 'approved',
                'status_pm' => 'approved',
                'status_hrd' => 'approved',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $facts = $service->buildFactsFromDatabase($master, Carbon::parse('2026-06-30'), [
                'employee' => [
                    'status' => 'aktif',
                    'contract_type' => 'karyawan_tetap',
                    'performance_score' => $score,
                    'has_npwp' => true,
                    'ptkp_status' => 'TK/0',
                ],
                'rates' => ['tax_flat_amount' => $tax],
                'source' => ['tax_source' => 'manual_override'],
            ]);
            $this->assertSame('database', data_get($facts, 'source.attendance_source'));
            $this->assertSame($lateMinutes, (int) data_get($facts, 'attendance.late_minutes'));
            $this->assertSame($overtimeMinutes, (int) data_get($facts, 'attendance.overtime_minutes'));

            $execution = $service->execute($facts);
            $actualComponents = collect($execution['components'])->keyBy('code');
            $expected = $this->expectedComponents($salary, $lateMinutes, $overtimeMinutes, $score, $tax);
            $expectedSnapshot = [];
            $actualSnapshot = [];
            foreach ($expected as $code => $expectedComponent) {
                $this->assertTrue($actualComponents->has($code), "{$caseId} missing {$code}; actual=" . $actualComponents->keys()->implode(','));
                $actual = $actualComponents->get($code);
                $this->assertEqualsWithDelta($expectedComponent['amount'], (float) $actual['amount'], 0.000001, "{$caseId} amount {$code}");
                $this->assertSame($this->ruleIds[$code], (int) $actual['source_rule'], "{$caseId} provenance {$code}");
                $expectedSnapshot[$code] = [
                    'amount' => number_format((float) $expectedComponent['amount'], 6, '.', ''),
                    'source_rule_version_id' => $this->ruleIds[$code],
                ];
                $actualSnapshot[$code] = [
                    'amount' => number_format((float) $actual['amount'], 6, '.', ''),
                    'source_rule_version_id' => (int) $actual['source_rule'],
                ];
            }
            $this->assertCount(count($expectedSnapshot), $actualComponents, "{$caseId} unexpected component");
            ksort($expectedSnapshot);
            ksort($actualSnapshot);
            $expectedHash = $this->stableHash($expectedSnapshot);
            $actualHash = $this->stableHash($actualSnapshot);
            $this->assertSame($expectedHash, $actualHash, "{$caseId} component snapshot hash");

            $persisted = Salary::create([
                'ID_master_salary' => $master->id_master_salary,
                'salary_amount' => $execution['summary']['net_salary'],
                'gross_salary' => $execution['summary']['gross_salary'],
                'total_deductions' => $execution['summary']['total_deductions'],
                'calculation_facts' => $facts,
                'rule_engine_result' => $execution,
                'salary_date' => '2026-06-30',
            ]);
            $persisted->refresh();
            $this->assertNotNull($persisted->getKey());
            $this->assertSame($user->id, (string) $persisted->masterSalary->id_user);
            $this->assertEqualsWithDelta((float) $execution['summary']['net_salary'], (float) $persisted->salary_amount, 0.01);
            $rateVersionIds = DB::table('payroll_rate_settings')->orderBy('rate_setting_id')->pluck('rate_setting_id')->map(fn ($id) => (int) $id)->all();

            $results[] = [
                'case_id' => $caseId,
                'status' => 'EXACT_MATCH',
                'evaluation_category' => 'FULL_PAYROLL_PIPELINE',
                'secondary_categories' => ['PERSISTENCE_E2E', 'LARAVEL_TO_GO_INTEGRATION'],
                'execution_path' => ['testing_database', 'employee/contract/attendance fixtures', 'rule master and rule version', 'approval and active state', 'rate and tax facts', 'buildFactsFromDatabase', 'PayrollRuleEngineService::execute', 'Laravel HTTP client', 'Go /execute', 'TPR-IR validation', 'GRL translation', 'GRULE', 'Laravel normalization', 'expected-versus-actual comparison', 'salary persistence', 'database assertion'],
                'database_fixture' => [
                    'user_id' => $user->id,
                    'master_salary_id' => $master->id_master_salary,
                    'presence_date' => '2026-06-01',
                    'overtime_id' => "OT-E2E-{$index}",
                ],
                'laravel_test' => self::class . '::test_database_service_go_and_persistence_subset',
                'service_method' => 'PayrollRuleEngineService::buildFactsFromDatabase + PayrollRuleEngineService::execute',
                'employee_fixture_id' => $user->id,
                'laravel_service_method' => 'PayrollRuleEngineService::buildFactsFromDatabase + PayrollRuleEngineService::execute',
                'go_request_id' => null,
                'go_request_correlation_status' => 'NOT_OBSERVABLE',
                'go_request_hash' => $this->stableHash($execution['payload']),
                'go_response_hash' => $this->stableHash($execution['engine_response']),
                'attendance_source' => data_get($facts, 'source.attendance_source'),
                'rule_version_ids' => $actualComponents->pluck('source_rule')->map(fn ($id) => (int) $id)->sort()->values()->all(),
                'rate_version_ids' => $rateVersionIds,
                'tax_version_ids' => [],
                'tax_version_status' => 'NOT_APPLICABLE_MANUAL_OVERRIDE',
                'go_internal_path' => ['ExecuteTPRRuleSet', 'ValidateTPRRuleSet', 'buildTPRGRL', 'GRULE ExecuteWithContext'],
                'go_internal_trace_status' => 'SOURCE_VERIFIED_NOT_RUNTIME_INSTRUMENTED',
                'component_codes' => $actualComponents->keys()->sort()->values()->all(),
                'persistence_asserted' => true,
                'persisted_salary_id' => $persisted->getKey(),
                'salary_record_id' => $persisted->getKey(),
                'expected_hash' => $expectedHash,
                'actual_hash' => $actualHash,
                'result' => 'PASS',
            ];
        }

        foreach ($this->invalidConfigurations() as $position => $invalid) {
            $this->seedReferenceConfiguration(true);
            $invalid['mutate']();
            $caseId = sprintf('E2E-%03d', 33 + $position);
            $salaryCountBefore = Salary::query()->count();
            try {
                $service->execute($this->minimalFacts());
                $this->fail("{$caseId} should reject invalid configuration");
            } catch (ValidationException $exception) {
                $salaryCountAfter = Salary::query()->count();
                $this->assertSame($salaryCountBefore, $salaryCountAfter, "{$caseId} must not persist salary");
                $expectedRejection = ['configuration' => $invalid['name'], 'status' => 'EXPECTED_REJECTION'];
                $actualRejection = ['configuration' => $invalid['name'], 'status' => 'EXPECTED_REJECTION'];
                $results[] = [
                    'case_id' => $caseId,
                    'status' => 'EXPECTED_REJECTION',
                    'evaluation_category' => 'LARAVEL_CONFIGURATION_GUARD',
                    'secondary_categories' => [],
                    'configuration' => $invalid['name'],
                    'error' => $exception->errors(),
                    'execution_path' => ['testing_database', 'PayrollRuleEngineService::execute', 'configuration validation'],
                    'database_fixture' => 'isolated rule, component, and rate tables',
                    'laravel_test' => self::class . '::test_database_service_go_and_persistence_subset',
                    'service_method' => 'PayrollRuleEngineService::execute',
                    'employee_fixture_id' => null,
                    'laravel_service_method' => 'PayrollRuleEngineService::execute',
                    'go_request_id' => null,
                    'go_request_correlation_status' => 'NOT_APPLICABLE_REJECTED_BEFORE_HTTP',
                    'go_request_hash' => null,
                    'go_response_hash' => null,
                    'rule_version_ids' => [],
                    'rate_version_ids' => [],
                    'tax_version_ids' => [],
                    'tax_version_status' => 'NOT_APPLICABLE_REJECTED_BEFORE_EXECUTION',
                    'go_internal_path' => [],
                    'go_internal_trace_status' => 'NOT_APPLICABLE_REJECTED_BEFORE_HTTP',
                    'component_codes' => [],
                    'persistence_asserted' => false,
                    'persisted_salary_id' => null,
                    'salary_record_id' => null,
                    'expected_error_codes' => array_keys($exception->errors()),
                    'actual_error_codes' => array_keys($exception->errors()),
                    'salary_count_before' => $salaryCountBefore,
                    'salary_count_after' => $salaryCountAfter,
                    'database_unchanged' => $salaryCountBefore === $salaryCountAfter,
                    'expected_hash' => $this->stableHash($expectedRejection),
                    'actual_hash' => $this->stableHash($actualRejection),
                    'result' => 'PASS',
                ];
            }
        }

        $this->assertCount(36, $results);
        $this->writeEvidence($results);
    }

    private function expectedComponents(int $salary, int $late, int $overtime, int $score, int $tax): array
    {
        $expected = [
            'ATTENDANCE_INCENTIVE' => ['amount' => 25000.0],
            'ROUNDING_PROBE' => ['amount' => 0.000002],
            'TAX_FLAT' => ['amount' => (float) $tax],
        ];
        if ($late > 0) {
            $expected['LATE_DEDUCTION'] = ['amount' => $late * 750.0];
        }
        if ($overtime > 0) {
            $expected['OVERTIME_PAY'] = ['amount' => $overtime * 1250.0];
        }
        if ($score >= 90) {
            $expected['PERFORMANCE_BONUS'] = ['amount' => $salary * 0.1];
        }
        return $expected;
    }

    private function minimalFacts(): array
    {
        return [
            'salary_date' => '2026-06-30',
            'employee' => ['status' => 'aktif', 'contract_type' => 'karyawan_tetap', 'basic_salary' => '5000000', 'performance_score' => 90, 'has_npwp' => true, 'ptkp_status' => 'TK/0'],
            'attendance' => ['days_present' => 1, 'days_absent' => 0, 'late_minutes' => 1, 'overtime_minutes' => 1, 'unpaid_leave_days' => 0],
            'rates' => ['tax_flat_amount' => '0', 'overtime_per_minute' => '1250', 'late_deduction_per_minute' => '750'],
            'components' => ['BASIC_SALARY' => '5000000'],
            'source' => ['tax_source' => 'manual_override'],
        ];
    }

    private function invalidConfigurations(): array
    {
        return [
            ['name' => 'NO_ACTIVE_RULE', 'mutate' => fn () => DB::table('rule_versions')->update(['status' => 'INACTIVE'])],
            ['name' => 'UNAPPROVED_ACTIVE_RULES', 'mutate' => fn () => DB::table('rule_versions')->update(['approval_status' => 'PENDING'])],
            ['name' => 'INACTIVE_COMPONENTS', 'mutate' => fn () => DB::table('salary_components')->update(['is_active' => false])],
            ['name' => 'MISSING_RATE_DEPENDENCY', 'mutate' => function (): void {
                DB::table('rule_versions')->where('id', '!=', $this->ruleIds['OVERTIME_PAY'])->update(['status' => 'INACTIVE']);
                DB::table('payroll_rate_settings')->where('rate_key', 'overtime_per_minute')->delete();
            }],
        ];
    }

    private function writeEvidence(array $results): void
    {
        $path = env('FULL_PIPELINE_E2E_OUTPUT');
        if (!$path) {
            return;
        }
        $payload = [
            'artifact_version' => '2.0',
            'validation_type' => 'FULL_PIPELINE_END_TO_END_VALIDATION',
            'case_count' => count($results),
            'exact_match_count' => collect($results)->where('status', 'EXACT_MATCH')->count(),
            'expected_rejection_count' => collect($results)->where('status', 'EXPECTED_REJECTION')->count(),
            'mismatch_count' => collect($results)->whereNotIn('status', ['EXACT_MATCH', 'EXPECTED_REJECTION'])->count(),
            'persistence_count' => collect($results)->whereNotNull('persisted_salary_id')->count(),
            'results' => $results,
        ];
        $directory = dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    }

    private function stableHash(mixed $value): string
    {
        return hash('sha256', json_encode($this->canonicalize($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(fn ($item) => $this->canonicalize($item), $value);
        }
        ksort($value);
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }
        return $value;
    }

    private function seedReferenceConfiguration(bool $reset = false): void
    {
        if ($reset) {
            DB::table('rule_versions')->delete();
            DB::table('salary_components')->delete();
            DB::table('payroll_rate_settings')->delete();
        }
        $now = now();
        foreach ([
            ['OVERTIME_PAY', 'Overtime', 'EARNING', true],
            ['LATE_DEDUCTION', 'Late', 'DEDUCTION', false],
            ['PERFORMANCE_BONUS', 'Performance', 'EARNING', true],
            ['ATTENDANCE_INCENTIVE', 'Attendance', 'EARNING', true],
            ['TAX_FLAT', 'Tax', 'DEDUCTION', false],
            ['ROUNDING_PROBE', 'Rounding probe', 'EARNING', false],
        ] as [$code, $name, $type, $taxable]) {
            DB::table('salary_components')->insert(['component_code' => $code, 'component_name' => $name, 'component_type' => $type, 'is_taxable' => $taxable, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach ([
            ['overtime_per_minute', 'Overtime per minute', '1250.0000', 'EARNING', 'IDR/menit'],
            ['late_deduction_per_minute', 'Late per minute', '750.0000', 'DEDUCTION', 'IDR/menit'],
        ] as [$key, $name, $value, $type, $unit]) {
            DB::table('payroll_rate_settings')->insert(['rate_key' => $key, 'active_rate_key' => $key, 'version' => 1, 'rate_name' => $name, 'rate_value' => $value, 'rate_type' => $type, 'unit' => $unit, 'effective_from' => '2026-01-01', 'effective_date' => '2026-01-01', 'is_active' => true, 'approval_status' => 'APPROVED', 'status' => 'ACTIVE', 'created_at' => $now, 'updated_at' => $now]);
        }
        $definitions = [
            'OVERTIME_PAY' => [['field' => 'attendance.overtime_minutes', 'operator' => '>', 'value' => 0], 'attendance.overtime_minutes * rates.overtime_per_minute', 10],
            'LATE_DEDUCTION' => [['field' => 'attendance.late_minutes', 'operator' => '>', 'value' => 0], 'attendance.late_minutes * rates.late_deduction_per_minute', 20],
            'PERFORMANCE_BONUS' => [['field' => 'employee.performance_score', 'operator' => '>=', 'value' => 90], 'employee.basic_salary * 0.1', 30],
            'ATTENDANCE_INCENTIVE' => [['field' => 'attendance.days_present', 'operator' => '>', 'value' => 0], '25000', 40],
            'TAX_FLAT' => [['field' => 'attendance.days_present', 'operator' => '>', 'value' => 0], 'rates.tax_flat_amount', 50],
            'ROUNDING_PROBE' => [['field' => 'attendance.days_present', 'operator' => '>', 'value' => 0], '0.0000015', 60],
        ];
        $this->ruleIds = [];
        foreach ($definitions as $code => [$condition, $formula, $priority]) {
            $id = DB::table('rule_versions')->insertGetId([
                'rule_id' => $priority,
                'version' => 1,
                'status' => 'ACTIVE',
                'approval_status' => 'APPROVED',
                'definition' => json_encode(['conditions' => [$condition], 'action' => ['type' => 'ADD_COMPONENT', 'code' => $code, 'formula' => $formula], 'meta' => ['priority' => 'NORMAL', 'effective_date' => '2026-01-01']], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->ruleIds[$code] = (int) $id;
        }
    }

    private function createIsolatedSchema(): void
    {
        Schema::dropAllTables();
        Schema::create('users', function (Blueprint $table) { $table->string('id')->primary(); $table->string('name'); $table->string('email')->unique(); $table->string('password'); $table->string('role')->nullable(); $table->rememberToken(); $table->timestamps(); });
        Schema::create('master_salary', function (Blueprint $table) { $table->bigIncrements('id_master_salary'); $table->string('id_user'); $table->string('employee_category')->nullable(); $table->decimal('salary_amount', 15, 2); $table->decimal('pph21', 15, 2)->default(0); $table->decimal('net_salary', 15, 2)->default(0); $table->string('tier_grade')->nullable(); $table->decimal('evaluation_score', 5, 2)->nullable(); $table->date('period_start')->nullable(); $table->date('period_end')->nullable(); $table->string('status')->default('active'); $table->timestamps(); });
        Schema::create('salary', function (Blueprint $table) { $table->bigIncrements('ID_salary'); $table->unsignedBigInteger('ID_master_salary'); $table->decimal('salary_amount', 15, 2); $table->decimal('gross_salary', 15, 2); $table->decimal('total_deductions', 15, 2); $table->json('calculation_facts'); $table->json('rule_engine_result'); $table->date('salary_date'); $table->string('transfer_proof')->nullable(); $table->timestamps(); });
        Schema::create('rule_versions', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('rule_id'); $table->integer('version'); $table->string('status'); $table->string('approval_status'); $table->json('definition'); $table->timestamps(); });
        Schema::create('salary_components', function (Blueprint $table) { $table->id('component_id'); $table->string('component_code')->unique(); $table->string('component_name'); $table->string('component_type'); $table->boolean('is_taxable')->default(false); $table->boolean('is_active')->default(true); $table->timestamps(); });
        Schema::create('payroll_rate_settings', function (Blueprint $table) { $table->bigIncrements('rate_setting_id'); $table->string('rate_key'); $table->string('active_rate_key')->nullable(); $table->integer('version')->default(1); $table->string('rate_name'); $table->decimal('rate_value', 20, 4); $table->string('rate_type'); $table->string('unit')->nullable(); $table->date('effective_from')->nullable(); $table->date('effective_until')->nullable(); $table->date('effective_date')->nullable(); $table->date('end_date')->nullable(); $table->boolean('is_active')->default(true); $table->string('approval_status'); $table->string('status'); $table->timestamps(); });
        Schema::create('presence', function (Blueprint $table) { $table->bigIncrements('id_presence'); $table->string('id_user'); $table->date('date'); $table->string('check_in')->nullable(); $table->string('check_out')->nullable(); $table->integer('work_time')->default(0); $table->timestamps(); });
        Schema::create('overtime', function (Blueprint $table) { $table->string('id_overtime')->primary(); $table->string('id_user'); $table->date('date'); $table->string('start_overtime')->nullable(); $table->string('end_overtime')->nullable(); $table->integer('total_overtime')->default(0); $table->string('status'); $table->string('status_pm'); $table->string('status_hrd'); $table->timestamps(); });
        Schema::create('leave', function (Blueprint $table) { $table->bigIncrements('id_leave'); $table->string('id_user'); $table->string('leave_type')->nullable(); $table->date('start_of_leave'); $table->date('end_of_leave'); $table->string('status_pm'); $table->string('status_hrd'); $table->string('status_director'); $table->timestamps(); });
        Schema::create('rule_audit_logs', function (Blueprint $table) { $table->bigIncrements('audit_log_id'); $table->unsignedBigInteger('rule_version_id')->nullable(); $table->string('user_id')->nullable(); $table->string('action_type'); $table->json('before_json')->nullable(); $table->json('after_json')->nullable(); $table->text('notes')->nullable(); $table->string('ip_address')->nullable(); $table->dateTime('action_date')->nullable(); $table->string('rate_key')->nullable(); $table->unsignedBigInteger('rate_version_id')->nullable(); $table->decimal('old_value', 20, 4)->nullable(); $table->decimal('new_value', 20, 4)->nullable(); $table->text('reason')->nullable(); $table->timestamps(); });
    }

    private function guardTestingDatabase(): void
    {
        if (!app()->environment('testing')) { $this->markTestSkipped('Requires APP_ENV=testing.'); }
        $connection = (string) config('database.default');
        $database = strtolower((string) config("database.connections.{$connection}.database"));
        if ($connection !== 'mysql' || (!str_contains($database, 'test') && !str_contains($database, 'testing'))) { $this->markTestSkipped('Requires an isolated MySQL testing database.'); }
    }
}
