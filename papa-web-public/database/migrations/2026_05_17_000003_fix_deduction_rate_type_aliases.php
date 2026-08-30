<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payroll_rate_settings') || !Schema::hasColumn('payroll_rate_settings', 'rate_type')) {
            return;
        }

        $deductionAliases = [
            'unpaid_leave_per_day',
            'unpaid_leave',
            'unpaid_leave_daily',
            'unpaid_leave_per_hari',
            'unpaid_leave_harian',
            'leave_without_pay',
            'cuti_tanpa_bayar',
            'cuti_tanpa_dibayar',
            'cuti_unpaid',
        ];

        $deductionKeywords = [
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
        ];

        DB::table('payroll_rate_settings')
            ->select('rate_setting_id', 'rate_key', 'rate_type')
            ->orderBy('rate_setting_id')
            ->chunkById(200, function ($rows) use ($deductionAliases, $deductionKeywords): void {
                foreach ($rows as $row) {
                    $normalizedKey = Str::of((string) ($row->rate_key ?? ''))
                        ->trim()
                        ->lower()
                        ->replaceMatches('/[\s\-]+/', '_')
                        ->replaceMatches('/[^a-z0-9_]/', '')
                        ->toString();

                    $normalizedKey = trim($normalizedKey, '_');
                    $normalizedKey = preg_replace('/_+/', '_', $normalizedKey) ?: '';

                    if ($normalizedKey === '') {
                        continue;
                    }

                    $shouldBeDeduction = in_array($normalizedKey, $deductionAliases, true);
                    if (!$shouldBeDeduction) {
                        foreach ($deductionKeywords as $keyword) {
                            if (str_contains($normalizedKey, $keyword)) {
                                $shouldBeDeduction = true;
                                break;
                            }
                        }
                    }

                    if (!$shouldBeDeduction) {
                        continue;
                    }

                    $currentType = strtoupper(trim((string) ($row->rate_type ?? '')));
                    if ($currentType === 'DEDUCTION') {
                        continue;
                    }

                    DB::table('payroll_rate_settings')
                        ->where('rate_setting_id', $row->rate_setting_id)
                        ->update(['rate_type' => 'DEDUCTION']);
                }
            }, 'rate_setting_id');
    }

    public function down(): void
    {
        // no-op: this data correction migration is intentionally irreversible.
    }
};
