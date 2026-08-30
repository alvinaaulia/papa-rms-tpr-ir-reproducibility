<?php

namespace Tests\Unit;

use App\Services\TypedPayrollRuleIrService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TypedPayrollRuleIrServiceTest extends TestCase
{
    private function facts(): array
    {
        return [
            'employee' => ['status' => 'aktif', 'has_npwp' => true, 'basic_salary' => '5000000.00'],
            'attendance' => ['days_present' => 20, 'late_minutes' => 5],
            'rates' => ['bonus_rate' => '1000.00'],
            'components' => ['BASIC_SALARY' => '5000000.00'],
        ];
    }

    private function rule(string $code = 'BONUS', string $formula = 'rates.bonus_rate', string $priority = 'HIGH'): array
    {
        return [
            'meta' => ['rule_version_id' => 42, 'rule_id' => 7, 'version' => 3, 'priority' => $priority],
            'conditions' => [[
                'field' => 'employee.status',
                'operator' => '==',
                'value' => 'aktif',
            ]],
            'action' => ['type' => 'ADD_COMPONENT', 'code' => $code, 'formula' => $formula],
        ];
    }

    public function test_builds_canonical_tpr_ir_payload_with_shared_priority_and_rounding_contract(): void
    {
        $payload = app(TypedPayrollRuleIrService::class)->buildExecutePayload(
            [$this->rule()],
            $this->facts(),
            ['BONUS' => 'EARNING']
        );

        $this->assertSame('1.0', $payload['schema_version']);
        $this->assertSame('1.0', data_get($payload, 'ruleset.schema_version'));
        $this->assertSame(100, data_get($payload, 'ruleset.rules.0.priority'));
        $this->assertSame('COLLECT_SUM', data_get($payload, 'ruleset.component_policies.BONUS'));
        $this->assertSame(6, data_get($payload, 'ruleset.rounding_policy.scale'));
        $this->assertSame('HALF_UP', data_get($payload, 'ruleset.rounding_policy.mode'));
        $this->assertSame('string', data_get($payload, 'ruleset.rules.0.condition.children.0.literal.type'));
        $this->assertSame('rule-version-42', data_get($payload, 'ruleset.rules.0.id'));
    }

    public function test_rejects_unknown_field_and_unknown_formula_reference(): void
    {
        $rule = $this->rule();
        $rule['conditions'][0]['field'] = 'employee.password';

        try {
            app(TypedPayrollRuleIrService::class)->buildExecutePayload([$rule], $this->facts(), ['BONUS' => 'EARNING']);
            $this->fail('Unknown field should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('UNKNOWN_FIELD', json_encode($exception->errors()));
        }

        $rule = $this->rule('BONUS', 'system.Execute + 1');
        $this->expectException(ValidationException::class);
        app(TypedPayrollRuleIrService::class)->buildExecutePayload([$rule], $this->facts(), ['BONUS' => 'EARNING']);
    }

    public function test_rejects_set_add_mix_and_priority_tie_before_execution(): void
    {
        $add = $this->rule();
        $set = $this->rule();
        $set['meta']['rule_version_id'] = 43;
        $set['action']['type'] = 'SET_COMPONENT';

        try {
            app(TypedPayrollRuleIrService::class)->buildExecutePayload([$add, $set], $this->facts(), ['BONUS' => 'EARNING']);
            $this->fail('Mixed actions should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('MIXED_ACTION_CONFLICT', json_encode($exception->errors()));
        }

        $first = $this->rule();
        $second = $this->rule();
        $first['action']['type'] = 'SET_COMPONENT';
        $second['action']['type'] = 'SET_COMPONENT';
        $second['meta']['rule_version_id'] = 44;
        $second['action']['formula'] = 'rates.bonus_rate + 1';

        $this->expectException(ValidationException::class);
        app(TypedPayrollRuleIrService::class)->buildExecutePayload([$first, $second], $this->facts(), ['BONUS' => 'EARNING']);
    }

    public function test_rule_array_permutation_has_identical_canonical_order(): void
    {
        $high = $this->rule('BONUS_HIGH', '100', 'HIGH');
        $low = $this->rule('BONUS_LOW', '50', 'LOW');
        $low['meta']['rule_version_id'] = 99;
        $types = ['BONUS_HIGH' => 'EARNING', 'BONUS_LOW' => 'EARNING'];
        $service = app(TypedPayrollRuleIrService::class);

        $left = $service->buildExecutePayload([$low, $high], $this->facts(), $types);
        $right = $service->buildExecutePayload([$high, $low], $this->facts(), $types);

        $this->assertSame(
            collect(data_get($left, 'ruleset.rules'))->pluck('id')->all(),
            collect(data_get($right, 'ruleset.rules'))->pluck('id')->all()
        );
    }

    public function test_supports_canonical_payroll_eligibility_flags_used_by_active_rules(): void
    {
        $definitions = [[
            'conditions' => [
                ['field' => 'employee.annual_bonus_eligible', 'operator' => '==', 'value' => true],
                ['field' => 'employee.thr_eligible', 'operator' => '==', 'value' => true],
            ],
            'action' => [
                'type' => 'ADD_COMPONENT',
                'code' => 'BONUS',
                'formula' => 'employee.basic_salary',
            ],
        ]];
        $facts = [
            'employee' => [
                'status' => 'tetap',
                'basic_salary' => '5000000.00',
                'annual_bonus_eligible' => true,
                'thr_eligible' => true,
            ],
            'attendance' => [],
            'rates' => [],
            'components' => [],
        ];

        $payload = app(TypedPayrollRuleIrService::class)
            ->buildExecutePayload($definitions, $facts, ['BONUS' => 'EARNING']);

        $catalog = collect(data_get($payload, 'ruleset.field_catalog'))
            ->keyBy(fn (array $field) => data_get($field, 'reference.namespace').'.'.data_get($field, 'reference.name'));

        $this->assertSame('boolean', data_get($catalog->get('employee.annual_bonus_eligible'), 'reference.data_type'));
        $this->assertSame('boolean', data_get($catalog->get('employee.thr_eligible'), 'reference.data_type'));
    }
}
