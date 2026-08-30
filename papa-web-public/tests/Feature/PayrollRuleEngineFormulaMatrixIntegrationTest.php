<?php

namespace Tests\Feature;

use App\Services\PayrollRuleEngineService;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\GuardsMySqlTestingDatabase;
use Tests\TestCase;

class PayrollRuleEngineFormulaMatrixIntegrationTest extends TestCase
{
    use GuardsMySqlTestingDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guardMySqlTestingDatabase();

        DB::purge(config('database.default'));
        DB::reconnect(config('database.default'));

        $this->createMinimalTables();
        $this->seedActiveRates();
        $this->ensureRealRuleEngineIsAvailableOrSkip();
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    #[DataProvider('arithmeticFormulaCases')]
    public function test_real_engine_arithmetic_formula_matrix(
        string $formula,
        string $componentType,
        array $factOverrides,
        float $expectedAmount
    ): void {
        $componentCode = 'MATRIX_CASE';

        $this->resetRulesAndComponents();
        $this->insertComponent($componentCode, $componentType);
        $this->insertRule(
            1,
            $componentCode,
            $formula,
            [
                ['field' => 'employee.status', 'operator' => '==', 'value' => 'tetap'],
            ]
        );

        $facts = $this->mergeFacts($this->defaultFacts(), $factOverrides);
        $result = app(PayrollRuleEngineService::class)->execute($facts);

        $components = collect(data_get($result, 'components', []))
            ->where('code', $componentCode)
            ->values();

        $this->assertCount(1, $components, 'Expected one component result for arithmetic case.');
        $amount = (float) data_get($components->first(), 'amount', 0);
        $this->assertEqualsWithDelta(round($expectedAmount, 2), $amount, 0.02);

        $basicSalary = (float) data_get($facts, 'employee.basic_salary', 0);
        if ($componentType === 'EARNING') {
            $expectedGross = $basicSalary + $expectedAmount;
            $expectedDeductions = 0.0;
        } else {
            $expectedGross = $basicSalary;
            $expectedDeductions = $expectedAmount;
        }
        $expectedNet = $expectedGross - $expectedDeductions;

        $this->assertEqualsWithDelta(round($expectedGross, 2), (float) data_get($result, 'summary.gross_salary'), 0.02);
        $this->assertEqualsWithDelta(round($expectedDeductions, 2), (float) data_get($result, 'summary.total_deductions'), 0.02);
        $this->assertEqualsWithDelta(round($expectedNet, 2), (float) data_get($result, 'summary.net_salary'), 0.02);
    }

    #[DataProvider('conditionOperatorCases')]
    public function test_real_engine_condition_operator_matrix(
        array $conditions,
        array $factOverrides,
        bool $shouldApply
    ): void {
        $componentCode = 'COND_CASE';

        $this->resetRulesAndComponents();
        $this->insertComponent($componentCode, 'EARNING');
        $this->insertRule(1, $componentCode, '12345', $conditions);

        $facts = $this->mergeFacts($this->defaultFacts(), $factOverrides);
        $result = app(PayrollRuleEngineService::class)->execute($facts);

        $components = collect(data_get($result, 'components', []))
            ->where('code', $componentCode)
            ->values();

        if ($shouldApply) {
            $this->assertCount(1, $components, 'Condition should apply but component was not emitted.');
            $this->assertEqualsWithDelta(12345.0, (float) data_get($components->first(), 'amount', 0), 0.01);
        } else {
            $this->assertCount(0, $components, 'Condition should not apply but component was emitted.');
        }
    }

