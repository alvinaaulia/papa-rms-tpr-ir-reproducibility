<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE rule_audit_logs MODIFY user_id CHAR(36) NULL');
            return;
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE rule_audit_logs ALTER COLUMN user_id TYPE VARCHAR(36)');
            DB::statement('ALTER TABLE rule_audit_logs ALTER COLUMN user_id DROP NOT NULL');
            return;
        }

        if ($driver === 'sqlsrv') {
            DB::statement('ALTER TABLE rule_audit_logs ALTER COLUMN user_id CHAR(36) NULL');
        }
    }

    public function down(): void
    {
        // Keep nullable to avoid breaking existing audit logs without user context.
    }
};
