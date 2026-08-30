<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/**
 * Compatibility boundary from the persisted Laravel rule definition to the
 * canonical Typed Payroll Rule IR 1.0 contract consumed by the Go engine.
 */
class TypedPayrollRuleIrService
{
    public const SCHEMA_VERSION = '1.0';

    public const MONEY_SCALE = 6;

    public const MONEY_ROUNDING_MODE = 'HALF_UP';

    private const PRIORITY = ['HIGH' => 100, 'NORMAL' => 50, 'LOW' => 10];

    private const STATIC_FIELDS = [
        'employee.status' => 'string',
        'employee.contract_type' => 'string',
        'employee.has_npwp' => 'boolean',
        'employee.ptkp_status' => 'string',
        'employee.grade' => 'string',
        'employee.join_date' => 'date',
        'employee.years_of_service' => 'numeric',
        'employee.performance_score' => 'numeric',
        'employee.basic_salary' => 'numeric',
        'employee.annual_bonus_eligible' => 'boolean',
        'employee.thr_eligible' => 'boolean',
        'attendance.days_present' => 'numeric',
        'attendance.work_hours' => 'numeric',
        'attendance.work_minutes' => 'numeric',
        'attendance.days_absent' => 'numeric',
        'attendance.late_minutes' => 'numeric',
        'attendance.unpaid_leave_days' => 'numeric',
        'attendance.overtime_minutes' => 'numeric',
        'attendance.overtime_hours' => 'numeric',
    ];

