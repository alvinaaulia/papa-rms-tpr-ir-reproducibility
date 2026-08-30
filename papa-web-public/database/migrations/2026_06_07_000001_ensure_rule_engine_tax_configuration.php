<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RULE_NAME = 'System Tax Deduction Rule';
    private const MIGRATION_NOTE = 'Provisioned by migration 2026_06_07_000001.';

    public function up(): void
    {
        foreach (['salary_components', 'rules', 'rule_versions', 'rule_version_components'] as $table) {
            if (!Schema::hasTable($table)) {
                return;
            }
        }

        DB::transaction(function (): void {
            $now = now();

            DB::table('salary_components')->updateOrInsert(
                ['component_code' => 'TAX_FLAT'],
                [
                    'component_name' => 'Potongan Pajak',
                    'component_type' => 'DEDUCTION',
                    'description' => 'Potongan pajak yang hanya diterapkan melalui hasil rule engine.',
                    'is_taxable' => false,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );

            $componentId = DB::table('salary_components')
                ->where('component_code', 'TAX_FLAT')
                ->value('component_id');

            if (!$componentId) {
                return;
            }

            $activeTaxVersion = DB::table('rule_versions')
                ->where('status', 'ACTIVE')
                ->where('approval_status', 'APPROVED')
                ->get()
                ->first(function ($version): bool {
                    $definition = json_decode((string) $version->definition, true);

                    return strtoupper(trim((string) data_get($definition, 'action.code', ''))) === 'TAX_FLAT'
                        && str_contains(
                            strtolower((string) data_get($definition, 'action.formula', '')),
                            'rates.tax_flat_amount'
                        );
                });

            if ($activeTaxVersion) {
                DB::table('rule_version_components')->updateOrInsert(
                    [
                        'rule_version_id' => $activeTaxVersion->id,
                        'component_id' => $componentId,
                    ],
                    [
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );

                return;
            }

            $ruleId = DB::table('rules')
                ->where('name', self::RULE_NAME)
                ->value('id');

            if (!$ruleId) {
                $ruleId = DB::table('rules')->insertGetId([
                    'name' => self::RULE_NAME,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $nextVersion = ((int) DB::table('rule_versions')
                ->where('rule_id', $ruleId)
                ->max('version')) + 1;

            $ruleVersionId = DB::table('rule_versions')->insertGetId([
                'rule_id' => $ruleId,
                'version' => max($nextVersion, 1),
                'status' => 'ACTIVE',
                'approval_status' => 'APPROVED',
                'created_by' => null,
                'approved_by' => null,
                'approved_at' => $now,
                'rejected_by' => null,
                'rejected_at' => null,
                'decision_notes' => self::MIGRATION_NOTE,
                'definition' => json_encode([
                    'conditions' => [
                        [
                            'field' => 'employee.status',
                            'operator' => '!=',
                            'value' => 'nonaktif',
                        ],
                    ],
                    'action' => [
                        'type' => 'ADD_COMPONENT',
                        'code' => 'TAX_FLAT',
                        'formula' => 'rates.tax_flat_amount',
                    ],
                    'meta' => [
                        'priority' => 'LOW',
                        'system_managed' => true,
                    ],
                ], JSON_THROW_ON_ERROR),
                'activated_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('rule_version_components')->insert([
                'rule_version_id' => $ruleVersionId,
                'component_id' => $componentId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('rule_versions')) {
            return;
        }

        DB::transaction(function (): void {
            $versionIds = DB::table('rule_versions')
                ->where('decision_notes', self::MIGRATION_NOTE)
                ->pluck('id');

            if ($versionIds->isNotEmpty() && Schema::hasTable('rule_version_components')) {
                DB::table('rule_version_components')
                    ->whereIn('rule_version_id', $versionIds)
                    ->delete();
            }

            DB::table('rule_versions')
                ->whereIn('id', $versionIds)
                ->delete();

            if (Schema::hasTable('rules')) {
                $ruleId = DB::table('rules')
                    ->where('name', self::RULE_NAME)
                    ->value('id');

                if (
                    $ruleId
                    && !DB::table('rule_versions')->where('rule_id', $ruleId)->exists()
                ) {
                    DB::table('rules')->where('id', $ruleId)->delete();
                }
            }
        });
    }
};
