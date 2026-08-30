<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ringkasan kinerja per karyawan per periode (sesuai ERD performance_summary).
     */
    public function up(): void
    {
        Schema::create('performance_summary', function (Blueprint $table) {
            $table->uuid('id_performance')->primary();
            $table->foreignUuid('id_employee')->references('id_employee')->on('employees')->cascadeOnDelete();
            $table->string('periode_month', 32);
            $table->string('periode_year', 8);
            $table->decimal('task_score', 10, 6)->default(0);
            $table->decimal('attendance_score', 10, 6)->default(0);
            $table->decimal('overtime_score', 10, 6)->default(0);
            $table->timestamps();

            $table->index(['id_employee', 'periode_year', 'periode_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_summary');
    }
};
