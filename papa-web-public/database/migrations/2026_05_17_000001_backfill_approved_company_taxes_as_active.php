<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('company_taxes')) {
            return;
        }

        if (!Schema::hasColumn('company_taxes', 'approval_status') || !Schema::hasColumn('company_taxes', 'is_active')) {
            return;
        }

        DB::table('company_taxes')
            ->where('approval_status', 'APPROVED')
            ->where('is_active', false)
            ->update([
                'is_active' => true,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // No rollback for data backfill migration.
    }
};
