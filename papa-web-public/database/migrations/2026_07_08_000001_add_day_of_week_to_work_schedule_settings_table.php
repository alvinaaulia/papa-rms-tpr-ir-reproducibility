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

        $needsColumn = !Schema::hasColumn('work_schedule_settings', 'day_of_week');

        Schema::table('work_schedule_settings', function (Blueprint $table) use ($needsColumn) {
            if ($needsColumn) {
                $table->unsignedTinyInteger('day_of_week')->nullable()->after('id');
            }
        });

        if ($needsColumn) {
            Schema::table('work_schedule_settings', function (Blueprint $table) {
                $table->index(['day_of_week', 'effective_date', 'is_active'], 'work_schedule_day_effective_active_idx');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('work_schedule_settings')) {
            return;
        }

        Schema::table('work_schedule_settings', function (Blueprint $table) {
            $table->dropIndex('work_schedule_day_effective_active_idx');
        });

        Schema::table('work_schedule_settings', function (Blueprint $table) {
            if (Schema::hasColumn('work_schedule_settings', 'day_of_week')) {
                $table->dropColumn('day_of_week');
            }
        });
    }
};
