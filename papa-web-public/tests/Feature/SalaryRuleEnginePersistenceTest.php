<?php

namespace Tests\Feature;

use App\Models\MasterSalary;
use App\Models\Salary;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SalaryRuleEnginePersistenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-06-25 09:00:00'));
        config()->set('payroll.work_start', '08:00');
        config()->set('payroll.work_end', '17:00');

        $this->guardMySqlTestingDatabase();

        DB::purge(config('database.default'));
        DB::reconnect(config('database.default'));

        $this->createMinimalTables();
        $this->seedActiveRulesAndComponents();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_master_salary_does_not_calculate_tax_outside_rule_engine(): void
    {
        $director = User::create([
            'name' => 'Director Payroll',
            'email' => 'director-payroll@example.test',
            'password' => 'password123',
            'role' => 'direktur',
        ]);

        $employee = User::create([
            'name' => 'Master Salary User',
            'email' => 'master-salary@example.test',
            'password' => 'password123',
            'role' => 'karyawan',
        ]);

        Sanctum::actingAs($director);

        $response = $this->postJson('/api/master-salary', [
            'id_user' => $employee->id,
            'employee_category' => 'karyawan_tetap',
            'salary_amount' => 9000000,
            'status' => 'active',
            'period_start' => '2026-06-01',
            'period_end' => '2026-06-30',
        ]);

        $response->assertCreated();
        $this->assertSame(0.0, (float) $response->json('data.pph21'));
        $this->assertSame(9000000.0, (float) $response->json('data.net_salary'));
        $this->assertDatabaseHas('master_salary', [
            'id_user' => $employee->id,
            'salary_amount' => 9000000,
            'pph21' => 0,
            'net_salary' => 9000000,
        ]);
    }

    public function test_pending_salary_does_not_apply_tax_when_rule_engine_is_unavailable(): void
    {
        $hrd = User::create([
            'name' => 'HRD Payroll',
            'email' => 'hrd-payroll@example.test',
            'password' => 'password123',
            'role' => 'hrd',
        ]);

        $employee = User::create([
            'name' => 'Legacy Tax User',
            'email' => 'legacy-tax@example.test',
            'password' => 'password123',
            'role' => 'karyawan',
        ]);

        MasterSalary::create([
            'id_user' => $employee->id,
            'employee_category' => 'permanent',
            'salary_amount' => 5000000,
            'pph21' => 250000,
            'net_salary' => 4750000,
            'status' => 'active',
            'period_start' => '2026-06-01',
            'period_end' => '2026-06-30',
        ]);

        Sanctum::actingAs($hrd);
        Http::fake(fn () => Http::response(['message' => 'engine unavailable'], 503));

        $response = $this->getJson('/api/salary/pending?salary_date=2026-06-30');

        $response->assertOk();
        $this->assertSame('rule_engine_unavailable', $response->json('data.0.calculation_status'));
        $this->assertSame(0.0, (float) $response->json('data.0.pph21'));
        $this->assertSame(0.0, (float) $response->json('data.0.tax_deduction'));
        $this->assertSame(0.0, (float) $response->json('data.0.total_deductions'));
        $this->assertSame(5000000.0, (float) $response->json('data.0.net_salary'));
        $this->assertSame([], $response->json('data.0.rule_breakdown.deductions'));
    }

    public function test_store_salary_persists_rule_engine_result_and_matches_salary_detail(): void
    {
        $hrd = User::create([
            'name' => 'HRD Payroll Store',
            'email' => 'hrd-payroll-store@example.test',
            'password' => 'password123',
            'role' => 'hrd',
        ]);

        $employee = User::create([
            'name' => 'Karyawan Test',
            'email' => 'karyawan-test@example.test',
            'password' => 'password123',
            'role' => 'karyawan',
        ]);

        $masterSalary = MasterSalary::create([
            'id_user' => $employee->id,
            'employee_category' => 'permanent',
            'salary_amount' => 1000000,
            'pph21' => 0,
            'net_salary' => 1000000,
            'tier_grade' => 'A1',
            'status' => 'active',
            'period_start' => '2026-05-01',
            'period_end' => '2026-05-31',
        ]);

        Sanctum::actingAs($hrd);

        $requests = [];

        Http::fake(function ($request) use (&$requests) {
            $payload = $request->data();
            $requests[] = $payload;

            return Http::response($this->temporalResponse($request, [
                    ['code' => 'ALLOW_TAX', 'amount' => 300000, 'source_rule' => 1],
                    ['code' => 'TAX_FLAT', 'amount' => 50000, 'source_rule' => 2],
                    ['code' => 'LATE_DEDUCTION', 'amount' => 10000, 'source_rule' => 3],
                ], [
                    'basic_salary' => 1000000,
                    'gross_salary' => 1300000,
                    'total_deductions' => 60000,
                    'net_salary' => 1240000,
                ]), 200);
        });

        $response = $this->postJson('/api/salary', [
            'id_master_salary' => $masterSalary->id_master_salary,
            'salary_date' => '2026-05-31',
            'use_manual_attendance' => true,
            'late_minutes' => 15,
            'overtime_minutes' => 120,
            'unpaid_leave_days' => 1,
            'late_deduction_per_minute' => 1000,
            'unpaid_leave_per_day' => 50000,
            'overtime_per_minute' => 2000,
            'tax_flat_amount' => 50000,
        ]);

        $response->assertCreated();
        $this->assertSame(1300000.0, (float) $response->json('data.gross_salary'));
        $this->assertSame(60000.0, (float) $response->json('data.total_deductions'));
        $this->assertSame(1240000.0, (float) $response->json('data.net_salary'));

        $this->assertCount(1, $requests, 'Manual tax should run a single rule-engine call.');
        $this->assertSame(50000, (int) data_get($requests[0], 'facts_snapshot.rates.tax_flat_amount'));
        $this->assertSame(1000000, (int) data_get($requests[0], 'facts_snapshot.employee.basic_salary'));

        $salaryId = (int) $response->json('data.id_salary');
        $salary = Salary::query()->findOrFail($salaryId);

        $this->assertSame(1300000.0, (float) $salary->gross_salary);
        $this->assertSame(60000.0, (float) $salary->total_deductions);
        $this->assertSame(1240000.0, (float) $salary->salary_amount);
        $this->assertSame(1300000.0, (float) data_get($salary->rule_engine_result, 'summary.gross_salary'));
        $this->assertSame(60000.0, (float) data_get($salary->rule_engine_result, 'summary.total_deductions'));
        $this->assertSame(1240000.0, (float) data_get($salary->rule_engine_result, 'summary.net_salary'));
        $this->assertCount(3, data_get($salary->rule_engine_result, 'components', []));
        $this->assertSame(1000000.0, (float) data_get($salary->calculation_facts, 'employee.basic_salary'));
        $this->assertSame(50000.0, (float) data_get($salary->calculation_facts, 'rates.tax_flat_amount'));

        $this->assertDatabaseHas('rule_audit_logs', [
            'action_type' => 'PAYSLIP_CREATE',
            'user_id' => $hrd->id,
        ]);

        $detailResponse = $this->getJson('/api/salary/detail/' . $salaryId);
        $detailResponse->assertOk();
        $this->assertSame(1300000.0, (float) $detailResponse->json('data.gross_salary'));
        $this->assertSame(60000.0, (float) $detailResponse->json('data.total_deductions'));
        $this->assertSame(1240000.0, (float) $detailResponse->json('data.net_salary'));
        $this->assertSame(1300000.0, (float) $detailResponse->json('data.rule_engine_result.summary.gross_salary'));
        $this->assertSame(60000.0, (float) $detailResponse->json('data.rule_engine_result.summary.total_deductions'));
        $this->assertSame(1240000.0, (float) $detailResponse->json('data.rule_engine_result.summary.net_salary'));
    }

    public function test_store_salary_golden_case_matches_take_home_pay_and_breakdown(): void
    {
        $hrd = User::create([
            'name' => 'HRD Golden Payroll',
            'email' => 'hrd-golden-payroll@example.test',
            'password' => 'password123',
            'role' => 'hrd',
        ]);

        $employee = User::create([
            'name' => 'Golden Payroll User',
            'email' => 'golden-payroll@example.test',
            'password' => 'password123',
            'role' => 'karyawan',
        ]);

        $masterSalary = MasterSalary::create([
            'id_user' => $employee->id,
            'employee_category' => 'permanent',
            'salary_amount' => 7500000,
            'pph21' => 0,
            'net_salary' => 7500000,
            'tier_grade' => 'A1',
            'status' => 'active',
            'period_start' => '2026-05-01',
            'period_end' => '2026-05-31',
        ]);

        Sanctum::actingAs($hrd);

        $requests = [];
        Http::fake(function ($request) use (&$requests) {
            $payload = $request->data();
            $requests[] = $payload;

            return Http::response($this->temporalResponse($request, [
                    ['code' => 'ALLOW_TAX', 'amount' => 6000, 'source_rule' => 1],
                    ['code' => 'LATE_DEDUCTION', 'amount' => 700000, 'source_rule' => 3],
                    ['code' => 'TAX_FLAT', 'amount' => 375000, 'source_rule' => 2],
                ], [
                // sengaja dibuat salah, service harus hitung ulang dari komponen
                    'basic_salary' => 7500000,
                    'gross_salary' => 1,
                    'total_deductions' => 2,
                    'net_salary' => 3,
                ]), 200);
        });

        $response = $this->postJson('/api/salary', [
            'id_master_salary' => $masterSalary->id_master_salary,
            'salary_date' => '2026-05-31',
            'use_manual_attendance' => true,
            'unpaid_leave_days' => 7,
            'unpaid_leave_per_day' => 100000,
            'tax_flat_amount' => 375000,
        ]);

        $response->assertCreated();
        $this->assertCount(1, $requests);
        $this->assertSame(375000, (int) data_get($requests[0], 'facts_snapshot.rates.tax_flat_amount'));
        $this->assertSame(7506000.0, (float) $response->json('data.gross_salary'));
        $this->assertSame(1075000.0, (float) $response->json('data.total_deductions'));
        $this->assertSame(6431000.0, (float) $response->json('data.net_salary'));

        $salaryId = (int) $response->json('data.id_salary');
        $salary = Salary::query()->findOrFail($salaryId);

        $this->assertSame(7506000.0, (float) $salary->gross_salary);
        $this->assertSame(1075000.0, (float) $salary->total_deductions);
        $this->assertSame(6431000.0, (float) $salary->salary_amount);
        $this->assertCount(1, data_get($salary->rule_engine_result, 'earnings', []));
        $this->assertCount(2, data_get($salary->rule_engine_result, 'deductions', []));

        $detailResponse = $this->getJson('/api/salary/detail/' . $salaryId)->assertOk();
        $detailDeductions = collect($detailResponse->json('data.deductions', []));
        $this->assertTrue($detailDeductions->contains(
            fn ($item) => (string) data_get($item, 'code') === 'LATE_DEDUCTION'
                && (float) data_get($item, 'amount') === 700000.0
        ));
        $this->assertTrue($detailDeductions->contains(
            fn ($item) => (string) data_get($item, 'code') === 'TAX_FLAT'
                && (float) data_get($item, 'amount') === 375000.0
        ));
    }

    public function test_store_salary_does_not_inject_pph21_when_tax_rule_is_not_active(): void
    {
        DB::table('rule_versions')
            ->where('rule_id', 2)
            ->update([
                'status' => 'INACTIVE',
                'updated_at' => now(),
            ]);

        $hrd = User::create([
            'name' => 'HRD Fallback Tax',
            'email' => 'hrd-fallback-tax@example.test',
            'password' => 'password123',
            'role' => 'hrd',
        ]);

        $employee = User::create([
            'name' => 'Fallback Tax User',
            'email' => 'fallback-tax@example.test',
            'password' => 'password123',
            'role' => 'karyawan',
        ]);

        $masterSalary = MasterSalary::create([
            'id_user' => $employee->id,
            'employee_category' => 'permanent',
            'salary_amount' => 5000000,
            'pph21' => 0,
            'net_salary' => 5000000,
            'tier_grade' => 'A1',
            'status' => 'active',
            'period_start' => '2026-05-01',
            'period_end' => '2026-05-31',
        ]);

        Sanctum::actingAs($hrd);

        Http::fake(function ($request) {
            return Http::response($this->temporalResponse($request, [
                    ['code' => 'ALLOW_TAX', 'amount' => 100000, 'source_rule' => 1],
                    ['code' => 'LATE_DEDUCTION', 'amount' => 5000, 'source_rule' => 3],
                ], [
                    'basic_salary' => 5000000,
                    'gross_salary' => 5100000,
                    'total_deductions' => 5000,
                    'net_salary' => 5095000,
                ]), 200);
        });

        $response = $this->postJson('/api/salary', [
            'id_master_salary' => $masterSalary->id_master_salary,
            'salary_date' => '2026-05-31',
            'tax_flat_amount' => 50000,
            'use_manual_attendance' => true,
        ]);

        $response->assertCreated();
        $this->assertSame(5100000.0, (float) $response->json('data.gross_salary'));
        $this->assertSame(5000.0, (float) $response->json('data.total_deductions'));
        $this->assertSame(5095000.0, (float) $response->json('data.net_salary'));

        $salaryId = (int) $response->json('data.id_salary');
        $detailResponse = $this->getJson('/api/salary/detail/' . $salaryId)->assertOk();
        $detailDeductions = collect($detailResponse->json('data.deductions', []));

        $this->assertFalse($detailDeductions->contains(
            fn ($item) => (string) data_get($item, 'code') === 'PPH21'
        ));
        $this->assertTrue($detailDeductions->contains(
            fn ($item) => (string) data_get($item, 'code') === 'LATE_DEDUCTION'
                && (float) data_get($item, 'amount') === 5000.0
        ));
    }

    public function test_store_salary_golden_case_rounds_and_clamps_negative_summary_values(): void
    {
        $hrd = User::create([
            'name' => 'HRD Clamp Summary',
            'email' => 'hrd-clamp-summary@example.test',
            'password' => 'password123',
            'role' => 'hrd',
        ]);

        $employee = User::create([
            'name' => 'Clamp Summary User',
            'email' => 'clamp-summary@example.test',
            'password' => 'password123',
            'role' => 'karyawan',
        ]);

        $masterSalary = MasterSalary::create([
            'id_user' => $employee->id,
            'employee_category' => 'permanent',
            'salary_amount' => 3000000,
            'pph21' => 0,
            'net_salary' => 3000000,
            'tier_grade' => 'A1',
            'status' => 'active',
            'period_start' => '2026-05-01',
            'period_end' => '2026-05-31',
        ]);

        Sanctum::actingAs($hrd);

        Http::fake(function ($request) {
            return Http::response($this->temporalResponse($request, [], [
                    'basic_salary' => 3000000,
                    'gross_salary' => -250.126,
                    'total_deductions' => -99.995,
                    'net_salary' => -350.121,
                ]), 200);
        });

        $response = $this->postJson('/api/salary', [
            'id_master_salary' => $masterSalary->id_master_salary,
            'salary_date' => '2026-05-31',
            'use_manual_attendance' => true,
        ]);

        $response->assertCreated();
        $this->assertSame(0.0, (float) $response->json('data.gross_salary'));
        $this->assertSame(0.0, (float) $response->json('data.total_deductions'));
        $this->assertSame(0.0, (float) $response->json('data.net_salary'));

        $salaryId = (int) $response->json('data.id_salary');
        $salary = Salary::query()->findOrFail($salaryId);
        $this->assertSame(0.0, (float) $salary->gross_salary);
        $this->assertSame(0.0, (float) $salary->total_deductions);
        $this->assertSame(0.0, (float) $salary->salary_amount);
        $this->assertSame(0.0, (float) data_get($salary->rule_engine_result, 'summary.gross_salary'));
        $this->assertSame(0.0, (float) data_get($salary->rule_engine_result, 'summary.total_deductions'));
        $this->assertSame(0.0, (float) data_get($salary->rule_engine_result, 'summary.net_salary'));
    }

    private function createMinimalTables(): void
    {
        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('project_team', function (Blueprint $table) {
            $table->string('id_project_team')->primary();
            $table->string('id_project');
            $table->string('id_user');
            $table->string('role_in_project', 100);
            $table->boolean('is_project_manager')->default(false);
            $table->timestamps();
        });

        Schema::create('master_salary', function (Blueprint $table) {
            $table->bigIncrements('id_master_salary');
            $table->string('id_user')->nullable();
            $table->string('employee_category')->nullable();
            $table->decimal('salary_amount', 15, 2)->default(0);
            $table->decimal('pph21', 15, 2)->default(0);
            $table->decimal('net_salary', 15, 2)->default(0);
            $table->string('tier_grade', 50)->nullable();
            $table->decimal('evaluation_score', 5, 2)->nullable();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->text('assessment_notes')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('salary', function (Blueprint $table) {
            $table->bigIncrements('ID_salary');
            $table->unsignedBigInteger('ID_master_salary');
            $table->decimal('salary_amount', 15, 2);
            $table->decimal('gross_salary', 15, 2)->nullable();
            $table->decimal('total_deductions', 15, 2)->nullable();
            $table->json('calculation_facts')->nullable();
            $table->json('rule_engine_result')->nullable();
            $table->date('salary_date');
            $table->string('transfer_proof')->nullable();
            $table->timestamps();
        });

        Schema::create('rule_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('rule_id')->nullable();
            $table->integer('version')->default(1);
            $table->string('status')->default('DRAFT');
            $table->string('approval_status')->default('PENDING');
            $table->json('definition');
            $table->timestamps();
        });

        Schema::create('salary_components', function (Blueprint $table) {
            $table->id('component_id');
            $table->string('component_code', 50)->unique();
            $table->string('component_name', 150);
            $table->string('component_type', 20);
            $table->text('description')->nullable();
            $table->boolean('is_taxable')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('company_taxes', function (Blueprint $table) {
            $table->bigIncrements('tax_id');
            $table->string('tax_code', 50)->unique();
            $table->string('tax_name', 150)->nullable();
            $table->string('tax_type', 20)->default('PPH21');
            $table->string('calculation_method', 20)->default('PERCENTAGE');
            $table->decimal('tax_rate', 8, 4)->nullable();
            $table->decimal('income_min', 15, 2)->nullable();
            $table->decimal('income_max', 15, 2)->nullable();
            $table->date('effective_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('presence', function (Blueprint $table) {
            $table->bigIncrements('id_presence');
            $table->string('id_user');
            $table->date('date')->nullable();
            $table->string('check_in')->nullable();
            $table->string('check_out')->nullable();
            $table->integer('work_time')->default(0);
            $table->timestamps();
        });

        Schema::create('overtime', function (Blueprint $table) {
            $table->string('id_overtime')->primary();
            $table->string('id_user');
            $table->date('date')->nullable();
            $table->string('start_overtime')->nullable();
            $table->string('end_overtime')->nullable();
            $table->integer('total_overtime')->default(0);
            $table->string('status')->default('pending');
            $table->string('status_pm')->default('pending');
            $table->string('status_hrd')->default('pending');
            $table->timestamps();
        });

        Schema::create('leave', function (Blueprint $table) {
            $table->bigIncrements('id_leave');
            $table->string('id_user');
            $table->string('leave_type')->nullable();
            $table->date('start_of_leave')->nullable();
            $table->date('end_of_leave')->nullable();
            $table->string('status_pm')->default('pending');
            $table->string('status_hrd')->default('pending');
            $table->string('status_director')->default('pending');
            $table->timestamps();
        });

        Schema::create('rule_audit_logs', function (Blueprint $table) {
            $table->bigIncrements('audit_log_id');
            $table->unsignedBigInteger('rule_version_id')->nullable();
            $table->string('user_id')->nullable();
            $table->string('action_type', 100);
            $table->json('before_json')->nullable();
            $table->json('after_json')->nullable();
            $table->text('notes')->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->dateTime('action_date')->nullable();
            $table->timestamps();
        });

        (require database_path('migrations/2026_08_02_000001_create_temporal_payroll_replay_tables.php'))->up();
    }

    private function temporalResponse($request, array $legacyComponents, array $summary): array
    {
        $payload = $request->data();
        $canonical = app(\App\Services\TemporalReplay\CanonicalJson::class);
        $ruleIds = (array) data_get($payload, 'version_identities.rule_version_ids', []);
        $components = collect($legacyComponents)->map(function (array $component) use ($payload, $ruleIds, $canonical): array {
            $versionId = (int) ($component['source_rule'] ?? 0);
            if (!in_array($versionId, $ruleIds, true)) {
                $versionId = (int) ($ruleIds[0] ?? 0);
            }
            $rule = collect(data_get($payload, 'ruleset_snapshot.rules', []))->firstWhere('version_id', $versionId);
            $code = (string) $component['code'];
            return [
                'code' => $code,
                'type' => (string) data_get($payload, "component_types_snapshot.{$code}"),
                'amount' => $canonical->money($component['amount']),
                'source_rule_id' => (string) data_get($rule, 'id', "rule-version-{$versionId}"),
                'source_rule_version_id' => $versionId,
                'contributor_rule_ids' => [(string) data_get($rule, 'id', "rule-version-{$versionId}")],
                'contributor_rule_version_ids' => [$versionId],
            ];
        })->sortBy('code')->values()->all();
        $summary = collect($summary)->map(fn ($value) => $canonical->money($value))->all();
        $provenance = [
            'rule_version_ids' => $ruleIds,
            'rate_version_ids' => (array) data_get($payload, 'version_identities.rate_version_ids', []),
            'tax_version_ids' => (array) data_get($payload, 'version_identities.tax_version_ids', []),
            'ruleset_sha256' => (string) data_get($payload, 'expected_hashes.ruleset_sha256'),
            'facts_sha256' => (string) data_get($payload, 'expected_hashes.facts_sha256'),
            'translator_version' => (string) data_get($payload, 'translator_version'),
            'engine_version' => (string) data_get($payload, 'engine_version'),
            'request_id' => (string) data_get($payload, 'request_id'),
            'execution_uuid' => (string) data_get($payload, 'execution_uuid'),
        ];
        $grl = 'mock temporal grl';
        return [
            'mode' => 'TEMPORAL_REPLAY',
            'execution_uuid' => $provenance['execution_uuid'],
            'request_id' => $provenance['request_id'],
            'components' => $components,
            'summary' => $summary,
            'provenance' => $provenance,
            'generated_grl' => $grl,
            'generated_grl_sha256' => hash('sha256', $grl),
            'output_sha256' => $canonical->sha256(['components' => $components, 'summary' => $summary, 'provenance' => $provenance]),
        ];
    }

    private function seedActiveRulesAndComponents(): void
    {
        $now = Carbon::now();

        DB::table('salary_components')->insert([
            [
                'component_code' => 'ALLOW_TAX',
                'component_name' => 'Allowance Taxable',
                'component_type' => 'EARNING',
                'is_taxable' => true,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'component_code' => 'TAX_FLAT',
                'component_name' => 'Tax Flat',
                'component_type' => 'DEDUCTION',
                'is_taxable' => false,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'component_code' => 'LATE_DEDUCTION',
                'component_name' => 'Late Deduction',
                'component_type' => 'DEDUCTION',
                'is_taxable' => false,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        DB::table('rule_versions')->insert([
            [
                'rule_id' => 1,
                'version' => 1,
                'status' => 'ACTIVE',
                'approval_status' => 'APPROVED',
                'definition' => json_encode([
                    'conditions' => [
                        ['field' => 'employee.status', 'operator' => '==', 'value' => 'aktif'],
                    ],
                    'action' => [
                        'type' => 'ADD_COMPONENT',
                        'code' => 'ALLOW_TAX',
                        'formula' => '300000',
                    ],
                ], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'rule_id' => 2,
                'version' => 1,
                'status' => 'ACTIVE',
                'approval_status' => 'APPROVED',
                'definition' => json_encode([
                    'conditions' => [
                        ['field' => 'employee.status', 'operator' => '==', 'value' => 'aktif'],
                    ],
                    'action' => [
                        'type' => 'ADD_COMPONENT',
                        'code' => 'TAX_FLAT',
                        'formula' => 'rates.tax_flat_amount',
                    ],
                ], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'rule_id' => 3,
                'version' => 1,
                'status' => 'ACTIVE',
                'approval_status' => 'APPROVED',
                'definition' => json_encode([
                    'conditions' => [
                        ['field' => 'employee.status', 'operator' => '==', 'value' => 'aktif'],
                    ],
                    'action' => [
                        'type' => 'ADD_COMPONENT',
                        'code' => 'LATE_DEDUCTION',
                        'formula' => '10000',
                    ],
                ], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    private function guardMySqlTestingDatabase(): void
    {
        if (!app()->environment('testing')) {
            $this->markTestSkipped('Test ini hanya boleh dijalankan pada APP_ENV=testing.');
        }

        $defaultConnection = (string) config('database.default');
        if (strtolower($defaultConnection) !== 'mysql') {
            $this->markTestSkipped(
                "Test ini ditujukan untuk MySQL. Koneksi aktif saat ini: {$defaultConnection}."
            );
        }

        $databaseName = (string) config("database.connections.{$defaultConnection}.database");
        $normalizedDatabaseName = strtolower($databaseName);

        if (
            $databaseName === ''
            || (!str_contains($normalizedDatabaseName, 'test') && !str_contains($normalizedDatabaseName, 'testing'))
        ) {
            $this->markTestSkipped(
                "Nama database untuk test harus mengandung 'test' atau 'testing'. Saat ini: '{$databaseName}'."
            );
        }
    }
}
