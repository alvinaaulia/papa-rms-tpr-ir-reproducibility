<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('work_schedule_settings')) {
            return;
        }

        if (!Schema::hasColumn('work_schedule_settings', 'is_working_day')) {
            Schema::table('work_schedule_settings', function (Blueprint $table) {
                $table->boolean('is_working_day')->default(true)->after('day_of_week');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('work_schedule_settings')) {
            return;
        }

        if (Schema::hasColumn('work_schedule_settings', 'is_working_day')) {
            Schema::table('work_schedule_settings', function (Blueprint $table) {
                $table->dropColumn('is_working_day');
            });
        }
    }
};
