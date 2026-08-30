<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE rule_audit_logs MODIFY action_type VARCHAR(100) NOT NULL');
            return;
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE rule_audit_logs ALTER COLUMN action_type TYPE VARCHAR(100)');
            return;
        }

        if ($driver === 'sqlsrv') {
            DB::statement('ALTER TABLE rule_audit_logs ALTER COLUMN action_type VARCHAR(100) NOT NULL');
        }
    }

    public function down(): void
    {
        // No down migration to enum to avoid removing existing action values.
    }
};
