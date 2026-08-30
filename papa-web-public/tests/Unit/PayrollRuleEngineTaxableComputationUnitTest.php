<?php

namespace Tests\Unit;

use App\Services\PayrollRuleEngineService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PayrollRuleEngineTaxableComputationUnitTest extends TestCase
{
    public function test_auto_tax_uses_taxable_earning_components_only(): void
    {
        $service = new class extends PayrollRuleEngineService {
            public array $capturedPayloads = [];

            public function __construct()
            {
                parent::__construct(
                    app(\App\Services\RateResolverService::class),
                    app(\App\Services\RuleRateDependencyService::class),
                    app(\App\Services\PayrollFactsValidator::class),
                    app(\App\Services\WorkScheduleService::class)
                );
            }

            protected function loadActiveRuleDefinitions(?\Carbon\Carbon $salaryDate = null): array
            {
                return [
                    'definitions' => [
                        [
                            'conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'active']],
                            'action' => ['type' => 'ADD_COMPONENT', 'code' => 'ALLOW_TAX', 'formula' => '100000'],
                        ],
                        [
                            'conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'active']],
                            'action' => ['type' => 'ADD_COMPONENT', 'code' => 'ALLOW_NONTAX', 'formula' => '50000'],
                        ],
                        [
                            'conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'active']],
                            'action' => ['type' => 'ADD_COMPONENT', 'code' => 'TAX_FLAT', 'formula' => 'rates.tax_flat_amount'],
                        ],
                    ],
                    'blocked_rules' => [],
                ];
            }

            protected function loadActiveComponentMap(Collection $codes): Collection
            {
                return $this->componentMap()->only($codes->all());
            }

            protected function loadComponentMap(Collection $codes): Collection
            {
                return $this->componentMap()->only($codes->all());
            }

            protected function calculateTaxFromCompanyTaxes(
                Carbon $salaryDate,
                mixed $baseIncome,
                array $employeeTaxContext = []
            ): array
            {
                return [
                    'amount' => round($baseIncome * 0.10, 2),
                    'applied_taxes' => [],
                ];
            }

            protected function callRuleEngine(array $payload): array
            {
                $this->capturedPayloads[] = $payload;
                $taxFlat = (int) data_get($payload, 'facts.rates.tax_flat_amount', 0);

                return [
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
                ];
            }

            private function componentMap(): Collection
            {
                return collect([
                    'ALLOW_TAX' => (object) [
                        'component_code' => 'ALLOW_TAX',
                        'component_name' => 'Allowance Taxable',
                        'component_type' => 'EARNING',
                        'is_taxable' => true,
                    ],
                    'ALLOW_NONTAX' => (object) [
                        'component_code' => 'ALLOW_NONTAX',
                        'component_name' => 'Allowance Non Taxable',
                        'component_type' => 'EARNING',
                        'is_taxable' => false,
                    ],
                    'TAX_FLAT' => (object) [
                        'component_code' => 'TAX_FLAT',
                        'component_name' => 'Tax Flat',
                        'component_type' => 'DEDUCTION',
                        'is_taxable' => false,
                    ],
                ]);
            }
        };

        $result = $service->execute([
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
        ]);

        $this->assertCount(2, $service->capturedPayloads);
        $this->assertSame(0, (int) data_get($service->capturedPayloads[0], 'facts.rates.tax_flat_amount'));
        $this->assertSame(110000, (int) data_get($service->capturedPayloads[1], 'facts.rates.tax_flat_amount'));
        $this->assertSame(1100000.0, (float) data_get($result, 'tax_computation.taxable_income'));
        $this->assertSame(110000.0, (float) data_get($result, 'summary.total_deductions'));
    }

    public function test_manual_tax_override_skips_auto_recomputation(): void
    {
        $service = new class extends PayrollRuleEngineService {
            public array $capturedPayloads = [];

            public function __construct()
            {
                parent::__construct(
                    app(\App\Services\RateResolverService::class),
                    app(\App\Services\RuleRateDependencyService::class),
                    app(\App\Services\PayrollFactsValidator::class),
                    app(\App\Services\WorkScheduleService::class)
                );
            }

            protected function loadActiveRuleDefinitions(?\Carbon\Carbon $salaryDate = null): array
            {
                return [
                    'definitions' => [[
                        'conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'active']],
                        'action' => ['type' => 'ADD_COMPONENT', 'code' => 'TAX_FLAT', 'formula' => 'rates.tax_flat_amount'],
                    ]],
                    'blocked_rules' => [],
                ];
            }

            protected function loadActiveComponentMap(Collection $codes): Collection
            {
                return collect([
                    'TAX_FLAT' => (object) [
                        'component_code' => 'TAX_FLAT',
                        'component_name' => 'Tax Flat',
                        'component_type' => 'DEDUCTION',
                        'is_taxable' => false,
                    ],
                ]);
            }

            protected function loadComponentMap(Collection $codes): Collection
            {
                return $this->loadActiveComponentMap($codes);
            }

            protected function callRuleEngine(array $payload): array
            {
                $this->capturedPayloads[] = $payload;
                $taxFlat = (int) data_get($payload, 'facts.rates.tax_flat_amount', 0);

                return [
                    'components' => [
                        ['code' => 'TAX_FLAT', 'amount' => $taxFlat, 'source_rule' => 0],
                    ],
                    'summary' => [
                        'basic_salary' => 1000000,
                        'gross_salary' => 1000000,
                        'total_deductions' => $taxFlat,
                        'net_salary' => 1000000 - $taxFlat,
                    ],
                ];
            }
        };

        $result = $service->execute([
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
        ]);

        $this->assertCount(1, $service->capturedPayloads);
        $this->assertSame(250000, (int) data_get($service->capturedPayloads[0], 'facts.rates.tax_flat_amount'));
        $this->assertNull(data_get($result, 'tax_computation'));
        $this->assertSame(250000.0, (float) data_get($result, 'summary.total_deductions'));
    }

    public function test_tax_component_is_not_injected_when_no_tax_rule_is_active(): void
    {
        $service = new class extends PayrollRuleEngineService {
            public function __construct()
            {
                parent::__construct(
                    app(\App\Services\RateResolverService::class),
                    app(\App\Services\RuleRateDependencyService::class),
                    app(\App\Services\PayrollFactsValidator::class),
                    app(\App\Services\WorkScheduleService::class)
                );
            }

            protected function loadActiveRuleDefinitions(?\Carbon\Carbon $salaryDate = null): array
            {
                return [
                    'definitions' => [[
                        'conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'active']],
                        'action' => ['type' => 'ADD_COMPONENT', 'code' => 'ALLOWANCE', 'formula' => '10000'],
                    ]],
                    'blocked_rules' => [],
                ];
            }

            protected function loadActiveComponentMap(Collection $codes): Collection
            {
                return collect([
                    'ALLOWANCE' => (object) [
                        'component_code' => 'ALLOWANCE',
                        'component_name' => 'Allowance',
                        'component_type' => 'EARNING',
                        'is_taxable' => false,
                    ],
                ])->only($codes->all());
            }

            protected function loadComponentMap(Collection $codes): Collection
            {
                return $this->loadActiveComponentMap($codes);
            }

            protected function callRuleEngine(array $payload): array
            {
                return [
                    'components' => [
                        ['code' => 'ALLOWANCE', 'amount' => 10000, 'source_rule' => 0],
                    ],
                    'summary' => [
                        'basic_salary' => 1000000,
                        'gross_salary' => 1010000,
                        'total_deductions' => 0,
                        'net_salary' => 1010000,
                    ],
                ];
            }
        };

        $result = $service->execute([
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
                'tax_flat_amount' => 75000,
            ],
            'components' => [],
        ]);

        $this->assertSame(0.0, (float) data_get($result, 'summary.total_deductions'));
        $this->assertSame(1010000.0, (float) data_get($result, 'summary.net_salary'));
        $this->assertFalse(
            collect(data_get($result, 'deductions', []))
                ->contains(fn ($item) => (string) data_get($item, 'code') === 'PPH21')
        );
    }

    public function test_company_tax_configuration_fails_when_active_tax_rule_is_missing(): void
    {
        $service = new class extends PayrollRuleEngineService {
            public function __construct()
            {
                parent::__construct(
                    app(\App\Services\RateResolverService::class),
                    app(\App\Services\RuleRateDependencyService::class),
                    app(\App\Services\PayrollFactsValidator::class),
                    app(\App\Services\WorkScheduleService::class)
                );
            }

            protected function loadActiveRuleDefinitions(?\Carbon\Carbon $salaryDate = null): array
            {
                return [
                    'definitions' => [],
                    'blocked_rules' => [],
                ];
            }
        };

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Pajak company menghasilkan nominal potongan');

        $service->execute([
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
                'tax_flat_amount' => 75000,
            ],
            'components' => [],
            'source' => [
                'tax_source' => 'company_taxes',
            ],
        ]);
    }

    public function test_company_tax_source_is_treated_as_auto_tax_not_manual_override(): void
    {
        $service = new class extends PayrollRuleEngineService {
            public array $capturedPayloads = [];

            public function __construct()
            {
                parent::__construct(
                    app(\App\Services\RateResolverService::class),
                    app(\App\Services\RuleRateDependencyService::class),
                    app(\App\Services\PayrollFactsValidator::class),
                    app(\App\Services\WorkScheduleService::class)
                );
            }

            protected function loadActiveRuleDefinitions(?\Carbon\Carbon $salaryDate = null): array
            {
                return [
                    'definitions' => [[
                        'conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'active']],
                        'action' => ['type' => 'ADD_COMPONENT', 'code' => 'TAX_FLAT', 'formula' => 'rates.tax_flat_amount'],
                    ]],
                    'blocked_rules' => [],
                ];
            }

            protected function loadActiveComponentMap(Collection $codes): Collection
            {
                return collect([
                    'TAX_FLAT' => (object) [
                        'component_code' => 'TAX_FLAT',
                        'component_name' => 'Tax Flat',
                        'component_type' => 'DEDUCTION',
                        'is_taxable' => false,
                    ],
                ])->only($codes->all());
            }

            protected function loadComponentMap(Collection $codes): Collection
            {
                return $this->loadActiveComponentMap($codes);
            }

            protected function calculateTaxFromCompanyTaxes(
                Carbon $salaryDate,
                mixed $baseIncome,
                array $employeeTaxContext = []
            ): array
            {
                return [
                    'amount' => 120000.0,
                    'applied_taxes' => [],
                ];
            }

            protected function callRuleEngine(array $payload): array
            {
                $this->capturedPayloads[] = $payload;
                $taxFlat = (int) data_get($payload, 'facts.rates.tax_flat_amount', 0);

                return [
                    'components' => [
                        ['code' => 'TAX_FLAT', 'amount' => $taxFlat, 'source_rule' => 0],
                    ],
                    'summary' => [
                        'basic_salary' => 1000000,
                        'gross_salary' => 1000000,
                        'total_deductions' => $taxFlat,
                        'net_salary' => 1000000 - $taxFlat,
                    ],
                ];
            }
        };

        $result = $service->execute([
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
                'tax_source' => 'company_taxes',
                'period_end' => '2026-04-30',
            ],
        ]);

        $this->assertCount(2, $service->capturedPayloads);
        $this->assertSame(0, (int) data_get($service->capturedPayloads[0], 'facts.rates.tax_flat_amount'));
        $this->assertSame(120000, (int) data_get($service->capturedPayloads[1], 'facts.rates.tax_flat_amount'));
        $this->assertSame(120000.0, (float) data_get($result, 'summary.total_deductions'));
        $this->assertSame('taxable_components', (string) data_get($result, 'tax_computation.mode'));
    }

    public function test_execute_uses_payroll_effective_date_before_period_end_for_tax_resolution(): void
    {
        $service = new class extends PayrollRuleEngineService {
            public array $ruleDefinitionDates = [];
            public array $companyTaxDates = [];

            public function __construct()
            {
                parent::__construct(
                    app(\App\Services\RateResolverService::class),
                    app(\App\Services\RuleRateDependencyService::class),
                    app(\App\Services\PayrollFactsValidator::class),
                    app(\App\Services\WorkScheduleService::class)
                );
            }

            protected function loadActiveRuleDefinitions(?\Carbon\Carbon $salaryDate = null): array
            {
                $this->ruleDefinitionDates[] = $salaryDate?->toDateString();

                return [
                    'definitions' => [[
                        'conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'active']],
                        'action' => ['type' => 'ADD_COMPONENT', 'code' => 'TAX_FLAT', 'formula' => 'rates.tax_flat_amount'],
                    ]],
                    'blocked_rules' => [],
                ];
            }

            protected function loadActiveComponentMap(Collection $codes): Collection
            {
                return collect([
                    'TAX_FLAT' => (object) [
                        'component_code' => 'TAX_FLAT',
                        'component_name' => 'Tax Flat',
                        'component_type' => 'DEDUCTION',
                        'is_taxable' => false,
                    ],
                ])->only($codes->all());
            }

            protected function loadComponentMap(Collection $codes): Collection
            {
                return $this->loadActiveComponentMap($codes);
            }

            protected function calculateTaxFromCompanyTaxes(
                Carbon $salaryDate,
                mixed $baseIncome,
                array $employeeTaxContext = []
            ): array {
                $this->companyTaxDates[] = $salaryDate->toDateString();

                return [
                    'amount' => 100000.0,
                    'applied_taxes' => [],
                ];
            }

            protected function callRuleEngine(array $payload): array
            {
                $taxFlat = (int) data_get($payload, 'facts.rates.tax_flat_amount', 0);

                return [
                    'components' => [
                        ['code' => 'TAX_FLAT', 'amount' => $taxFlat, 'source_rule' => 0],
                    ],
                    'summary' => [
                        'basic_salary' => 1000000,
                    ],
                ];
            }
        };

        $service->execute([
            'salary_date' => '2026-06-25',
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
                'payroll_effective_date' => '2026-06-25',
                'period_end' => '2026-06-30',
            ],
        ]);

        $this->assertSame(['2026-06-25'], $service->ruleDefinitionDates);
        $this->assertSame(['2026-06-25'], $service->companyTaxDates);
    }

    public function test_tax_component_is_not_injected_when_tax_rule_does_not_match(): void
    {
        $service = new class extends PayrollRuleEngineService {
            public function __construct()
            {
                parent::__construct(
                    app(\App\Services\RateResolverService::class),
                    app(\App\Services\RuleRateDependencyService::class),
                    app(\App\Services\PayrollFactsValidator::class),
                    app(\App\Services\WorkScheduleService::class)
                );
            }

            protected function loadActiveRuleDefinitions(?\Carbon\Carbon $salaryDate = null): array
            {
                return [
                    'definitions' => [[
                        'conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'active']],
                        'action' => ['type' => 'ADD_COMPONENT', 'code' => 'TAX_FLAT', 'formula' => 'rates.tax_flat_amount'],
                    ]],
                    'blocked_rules' => [],
                ];
            }

            protected function loadActiveComponentMap(Collection $codes): Collection
            {
                return collect([
                    'TAX_FLAT' => (object) [
                        'component_code' => 'TAX_FLAT',
                        'component_name' => 'Tax Flat',
                        'component_type' => 'DEDUCTION',
                        'is_taxable' => false,
                    ],
                ])->only($codes->all());
            }

            protected function loadComponentMap(Collection $codes): Collection
            {
                return $this->loadActiveComponentMap($codes);
            }

            protected function callRuleEngine(array $payload): array
            {
                return [
                    'components' => [],
                    'summary' => [
                        'basic_salary' => 1000000,
                        'gross_salary' => 1000000,
                        'total_deductions' => 0,
                        'net_salary' => 1000000,
                    ],
                ];
            }
        };

        $result = $service->execute([
            'employee' => [
                'status' => 'tetap',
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
                'tax_flat_amount' => 50000,
            ],
            'components' => [],
            'source' => [
                'tax_source' => 'manual_override',
            ],
        ]);

        $this->assertSame(0.0, (float) data_get($result, 'summary.total_deductions'));
        $this->assertSame(1000000.0, (float) data_get($result, 'summary.net_salary'));
        $this->assertFalse(
            collect(data_get($result, 'deductions', []))
                ->contains(fn ($item) => (string) data_get($item, 'code') === 'PPH21')
        );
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
}
