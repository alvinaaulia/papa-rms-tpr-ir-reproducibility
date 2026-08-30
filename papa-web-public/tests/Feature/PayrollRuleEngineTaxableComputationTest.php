<?php

namespace Tests\Feature;

use App\Services\PayrollRuleEngineService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PayrollRuleEngineTaxableComputationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->guardMySqlTestingDatabase();

        DB::purge(config('database.default'));
        DB::reconnect(config('database.default'));

        $this->createMinimalTables();
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_auto_tax_uses_taxable_earning_components_only(): void
    {
        $this->seedActiveRulesAndComponents();
        $this->seedCompanyTax(rate: 10.0);

        $requests = [];

        Http::fake(function ($request) use (&$requests) {
            $payload = $request->data();
            $requests[] = $payload;

            $taxFlat = (int) data_get($payload, 'facts.rates.tax_flat_amount', 0);
            $components = [
                ['code' => 'ALLOW_TAX', 'amount' => 100000, 'source_rule' => 0],
                ['code' => 'ALLOW_NONTAX', 'amount' => 50000, 'source_rule' => 1],
                ['code' => 'TAX_FLAT', 'amount' => $taxFlat, 'source_rule' => 2],
            ];

            return Http::response([
                'components' => $components,
                'summary' => [
                    'basic_salary' => 1000000,
                    'gross_salary' => 1150000,
                    'total_deductions' => $taxFlat,
                    'net_salary' => 1150000 - $taxFlat,
                ],
            ], 200);
        });

        $facts = [
            'employee' => [
                'status' => 'active',
                'contract_type' => 'karyawan_tetap',
                'has_npwp' => true,
                'ptkp_status' => 'TK0',
                'basic_salary' => 1000000,
            ],
            'attendance' => $this->validAttendanceFacts(),
            'rates' => [
                'late_deduction_per_minute' => 0,
                'unpaid_leave_per_day' => 0,
                'overtime_per_minute' => 0,
            ],
            'components' => [],
            'source' => [
                'period_end' => '2026-04-30',
            ],
        ];

        $result = app(PayrollRuleEngineService::class)->execute($facts);

        $this->assertCount(2, $requests, 'Auto tax should call rule engine twice.');
        $this->assertSame(0, (int) data_get($requests[0], 'facts.rates.tax_flat_amount'));
        $this->assertSame(110000, (int) data_get($requests[1], 'facts.rates.tax_flat_amount'));
        $this->assertSame(110000.0, (float) data_get($result, 'summary.total_deductions'));
        $this->assertSame('taxable_components', (string) data_get($result, 'tax_computation.mode'));
        $this->assertSame(1100000.0, (float) data_get($result, 'tax_computation.taxable_income'));
    }

    public function test_manual_tax_override_skips_auto_tax_recomputation(): void
    {
        $this->seedActiveRulesAndComponents();
        $this->seedCompanyTax(rate: 10.0);

        $requests = [];

        Http::fake(function ($request) use (&$requests) {
            $payload = $request->data();
            $requests[] = $payload;
            $taxFlat = (int) data_get($payload, 'facts.rates.tax_flat_amount', 0);

            return Http::response([
                'components' => [
                    ['code' => 'ALLOW_TAX', 'amount' => 100000, 'source_rule' => 0],
                    ['code' => 'ALLOW_NONTAX', 'amount' => 50000, 'source_rule' => 1],
                    ['code' => 'TAX_FLAT', 'amount' => $taxFlat, 'source_rule' => 2],
                ],
                'summary' => [
                    'basic_salary' => 1000000,
                    'gross_salary' => 1150000,
                    'total_deductions' => $taxFlat,
                    'net_salary' => 1150000 - $taxFlat,
                ],
            ], 200);
        });

        $facts = [
            'employee' => [
                'status' => 'active',
                'contract_type' => 'karyawan_tetap',
                'has_npwp' => true,
                'ptkp_status' => 'TK0',
                'basic_salary' => 1000000,
            ],
            'attendance' => $this->validAttendanceFacts(),
            'rates' => [
                'late_deduction_per_minute' => 0,
                'unpaid_leave_per_day' => 0,
                'overtime_per_minute' => 0,
                'tax_flat_amount' => 250000,
            ],
            'components' => [],
            'source' => [
                'period_end' => '2026-04-30',
            ],
        ];

        $result = app(PayrollRuleEngineService::class)->execute($facts);

        $this->assertCount(1, $requests, 'Manual tax should run single engine call.');
        $this->assertSame(250000, (int) data_get($requests[0], 'facts.rates.tax_flat_amount'));
        $this->assertNull(data_get($result, 'tax_computation'));
        $this->assertSame(250000.0, (float) data_get($result, 'summary.total_deductions'));
    }

    public function test_percentage_tax_uses_full_income_within_min_max_range(): void
    {
        $this->seedTaxOnlyRuleAndComponent();
        $this->seedCompanyTax(rate: 5.0, incomeMin: 2000000.0, incomeMax: 10000000.0);

        $requests = [];

        Http::fake(function ($request) use (&$requests) {
            $payload = $request->data();
            $requests[] = $payload;
            $taxFlat = (int) data_get($payload, 'facts.rates.tax_flat_amount', 0);

            return Http::response([
                'components' => [
                    ['code' => 'TAX_FLAT', 'amount' => $taxFlat, 'source_rule' => 0],
                ],
                'summary' => [
                    'basic_salary' => 7500000,
                    'gross_salary' => 7500000,
                    'total_deductions' => $taxFlat,
                    'net_salary' => 7500000 - $taxFlat,
                ],
            ], 200);
        });

        $facts = [
            'employee' => [
                'status' => 'active',
                'contract_type' => 'karyawan_tetap',
                'has_npwp' => true,
                'ptkp_status' => 'TK0',
                'basic_salary' => 7500000,
            ],
            'attendance' => $this->validAttendanceFacts(),
            'rates' => [
                'late_deduction_per_minute' => 0,
                'unpaid_leave_per_day' => 0,
                'overtime_per_minute' => 0,
            ],
            'components' => [],
            'source' => [
                'period_end' => '2026-05-17',
            ],
        ];

        $result = app(PayrollRuleEngineService::class)->execute($facts);

        $this->assertCount(2, $requests, 'Auto tax should call rule engine twice.');
        $this->assertSame(0, (int) data_get($requests[0], 'facts.rates.tax_flat_amount'));
        $this->assertSame(375000, (int) data_get($requests[1], 'facts.rates.tax_flat_amount'));
        $this->assertSame(375000.0, (float) data_get($result, 'summary.total_deductions'));
    }

    private function createMinimalTables(): void
    {
        Schema::dropAllTables();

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

        Schema::create('company_taxes', function (Blueprint $table) {
            $table->bigIncrements('tax_id');
            $table->string('tax_code', 50)->unique();
            $table->string('tax_name', 150);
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
                'component_code' => 'ALLOW_NONTAX',
                'component_name' => 'Allowance Non Taxable',
                'component_type' => 'EARNING',
                'is_taxable' => false,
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
        ]);

        DB::table('rule_versions')->insert([
            [
                'rule_id' => 1,
                'version' => 1,
                'status' => 'ACTIVE',
                'approval_status' => 'APPROVED',
                'definition' => json_encode([
                    'conditions' => [
                        ['field' => 'employee.status', 'operator' => '==', 'value' => 'active'],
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
                        ['field' => 'employee.status', 'operator' => '==', 'value' => 'active'],
                    ],
                    'action' => [
                        'type' => 'ADD_COMPONENT',
                        'code' => 'ALLOW_NONTAX',
                        'formula' => '50000',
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
                        ['field' => 'employee.status', 'operator' => '==', 'value' => 'active'],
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

    private function seedTaxOnlyRuleAndComponent(): void
    {
        $now = Carbon::now();

        DB::table('salary_components')->insert([
            'component_code' => 'TAX_FLAT',
            'component_name' => 'Tax Flat',
            'component_type' => 'DEDUCTION',
            'is_taxable' => false,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('rule_versions')->insert([
            'rule_id' => 3,
            'version' => 1,
            'status' => 'ACTIVE',
            'approval_status' => 'APPROVED',
            'definition' => json_encode([
                'conditions' => [
                    ['field' => 'employee.status', 'operator' => '==', 'value' => 'active'],
                ],
                'action' => [
                    'type' => 'ADD_COMPONENT',
                    'code' => 'TAX_FLAT',
                    'formula' => 'rates.tax_flat_amount',
                ],
            ], JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function seedCompanyTax(float $rate, float $incomeMin = 0, ?float $incomeMax = null): void
    {
        $now = Carbon::now();
        DB::table('company_taxes')->insert([
            'tax_code' => 'PPH21-TEST',
            'tax_name' => 'PPh 21 Test',
            'tax_type' => 'PPH21',
            'calculation_method' => 'PERCENTAGE',
            'tax_rate' => $rate,
            'income_min' => $incomeMin,
            'income_max' => $incomeMax,
            'effective_date' => '2026-01-01',
            'end_date' => null,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function validAttendanceFacts(): array
    {
        return [
            'days_present' => 22,
            'work_hours' => 176,
            'work_minutes' => 10560,
            'days_absent' => 0,
            'late_minutes' => 0,
            'unpaid_leave_days' => 0,
            'overtime_minutes' => 0,
            'overtime_hours' => 0,
        ];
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