    /** @param array<int,array<string,mixed>> $definitions */
    public function buildExecutePayload(array $definitions, array $facts, array $componentTypes, string $rulesetId = 'active-payroll'): array
    {
        $catalog = $this->fieldCatalog($facts);
        $catalogByKey = collect($catalog)->keyBy(fn (array $item) => $item['reference']['namespace'].'.'.$item['reference']['name'])->all();
        $rules = [];
        $actionsByCode = [];

        foreach (array_values($definitions) as $index => $definition) {
            $meta = is_array($definition['meta'] ?? null) ? $definition['meta'] : [];
            $action = is_array($definition['action'] ?? null) ? $definition['action'] : [];
            $actionType = strtoupper(trim((string) ($action['type'] ?? '')));
            $code = strtoupper(trim((string) ($action['code'] ?? '')));
            $formula = trim((string) ($action['formula'] ?? ''));

            if (! in_array($actionType, ['SET_COMPONENT', 'ADD_COMPONENT'], true)) {
                $this->fail("rules.{$index}.action.type", 'INVALID_ACTION', 'Action harus SET_COMPONENT atau ADD_COMPONENT.');
            }
            if ($code === '' || ! array_key_exists($code, $componentTypes)) {
                $this->fail("rules.{$index}.action.code", 'INVALID_COMPONENT', 'Target komponen tidak ada di component_types aktif.');
            }
            if ($formula === '' || mb_strlen($formula) > 1000) {
                $this->fail("rules.{$index}.action.formula", 'INVALID_FORMULA', 'Formula wajib diisi dan maksimal 1000 karakter.');
            }

            $this->assertFormulaReferencesKnown($formula, $catalogByKey, "rules.{$index}.action.formula");
            $priorityName = strtoupper(trim((string) ($meta['priority'] ?? 'NORMAL')));
            if (! isset(self::PRIORITY[$priorityName])) {
                $this->fail("rules.{$index}.meta.priority", 'INVALID_PRIORITY', 'Priority harus HIGH, NORMAL, atau LOW.');
            }

            $versionId = (int) ($meta['rule_version_id'] ?? 0);
            $ruleId = $versionId > 0
                ? 'rule-version-'.$versionId
                : 'legacy-'.substr(hash('sha256', $this->canonicalJson($definition)), 0, 16);

            $rules[] = [
                'id' => $ruleId,
                'version_id' => $versionId,
                'priority' => self::PRIORITY[$priorityName],
                'metadata' => [
                    'rule_id' => (int) ($meta['rule_id'] ?? 0),
                    'version' => (int) ($meta['version'] ?? 0),
                ],
                'effective_period' => $this->effectivePeriod($meta),
                'condition' => $this->conditionNode($definition['conditions'] ?? null, $catalogByKey, "rules.{$index}.conditions", 0),
                'actions' => [[
                    'type' => $actionType,
                    'target' => ['code' => $code],
                    'formula' => ['language' => 'TPR-EXPR-1.0', 'expression' => $formula],
                ]],
                'legacy_index' => $index,
            ];
            $actionsByCode[$code][$actionType] = true;
        }

        $policies = [];
        foreach ($actionsByCode as $code => $types) {
            if (count($types) !== 1) {
                $this->fail("component_policies.{$code}", 'MIXED_ACTION_CONFLICT', 'SET_COMPONENT dan ADD_COMPONENT tidak boleh bercampur pada target yang sama.');
            }
            $policies[$code] = isset($types['ADD_COMPONENT']) ? 'COLLECT_SUM' : 'PRIORITY';
        }
        app(RuleConflictAnalyzer::class)->validateDefinitionSet($definitions);

        usort($rules, fn (array $left, array $right) => ($right['priority'] <=> $left['priority']) ?: strcmp($left['id'], $right['id']));
        ksort($policies, SORT_STRING);

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'ruleset' => [
                'schema_version' => self::SCHEMA_VERSION,
                'ruleset_id' => $rulesetId,
                'default_hit_policy' => 'PRIORITY',
                'component_policies' => $policies,
                'rounding_policy' => ['scale' => self::MONEY_SCALE, 'mode' => self::MONEY_ROUNDING_MODE],
                'field_catalog' => $catalog,
                'rules' => $rules,
            ],
            'facts' => $facts,
            'component_types' => $componentTypes,
        ];
    }

    private function fieldCatalog(array $facts): array
    {
        $types = self::STATIC_FIELDS;
        foreach (['rates', 'components'] as $namespace) {
            foreach ((array) ($facts[$namespace] ?? []) as $name => $_value) {
                $types[$namespace.'.'.$name] = 'numeric';
            }
        }
        ksort($types, SORT_STRING);

        return collect($types)->map(function (string $type, string $key): array {
            [$namespace, $name] = explode('.', $key, 2);

            return [
                'reference' => ['namespace' => $namespace, 'name' => $name, 'data_type' => $type, 'nullable' => false],
                'allowed_operators' => $this->operatorsFor($type),
            ];
        })->values()->all();
    }

    private function conditionNode(mixed $node, array $catalog, string $path, int $depth): array
    {
        if ($depth > 2) {
            $this->fail($path, 'MAX_CONDITION_DEPTH', 'Kedalaman condition tree melebihi 2 group.');
        }
        if (! is_array($node) || $node === []) {
            $this->fail($path, 'EMPTY_CONDITION_GROUP', 'Condition tidak boleh kosong.');
        }
        if (array_is_list($node)) {
            return ['kind' => 'group', 'operator' => 'AND', 'children' => collect($node)->map(fn ($child, $i) => $this->conditionNode($child, $catalog, "{$path}.{$i}", $depth + 1))->all()];
        }
        if (array_key_exists('rules', $node)) {
            $operator = strtoupper(trim((string) ($node['type'] ?? 'AND')));
            if (! in_array($operator, ['AND', 'OR'], true) || ! is_array($node['rules']) || $node['rules'] === []) {
                $this->fail($path, 'INVALID_CONDITION_GROUP', 'Group hanya boleh AND/OR dan wajib memiliki child.');
            }

            return ['kind' => 'group', 'operator' => $operator, 'children' => collect($node['rules'])->map(fn ($child, $i) => $this->conditionNode($child, $catalog, "{$path}.rules.{$i}", $depth + 1))->all()];
        }

        $field = trim((string) ($node['field'] ?? ''));
        if (! isset($catalog[$field])) {
            $this->fail("{$path}.field", 'UNKNOWN_FIELD', "Field {$field} tidak ada dalam katalog TPR-IR.");
        }
        $reference = $catalog[$field]['reference'];
        $operator = $this->canonicalOperator((string) ($node['operator'] ?? ''), $reference['data_type']);
        if (! in_array($operator, $catalog[$field]['allowed_operators'], true)) {
            $this->fail("{$path}.operator", 'INVALID_OPERATOR_FOR_TYPE', 'Operator tidak sesuai tipe field.');
        }
        if (! array_key_exists('value', $node)) {
            $this->fail("{$path}.value", 'MISSING_LITERAL', 'Literal condition wajib diisi.');
        }
        $value = $node['value'];
        $list = in_array($operator, ['IN', 'NOT_IN'], true);
        if ($list && (! is_array($value) || $value === [])) {
            $this->fail("{$path}.value", 'INVALID_LITERAL_TYPE', 'Operator membership memerlukan array non-kosong.');
        }
        $normalized = $list
            ? collect(array_values($value))->map(fn ($item) => $this->literalValue($item, $reference['data_type'], "{$path}.value"))->all()
            : $this->literalValue($value, $reference['data_type'], "{$path}.value");

        return [
            'kind' => 'leaf',
            'operator' => $operator,
            'field' => $reference,
            'literal' => ['type' => $list ? "array<{$reference['data_type']}>" : $reference['data_type'], 'value' => $normalized],
        ];
    }

    private function literalValue(mixed $value, string $type, string $path): mixed
    {
        if ($type === 'numeric' && is_numeric($value)) {
            return (float) $value;
        }
        if ($type === 'boolean' && is_bool($value)) {
            return $value;
        }
        if (in_array($type, ['string', 'date'], true) && is_string($value)) {
            if ($type === 'date' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $this->fail($path, 'INVALID_LITERAL_TYPE', 'Tanggal harus canonical YYYY-MM-DD.');
            }

            return $value;
        }
        $this->fail($path, 'INVALID_LITERAL_TYPE', "Literal tidak sesuai tipe {$type}.");
    }

    private function canonicalOperator(string $operator, string $type): string
    {
        $operator = strtoupper(trim($operator));

        return match ($operator) {
            '=', '==' => 'EQ',
            '!=' => 'NEQ',
            '>' => $type === 'date' ? 'AFTER' : 'GT',
            '>=' => $type === 'date' ? 'ON_OR_AFTER' : 'GTE',
            '<' => $type === 'date' ? 'BEFORE' : 'LT',
            '<=' => $type === 'date' ? 'ON_OR_BEFORE' : 'LTE',
            default => $operator,
        };
    }

    private function operatorsFor(string $type): array
    {
        return match ($type) {
            'numeric' => ['EQ', 'NEQ', 'GT', 'GTE', 'LT', 'LTE', 'IN', 'NOT_IN'],
            'date' => ['EQ', 'NEQ', 'BEFORE', 'AFTER', 'ON_OR_BEFORE', 'ON_OR_AFTER', 'IN', 'NOT_IN'],
            'boolean' => ['EQ', 'NEQ'],
            default => ['EQ', 'NEQ', 'CONTAINS', 'IN', 'NOT_IN'],
        };
    }

    private function assertFormulaReferencesKnown(string $formula, array $catalog, string $path): void
    {
        if (preg_match_all('/[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*/', $formula, $matches)) {
            foreach ($matches[0] as $identifier) {
                if (! isset($catalog[$identifier]) || $catalog[$identifier]['reference']['data_type'] !== 'numeric') {
                    $this->fail($path, 'UNKNOWN_FORMULA_IDENTIFIER', "Identifier formula {$identifier} tidak dikenal atau bukan numeric.");
                }
            }
        }
        if (preg_match('/[^A-Za-z0-9_.+\-*\/()\s]/', $formula)) {
            $this->fail($path, 'INVALID_FORMULA_TOKEN', 'Formula mengandung token yang tidak diizinkan.');
        }
    }

    private function effectivePeriod(array $meta): ?array
    {
        $start = trim((string) ($meta['effective_date'] ?? ''));
        $end = trim((string) ($meta['end_date'] ?? ''));

        return $start === '' && $end === '' ? null : ['start' => $start, 'end' => $end];
    }

    private function canonicalJson(array $value): string
    {
        $sort = function (&$item) use (&$sort): void {
            if (! is_array($item)) {
                return;
            }
            foreach ($item as &$child) {
                $sort($child);
            }
            if (! array_is_list($item)) {
                ksort($item, SORT_STRING);
            }
        };
        $sort($value);

        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION) ?: '{}';
    }

    private function fail(string $path, string $code, string $message): never
    {
        throw ValidationException::withMessages([$path => ["[{$code}] {$message}"]]);
    }
}
