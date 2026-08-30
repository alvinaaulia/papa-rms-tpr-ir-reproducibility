<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'payroll_rate_key_catalog';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, 'description')) {
            return;
        }

        foreach ($this->systemRateKeyDescriptions() as $rateKey => $description) {
            DB::table(self::TABLE)
                ->where('rate_key', $rateKey)
                ->where('is_system', true)
                ->where(static function ($query): void {
                    $query->whereNull('description')
                        ->orWhere('description', '');
                })
                ->update([
                    'description' => $description,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, 'description')) {
            return;
        }

        foreach ($this->systemRateKeyDescriptions() as $rateKey => $description) {
            DB::table(self::TABLE)
                ->where('rate_key', $rateKey)
                ->where('is_system', true)
                ->where('description', $description)
                ->update([
                    'description' => null,
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * @return array<string, string>
     */
    private function systemRateKeyDescriptions(): array
    {
        return [
            'overtime_per_minute' => 'Tarif dasar lembur berbasis menit yang digunakan rule engine untuk menghitung tambahan penghasilan lembur secara presisi dari durasi lembur.',
            'overtime_per_hour' => 'Tarif dasar lembur berbasis jam yang digunakan saat kebijakan perusahaan menghitung lembur berdasarkan jumlah jam lembur.',
            'late_deduction_per_minute' => 'Tarif potongan keterlambatan per menit yang mengurangi payroll berdasarkan total menit keterlambatan karyawan.',
            'unpaid_leave_per_day' => 'Tarif potongan cuti tanpa bayar per hari yang digunakan untuk mengurangi payroll sesuai jumlah hari unpaid leave.',
            'performance_bonus_amount' => 'Nominal bonus kinerja yang menambah payroll ketika karyawan memenuhi kriteria bonus sesuai aturan perusahaan.',
        ];
    }
};
