<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::statement('ALTER TABLE `master_salary` MODIFY `salary_amount` DECIMAL(30,12) NOT NULL');
        DB::statement('ALTER TABLE `master_salary` MODIFY `pph21` DECIMAL(30,12) NOT NULL DEFAULT 0');
        DB::statement('ALTER TABLE `master_salary` MODIFY `net_salary` DECIMAL(30,12) NOT NULL DEFAULT 0');
        DB::statement('ALTER TABLE `master_salary` MODIFY `evaluation_score` DECIMAL(10,6) NULL');

        DB::statement('ALTER TABLE `salary` MODIFY `salary_amount` DECIMAL(30,12) NOT NULL');
        DB::statement('ALTER TABLE `salary` MODIFY `gross_salary` DECIMAL(30,12) NULL');
        DB::statement('ALTER TABLE `salary` MODIFY `total_deductions` DECIMAL(30,12) NULL');
    }

    public function down(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::statement('ALTER TABLE `master_salary` MODIFY `salary_amount` DECIMAL(15,2) NOT NULL');
        DB::statement('ALTER TABLE `master_salary` MODIFY `pph21` DECIMAL(15,2) NOT NULL DEFAULT 0');
        DB::statement('ALTER TABLE `master_salary` MODIFY `net_salary` DECIMAL(15,2) NOT NULL DEFAULT 0');
        DB::statement('ALTER TABLE `master_salary` MODIFY `evaluation_score` DECIMAL(5,2) NULL');

        DB::statement('ALTER TABLE `salary` MODIFY `salary_amount` DECIMAL(15,2) NOT NULL');
        DB::statement('ALTER TABLE `salary` MODIFY `gross_salary` DECIMAL(15,2) NULL');
        DB::statement('ALTER TABLE `salary` MODIFY `total_deductions` DECIMAL(15,2) NULL');
    }
};