    public function test_real_engine_multi_rule_summary_consistency_for_mixed_components(): void
    {
        $this->resetRulesAndComponents();

        $this->insertComponent('E_ALLOW', 'EARNING');
        $this->insertComponent('E_OT', 'EARNING');
        $this->insertComponent('D_LATE', 'DEDUCTION');
        $this->insertComponent('D_UNPAID', 'DEDUCTION');

        $conditions = [
            ['field' => 'employee.status', 'operator' => '==', 'value' => 'tetap'],
        ];

        $this->insertRule(1, 'E_ALLOW', '100000', $conditions);
        $this->insertRule(2, 'E_OT', 'attendance.overtime_minutes * rates.overtime_per_minute', $conditions);
        $this->insertRule(3, 'D_LATE', 'attendance.late_minutes * rates.late_deduction_per_minute', $conditions);
        $this->insertRule(4, 'D_UNPAID', 'attendance.unpaid_leave_days * rates.unpaid_leave_per_day', $conditions);

        $facts = $this->mergeFacts($this->defaultFacts(), [
            'employee' => ['basic_salary' => 7000000],
            'attendance' => [
                'overtime_minutes' => 120,
                'late_minutes' => 15,
                'unpaid_leave_days' => 7,
            ],
            'rates' => [
                'overtime_per_minute' => 2000,
                'late_deduction_per_minute' => 1000,
                'unpaid_leave_per_day' => 100000,
            ],
        ]);

        $result = app(PayrollRuleEngineService::class)->execute($facts);

        $components = collect(data_get($result, 'components', []));
        $this->assertCount(4, $components);

        $this->assertTrue($components->contains(fn ($item) => data_get($item, 'code') === 'E_ALLOW' && (float) data_get($item, 'amount') === 100000.0));
        $this->assertTrue($components->contains(fn ($item) => data_get($item, 'code') === 'E_OT' && (float) data_get($item, 'amount') === 240000.0));
        $this->assertTrue($components->contains(fn ($item) => data_get($item, 'code') === 'D_LATE' && (float) data_get($item, 'amount') === 15000.0));
        $this->assertTrue($components->contains(fn ($item) => data_get($item, 'code') === 'D_UNPAID' && (float) data_get($item, 'amount') === 700000.0));

        $this->assertSame(7340000.0, (float) data_get($result, 'summary.gross_salary'));
        $this->assertSame(715000.0, (float) data_get($result, 'summary.total_deductions'));
        $this->assertSame(6625000.0, (float) data_get($result, 'summary.net_salary'));
    }

    public static function arithmeticFormulaCases(): array
    {
        return [
            'constant_earning' => [
                'formula' => '100000',
                'componentType' => 'EARNING',
                'factOverrides' => [],
                'expectedAmount' => 100000.0,
            ],
            'constant_deduction' => [
                'formula' => '50000',
                'componentType' => 'DEDUCTION',
                'factOverrides' => [],
                'expectedAmount' => 50000.0,
            ],
            'variable_reference' => [
                'formula' => 'attendance.unpaid_leave_days',
                'componentType' => 'DEDUCTION',
                'factOverrides' => [
                    'attendance' => ['unpaid_leave_days' => 7],
                ],
                'expectedAmount' => 7.0,
            ],
            'addition' => [
                'formula' => 'attendance.days_present + attendance.days_absent',
                'componentType' => 'EARNING',
                'factOverrides' => [
                    'attendance' => ['days_present' => 20, 'days_absent' => 2],
                ],
                'expectedAmount' => 22.0,
            ],
            'subtraction' => [
                'formula' => 'attendance.days_present - attendance.days_absent',
                'componentType' => 'EARNING',
                'factOverrides' => [
                    'attendance' => ['days_present' => 20, 'days_absent' => 2],
                ],
                'expectedAmount' => 18.0,
            ],
            'multiplication' => [
                'formula' => 'attendance.late_minutes * rates.late_deduction_per_minute',
                'componentType' => 'DEDUCTION',
                'factOverrides' => [
                    'attendance' => ['late_minutes' => 15],
                    'rates' => ['late_deduction_per_minute' => 1000],
                ],
                'expectedAmount' => 15000.0,
            ],
            'precedence_without_parentheses' => [
                'formula' => 'attendance.late_minutes + rates.late_deduction_per_minute * 2',
                'componentType' => 'DEDUCTION',
                'factOverrides' => [
                    'attendance' => ['late_minutes' => 10],
                    'rates' => ['late_deduction_per_minute' => 1000],
                ],
                'expectedAmount' => 2010.0,
            ],
            'parentheses_override_precedence' => [
                'formula' => '(attendance.late_minutes + rates.late_deduction_per_minute) * 2',
                'componentType' => 'DEDUCTION',
                'factOverrides' => [
                    'attendance' => ['late_minutes' => 10],
                    'rates' => ['late_deduction_per_minute' => 1000],
                ],
                'expectedAmount' => 2020.0,
            ],
            'mixed_expression' => [
                'formula' => '(attendance.overtime_minutes * rates.overtime_per_minute) - (attendance.late_minutes * rates.late_deduction_per_minute)',
                'componentType' => 'EARNING',
                'factOverrides' => [
                    'attendance' => ['overtime_minutes' => 120, 'late_minutes' => 15],
                    'rates' => ['overtime_per_minute' => 2000, 'late_deduction_per_minute' => 1000],
                ],
                'expectedAmount' => 225000.0,
            ],
            'division_expression' => [
                'formula' => 'components.BASIC_SALARY / 22',
                'componentType' => 'EARNING',
                'factOverrides' => [
                    'components' => ['BASIC_SALARY' => 1000000],
                ],
                'expectedAmount' => 45454.55,
            ],
            'decimal_expression' => [
                'formula' => 'attendance.overtime_minutes * 1.5',
                'componentType' => 'EARNING',
                'factOverrides' => [
                    'attendance' => ['overtime_minutes' => 120],
                ],
                'expectedAmount' => 180.0,
            ],
        ];
    }

