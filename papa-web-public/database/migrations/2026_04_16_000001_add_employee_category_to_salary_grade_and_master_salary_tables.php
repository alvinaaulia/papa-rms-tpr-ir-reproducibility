<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('salary_grades', function (Blueprint $table) {
            $table->enum('employment_category', ['karyawan_tetap', 'freelancer'])
                ->default('karyawan_tetap')
                ->after('grade_name');
        });

        Schema::table('master_salary', function (Blueprint $table) {
            $table->enum('employee_category', ['karyawan_tetap', 'freelancer'])
                ->default('karyawan_tetap')
                ->after('id_user');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('salary_grades', function (Blueprint $table) {
            $table->dropColumn('employment_category');
        });

        Schema::table('master_salary', function (Blueprint $table) {
            $table->dropColumn('employee_category');
        });
    }
};
