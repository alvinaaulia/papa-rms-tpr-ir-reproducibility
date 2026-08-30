<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payroll_rate_settings')) {
            return;
        }

        Schema::table('payroll_rate_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('payroll_rate_settings', 'rate_type')) {
                $table->string('rate_type', 20)->default('EARNING')->after('rate_value');
                $table->index('rate_type');
            }
        });

        $inferRateType = static function (?string $rateType, ?string $rateKey): string {
            $normalizedType = strtoupper(trim((string) $rateType));
            if ($normalizedType === 'EARNING' || $normalizedType === 'DEDUCTION') {
                return $normalizedType;
            }

            $normalizedKey = Str::of((string) $rateKey)
                ->trim()
                ->lower()
                ->replaceMatches('/[\s\-]+/', '_')
                ->replaceMatches('/[^a-z0-9_]/', '')
                ->toString();

            $normalizedKey = trim($normalizedKey, '_');
            $normalizedKey = preg_replace('/_+/', '_', $normalizedKey) ?: '';

            if ($normalizedKey === '') {
                return 'EARNING';
            }

            foreach ([
                'deduction',
                'potong',
                'potongan',
                'pengurangan',
                'pph',
                'tax',
                'pajak',
                'bpjs',
                'punishment',
                'denda',
                'penalty',
                'late',
                'telat',
                'terlambat',
                'unpaid',
                'leave_without_pay',
                'tanpa_dibayar',
                'tidak_dibayar',
                'unpaid_leave',
                'cuti_tanpa_bayar',
                'cuti_tanpa_dibayar',
            ] as $keyword) {
                if (str_contains($normalizedKey, $keyword)) {
                    return 'DEDUCTION';
                }
            }

            return 'EARNING';
        };

        DB::table('payroll_rate_settings')
            ->select('rate_setting_id', 'rate_key', 'rate_type')
            ->orderBy('rate_setting_id')
            ->chunkById(200, function ($rows) use ($inferRateType): void {
                foreach ($rows as $row) {
                    $resolvedRateType = $inferRateType($row->rate_type ?? null, $row->rate_key ?? null);

                    DB::table('payroll_rate_settings')
                        ->where('rate_setting_id', $row->rate_setting_id)
                        ->update(['rate_type' => $resolvedRateType]);
                }
            }, 'rate_setting_id');
    }

    public function down(): void
    {
        if (!Schema::hasTable('payroll_rate_settings')) {
            return;
        }

        Schema::table('payroll_rate_settings', function (Blueprint $table) {
            if (Schema::hasColumn('payroll_rate_settings', 'rate_type')) {
                $table->dropIndex(['rate_type']);
                $table->dropColumn('rate_type');
            }
        });
    }
};
