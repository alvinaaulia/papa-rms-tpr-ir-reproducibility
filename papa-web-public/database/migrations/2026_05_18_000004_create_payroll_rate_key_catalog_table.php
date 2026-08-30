<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const TABLE = 'payroll_rate_key_catalog';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            Schema::create(self::TABLE, function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('rate_key', 80)->unique();
                $table->string('label', 150);
                $table->string('unit', 50)->nullable();
                $table->string('rate_type', 20)->default('EARNING');
                $table->boolean('is_system')->default(false);
                $table->boolean('is_active')->default(true);
                $table->text('description')->nullable();
                $table->timestamps();

                $table->index('rate_type');
                $table->index('is_system');
                $table->index('is_active');
            });
        }

        $this->seedSystemRateKeys();
        $this->backfillExistingPayrollRateKeys();
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }

    private function seedSystemRateKeys(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        $now = now();
        $rows = array_map(
            static fn (array $row): array => $row + [
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $this->systemRateKeyRows()
        );

        DB::table(self::TABLE)->upsert(
            $rows,
            ['rate_key'],
            ['label', 'unit', 'rate_type', 'is_system', 'is_active', 'description', 'updated_at']
        );
    }

    private function backfillExistingPayrollRateKeys(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasTable('payroll_rate_settings')) {
            return;
        }

        $systemRateKeys = collect($this->systemRateKeyRows())
            ->keyBy('rate_key');
        $systemRateKeyNames = $systemRateKeys
            ->pluck('rate_key')
            ->all();

        $rows = DB::table('payroll_rate_settings')
            ->select('rate_setting_id', 'rate_key', 'unit', 'rate_type', 'updated_at')
            ->whereNotNull('rate_key')
            ->orderByDesc('updated_at')
            ->orderByDesc('rate_setting_id')
            ->get();

        $now = now();
        $seen = [];
        $upserts = [];

        foreach ($rows as $row) {
            $normalizedKey = self::normalizeRateKey((string) ($row->rate_key ?? ''));
            if ($normalizedKey === '' || isset($seen[$normalizedKey])) {
                continue;
            }

            $seen[$normalizedKey] = true;

            $normalizedUnit = self::normalizeUnit((string) ($row->unit ?? ''));
            $normalizedRateType = self::normalizeRateType((string) ($row->rate_type ?? ''));
            if ($normalizedRateType === '') {
                $normalizedRateType = self::inferRateTypeFromKey($normalizedKey);
            }

            $upserts[] = [
                'rate_key' => $normalizedKey,
                'label' => self::humanizeRateKey($normalizedKey),
                'unit' => $normalizedUnit !== '' ? $normalizedUnit : null,
                'rate_type' => $normalizedRateType,
                'is_system' => in_array($normalizedKey, $systemRateKeyNames, true),
                'is_active' => true,
                'description' => $systemRateKeys->get($normalizedKey)['description'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($upserts === []) {
            return;
        }

        DB::table(self::TABLE)->upsert(
            $upserts,
            ['rate_key'],
            ['label', 'unit', 'rate_type', 'is_system', 'is_active', 'description', 'updated_at']
        );
    }

    /**
     * @return array<int, array{rate_key:string,label:string,unit:string,rate_type:string,is_system:bool,is_active:bool,description:string}>
     */
    private function systemRateKeyRows(): array
    {
        return [
            [
                'rate_key' => 'overtime_per_minute',
                'label' => 'Tarif Lembur per Menit',
                'unit' => 'IDR/menit',
                'rate_type' => 'EARNING',
                'is_system' => true,
                'is_active' => true,
                'description' => 'Tarif dasar lembur berbasis menit yang digunakan rule engine untuk menghitung tambahan penghasilan lembur secara presisi dari durasi lembur.',
            ],
            [
                'rate_key' => 'overtime_per_hour',
                'label' => 'Tarif Lembur per Jam',
                'unit' => 'IDR/jam',
                'rate_type' => 'EARNING',
                'is_system' => true,
                'is_active' => true,
                'description' => 'Tarif dasar lembur berbasis jam yang digunakan saat kebijakan perusahaan menghitung lembur berdasarkan jumlah jam lembur.',
            ],
            [
                'rate_key' => 'late_deduction_per_minute',
                'label' => 'Potongan Telat per Menit',
                'unit' => 'IDR/menit',
                'rate_type' => 'DEDUCTION',
                'is_system' => true,
                'is_active' => true,
                'description' => 'Tarif potongan keterlambatan per menit yang mengurangi payroll berdasarkan total menit keterlambatan karyawan.',
            ],
            [
                'rate_key' => 'unpaid_leave_per_day',
                'label' => 'Potongan Cuti Tanpa Bayar per Hari',
                'unit' => 'IDR/hari',
                'rate_type' => 'DEDUCTION',
                'is_system' => true,
                'is_active' => true,
                'description' => 'Tarif potongan cuti tanpa bayar per hari yang digunakan untuk mengurangi payroll sesuai jumlah hari unpaid leave.',
            ],
            [
                'rate_key' => 'performance_bonus_amount',
                'label' => 'Nominal Bonus Kinerja',
                'unit' => 'IDR',
                'rate_type' => 'EARNING',
                'is_system' => true,
                'is_active' => true,
                'description' => 'Nominal bonus kinerja yang menambah payroll ketika karyawan memenuhi kriteria bonus sesuai aturan perusahaan.',
            ],
        ];
    }

    private static function normalizeRateKey(string $rateKey): string
    {
        $normalized = Str::of($rateKey)
            ->trim()
            ->lower()
            ->replaceMatches('/[\s\-]+/', '_')
            ->replaceMatches('/[^a-z0-9_]/', '')
            ->toString();

        $normalized = trim($normalized, '_');
        $normalized = preg_replace('/_+/', '_', $normalized) ?: '';

        return $normalized;
    }

    private static function normalizeUnit(string $unit): string
    {
        $normalized = Str::of($unit)
            ->trim()
            ->lower()
            ->replace(' ', '')
            ->replace('\\', '/')
            ->replace('-', '/')
            ->replace('_', '/')
            ->toString();

        return match ($normalized) {
            'idr', 'rp' => 'IDR',
            'idr/menit', 'idr/minute', 'idr/min', 'rp/menit', 'rp/minute', 'rp/min' => 'IDR/menit',
            'idr/jam', 'idr/hour', 'idr/hr', 'rp/jam', 'rp/hour', 'rp/hr' => 'IDR/jam',
            'idr/hari', 'idr/day', 'rp/hari', 'rp/day' => 'IDR/hari',
            default => '',
        };
    }

    private static function normalizeRateType(string $rateType): string
    {
        $normalized = Str::of($rateType)
            ->trim()
            ->upper()
            ->replace(' ', '_')
            ->replace('-', '_')
            ->toString();

        return match ($normalized) {
            'EARNING', 'EARNINGS', 'PENDAPATAN', 'TAMBAHAN', 'ALLOWANCE' => 'EARNING',
            'DEDUCTION', 'DEDUCTIONS', 'POTONGAN', 'PENGURANGAN', 'PENALTY' => 'DEDUCTION',
            default => '',
        };
    }

    private static function inferRateTypeFromKey(string $rateKey): string
    {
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
            if (str_contains($rateKey, $keyword)) {
                return 'DEDUCTION';
            }
        }

        return 'EARNING';
    }

    private static function humanizeRateKey(string $rateKey): string
    {
        $normalized = self::normalizeRateKey($rateKey);
        if ($normalized === '') {
            return strtoupper(trim($rateKey));
        }

        return Str::of($normalized)
            ->replace('_', ' ')
            ->title()
            ->toString();
    }
};
