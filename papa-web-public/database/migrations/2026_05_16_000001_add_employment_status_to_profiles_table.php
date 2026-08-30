<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->enum('employment_status', ['tetap', 'freelance'])
                ->nullable()
                ->after('type_of_employment');
        });

        // Migrate existing employment types into the new field.
        \DB::table('profiles')
            ->whereIn('type_of_employment', ['offline', 'online'])
            ->update(['employment_status' => 'tetap']);

        \DB::table('profiles')
            ->where('type_of_employment', 'freelance')
            ->update(['employment_status' => 'freelance']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn('employment_status');
        });
    }
};