    public static function conditionOperatorCases(): array
    {
        return [
            'equals_true' => [
                'conditions' => [
                    ['field' => 'employee.status', 'operator' => '==', 'value' => 'tetap'],
                ],
                'factOverrides' => [
                    'employee' => ['status' => 'active'],
                ],
                'shouldApply' => true,
            ],
            'equals_false' => [
                'conditions' => [
                    ['field' => 'employee.status', 'operator' => '==', 'value' => 'inactive'],
                ],
                'factOverrides' => [
                    'employee' => ['status' => 'active'],
                ],
                'shouldApply' => false,
            ],
            'not_equals_true' => [
                'conditions' => [
                    ['field' => 'employee.contract_type', 'operator' => '!=', 'value' => 'freelance'],
                ],
                'factOverrides' => [
                    'employee' => ['contract_type' => 'permanent'],
                ],
                'shouldApply' => true,
            ],
            'greater_than_true' => [
                'conditions' => [
                    ['field' => 'attendance.late_minutes', 'operator' => '>', 'value' => 10],
                ],
                'factOverrides' => [
                    'attendance' => ['late_minutes' => 15],
                ],
                'shouldApply' => true,
            ],
            'greater_than_or_equal_true' => [
                'conditions' => [
                    ['field' => 'attendance.unpaid_leave_days', 'operator' => '>=', 'value' => 7],
                ],
                'factOverrides' => [
                    'attendance' => ['unpaid_leave_days' => 7],
                ],
                'shouldApply' => true,
            ],
            'less_than_true' => [
                'conditions' => [
                    ['field' => 'attendance.days_absent', 'operator' => '<', 'value' => 3],
                ],
                'factOverrides' => [
                    'attendance' => ['days_absent' => 2],
                ],
                'shouldApply' => true,
            ],
            'less_than_or_equal_true' => [
                'conditions' => [
                    ['field' => 'employee.years_of_service', 'operator' => '<=', 'value' => 5],
                ],
                'factOverrides' => [
                    'employee' => ['years_of_service' => 5],
                ],
                'shouldApply' => true,
            ],
            'multiple_conditions_and_false' => [
                'conditions' => [
                    ['field' => 'employee.status', 'operator' => '==', 'value' => 'tetap'],
                    ['field' => 'attendance.unpaid_leave_days', 'operator' => '>=', 'value' => 1],
                ],
                'factOverrides' => [
                    'employee' => ['status' => 'active'],
                    'attendance' => ['unpaid_leave_days' => 0],
                ],
                'shouldApply' => false,
            ],
            'multiple_conditions_and_true' => [
                'conditions' => [
                    ['field' => 'employee.status', 'operator' => '==', 'value' => 'tetap'],
                    ['field' => 'attendance.unpaid_leave_days', 'operator' => '>=', 'value' => 1],
                ],
                'factOverrides' => [
                    'employee' => ['status' => 'active'],
                    'attendance' => ['unpaid_leave_days' => 2],
                ],
                'shouldApply' => true,
            ],
        ];
    }

