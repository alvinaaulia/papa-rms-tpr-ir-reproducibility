<?php

namespace Tests\Feature;

use App\Services\PayrollRuleEngineService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\GuardsMySqlTestingDatabase;
use Tests\TestCase;

class PayrollRuleEngineRealIntegrationTest extends TestCase
{
    use GuardsMySqlTestingDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guardMySqlTestingDatabase();

        DB::purge(config('database.default'));
        DB::reconnect(config('database.default'));

        $this->createMinimalTables();
        $this->seedActiveRulesAndComponents();
        $this->ensureRealRuleEngineIsAvailableOrSkip();
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_execute_with_real_go_rule_engine_matches_expected_summary_and_components(): void
    {
        $result = app(PayrollRuleEngineService::class)->execute([
            'salary_date' => '2026-05-31',
            'employee' => [
                'status' => 'active',
                'contract_type' => 'permanent',
                'has_npwp' => true,
                'ptkp_status' => 'TK/0',
                'basic_salary' => 5000000,
            ],
            'attendance' => [
                'late_minutes' => 5,
                'unpaid_leave_days' => 0,
                'overtime_minutes' => 0,
                'overtime_hours' => 0,
                'days_present' => 20,
                'days_absent' => 0,
                'work_minutes' => 9600,
                'work_hours' => 160,
            ],
                'rates' => [
                    'late_deduction_per_minute' => 1000,
                    'unpaid_leave_per_day' => 100000,
                    'overtime_per_minute' => 0,
                    'tax_flat_amount' => 50000,
                ],
            'components' => [
                'BASIC_SALARY' => 5000000,
            ],
            'source' => [
                'period_start' => '2026-05-01',
                'period_end' => '2026-05-31',
                'payroll_effective_date' => '2026-05-31',
            ],
        ]);

        $this->assertNull(data_get($result, 'tax_computation'));
        $this->assertSame(5100000.0, (float) data_get($result, 'summary.gross_salary'));
        $this->assertSame(55000.0, (float) data_get($result, 'summary.total_deductions'));
        $this->assertSame(5045000.0, (float) data_get($result, 'summary.net_salary'));
        $this->assertCount(1, data_get($result, 'earnings', []));
        $this->assertCount(2, data_get($result, 'deductions', []));

        $earnings = collect(data_get($result, 'earnings', []));
        $deductions = collect(data_get($result, 'deductions', []));

        $this->assertTrue($earnings->contains(
            fn ($item) => (string) data_get($item, 'code') === 'ALLOW_TAX'
                && (float) data_get($item, 'amount') === 100000.0
        ));
        $this->assertTrue($deductions->contains(
            fn ($item) => (string) data_get($item, 'code') === 'LATE_DEDUCTION'
                && (float) data_get($item, 'amount') === 5000.0
        ));
        $this->assertTrue($deductions->contains(
            fn ($item) => (string) data_get($item, 'code') === 'TAX_FLAT'
                && (float) data_get($item, 'amount') === 50000.0
        ));
        $this->assertFalse($deductions->contains(
            fn ($item) => (string) data_get($item, 'code') === 'PPH21'
        ));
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
                    'code' => 'ALLOW_TAX',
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
            $this->markTestSkipped('Respons Go rule engine tidak kompatibel untuk integration test.');
        }
    }

    private function createMinimalTables(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (['rule_versions', 'salary_components'] as $table) {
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
    }

    private function seedActiveRulesAndComponents(): void
    {
        $now = now();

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
                        ['field' => 'employee.status', 'operator' => '==', 'value' => 'tetap'],
                    ],
                    'action' => [
                        'type' => 'ADD_COMPONENT',
                        'code' => 'ALLOW_TAX',
                        'formula' => '100000',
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
                        ['field' => 'employee.status', 'operator' => '==', 'value' => 'tetap'],
                    ],
                    'action' => [
                        'type' => 'ADD_COMPONENT',
                        'code' => 'LATE_DEDUCTION',
                        'formula' => '5000',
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
                        ['field' => 'employee.status', 'operator' => '==', 'value' => 'tetap'],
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
        ]);
    }
}
