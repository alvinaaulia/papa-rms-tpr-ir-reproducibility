<?php

namespace App\Models\Rules;

use Carbon\Carbon;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class PayrollRateSetting extends Model
{
    use HasFactory;

    public const APPROVAL_DRAFT = 'DRAFT';
    public const APPROVAL_PENDING = 'PENDING';
    public const APPROVAL_APPROVED = 'APPROVED';
    public const APPROVAL_REJECTED = 'REJECTED';

    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_ACTIVE = 'ACTIVE';
    public const STATUS_INACTIVE = 'INACTIVE';
    public const STATUS_ARCHIVED = 'ARCHIVED';
    public const STATUS_SUPERSEDED = 'SUPERSEDED';
    public const STATUS_SCHEDULED = 'SCHEDULED';
    public const STATUS_EXPIRED = 'EXPIRED';

    public const RATE_KEY_OVERTIME_PER_MINUTE = 'overtime_per_minute';
    public const RATE_KEY_OVERTIME_PER_HOUR = 'overtime_per_hour';
    public const RATE_KEY_LATE_DEDUCTION_PER_MINUTE = 'late_deduction_per_minute';
    public const RATE_KEY_UNPAID_LEAVE_PER_DAY = 'unpaid_leave_per_day';
    public const RATE_KEY_PERFORMANCE_BONUS_AMOUNT = 'performance_bonus_amount';

    public const RATE_TYPE_EARNING = 'EARNING';
    public const RATE_TYPE_DEDUCTION = 'DEDUCTION';

    public const UNIT_IDR_PER_MINUTE = 'IDR/menit';
    public const UNIT_IDR_PER_HOUR = 'IDR/jam';
    public const UNIT_IDR_PER_DAY = 'IDR/hari';
    public const UNIT_IDR = 'IDR';

    protected $table = 'payroll_rate_settings';
    protected $primaryKey = 'rate_setting_id';

    protected $fillable = [
        'rate_key',
        'active_rate_key',
        'version',
        'rate_name',
        'rate_value',
        'rate_type',
        'unit',
        'effective_from',
        'effective_until',
        'effective_date',
        'end_date',
        'description',
        'is_active',
        'approval_status',
        'status',
        'created_by',
        'submitted_by',
        'submitted_at',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'superseded_by_rate_setting_id',
        'metadata',
        'decision_notes',
    ];

    protected $casts = [
        'rate_value' => 'decimal:4',
        'version' => 'integer',
        'effective_from' => 'date',
        'effective_until' => 'date',
        'effective_date' => 'date',
        'end_date' => 'date',
        'is_active' => 'boolean',
        'metadata' => 'array',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    /**
     * @var array<string, bool>
     */
    private static array $schemaColumnCache = [];

    protected static function booted(): void
    {
        static::saving(function (self $rateSetting): void {
            // normalisasi rate_key
            $normalizedKey = self::normalizeRateKey((string) ($rateSetting->rate_key ?? ''));
            if ($normalizedKey !== '') {
                $rateSetting->rate_key = $normalizedKey;
            }

            $status = strtoupper(trim((string) ($rateSetting->status ?? '')));
            if ($status === '') {
                $approvalStatus = strtoupper(trim((string) ($rateSetting->approval_status ?? '')));
                // menentukan status jika kosong
                if ((bool) ($rateSetting->is_active ?? false)) {
                    $status = self::STATUS_ACTIVE;
                } elseif ($approvalStatus === self::APPROVAL_REJECTED) {
                    $status = self::STATUS_ARCHIVED;
                } elseif ($approvalStatus === self::APPROVAL_APPROVED) {
                    $status = self::STATUS_INACTIVE;
                } else {
                    $status = self::STATUS_DRAFT;
                }
            }
            if (!in_array($status, self::supportedStatuses(), true)) {
                $status = self::STATUS_DRAFT;
            }
            if (self::tableHasColumn('status')) {
                $rateSetting->status = $status;
            }

            // hanya status aktif yang membuat is_active = true dan mengisi active_rate_key
            $isActiveVersion = $status === self::STATUS_ACTIVE;
            if (self::tableHasColumn('is_active')) {
                $rateSetting->is_active = $isActiveVersion;
            }
            if (self::tableHasColumn('active_rate_key')) {
                $rateSetting->active_rate_key = $isActiveVersion ? $normalizedKey : null;
            }

            // menyamakan field lama dan baru
            if (self::tableHasColumn('effective_from') && empty($rateSetting->effective_from)) {
                $rateSetting->effective_from = $rateSetting->effective_date;
            }
            if (self::tableHasColumn('effective_until') && empty($rateSetting->effective_until)) {
                $rateSetting->effective_until = $rateSetting->end_date;
            }
            if (self::tableHasColumn('effective_date') && empty($rateSetting->effective_date)) {
                $rateSetting->effective_date = $rateSetting->effective_from;
            }
            if (self::tableHasColumn('end_date') && empty($rateSetting->end_date)) {
                $rateSetting->end_date = $rateSetting->effective_until;
            }

            // kalau kosong, model mengambil expected type dari rate_key. kalau tetap tidak ketemu default ke earning
            $normalizedRateType = self::normalizeRateType((string) ($rateSetting->rate_type ?? ''));
            if ($normalizedRateType !== '') {
                $rateSetting->rate_type = $normalizedRateType;
            } else {
                $rateSetting->rate_type = self::expectedRateTypeForRateKey((string) ($rateSetting->rate_key ?? ''))
                    ?? self::RATE_TYPE_EARNING;
            }

            $normalizedUnit = self::normalizeUnit((string) ($rateSetting->unit ?? ''));
            if ($normalizedUnit !== '') {
                $rateSetting->unit = $normalizedUnit;
            }
        });
    }

    // untuk memfilter query berdasarkan rate_key yang sudah dinormalisasi
    public function scopeForKey(Builder $query, string $rateKey): Builder
    {
        $normalizedKey = self::normalizeRateKey($rateKey);
        if ($normalizedKey === '') {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('rate_key', $normalizedKey);
    }

    // mencari tarif aktif
    public function scopeActive(Builder $query): Builder
    {
        $statusColumnExists = self::tableHasColumn('status');
        $approvalColumnExists = self::tableHasColumn('approval_status');
        $isActiveColumnExists = self::tableHasColumn('is_active');

        if ($statusColumnExists) {
            $query->where('status', self::STATUS_ACTIVE);
        } elseif ($isActiveColumnExists) {
            $query->where('is_active', true);
        }

        if ($approvalColumnExists) {
            $query->where('approval_status', self::APPROVAL_APPROVED);
        }

        return $query;
    }

    // mencari tarif yang bisa dipakai pada tanggal tertentu
    public function scopeUsableAt(Builder $query, ?Carbon $effectiveAt = null): Builder
    {
        $effectiveAt ??= self::businessNow();

        $statusColumnExists = self::tableHasColumn('status');
        $approvalColumnExists = self::tableHasColumn('approval_status');
        $isActiveColumnExists = self::tableHasColumn('is_active');

        if ($statusColumnExists) {
            $query->whereIn('status', [self::STATUS_ACTIVE, self::STATUS_SCHEDULED]);
        } elseif ($isActiveColumnExists) {
            $query->where('is_active', true);
        }

        if ($approvalColumnExists) {
            $query->where('approval_status', self::APPROVAL_APPROVED);
        }

        return $query->effectiveAt($effectiveAt);
    }

    // filter periode berlaku
    public function scopeEffectiveAt(Builder $query, ?Carbon $effectiveAt = null): Builder
    {
        $effectiveAt ??= self::businessNow();
        $effectiveDate = $effectiveAt->toDateString();

        $hasEffectiveFrom = self::tableHasColumn('effective_from');
        $hasEffectiveUntil = self::tableHasColumn('effective_until');
        $fromColumn = $hasEffectiveFrom ? 'effective_from' : 'effective_date';
        $untilColumn = $hasEffectiveUntil ? 'effective_until' : 'end_date';

        return $query
            ->where(function (Builder $builder) use ($fromColumn, $effectiveDate): void {
                $builder->whereNull($fromColumn)
                    ->orWhereDate($fromColumn, '<=', $effectiveDate);
            })
            ->where(function (Builder $builder) use ($untilColumn, $effectiveDate): void {
                $builder->whereNull($untilColumn)
                    ->orWhereDate($untilColumn, '>=', $effectiveDate);
            });
    }

    // menentukan timezone bisnis payroll
    public static function businessTimezone(): string
    {
        $configured = trim((string) config(
            'payroll.business_timezone',
            env('APP_BUSINESS_TIMEZONE', config('app.timezone', 'UTC'))
        ));

        if ($configured === '') {
            return 'UTC';
        }

        try {
            new DateTimeZone($configured);
            return $configured;
        } catch (\Throwable) {
            return 'UTC';
        }
    }

    public static function businessNow(): Carbon
    {
        return Carbon::now(self::businessTimezone());
    }

    // mengambil satu tarif yang berlaku untuk key tertentu pada tanggal tertentu
    public static function currentForKey(string $rateKey, ?Carbon $effectiveAt = null): ?self
    {
        $normalizedKey = self::normalizeRateKey($rateKey);
        if ($normalizedKey === '') {
            return null;
        }

        $query = self::query()
            ->forKey($normalizedKey)
            ->usableAt($effectiveAt);

        if (self::tableHasColumn('version')) {
            $query->orderByDesc('version');
        }
        if (self::tableHasColumn('approved_at')) {
            $query->orderByDesc('approved_at');
        }

        return $query
            ->orderByDesc('rate_setting_id')
            ->first();
    }

    /**
     * @param array<string,mixed> $attributes
     */

    // fungsi untuk membuat versi baru master tarif
    public static function createNewVersion(string $rateKey, float|int|string|null $value, array $attributes = []): self
    {
        $normalizedKey = self::normalizeRateKey($rateKey);
        if ($normalizedKey === '') {
            throw new \InvalidArgumentException('rate_key tidak valid.');
        }

        return DB::transaction(static function () use ($normalizedKey, $value, $attributes): self {
            $versionColumnExists = self::tableHasColumn('version');
            $latestVersion = 0;
            if ($versionColumnExists) {
                $latestVersion = (int) self::query()
                    ->where('rate_key', $normalizedKey)
                    ->lockForUpdate()
                    ->max('version');
            } else {
                self::query()
                    ->where('rate_key', $normalizedKey)
                    ->lockForUpdate()
                    ->get(['rate_setting_id']);
            }

            $nextVersion = $latestVersion > 0 ? $latestVersion + 1 : 1;
            $effectiveFrom = $attributes['effective_from'] ?? $attributes['effective_date'] ?? null;
            $effectiveUntil = $attributes['effective_until'] ?? $attributes['end_date'] ?? null;

            $payload = [
                'rate_key' => $normalizedKey,
                'active_rate_key' => null,
                'version' => $nextVersion,
                'rate_name' => (string) ($attributes['rate_name'] ?? self::humanizeRateKey($normalizedKey)),
                'rate_value' => $value,
                'rate_type' => (string) ($attributes['rate_type'] ?? self::inferRateTypeFromRateKey($normalizedKey)),
                'unit' => (string) ($attributes['unit'] ?? (self::expectedUnitForRateKey($normalizedKey) ?? '')),
                'effective_from' => $effectiveFrom,
                'effective_until' => $effectiveUntil,
                'effective_date' => $attributes['effective_date'] ?? $effectiveFrom,
                'end_date' => $attributes['end_date'] ?? $effectiveUntil,
                'description' => $attributes['description'] ?? null,
                'is_active' => false,
                'status' => (string) ($attributes['status'] ?? self::STATUS_DRAFT),
                'approval_status' => (string) ($attributes['approval_status'] ?? self::APPROVAL_PENDING),
                'created_by' => $attributes['created_by'] ?? null,
                'submitted_by' => $attributes['submitted_by'] ?? null,
                'submitted_at' => $attributes['submitted_at'] ?? null,
                'approved_by' => $attributes['approved_by'] ?? null,
                'approved_at' => $attributes['approved_at'] ?? null,
                'rejected_by' => $attributes['rejected_by'] ?? null,
                'rejected_at' => $attributes['rejected_at'] ?? null,
                'decision_notes' => $attributes['decision_notes'] ?? null,
                'metadata' => $attributes['metadata'] ?? null,
            ];

            return self::query()->create(self::filterColumnsForTable($payload));
        });
    }

    // fungsi ini mencari versi aktif untuk sebuah rate_key lalu menonaktifkannya
    public static function deactivateCurrentVersion(string $rateKey, string $status = self::STATUS_INACTIVE): ?self
    {
        $normalizedKey = self::normalizeRateKey($rateKey);
        if ($normalizedKey === '') {
            return null;
        }

        return DB::transaction(static function () use ($normalizedKey, $status): ?self {
            $current = self::query()
                ->forKey($normalizedKey)
                ->active()
                ->lockForUpdate()
                ->first();

            if (!$current) {
                return null;
            }

            $current->update(self::filterColumnsForTable([
                'status' => $status,
                'is_active' => false,
                'active_rate_key' => null,
                'effective_until' => $current->effective_until ?? self::businessNow()->toDateString(),
                'end_date' => $current->end_date ?? self::businessNow()->toDateString(),
            ]));

            return $current->fresh();
        });
    }

    // mengecek apakah kolom tertentu ada di tabel
    public static function tableHasColumn(string $column): bool
    {
        $key = self::class . ':' . $column;
        if (!array_key_exists($key, self::$schemaColumnCache)) {
            self::$schemaColumnCache[$key] = Schema::hasColumn((new self())->getTable(), $column);
        }

        return self::$schemaColumnCache[$key];
    }

    public static function flushSchemaColumnCache(): void
    {
        self::$schemaColumnCache = [];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */

    // fungsi ini membuang field yang kolomnya tidak ada di tabel
    public static function filterColumnsForTable(array $payload): array
    {
        $resolved = [];
        foreach ($payload as $column => $value) {
            if (self::tableHasColumn((string) $column)) {
                $resolved[$column] = $value;
            }
        }

        return $resolved;
    }

    /**
     * @return array<string, array{label:string, unit:string, rate_type:string}>
     */

    // daftar default rate key sistem
    public static function keyOptions(): array
    {
        return [
            self::RATE_KEY_OVERTIME_PER_MINUTE => [
                'label' => 'Tarif Lembur per Menit',
                'unit' => self::UNIT_IDR_PER_MINUTE,
                'rate_type' => self::RATE_TYPE_EARNING,
            ],
            self::RATE_KEY_OVERTIME_PER_HOUR => [
                'label' => 'Tarif Lembur per Jam',
                'unit' => self::UNIT_IDR_PER_HOUR,
                'rate_type' => self::RATE_TYPE_EARNING,
            ],
            self::RATE_KEY_LATE_DEDUCTION_PER_MINUTE => [
                'label' => 'Potongan Telat per Menit',
                'unit' => self::UNIT_IDR_PER_MINUTE,
                'rate_type' => self::RATE_TYPE_DEDUCTION,
            ],
            self::RATE_KEY_UNPAID_LEAVE_PER_DAY => [
                'label' => 'Potongan Cuti Tanpa Bayar per Hari',
                'unit' => self::UNIT_IDR_PER_DAY,
                'rate_type' => self::RATE_TYPE_DEDUCTION,
            ],
            self::RATE_KEY_PERFORMANCE_BONUS_AMOUNT => [
                'label' => 'Nominal Bonus Kinerja',
                'unit' => self::UNIT_IDR,
                'rate_type' => self::RATE_TYPE_EARNING,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function rateTypeOptions(): array
    {
        return [
            self::RATE_TYPE_EARNING => 'Earning',
            self::RATE_TYPE_DEDUCTION => 'Deduction',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function supportedRateTypes(): array
    {
        return array_keys(self::rateTypeOptions());
    }

    public static function normalizeRateType(?string $rateType): string
    {
        $normalized = Str::of((string) $rateType)
            ->trim()
            ->upper()
            ->replace(' ', '_')
            ->replace('-', '_')
            ->toString();

        return match ($normalized) {
            'EARNING', 'EARNINGS', 'PENDAPATAN', 'TAMBAHAN', 'ALLOWANCE' => self::RATE_TYPE_EARNING,
            'DEDUCTION', 'DEDUCTIONS', 'POTONGAN', 'PENGURANGAN', 'PENALTY' => self::RATE_TYPE_DEDUCTION,
            default => '',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function supportedStatuses(): array
    {
        return [
            self::STATUS_DRAFT,
            self::STATUS_ACTIVE,
            self::STATUS_INACTIVE,
            self::STATUS_ARCHIVED,
            self::STATUS_SUPERSEDED,
            self::STATUS_SCHEDULED,
            self::STATUS_EXPIRED,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function unitOptions(): array
    {
        return [
            self::UNIT_IDR => 'IDR',
            self::UNIT_IDR_PER_MINUTE => 'IDR/menit',
            self::UNIT_IDR_PER_HOUR => 'IDR/jam',
            self::UNIT_IDR_PER_DAY => 'IDR/hari',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function supportedUnits(): array
    {
        return array_keys(self::unitOptions());
    }

    public static function normalizeUnit(?string $unit): string
    {
        $normalized = Str::of((string) $unit)
            ->trim()
            ->lower()
            ->replace(' ', '')
            ->replace('\\', '/')
            ->replace('-', '/')
            ->replace('_', '/')
            ->toString();

        return match ($normalized) {
            'idr', 'rp' => self::UNIT_IDR,
            'idr/menit', 'idr/minute', 'idr/min', 'rp/menit', 'rp/minute', 'rp/min' => self::UNIT_IDR_PER_MINUTE,
            'idr/jam', 'idr/hour', 'idr/hr', 'rp/jam', 'rp/hour', 'rp/hr' => self::UNIT_IDR_PER_HOUR,
            'idr/hari', 'idr/day', 'rp/hari', 'rp/day' => self::UNIT_IDR_PER_DAY,
            default => '',
        };
    }

    public static function canonicalUnitForRateKey(string $rateKey): ?string
    {
        $normalizedKey = self::normalizeRateKey($rateKey);

        return match ($normalizedKey) {
            self::RATE_KEY_OVERTIME_PER_MINUTE => self::UNIT_IDR_PER_MINUTE,
            self::RATE_KEY_OVERTIME_PER_HOUR => self::UNIT_IDR_PER_HOUR,
            self::RATE_KEY_LATE_DEDUCTION_PER_MINUTE => self::UNIT_IDR_PER_MINUTE,
            self::RATE_KEY_UNPAID_LEAVE_PER_DAY => self::UNIT_IDR_PER_DAY,
            self::RATE_KEY_PERFORMANCE_BONUS_AMOUNT => self::UNIT_IDR,
            default => null,
        };
    }

    public static function canonicalRateTypeForRateKey(string $rateKey): ?string
    {
        $normalizedKey = self::normalizeRateKey($rateKey);

        if (in_array($normalizedKey, self::unpaidLeaveRateKeyAliases(), true)) {
            return self::RATE_TYPE_DEDUCTION;
        }

        return match ($normalizedKey) {
            self::RATE_KEY_OVERTIME_PER_MINUTE, self::RATE_KEY_OVERTIME_PER_HOUR, self::RATE_KEY_PERFORMANCE_BONUS_AMOUNT => self::RATE_TYPE_EARNING,
            self::RATE_KEY_LATE_DEDUCTION_PER_MINUTE, self::RATE_KEY_UNPAID_LEAVE_PER_DAY => self::RATE_TYPE_DEDUCTION,
            default => null,
        };
    }

    // mencari unit yang seharusnya untuk sebuah key
    public static function expectedUnitForRateKey(string $rateKey): ?string
    {
        $normalizedKey = self::normalizeRateKey($rateKey);
        if ($normalizedKey === '') {
            return null;
        }

        $canonicalUnit = self::canonicalUnitForRateKey($normalizedKey);
        if ($canonicalUnit !== null) {
            return $canonicalUnit;
        }

        $options = self::availableKeyOptions();
        if (!isset($options[$normalizedKey])) {
            return null;
        }

        $optionUnit = self::normalizeUnit((string) ($options[$normalizedKey]['unit'] ?? ''));
        return $optionUnit !== '' ? $optionUnit : null;
    }

    // kalau rate key tidak punya tipe eksplisit, model menebak keyword
    public static function inferRateTypeFromRateKey(string $rateKey): string
    {
        $normalizedKey = self::normalizeRateKey($rateKey);
        if ($normalizedKey === '') {
            return self::RATE_TYPE_EARNING;
        }

        foreach (self::deductionRateTypeKeywords() as $keyword) {
            if (str_contains($normalizedKey, $keyword)) {
                return self::RATE_TYPE_DEDUCTION;
            }
        }

        return self::RATE_TYPE_EARNING;
    }

    public static function expectedRateTypeForRateKey(string $rateKey): ?string
    {
        $normalizedKey = self::normalizeRateKey($rateKey);
        if ($normalizedKey === '') {
            return null;
        }

        $canonicalRateType = self::canonicalRateTypeForRateKey($normalizedKey);
        if ($canonicalRateType !== null) {
            return $canonicalRateType;
        }

        $options = self::availableKeyOptions();
        if (!isset($options[$normalizedKey])) {
            return self::inferRateTypeFromRateKey($normalizedKey);
        }

        $optionRateType = self::normalizeRateType((string) ($options[$normalizedKey]['rate_type'] ?? ''));
        if ($optionRateType !== '') {
            return $optionRateType;
        }

        return self::inferRateTypeFromRateKey($normalizedKey);
    }

    /**
     * @return array<string, array{label:string, unit:string, rate_type:string}>
     */

    // menggabungkan daftar key tarif dari beberapa sumber
    public static function availableKeyOptions(): array
    {
        $defaultOptions = self::keyOptions();
        $catalogOptions = self::keyOptionsFromCatalog();
        if ($catalogOptions !== []) {
            foreach ($defaultOptions as $defaultKey => $defaultOption) {
                if (!isset($catalogOptions[$defaultKey])) {
                    $catalogOptions[$defaultKey] = $defaultOption;
                    continue;
                }

                $resolvedUnit = self::normalizeUnit((string) ($catalogOptions[$defaultKey]['unit'] ?? ''));
                if ($resolvedUnit === '') {
                    $catalogOptions[$defaultKey]['unit'] = $defaultOption['unit'];
                } else {
                    $catalogOptions[$defaultKey]['unit'] = $resolvedUnit;
                }

                $resolvedRateType = self::normalizeRateType((string) ($catalogOptions[$defaultKey]['rate_type'] ?? ''));
                if ($resolvedRateType === '') {
                    $catalogOptions[$defaultKey]['rate_type'] = $defaultOption['rate_type'];
                } else {
                    $catalogOptions[$defaultKey]['rate_type'] = $resolvedRateType;
                }
            }

            return $catalogOptions;
        }

        $legacyOptions = self::legacyCustomKeyOptionsFromRateSettings();

        return $defaultOptions + $legacyOptions;
    }

    /**
     * @return array<string, array{label:string, unit:string, rate_type:string}>
     */
    private static function keyOptionsFromCatalog(): array
    {
        $catalogTable = 'payroll_rate_key_catalog';
        if (!Schema::hasTable($catalogTable)) {
            return [];
        }

        $rows = DB::table($catalogTable)
            ->where('is_active', true)
            ->orderByDesc('is_system')
            ->orderBy('label')
            ->orderBy('rate_key')
            ->get(['rate_key', 'label', 'unit', 'rate_type']);

        if ($rows->isEmpty()) {
            return [];
        }

        $options = [];
        foreach ($rows as $row) {
            $normalizedKey = self::normalizeRateKey((string) ($row->rate_key ?? ''));
            if ($normalizedKey === '') {
                continue;
            }

            $label = trim((string) ($row->label ?? ''));
            if ($label === '') {
                $label = self::humanizeRateKey($normalizedKey);
            }

            $normalizedUnit = self::normalizeUnit((string) ($row->unit ?? ''));
            if ($normalizedUnit === '') {
                $normalizedUnit = self::canonicalUnitForRateKey($normalizedKey) ?? '';
            }

            $normalizedRateType = self::normalizeRateType((string) ($row->rate_type ?? ''));
            if ($normalizedRateType === '') {
                $normalizedRateType = self::canonicalRateTypeForRateKey($normalizedKey)
                    ?? self::inferRateTypeFromRateKey($normalizedKey);
            }

            $options[$normalizedKey] = [
                'label' => $label,
                'unit' => $normalizedUnit,
                'rate_type' => $normalizedRateType,
            ];
        }

        return $options;
    }

    /**
     * @return array<string, array{label:string, unit:string, rate_type:string}>
     */
    private static function legacyCustomKeyOptionsFromRateSettings(): array
    {
        if (!Schema::hasTable((new self())->getTable())) {
            return [];
        }

        $rateTable = (new self())->getTable();
        $hasRateTypeColumn = Schema::hasColumn($rateTable, 'rate_type');
        $hasUpdatedAtColumn = Schema::hasColumn($rateTable, 'updated_at');

        $query = DB::table($rateTable)
            ->select('rate_key', 'unit');
        if ($hasRateTypeColumn) {
            $query->addSelect('rate_type');
        }
        if ($hasUpdatedAtColumn) {
            $query->orderByDesc('updated_at');
        }
        $rows = $query
            ->orderByDesc('rate_setting_id')
            ->get();

        $customOptions = [];
        foreach ($rows as $row) {
            $normalizedKey = self::normalizeRateKey((string) ($row->rate_key ?? ''));
            if ($normalizedKey === '' || isset($customOptions[$normalizedKey])) {
                continue;
            }

            $latestUnit = self::normalizeUnit((string) ($row->unit ?? ''));

            $latestRateType = self::normalizeRateType((string) ($row->rate_type ?? ''));
            if ($latestRateType === '') {
                $latestRateType = self::canonicalRateTypeForRateKey($normalizedKey)
                    ?? self::inferRateTypeFromRateKey($normalizedKey);
            }

            $customOptions[$normalizedKey] = [
                'label' => self::humanizeRateKey($normalizedKey),
                'unit' => $latestUnit,
                'rate_type' => $latestRateType,
            ];
        }

        return $customOptions;
    }

    /**
     * @return array<int, string>
     */
    private static function deductionRateTypeKeywords(): array
    {
        return [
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
    }

    /**
     * @return array<int, string>
     */
    private static function unpaidLeaveRateKeyAliases(): array
    {
        return [
            self::RATE_KEY_UNPAID_LEAVE_PER_DAY,
            'unpaid_leave',
            'unpaid_leave_daily',
            'unpaid_leave_per_hari',
            'unpaid_leave_harian',
            'leave_without_pay',
            'cuti_tanpa_bayar',
            'cuti_tanpa_dibayar',
            'cuti_unpaid',
        ];
    }

    public static function normalizeRateKey(string $rateKey): string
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

    public static function humanizeRateKey(string $rateKey): string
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
}
