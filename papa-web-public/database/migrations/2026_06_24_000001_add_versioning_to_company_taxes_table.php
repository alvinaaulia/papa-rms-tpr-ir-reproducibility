<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_taxes', function (Blueprint $table) {
            if (!Schema::hasColumn('company_taxes', 'version')) {
                $table->unsignedInteger('version')->default(1)->after('tax_code');
            }

            if (!Schema::hasColumn('company_taxes', 'version_status')) {
                $table->string('version_status', 20)->default('DRAFT')->after('approval_status');
            }

            if (!Schema::hasColumn('company_taxes', 'superseded_by_tax_id')) {
                $table->unsignedBigInteger('superseded_by_tax_id')->nullable()->after('end_date');
            }
        });

        DB::table('company_taxes')
            ->orderBy('tax_code')
            ->orderBy('tax_id')
            ->get()
            ->groupBy('tax_code')
            ->each(function ($rows): void {
                foreach ($rows->values() as $index => $row) {
                    $approvalStatus = strtoupper(trim((string) ($row->approval_status ?? 'DRAFT')));
                    $isActive = (bool) ($row->is_active ?? false);

                    $versionStatus = match (true) {
                        $approvalStatus === 'APPROVED' && $isActive => 'ACTIVE',
                        $approvalStatus === 'APPROVED' => 'INACTIVE',
                        $approvalStatus === 'REJECTED' => 'ARCHIVED',
                        default => 'DRAFT',
                    };

                    DB::table('company_taxes')
                        ->where('tax_id', $row->tax_id)
                        ->update([
                            'version' => $index + 1,
                            'version_status' => $versionStatus,
                        ]);
                }
            });

        try {
            Schema::table('company_taxes', function (Blueprint $table) {
                $table->dropUnique('company_taxes_tax_code_unique');
            });
        } catch (Throwable $exception) {
            // The index may already be absent on databases created before tax_code uniqueness existed.
        }

        Schema::table('company_taxes', function (Blueprint $table) {
            $table->unique(['tax_code', 'version'], 'company_taxes_tax_code_version_unique');
            $table->index(['tax_code', 'version_status'], 'company_taxes_tax_code_version_status_idx');
            $table->index('superseded_by_tax_id', 'company_taxes_superseded_by_tax_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('company_taxes', function (Blueprint $table) {
            $table->dropUnique('company_taxes_tax_code_version_unique');
            $table->dropIndex('company_taxes_tax_code_version_status_idx');
            $table->dropIndex('company_taxes_superseded_by_tax_id_idx');
        });

        Schema::table('company_taxes', function (Blueprint $table) {
            if (Schema::hasColumn('company_taxes', 'superseded_by_tax_id')) {
                $table->dropColumn('superseded_by_tax_id');
            }

            if (Schema::hasColumn('company_taxes', 'version_status')) {
                $table->dropColumn('version_status');
            }

            if (Schema::hasColumn('company_taxes', 'version')) {
                $table->dropColumn('version');
            }
        });

        try {
            Schema::table('company_taxes', function (Blueprint $table) {
                $table->unique('tax_code', 'company_taxes_tax_code_unique');
            });
        } catch (Throwable $exception) {
            // Restoring the old unique index is best-effort because multiple versions may now exist.
        }
    }
};
