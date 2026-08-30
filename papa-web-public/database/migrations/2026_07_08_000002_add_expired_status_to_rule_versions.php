<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('rule_versions') || !Schema::hasColumn('rule_versions', 'status')) {
            return;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE rule_versions MODIFY status ENUM('DRAFT','ACTIVE','INACTIVE','ARCHIVED','EXPIRED') NOT NULL DEFAULT 'DRAFT'");
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('rule_versions') || !Schema::hasColumn('rule_versions', 'status')) {
            return;
        }

        DB::table('rule_versions')
            ->where('status', 'EXPIRED')
            ->update(['status' => 'INACTIVE']);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE rule_versions MODIFY status ENUM('DRAFT','ACTIVE','INACTIVE','ARCHIVED') NOT NULL DEFAULT 'DRAFT'");
        }
    }
};
