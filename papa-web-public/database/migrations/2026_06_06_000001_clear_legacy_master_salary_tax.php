<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            !Schema::hasTable('master_salary')
            || !Schema::hasColumn('master_salary', 'salary_amount')
            || !Schema::hasColumn('master_salary', 'pph21')
            || !Schema::hasColumn('master_salary', 'net_salary')
        ) {
            return;
        }

        DB::table('master_salary')->update([
            'pph21' => 0,
            'net_salary' => DB::raw('salary_amount'),
        ]);
    }

    public function down(): void
    {
        // Legacy tax values cannot be reconstructed after they are cleared.
    }
};