    private function defaultFacts(): array
    {
        return [
            'salary_date' => '2026-05-31',
            'employee' => [
                'status' => 'active',
                'contract_type' => 'permanent',
                'has_npwp' => true,
                'ptkp_status' => 'TK/0',
                'years_of_service' => 3,
                'basic_salary' => 1000000,
            ],
            'attendance' => [
                'days_present' => 20,
                'days_absent' => 2,
                'late_minutes' => 0,
                'unpaid_leave_days' => 0,
                'overtime_minutes' => 0,
                'overtime_hours' => 0,
                'work_minutes' => 0,
                'work_hours' => 0,
            ],
            'rates' => [
                'late_deduction_per_minute' => 1000,
                'unpaid_leave_per_day' => 100000,
                'overtime_per_minute' => 2000,
                'overtime_per_hour' => 120000,
                'tax_flat_amount' => 0,
            ],
            'components' => [
                'BASIC_SALARY' => 1000000,
                'OVERTIME_PAY' => 0,
            ],
            'source' => [
                'period_start' => '2026-05-01',
                'period_end' => '2026-05-31',
                'payroll_effective_date' => '2026-05-31',
            ],
        ];
    }

    private function mergeFacts(array $base, array $overrides): array
    {
        $facts = array_replace_recursive($base, $overrides);
        $attendanceOverrides = $overrides['attendance'] ?? [];
        if (array_key_exists('overtime_minutes', $attendanceOverrides)
            && ! array_key_exists('overtime_hours', $attendanceOverrides)) {
            $facts['attendance']['overtime_hours'] = ((float) $facts['attendance']['overtime_minutes']) / 60;
        }
        if (array_key_exists('work_minutes', $attendanceOverrides)
            && ! array_key_exists('work_hours', $attendanceOverrides)) {
            $facts['attendance']['work_hours'] = ((float) $facts['attendance']['work_minutes']) / 60;
        }

        return $facts;
    }

