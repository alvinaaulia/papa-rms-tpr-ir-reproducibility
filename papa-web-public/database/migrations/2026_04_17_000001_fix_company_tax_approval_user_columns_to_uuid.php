<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('company_taxes', 'submitted_by')) {
            return;
        }

        DB::statement('ALTER TABLE company_taxes MODIFY submitted_by CHAR(36) NULL');
        DB::statement('ALTER TABLE company_taxes MODIFY approved_by CHAR(36) NULL');
        DB::statement('ALTER TABLE company_taxes MODIFY rejected_by CHAR(36) NULL');
    }

    public function down(): void
    {
        if (!Schema::hasColumn('company_taxes', 'submitted_by')) {
            return;
        }

        DB::statement('ALTER TABLE company_taxes MODIFY submitted_by BIGINT UNSIGNED NULL');
        DB::statement('ALTER TABLE company_taxes MODIFY approved_by BIGINT UNSIGNED NULL');
        DB::statement('ALTER TABLE company_taxes MODIFY rejected_by BIGINT UNSIGNED NULL');
    }
};
