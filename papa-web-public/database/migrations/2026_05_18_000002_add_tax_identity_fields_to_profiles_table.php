<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->string('npwp_number', 32)->nullable()->after('nik');
            $table->enum('ptkp_status', [
                'TK/0',
                'TK/1',
                'TK/2',
                'TK/3',
                'K/0',
                'K/1',
                'K/2',
                'K/3',
                'K/I/0',
                'K/I/1',
                'K/I/2',
                'K/I/3',
            ])
                ->default('TK/0')
                ->after('npwp_number');
        });

        DB::table('profiles')
            ->whereNull('ptkp_status')
            ->update(['ptkp_status' => 'TK/0']);
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn([
                'npwp_number',
                'ptkp_status',
            ]);
        });
    }
};
