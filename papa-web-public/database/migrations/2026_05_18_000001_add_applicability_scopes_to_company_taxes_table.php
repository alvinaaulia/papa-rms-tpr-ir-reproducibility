<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_taxes', function (Blueprint $table) {
            $table->enum('employment_scope', ['ALL', 'KARYAWAN_TETAP', 'FREELANCER'])
                ->default('ALL')
                ->after('tax_type');
            $table->enum('npwp_scope', ['ALL', 'NPWP', 'NON_NPWP'])
                ->default('ALL')
                ->after('employment_scope');
            $table->enum('ptkp_scope', [
                'ALL',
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
                ->default('ALL')
                ->after('npwp_scope');
        });
    }

    public function down(): void
    {
        Schema::table('company_taxes', function (Blueprint $table) {
            $table->dropColumn([
                'employment_scope',
                'npwp_scope',
                'ptkp_scope',
            ]);
        });
    }
};
