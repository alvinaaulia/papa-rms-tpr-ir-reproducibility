<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('overtime', 'status_pm')) {
            Schema::table('overtime', function (Blueprint $table) {
                $table->enum('status_pm', ['pending', 'approved', 'rejected'])
                    ->default('pending')
                    ->after('description');
            });
        }

        if (Schema::hasColumn('overtime', 'status_pm')) {
            DB::table('overtime')->update([
                'status_pm' => DB::raw("
                    CASE
                        WHEN status = 'approved' THEN 'approved'
                        WHEN status = 'rejected' THEN 'rejected'
                        ELSE 'pending'
                    END
                ")
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('overtime', 'status_pm')) {
            Schema::table('overtime', function (Blueprint $table) {
                $table->dropColumn('status_pm');
            });
        }
    }
};
