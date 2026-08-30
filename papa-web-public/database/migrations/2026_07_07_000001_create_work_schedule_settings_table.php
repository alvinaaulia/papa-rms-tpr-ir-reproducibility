<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('work_schedule_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('day_of_week')->nullable();
            $table->boolean('is_working_day')->default(true);
            $table->time('work_start');
            $table->time('work_end');
            $table->date('effective_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();

            $table->index(['day_of_week', 'effective_date', 'is_active'], 'work_schedule_day_effective_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_schedule_settings');
    }
};