    private function createMinimalTables(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (['rule_versions', 'salary_components', 'payroll_rate_settings'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::enableForeignKeyConstraints();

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
            $table->boolean('is_taxable')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('payroll_rate_settings', function (Blueprint $table) {
            $table->bigIncrements('rate_setting_id');
            $table->string('rate_key', 100);
            $table->string('rate_name', 150)->nullable();
            $table->decimal('rate_value', 15, 4)->default(0);
            $table->string('rate_type', 20)->nullable();
            $table->string('unit', 20)->nullable();
            $table->date('effective_date')->nullable();
            $table->date('end_date')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('approval_status', 20)->default('APPROVED');
            $table->timestamps();
        });
    }

    private function resetRulesAndComponents(): void
    {
        DB::table('rule_versions')->delete();
        DB::table('salary_components')->delete();
    }

    private function seedActiveRates(): void
    {
        $now = now();

        DB::table('payroll_rate_settings')->insert([
            [
                'rate_key' => 'late_deduction_per_minute',
                'rate_name' => 'Late Deduction per Minute',
                'rate_value' => 1000,
                'rate_type' => 'DEDUCTION',
                'unit' => 'IDR/menit',
                'effective_date' => '2020-01-01',
                'end_date' => null,
                'is_active' => true,
                'approval_status' => 'APPROVED',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'rate_key' => 'unpaid_leave_per_day',
                'rate_name' => 'Unpaid Leave per Day',
                'rate_value' => 100000,
                'rate_type' => 'DEDUCTION',
                'unit' => 'IDR/hari',
                'effective_date' => '2020-01-01',
                'end_date' => null,
                'is_active' => true,
                'approval_status' => 'APPROVED',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'rate_key' => 'overtime_per_minute',
                'rate_name' => 'Overtime per Minute',
                'rate_value' => 2000,
                'rate_type' => 'EARNING',
                'unit' => 'IDR/menit',
                'effective_date' => '2020-01-01',
                'end_date' => null,
                'is_active' => true,
                'approval_status' => 'APPROVED',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'rate_key' => 'overtime_per_hour',
                'rate_name' => 'Overtime per Hour',
                'rate_value' => 120000,
                'rate_type' => 'EARNING',
                'unit' => 'IDR/jam',
                'effective_date' => '2020-01-01',
                'end_date' => null,
                'is_active' => true,
                'approval_status' => 'APPROVED',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    private function insertComponent(string $componentCode, string $componentType): void
    {
        $now = now();

        DB::table('salary_components')->insert([
            'component_code' => $componentCode,
            'component_name' => $componentCode,
            'component_type' => $componentType,
            'is_taxable' => false,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function insertRule(int $ruleId, string $componentCode, string $formula, array $conditions): void
    {
        $now = now();

        DB::table('rule_versions')->insert([
            'rule_id' => $ruleId,
            'version' => 1,
            'status' => 'ACTIVE',
            'approval_status' => 'APPROVED',
            'definition' => json_encode([
                'conditions' => $conditions,
                'action' => [
                    'type' => 'ADD_COMPONENT',
                    'code' => $componentCode,
                    'formula' => $formula,
                ],
            ], JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function ensureRealRuleEngineIsAvailableOrSkip(): void
    {
        $endpoint = rtrim((string) config('services.rule_engine.url', 'http://localhost:8081'), '/') . '/execute';

        $probePayload = [
            'rules' => [[
                'conditions' => [[
                    'field' => 'employee.status',
                    'operator' => '==',
                    'value' => 'active',
                ]],
                'action' => [
                    'type' => 'ADD_COMPONENT',
                    'code' => 'PING_RULE',
                    'formula' => '1',
                ],
            ]],
            'facts' => [
                'employee' => [
                    'status' => 'active',
                    'basic_salary' => 1,
                ],
                'attendance' => [
                    'days_present' => 0,
                    'days_absent' => 0,
                    'late_minutes' => 0,
                    'unpaid_leave_days' => 0,
                    'overtime_hours' => 0,
                    'overtime_minutes' => 0,
                ],
                'rates' => [
                    'late_deduction_per_minute' => 0,
                    'unpaid_leave_per_day' => 0,
                    'overtime_per_hour' => 0,
                    'overtime_per_minute' => 0,
                    'tax_flat_amount' => 0,
                ],
                'components' => [
                    'BASIC_SALARY' => 1,
                ],
            ],
        ];

        try {
            $response = Http::timeout(3)
                ->acceptJson()
                ->when(
                    trim((string) config('services.rule_engine.internal_token', '')) !== '',
                    fn ($request) => $request->withHeaders([
                        'X-Rule-Engine-Token' => trim((string) config('services.rule_engine.internal_token')),
                    ])
                )
                ->post($endpoint, $probePayload);
        } catch (\Throwable $exception) {
            $this->markTestSkipped(
                'Go rule engine tidak dapat diakses di ' . $endpoint . ': ' . $exception->getMessage()
            );
            return;
        }

        if (!$response->ok()) {
            $message = 'Go rule engine merespons status ' . $response->status() . ' di ' . $endpoint;
            $body = trim((string) $response->body());
            if ($body !== '') {
                $message .= ' dengan body: ' . substr($body, 0, 300);
            }

            $this->markTestSkipped($message);
            return;
        }

        $decoded = $response->json();
        if (!is_array($decoded) || !isset($decoded['components']) || !isset($decoded['summary'])) {
            $this->markTestSkipped('Respons Go rule engine tidak kompatibel untuk formula matrix integration test.');
        }
    }
}
