<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Tambahkan nilai 'done' ke enum status kontrak.
     * Status 'done' dipakai saat karyawan/PM menyelesaikan persetujuan kontrak.
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE contract MODIFY COLUMN status ENUM('process', 'approved', 'revision', 'suspended', 'done') NOT NULL DEFAULT 'process'");
        }
        // SQLite/PostgreSQL menyimpan kolom ini sebagai teks, tidak perlu perubahan skema.
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("UPDATE contract SET status = 'approved' WHERE status = 'done'");
            DB::statement("ALTER TABLE contract MODIFY COLUMN status ENUM('process', 'approved', 'revision', 'suspended') NOT NULL DEFAULT 'process'");
        }
    }
};
