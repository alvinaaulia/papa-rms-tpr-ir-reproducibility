<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            // Temporary widen enum to include legacy and new values during transition.
            DB::statement("ALTER TABLE profiles MODIFY type_of_employment ENUM('online', 'offline', 'tetap', 'freelance') NULL");
        }

        DB::table('profiles')
            ->whereIn('type_of_employment', ['online', 'offline'])
            ->update(['type_of_employment' => 'tetap']);

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE profiles MODIFY type_of_employment ENUM('tetap', 'freelance') NULL");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            // Temporary widen enum before remapping.
            DB::statement("ALTER TABLE profiles MODIFY type_of_employment ENUM('online', 'offline', 'tetap', 'freelance') NULL");
        }

        DB::table('profiles')
            ->where('type_of_employment', 'tetap')
            ->update(['type_of_employment' => 'offline']);

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE profiles MODIFY type_of_employment ENUM('online', 'offline', 'freelance') NULL");
        }
    }
};
