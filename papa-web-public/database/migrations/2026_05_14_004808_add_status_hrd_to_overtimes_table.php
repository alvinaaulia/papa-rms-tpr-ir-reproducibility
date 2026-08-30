<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('overtime', 'status_hrd')) {
            Schema::table('overtime', function (Blueprint $table) {
                $table->enum('status_hrd', ['pending', 'approved', 'rejected'])
                    ->default('pending')
                    ->after('status_pm');
            });
        }

        if (Schema::hasColumn('overtime', 'status_hrd')) {
            DB::table('overtime')->update([
                'status_hrd' => DB::raw("
                    CASE
                        WHEN status_pm = 'approved' THEN 'approved'
                        WHEN status_pm = 'rejected' THEN 'rejected'
                        WHEN status = 'approved' THEN 'approved'
                        WHEN status = 'rejected' THEN 'rejected'
                        ELSE 'pending'
                    END
                "),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('overtime', 'status_hrd')) {
            Schema::table('overtime', function (Blueprint $table) {
                $table->dropColumn('status_hrd');
            });
        }
    }
};
