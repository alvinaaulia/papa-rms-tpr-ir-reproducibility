<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('overtime', 'status_director')) {
            Schema::table('overtime', function (Blueprint $table) {
                $table->enum('status_director', ['pending', 'approved', 'rejected'])
                    ->default('pending')
                    ->after('status_hrd');
            });
        }

        if (Schema::hasColumn('overtime', 'status_director')) {
            DB::table('overtime')->update([
                'status_director' => DB::raw("
                    CASE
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
        if (Schema::hasColumn('overtime', 'status_director')) {
            Schema::table('overtime', function (Blueprint $table) {
                $table->dropColumn('status_director');
            });
        }
    }
};
