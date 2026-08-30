<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rule_versions') || DB::getDriverName() !== 'mysql') {
            return;
        }

        $duplicates = DB::table('rule_versions')
            ->select('rule_id', DB::raw('COUNT(*) AS active_count'))
            ->where('status', 'ACTIVE')
            ->groupBy('rule_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('active_count', 'rule_id');

        if ($duplicates->isNotEmpty()) {
            throw new \RuntimeException(
                'Cannot enforce one ACTIVE version per rule; resolve duplicate ACTIVE rule_ids first: '
                . $duplicates->keys()->implode(', ')
            );
        }

        // MySQL cannot add a generated column that references a column used by
        // a foreign key on every supported 8.0 patch level. The transaction +
        // parent-row lock is the correctness guarantee; this index keeps the
        // lock/active lookup bounded and observable.
        $indexes = collect(DB::select('SHOW INDEX FROM rule_versions'))->pluck('Key_name');
        if (! $indexes->contains('rule_versions_status_rule_idx')) {
            DB::statement('CREATE INDEX rule_versions_status_rule_idx ON rule_versions (status, rule_id)');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('rule_versions') || DB::getDriverName() !== 'mysql') {
            return;
        }

        $indexes = collect(DB::select('SHOW INDEX FROM rule_versions'))->pluck('Key_name');
        if ($indexes->contains('rule_versions_status_rule_idx')) {
            DB::statement('DROP INDEX rule_versions_status_rule_idx ON rule_versions');
        }
    }
};
