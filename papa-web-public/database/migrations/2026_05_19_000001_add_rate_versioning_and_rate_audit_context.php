<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $this->migratePayrollRateSettings();
        $this->migrateRuleAuditLogs();
    }

    public function down(): void
    {
        if (Schema::hasTable('rule_audit_logs')) {
            Schema::table('rule_audit_logs', function (Blueprint $table) {
                if (Schema::hasColumn('rule_audit_logs', 'reason')) {
                    $table->dropColumn('reason');
                }
                if (Schema::hasColumn('rule_audit_logs', 'new_value')) {
                    $table->dropColumn('new_value');
                }
                if (Schema::hasColumn('rule_audit_logs', 'old_value')) {
                    $table->dropColumn('old_value');
                }
                if (Schema::hasColumn('rule_audit_logs', 'rate_version_id')) {
                    $table->dropColumn('rate_version_id');
                }
                if (Schema::hasColumn('rule_audit_logs', 'rate_key')) {
                    $table->dropColumn('rate_key');
                }
            });
        }

        if (Schema::hasTable('payroll_rate_settings')) {
            Schema::table('payroll_rate_settings', function (Blueprint $table) {
                if (Schema::hasColumn('payroll_rate_settings', 'active_rate_key')) {
                    $table->dropUnique('payroll_rate_settings_active_rate_key_unique');
                    $table->dropColumn('active_rate_key');
                }
                if (Schema::hasColumn('payroll_rate_settings', 'metadata')) {
                    $table->dropColumn('metadata');
                }
                if (Schema::hasColumn('payroll_rate_settings', 'superseded_by_rate_setting_id')) {
                    $table->dropColumn('superseded_by_rate_setting_id');
                }
                if (Schema::hasColumn('payroll_rate_settings', 'effective_until')) {
                    $table->dropColumn('effective_until');
                }
                if (Schema::hasColumn('payroll_rate_settings', 'effective_from')) {
                    $table->dropColumn('effective_from');
                }
                if (Schema::hasColumn('payroll_rate_settings', 'status')) {
                    $table->dropColumn('status');
                }
                if (Schema::hasColumn('payroll_rate_settings', 'version')) {
                    $table->dropColumn('version');
                }
                if (Schema::hasColumn('payroll_rate_settings', 'created_by')) {
                    $table->dropColumn('created_by');
                }
            });
        }
    }

    private function migratePayrollRateSettings(): void
    {
        if (!Schema::hasTable('payroll_rate_settings')) {
            return;
        }

        Schema::table('payroll_rate_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('payroll_rate_settings', 'version')) {
                $table->unsignedInteger('version')->default(1)->after('rate_key');
            }
            if (!Schema::hasColumn('payroll_rate_settings', 'status')) {
                $table->string('status', 20)->default('DRAFT')->after('approval_status');
            }
            if (!Schema::hasColumn('payroll_rate_settings', 'effective_from')) {
                $table->date('effective_from')->nullable()->after('unit');
            }
            if (!Schema::hasColumn('payroll_rate_settings', 'effective_until')) {
                $table->date('effective_until')->nullable()->after('effective_from');
            }
            if (!Schema::hasColumn('payroll_rate_settings', 'created_by')) {
                $table->uuid('created_by')->nullable()->after('status');
            }
            if (!Schema::hasColumn('payroll_rate_settings', 'superseded_by_rate_setting_id')) {
                $table->unsignedBigInteger('superseded_by_rate_setting_id')->nullable()->after('effective_until');
            }
            if (!Schema::hasColumn('payroll_rate_settings', 'metadata')) {
                $table->json('metadata')->nullable()->after('decision_notes');
            }
            if (!Schema::hasColumn('payroll_rate_settings', 'active_rate_key')) {
                $table->string('active_rate_key', 80)->nullable()->after('rate_key');
            }
        });

        $this->backfillRateVersioningData();

        Schema::table('payroll_rate_settings', function (Blueprint $table) {
            $table->index(['rate_key', 'version'], 'payroll_rate_settings_rate_key_version_idx');
            $table->index(['rate_key', 'status'], 'payroll_rate_settings_rate_key_status_idx');
            $table->index(['status', 'effective_from', 'effective_until'], 'payroll_rate_settings_status_effective_idx');
            $table->unique(['rate_key', 'version'], 'payroll_rate_settings_rate_key_version_unique');
            $table->unique('active_rate_key', 'payroll_rate_settings_active_rate_key_unique');
        });
    }

    private function backfillRateVersioningData(): void
    {
        $rows = DB::table('payroll_rate_settings')
            ->select([
                'rate_setting_id',
                'rate_key',
                'effective_date',
                'end_date',
                'is_active',
                'approval_status',
                'submitted_by',
                'approved_at',
                'updated_at',
                'created_at',
            ])
            ->orderBy('rate_setting_id')
            ->get();

        if ($rows->isEmpty()) {
            return;
        }

        $groupedByKey = [];
        foreach ($rows as $row) {
            $normalizedKey = $this->normalizeRateKey((string) ($row->rate_key ?? ''));
            if ($normalizedKey === '') {
                $normalizedKey = 'rate_' . (int) $row->rate_setting_id;
            }

            if (!isset($groupedByKey[$normalizedKey])) {
                $groupedByKey[$normalizedKey] = [];
            }

            $groupedByKey[$normalizedKey][] = $row;
        }

        foreach ($groupedByKey as $normalizedKey => $items) {
            $activeCandidateId = $this->resolveActiveCandidateId($items);

            usort($items, function ($a, $b): int {
                $createdAtA = $a->created_at ? strtotime((string) $a->created_at) : 0;
                $createdAtB = $b->created_at ? strtotime((string) $b->created_at) : 0;
                if ($createdAtA !== $createdAtB) {
                    return $createdAtA <=> $createdAtB;
                }

                return ((int) $a->rate_setting_id) <=> ((int) $b->rate_setting_id);
            });

            foreach ($items as $index => $row) {
                $isActiveVersion = $activeCandidateId !== null && ((int) $row->rate_setting_id === $activeCandidateId);
                $approvalStatus = strtoupper(trim((string) ($row->approval_status ?? 'DRAFT')));
                $status = $this->resolveRateStatus($approvalStatus, $isActiveVersion, $activeCandidateId !== null);

                DB::table('payroll_rate_settings')
                    ->where('rate_setting_id', (int) $row->rate_setting_id)
                    ->update([
                        'rate_key' => $normalizedKey,
                        'version' => $index + 1,
                        'status' => $status,
                        'effective_from' => $row->effective_date,
                        'effective_until' => $row->end_date,
                        'created_by' => $row->submitted_by,
                        'is_active' => $isActiveVersion,
                        'active_rate_key' => $isActiveVersion ? $normalizedKey : null,
                        'superseded_by_rate_setting_id' => $status === 'SUPERSEDED' ? $activeCandidateId : null,
                    ]);
            }
        }
    }

    /**
     * @param array<int,object> $rows
     */
    private function resolveActiveCandidateId(array $rows): ?int
    {
        $activeCandidates = array_values(array_filter($rows, static function ($row): bool {
            $approvalStatus = strtoupper(trim((string) ($row->approval_status ?? '')));
            return $approvalStatus === 'APPROVED' && (bool) ($row->is_active ?? false);
        }));

        if ($activeCandidates === []) {
            return null;
        }

        usort($activeCandidates, static function ($a, $b): int {
            $approvedAtA = $a->approved_at ? strtotime((string) $a->approved_at) : 0;
            $approvedAtB = $b->approved_at ? strtotime((string) $b->approved_at) : 0;
            if ($approvedAtA !== $approvedAtB) {
                return $approvedAtB <=> $approvedAtA;
            }

            $updatedAtA = $a->updated_at ? strtotime((string) $a->updated_at) : 0;
            $updatedAtB = $b->updated_at ? strtotime((string) $b->updated_at) : 0;
            if ($updatedAtA !== $updatedAtB) {
                return $updatedAtB <=> $updatedAtA;
            }

            return ((int) $b->rate_setting_id) <=> ((int) $a->rate_setting_id);
        });

        return (int) $activeCandidates[0]->rate_setting_id;
    }

    private function resolveRateStatus(string $approvalStatus, bool $isActiveVersion, bool $hasActiveCandidate): string
    {
        if ($isActiveVersion) {
            return 'ACTIVE';
        }

        if ($approvalStatus === 'APPROVED') {
            return $hasActiveCandidate ? 'SUPERSEDED' : 'INACTIVE';
        }

        if ($approvalStatus === 'REJECTED') {
            return 'ARCHIVED';
        }

        return 'DRAFT';
    }

    private function migrateRuleAuditLogs(): void
    {
        if (!Schema::hasTable('rule_audit_logs')) {
            return;
        }

        Schema::table('rule_audit_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('rule_audit_logs', 'rate_key')) {
                $table->string('rate_key', 80)->nullable()->after('rule_version_id');
                $table->index('rate_key', 'rule_audit_logs_rate_key_idx');
            }
            if (!Schema::hasColumn('rule_audit_logs', 'rate_version_id')) {
                $table->unsignedBigInteger('rate_version_id')->nullable()->after('rate_key');
                $table->index('rate_version_id', 'rule_audit_logs_rate_version_id_idx');
            }
            if (!Schema::hasColumn('rule_audit_logs', 'old_value')) {
                $table->decimal('old_value', 15, 4)->nullable()->after('rate_version_id');
            }
            if (!Schema::hasColumn('rule_audit_logs', 'new_value')) {
                $table->decimal('new_value', 15, 4)->nullable()->after('old_value');
            }
            if (!Schema::hasColumn('rule_audit_logs', 'reason')) {
                $table->text('reason')->nullable()->after('notes');
            }
        });
    }

    private function normalizeRateKey(string $rateKey): string
    {
        $normalized = Str::of($rateKey)
            ->trim()
            ->lower()
            ->replaceMatches('/[\s\-]+/', '_')
            ->replaceMatches('/[^a-z0-9_]/', '')
            ->toString();

        $normalized = trim($normalized, '_');
        $normalized = preg_replace('/_+/', '_', $normalized) ?: '';

        return $normalized;
    }
};
