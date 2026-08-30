<?php

namespace Tests\Unit;

use App\Services\PayrollRuleEngineService;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PayrollRuleEngineWhiteBoxUnitTest extends TestCase
{
    public function test_execute_uses_component_map_types_and_recomputes_summary_from_components(): void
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
                    'definitions' => [
                        [
                            'conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'active']],
                            'action' => ['type' => 'ADD_COMPONENT', 'code' => 'ALLOW_TAX', 'formula' => '300000'],
                        ],
                        [
                            'conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'active']],
                            'action' => ['type' => 'ADD_COMPONENT', 'code' => 'TAX_FLAT', 'formula' => 'rates.tax_flat_amount'],
                        ],
                        [
                            'conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'active']],
                            'action' => ['type' => 'ADD_COMPONENT', 'code' => 'LATE_DEDUCTION', 'formula' => '10000'],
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

            protected function callRuleEngine(array $payload): array
            {
                return [
                    'components' => [
                        ['code' => 'ALLOW_TAX', 'amount' => 300000, 'source_rule' => 0],
                        ['code' => 'TAX_FLAT', 'amount' => 50000, 'source_rule' => 1],
                        ['code' => 'LATE_DEDUCTION', 'amount' => 10000, 'source_rule' => 2],
                    ],
                    // Intentionally incorrect to verify execute() recomputes summary from components when not empty.
                    'summary' => [
                        'basic_salary' => 1000000,
                        'gross_salary' => 1,
                        'total_deductions' => 2,
                        'net_salary' => 3,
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
                    'TAX_FLAT' => (object) [
                        'component_code' => 'TAX_FLAT',
                        'component_name' => 'Tax Flat',
                        'component_type' => 'DEDUCTION',
                        'is_taxable' => false,
                    ],
                    'LATE_DEDUCTION' => (object) [
                        'component_code' => 'LATE_DEDUCTION',
                        'component_name' => 'Late Deduction',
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
                'late_deduction_per_minute' => 1000,
                'unpaid_leave_per_day' => 50000,
                'overtime_per_minute' => 0,
                'tax_flat_amount' => 50000,
            ],
            'components' => [],
        ]);

        $this->assertCount(1, data_get($result, 'earnings', []));
        $this->assertCount(2, data_get($result, 'deductions', []));
        $this->assertSame('Allowance Taxable', (string) data_get($result, 'earnings.0.name'));
        $this->assertSame('EARNING', (string) data_get($result, 'earnings.0.type'));
        $this->assertSame(1300000.0, (float) data_get($result, 'summary.gross_salary'));
        $this->assertSame(60000.0, (float) data_get($result, 'summary.total_deductions'));
        $this->assertSame(1240000.0, (float) data_get($result, 'summary.net_salary'));
    }

    public function test_execute_uses_engine_summary_when_component_list_is_empty(): void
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
                        'action' => ['type' => 'ADD_COMPONENT', 'code' => 'ALLOW_TAX', 'formula' => '300000'],
                    ]],
                    'blocked_rules' => [],
                ];
            }

            protected function loadActiveComponentMap(Collection $codes): Collection
            {
                return collect([
                    'ALLOW_TAX' => (object) [
                        'component_code' => 'ALLOW_TAX',
                        'component_name' => 'Allowance Taxable',
                        'component_type' => 'EARNING',
                        'is_taxable' => true,
                    ],
                ]);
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
                        'gross_salary' => 1450000,
                        'total_deductions' => 250000,
                        'net_salary' => 1200000,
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
                'late_deduction_per_minute' => 1000,
                'unpaid_leave_per_day' => 50000,
                'overtime_per_minute' => 0,
                'tax_flat_amount' => 0,
            ],
            'components' => [],
        ]);

        $this->assertCount(0, data_get($result, 'components', []));
        $this->assertCount(0, data_get($result, 'earnings', []));
        $this->assertCount(0, data_get($result, 'deductions', []));
        $this->assertSame(1450000.0, (float) data_get($result, 'summary.gross_salary'));
        $this->assertSame(250000.0, (float) data_get($result, 'summary.total_deductions'));
        $this->assertSame(1200000.0, (float) data_get($result, 'summary.net_salary'));
    }

    public function test_execute_preserves_unrounded_overtime_hours_in_payload(): void
    {
        $service = new class extends PayrollRuleEngineService {
            public ?float $capturedOvertimeHours = null;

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
                        'action' => ['type' => 'ADD_COMPONENT', 'code' => 'OVERTIME_PAY', 'formula' => 'attendance.overtime_hours * rates.overtime_per_hour'],
                    ]],
                    'blocked_rules' => [],
                ];
            }

            protected function loadActiveComponentMap(Collection $codes): Collection
            {
                return collect([
                    'OVERTIME_PAY' => (object) [
                        'component_code' => 'OVERTIME_PAY',
                        'component_name' => 'Overtime Pay',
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
                $this->capturedOvertimeHours = (float) data_get($payload, 'facts.attendance.overtime_hours');

                return [
                    'components' => [],
                    'summary' => [
                        'basic_salary' => 1000000,
                    ],
                ];
            }
        };

        $service->execute([
            'employee' => [
                'status' => 'active',
                'contract_type' => 'karyawan_tetap',
                'has_npwp' => true,
                'ptkp_status' => 'TK0',
                'basic_salary' => 1000000,
            ],
            'attendance' => [
                'days_present' => 22,
                'work_hours' => 176,
                'work_minutes' => 10560,
                'days_absent' => 0,
                'late_minutes' => 0,
                'unpaid_leave_days' => 0,
                'overtime_minutes' => 425,
                'overtime_hours' => 425 / 60,
            ],
            'rates' => [
                'overtime_per_hour' => 5000,
                'overtime_per_minute' => 0,
                'tax_flat_amount' => 0,
            ],
            'components' => [],
        ]);

        $this->assertEqualsWithDelta(425 / 60, $service->capturedOvertimeHours, 0.000001);
    }

    public function test_execute_uses_database_component_type_without_code_guessing(): void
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
                        'action' => [
                            'type' => 'ADD_COMPONENT',
                            'code' => 'CMP_CUTI_TANPA_DIBAYAR',
                            'formula' => 'attendance.unpaid_leave_days * rates.unpaid_leave_per_day',
                        ],
                    ]],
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

            protected function callRuleEngine(array $payload): array
            {
                return [
                    'components' => [
                        ['code' => 'CMP_CUTI_TANPA_DIBAYAR', 'amount' => 200000, 'source_rule' => 1],
                    ],
                    'summary' => [
                        'basic_salary' => 1000000,
                        'gross_salary' => 1200000,
                        'total_deductions' => 0,
                        'net_salary' => 1200000,
                    ],
                ];
            }

            private function componentMap(): Collection
            {
                return collect([
                    'CMP_CUTI_TANPA_DIBAYAR' => (object) [
                        'component_code' => 'CMP_CUTI_TANPA_DIBAYAR',
                        'component_name' => 'Cuti Tanpa Dibayar',
                        'component_type' => 'EARNING',
                        'is_taxable' => true,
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
            'attendance' => [
                'days_present' => 22,
                'work_hours' => 176,
                'work_minutes' => 10560,
                'days_absent' => 0,
                'late_minutes' => 0,
                'unpaid_leave_days' => 2,
                'overtime_minutes' => 0,
                'overtime_hours' => 0,
            ],
            'rates' => [
                'late_deduction_per_minute' => 1000,
                'unpaid_leave_per_day' => 100000,
                'overtime_per_minute' => 0,
                'tax_flat_amount' => 0,
            ],
            'components' => [],
        ]);

        $this->assertCount(1, data_get($result, 'earnings', []));
        $this->assertCount(0, data_get($result, 'deductions', []));
        $this->assertSame('EARNING', (string) data_get($result, 'earnings.0.type'));
        $this->assertSame(1200000.0, (float) data_get($result, 'summary.gross_salary'));
        $this->assertSame(0.0, (float) data_get($result, 'summary.total_deductions'));
        $this->assertSame(1200000.0, (float) data_get($result, 'summary.net_salary'));
    }

    public function test_execute_rejects_rule_when_action_code_missing_from_active_components(): void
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
                        'action' => ['type' => 'ADD_COMPONENT', 'code' => 'UNKNOWN_CODE', 'formula' => '100000'],
                    ]],
                    'blocked_rules' => [],
                ];
            }

            protected function loadActiveComponentMap(Collection $codes): Collection
            {
                return collect();
            }

            protected function callRuleEngine(array $payload): array
            {
                throw new \RuntimeException('callRuleEngine should not run when action code validation fails.');
            }
        };

        try {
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
                    'late_deduction_per_minute' => 1000,
                    'unpaid_leave_per_day' => 50000,
                    'overtime_per_minute' => 0,
                    'tax_flat_amount' => 0,
                ],
                'components' => [],
            ]);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString(
                'UNKNOWN_CODE',
                (string) data_get($e->errors(), 'rules.0', '')
            );
        }
    }

    public function test_execute_derives_payroll_status_from_contract_type_when_status_is_active(): void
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
                    'definitions' => [
                        [
                            'conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'freelance']],
                            'action' => ['type' => 'ADD_COMPONENT', 'code' => 'FREELANCE_OVERTIME', 'formula' => '100000'],
                        ],
                        [
                            'conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'tetap']],
                            'action' => ['type' => 'ADD_COMPONENT', 'code' => 'PERMANENT_OVERTIME', 'formula' => '200000'],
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

            protected function callRuleEngine(array $payload): array
            {
                $status = (string) data_get($payload, 'facts.employee.status', '');
                $code = $status === 'freelance' ? 'FREELANCE_OVERTIME' : 'PERMANENT_OVERTIME';
                $amount = $status === 'freelance' ? 100000 : 200000;

                return [
                    'components' => [
                        ['code' => $code, 'amount' => $amount, 'source_rule' => 1],
                    ],
                    'summary' => [
                        'basic_salary' => data_get($payload, 'facts.employee.basic_salary', 0),
                    ],
                ];
            }

            private function componentMap(): Collection
            {
                return collect([
                    'FREELANCE_OVERTIME' => (object) [
                        'component_code' => 'FREELANCE_OVERTIME',
                        'component_name' => 'Lembur Freelancer',
                        'component_type' => 'EARNING',
                        'is_taxable' => false,
                    ],
                    'PERMANENT_OVERTIME' => (object) [
                        'component_code' => 'PERMANENT_OVERTIME',
                        'component_name' => 'Lembur Karyawan Tetap',
                        'component_type' => 'EARNING',
                        'is_taxable' => false,
                    ],
                ]);
            }
        };

        $permanentResult = $service->execute([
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
                'tax_flat_amount' => 0,
            ],
            'components' => [],
        ]);

        $freelanceResult = $service->execute([
            'employee' => [
                'status' => 'active',
                'contract_type' => 'freelancer',
                'has_npwp' => true,
                'ptkp_status' => 'TK0',
                'basic_salary' => 1000000,
            ],
            'attendance' => $this->validAttendanceFacts(),
            'rates' => [
                'late_deduction_per_minute' => 0,
                'unpaid_leave_per_day' => 0,
                'overtime_per_minute' => 0,
                'tax_flat_amount' => 0,
            ],
            'components' => [],
        ]);

        $this->assertSame('tetap', (string) data_get($permanentResult, 'facts.employee.status'));
        $this->assertSame('karyawan_tetap', (string) data_get($permanentResult, 'facts.employee.contract_type'));
        $this->assertSame('PERMANENT_OVERTIME', (string) data_get($permanentResult, 'earnings.0.code'));

        $this->assertSame('freelance', (string) data_get($freelanceResult, 'facts.employee.status'));
        $this->assertSame('freelancer', (string) data_get($freelanceResult, 'facts.employee.contract_type'));
        $this->assertSame('FREELANCE_OVERTIME', (string) data_get($freelanceResult, 'earnings.0.code'));
    }

    public function test_execute_preserves_rule_version_source_when_action_codes_are_duplicated(): void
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
                    'definitions' => [
                        [
                            'meta' => ['rule_version_id' => 91],
                            'conditions' => [['field' => 'employee.status', 'operator' => '==', 'value' => 'tetap']],
                            'action' => ['type' => 'ADD_COMPONENT', 'code' => 'ALLOW_DUPLICATE', 'formula' => '100'],
                        ],
                        [
                            'meta' => ['rule_version_id' => 92],
                            'conditions' => [['field' => 'employee.grade', 'operator' => '==', 'value' => 'A']],
                            'action' => ['type' => 'ADD_COMPONENT', 'code' => 'ALLOW_DUPLICATE', 'formula' => '200'],
                        ],
                    ],
                    'blocked_rules' => [],
                    'rule_version_map' => [
                        'by_zero_based_index' => [0 => 91, 1 => 92],
                        'by_one_based_index' => [1 => 91, 2 => 92],
                        'by_rule_version_id' => [91 => 91, 92 => 92],
                        'by_action_code' => [],
                    ],
                ];
            }

            protected function loadActiveComponentMap(Collection $codes): Collection
            {
                return collect([
                    'ALLOW_DUPLICATE' => (object) [
                        'component_code' => 'ALLOW_DUPLICATE',
                        'component_name' => 'Duplicate Allowance',
                        'component_type' => 'EARNING',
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
                return [
                    'components' => [
                        ['code' => 'ALLOW_DUPLICATE', 'amount' => 100, 'source_rule' => 1, 'meta' => ['rule_version_id' => 91]],
                        ['code' => 'ALLOW_DUPLICATE', 'amount' => 200, 'source_rule' => 2, 'meta' => ['rule_version_id' => 92]],
                    ],
                    'summary' => [
                        'basic_salary' => 1000,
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
                'basic_salary' => 1000,
                'grade' => 'A',
            ],
            'attendance' => $this->validAttendanceFacts(),
            'rates' => [
                'late_deduction_per_minute' => 0,
                'unpaid_leave_per_day' => 0,
                'overtime_per_minute' => 0,
                'tax_flat_amount' => 0,
            ],
            'components' => [],
        ]);

        $this->assertSame([91, 92], collect(data_get($result, 'components', []))->pluck('source_rule')->all());
    }

    public function test_execute_rounds_money_amounts_like_spreadsheet(): void
    {
        $service = new class extends PayrollRuleEngineService {
            public array $capturedPayload = [];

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
                        'action' => ['type' => 'ADD_COMPONENT', 'code' => 'DECIMAL_ALLOWANCE', 'formula' => 'rates.overtime_per_minute'],
                    ]],
                    'blocked_rules' => [],
                ];
            }

            protected function loadActiveComponentMap(Collection $codes): Collection
            {
                return collect([
                    'DECIMAL_ALLOWANCE' => (object) [
                        'component_code' => 'DECIMAL_ALLOWANCE',
                        'component_name' => 'Decimal Allowance',
                        'component_type' => 'EARNING',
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
                $this->capturedPayload = $payload;
                $amount = (string) data_get($payload, 'facts.rates.overtime_per_minute');
                $basicSalary = (string) data_get($payload, 'facts.employee.basic_salary');

                return [
                    'components' => [
                        ['code' => 'DECIMAL_ALLOWANCE', 'amount' => $amount, 'source_rule' => 0],
                    ],
                    'summary' => [
                        'basic_salary' => $basicSalary,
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
                'basic_salary' => 1000000.75,
                'performance_score' => 89.75,
            ],
            'attendance' => [
                'days_present' => 1.5,
                'work_minutes' => 1,
                'work_hours' => 1 / 60,
                'days_absent' => 0,
                'late_minutes' => 0.5,
                'unpaid_leave_days' => 0.25,
                'overtime_minutes' => 1,
                'overtime_hours' => 1 / 60,
            ],
            'rates' => [
                'late_deduction_per_minute' => 10.123456,
                'unpaid_leave_per_day' => 45454.545454,
                'overtime_per_minute' => 963.3911368015414,
                'tax_flat_amount' => 0,
            ],
            'components' => [],
            'source' => [
                'period_start' => '2026-07-01',
                'period_end' => '2026-07-31',
                'payroll_effective_date' => '2026-07-31',
            ],
        ]);

        $this->assertSame('1000000.75', data_get($service->capturedPayload, 'facts.employee.basic_salary'));
        $this->assertEqualsWithDelta(89.75, data_get($service->capturedPayload, 'facts.employee.performance_score'), 0.000000001);
        $this->assertEqualsWithDelta(1 / 60, data_get($service->capturedPayload, 'facts.attendance.work_hours'), 0.000000001);
        $this->assertSame('963.39', data_get($service->capturedPayload, 'facts.rates.overtime_per_minute'));
        $this->assertSame('EARNING', data_get($service->capturedPayload, 'component_types.DECIMAL_ALLOWANCE'));
        $this->assertSame('963.39', data_get($result, 'components.0.amount'));
        $this->assertSame('1000964.14', data_get($result, 'summary.gross_salary'));
        $this->assertSame('1000964.14', data_get($result, 'summary.net_salary'));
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
