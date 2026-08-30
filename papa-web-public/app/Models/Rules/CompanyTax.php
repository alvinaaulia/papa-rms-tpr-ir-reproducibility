<?php

namespace App\Models\Rules;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CompanyTax extends Model
{
    use HasFactory;

    public const APPROVAL_DRAFT = 'DRAFT';
    public const APPROVAL_PENDING = 'PENDING';
    public const APPROVAL_APPROVED = 'APPROVED';
    public const APPROVAL_REJECTED = 'REJECTED';

    public const VERSION_DRAFT = 'DRAFT';
    public const VERSION_ACTIVE = 'ACTIVE';
    public const VERSION_INACTIVE = 'INACTIVE';
    public const VERSION_ARCHIVED = 'ARCHIVED';
    public const VERSION_SUPERSEDED = 'SUPERSEDED';
    public const VERSION_EXPIRED = 'EXPIRED';

    public const OPERATIONAL_ACTIVE = 'ACTIVE';
    public const OPERATIONAL_INACTIVE = 'INACTIVE';
    public const OPERATIONAL_SCHEDULED = 'SCHEDULED';
    public const OPERATIONAL_EXPIRED = 'EXPIRED';

    public const EMPLOYMENT_SCOPE_ALL = 'ALL';
    public const EMPLOYMENT_SCOPE_PERMANENT = 'KARYAWAN_TETAP';
    public const EMPLOYMENT_SCOPE_FREELANCER = 'FREELANCER';

    public const NPWP_SCOPE_ALL = 'ALL';
    public const NPWP_SCOPE_WITH_NPWP = 'NPWP';
    public const NPWP_SCOPE_WITHOUT_NPWP = 'NON_NPWP';

    public const PTKP_SCOPE_ALL = 'ALL';
    public const PTKP_SCOPE_TK0 = 'TK/0';
    public const PTKP_SCOPE_TK1 = 'TK/1';
    public const PTKP_SCOPE_TK2 = 'TK/2';
    public const PTKP_SCOPE_TK3 = 'TK/3';
    public const PTKP_SCOPE_K0 = 'K/0';
    public const PTKP_SCOPE_K1 = 'K/1';
    public const PTKP_SCOPE_K2 = 'K/2';
    public const PTKP_SCOPE_K3 = 'K/3';
    public const PTKP_SCOPE_KI0 = 'K/I/0';
    public const PTKP_SCOPE_KI1 = 'K/I/1';
    public const PTKP_SCOPE_KI2 = 'K/I/2';
    public const PTKP_SCOPE_KI3 = 'K/I/3';

    protected $table = 'company_taxes';
    protected $primaryKey = 'tax_id';

    protected $fillable = [
        'tax_code',
        'version',
        'tax_name',
        'tax_type',
        'employment_scope',
        'npwp_scope',
        'ptkp_scope',
        'calculation_method',
        'tax_rate',
        'income_min',
        'income_max',
        'effective_date',
        'end_date',
        'description',
        'is_active',
        'approval_status',
        'version_status',
        'submitted_by',
        'submitted_at',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'decision_notes',
        'superseded_by_tax_id',
    ];

    protected $casts = [
        'version' => 'integer',
        'tax_rate' => 'decimal:4',
        'income_min' => 'decimal:2',
        'income_max' => 'decimal:2',
        'effective_date' => 'date',
        'end_date' => 'date',
        'is_active' => 'boolean',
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
        static::saving(function (self $tax): void {
            // setiap kali pajak disimpan, tax_code dirapikan di sini
            if (self::tableHasColumn('tax_code')) {
                $tax->tax_code = strtoupper(trim((string) $tax->tax_code));
            }

            // kalau kolom version ada tapi belum diisi defaultnya dibuat 1
            if (self::tableHasColumn('version') && empty($tax->version)) {
                $tax->version = 1;
            }

            // mengatur version_status otomatis
            if (self::tableHasColumn('version_status')) {
                $status = strtoupper(trim((string) ($tax->version_status ?? '')));
                if ($status === '') {
                    $approvalStatus = strtoupper(trim((string) ($tax->approval_status ?? '')));
                    // kalau aktif maka status versi aktif
                    if ((bool) ($tax->is_active ?? false)) {
                        $status = self::VERSION_ACTIVE;
                    // kalau rejected maka status versi archieved
                    } elseif ($approvalStatus === self::APPROVAL_REJECTED) {
                        $status = self::VERSION_ARCHIVED;
                    // kalau approved tapi tidak aktif maka status versi inactive
                    } elseif ($approvalStatus === self::APPROVAL_APPROVED) {
                        $status = self::VERSION_INACTIVE;
                    // selain itu draft
                    } else {
                        $status = self::VERSION_DRAFT;
                    }
                }

                // kalau status tidak dikenal dipaksa draft
                if (!in_array($status, self::supportedVersionStatuses(), true)) {
                    $status = self::VERSION_DRAFT;
                }

                $tax->version_status = $status;
            }
        });
    }

    /**
     * @return array<string,string>
     */
    public static function employmentScopeOptions(): array
    {
        return [
            self::EMPLOYMENT_SCOPE_ALL => 'Semua Status Pegawai',
            self::EMPLOYMENT_SCOPE_PERMANENT => 'Pegawai Tetap',
            self::EMPLOYMENT_SCOPE_FREELANCER => 'Freelancer',
        ];
    }

    /**
     * @return array<int,string>
     */
    public static function supportedVersionStatuses(): array
    {
        return [
            self::VERSION_DRAFT,
            self::VERSION_ACTIVE,
            self::VERSION_INACTIVE,
            self::VERSION_ARCHIVED,
            self::VERSION_SUPERSEDED,
            self::VERSION_EXPIRED,
        ];
    }

    public function isExpired(?Carbon $asOf = null): bool
    {
        if (!$this->end_date) {
            return false;
        }

        $asOf ??= Carbon::now(PayrollRateSetting::businessTimezone())->startOfDay();

        return $this->end_date->copy()->startOfDay()->lt($asOf);
    }

    // untuk mengecek apakah pajak adalah pajak terjadwal
    public function isScheduledForFuture(?Carbon $asOf = null): bool
    {
        if (!(bool) ($this->is_active ?? false)) {
            return false;
        }

        if (($this->approval_status ?? null) !== self::APPROVAL_APPROVED) {
            return false;
        }

        if (!$this->effective_date) {
            return false;
        }

        $asOf ??= Carbon::now(PayrollRateSetting::businessTimezone());
        $businessDate = $asOf->copy()->setTimezone(PayrollRateSetting::businessTimezone())->format('Y-m-d');

        return $this->effective_date->format('Y-m-d') > $businessDate;
    }

    // mengembalikan status operasional
    public function operationalStatusKey(?Carbon $asOf = null): string
    {
        if ($this->isExpired($asOf)) {
            return self::OPERATIONAL_EXPIRED;
        }

        if ($this->isScheduledForFuture($asOf)) {
            return self::OPERATIONAL_SCHEDULED;
        }

        return (bool) ($this->is_active ?? false)
            ? self::OPERATIONAL_ACTIVE
            : self::OPERATIONAL_INACTIVE;
    }

    // mengubah status operasional menjadi label tampilan
    public function operationalStatusLabel(?Carbon $asOf = null): string
    {
        return match ($this->operationalStatusKey($asOf)) {
            self::OPERATIONAL_SCHEDULED => 'Scheduled',
            self::OPERATIONAL_EXPIRED => 'Expired',
            self::OPERATIONAL_ACTIVE => 'Aktif',
            default => 'Nonaktif',
        };
    }

    // mengubah status operasional menjadi class CSS
    public function operationalStatusClass(?Carbon $asOf = null): string
    {
        return match ($this->operationalStatusKey($asOf)) {
            self::OPERATIONAL_SCHEDULED => 'status-scheduled',
            self::OPERATIONAL_EXPIRED => 'status-inactive',
            self::OPERATIONAL_ACTIVE => 'status-approved',
            default => 'status-inactive',
        };
    }

    // untuk mengecek apakah tabel company_taxes punya kolom tertentu
    public static function tableHasColumn(string $column): bool
    {
        $key = static::class . '.' . $column;
        if (!array_key_exists($key, self::$schemaColumnCache)) {
            self::$schemaColumnCache[$key] = Schema::hasColumn((new self())->getTable(), $column);
        }

        return self::$schemaColumnCache[$key];
    }

    // untuk menentukan nomor versi berikutnya untuk tax-code tertentu
    public static function nextVersionForCode(string $taxCode): int
    {
        $normalizedTaxCode = strtoupper(trim($taxCode));
        if ($normalizedTaxCode === '' || !self::tableHasColumn('version')) {
            return 1;
        }

        $latestVersion = (int) self::query()
            ->where('tax_code', $normalizedTaxCode)
            ->lockForUpdate()
            ->max('version');

        return $latestVersion > 0 ? $latestVersion + 1 : 1;
    }

    // fungsi untuk membuat versi pajak baru dari pajak lama
    public function createDraftVersion(): self
    {
        return DB::transaction(function (): self {
            $source = self::query()
                ->whereKey($this->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $payload = $source->only([
                'tax_code',
                'tax_name',
                'tax_type',
                'employment_scope',
                'npwp_scope',
                'ptkp_scope',
                'calculation_method',
                'tax_rate',
                'income_min',
                'income_max',
                'effective_date',
                'end_date',
                'description',
            ]);

            $payload['version'] = self::nextVersionForCode((string) $source->tax_code);
            $payload['is_active'] = false;
            $payload['approval_status'] = self::APPROVAL_DRAFT;
            $payload['version_status'] = self::VERSION_DRAFT;
            $payload['submitted_by'] = null;
            $payload['submitted_at'] = null;
            $payload['approved_by'] = null;
            $payload['approved_at'] = null;
            $payload['rejected_by'] = null;
            $payload['rejected_at'] = null;
            $payload['decision_notes'] = null;
            $payload['superseded_by_tax_id'] = null;

            return self::create($payload);
        });
    }

    /**
     * @return array<string,string>
     */
    public static function npwpScopeOptions(): array
    {
        return [
            self::NPWP_SCOPE_ALL => 'Semua Status NPWP',
            self::NPWP_SCOPE_WITH_NPWP => 'Memiliki NPWP',
            self::NPWP_SCOPE_WITHOUT_NPWP => 'Tidak Memiliki NPWP',
        ];
    }

    /**
     * @return array<string,string>
     */
    public static function ptkpScopeOptions(): array
    {
        return [
            self::PTKP_SCOPE_ALL => 'Semua Status PTKP',
            self::PTKP_SCOPE_TK0 => 'TK/0',
            self::PTKP_SCOPE_TK1 => 'TK/1',
            self::PTKP_SCOPE_TK2 => 'TK/2',
            self::PTKP_SCOPE_TK3 => 'TK/3',
            self::PTKP_SCOPE_K0 => 'K/0',
            self::PTKP_SCOPE_K1 => 'K/1',
            self::PTKP_SCOPE_K2 => 'K/2',
            self::PTKP_SCOPE_K3 => 'K/3',
            self::PTKP_SCOPE_KI0 => 'K/I/0',
            self::PTKP_SCOPE_KI1 => 'K/I/1',
            self::PTKP_SCOPE_KI2 => 'K/I/2',
            self::PTKP_SCOPE_KI3 => 'K/I/3',
        ];
    }

    /**
     * @return array<int,string>
     */
    public static function employmentScopeValues(): array
    {
        return array_keys(self::employmentScopeOptions());
    }

    /**
     * @return array<int,string>
     */
    public static function npwpScopeValues(): array
    {
        return array_keys(self::npwpScopeOptions());
    }

    /**
     * @return array<int,string>
     */
    public static function ptkpScopeValues(): array
    {
        return array_keys(self::ptkpScopeOptions());
    }

    public static function employmentScopeLabel(?string $scope): string
    {
        $normalized = self::normalizeEmploymentScope((string) $scope);
        return self::employmentScopeOptions()[$normalized] ?? self::employmentScopeOptions()[self::EMPLOYMENT_SCOPE_ALL];
    }

    public static function npwpScopeLabel(?string $scope): string
    {
        $normalized = self::normalizeNpwpScope((string) $scope);
        return self::npwpScopeOptions()[$normalized] ?? self::npwpScopeOptions()[self::NPWP_SCOPE_ALL];
    }

    public static function ptkpScopeLabel(?string $scope): string
    {
        $normalized = self::normalizePtkpScope((string) $scope);
        return self::ptkpScopeOptions()[$normalized] ?? self::ptkpScopeOptions()[self::PTKP_SCOPE_ALL];
    }

    // untuk membersihkan input scope pegawai
    public static function normalizeEmploymentScope(?string $scope): string
    {
        $normalized = strtoupper(trim((string) $scope));
        if ($normalized === '') {
            return self::EMPLOYMENT_SCOPE_ALL;
        }

        if (in_array($normalized, self::employmentScopeValues(), true)) {
            return $normalized;
        }

        if (str_contains($normalized, 'TETAP') || str_contains($normalized, 'PERMANENT')) {
            return self::EMPLOYMENT_SCOPE_PERMANENT;
        }

        if (str_contains($normalized, 'FREELANCE') || str_contains($normalized, 'FREELANCER') || str_contains($normalized, 'KONTRAK')) {
            return self::EMPLOYMENT_SCOPE_FREELANCER;
        }

        return self::EMPLOYMENT_SCOPE_ALL;
    }

    public static function normalizeNpwpScope(?string $scope): string
    {
        $normalized = strtoupper(trim((string) $scope));
        if ($normalized === '') {
            return self::NPWP_SCOPE_ALL;
        }

        if (in_array($normalized, self::npwpScopeValues(), true)) {
            return $normalized;
        }

        if (str_contains($normalized, 'NON') || str_contains($normalized, 'TANPA') || str_contains($normalized, 'WITHOUT')) {
            return self::NPWP_SCOPE_WITHOUT_NPWP;
        }

        if (str_contains($normalized, 'NPWP')) {
            return self::NPWP_SCOPE_WITH_NPWP;
        }

        return self::NPWP_SCOPE_ALL;
    }

    public static function normalizePtkpScope(?string $scope): string
    {
        $raw = strtoupper(trim((string) $scope));
        if ($raw === '' || $raw === self::PTKP_SCOPE_ALL) {
            return self::PTKP_SCOPE_ALL;
        }

        if (in_array($raw, self::ptkpScopeValues(), true)) {
            return $raw;
        }

        $compact = str_replace([' ', '_', '-'], '', $raw);

        if (preg_match('/^TK\/?([0-3])$/', $compact, $matches) === 1) {
            return 'TK/' . $matches[1];
        }

        if (preg_match('/^K\/?([0-3])$/', $compact, $matches) === 1) {
            return 'K/' . $matches[1];
        }

        if (preg_match('/^K\/?I\/?([0-3])$/', $compact, $matches) === 1 || preg_match('/^KI\/?([0-3])$/', $compact, $matches) === 1) {
            return 'K/I/' . $matches[1];
        }

        return self::PTKP_SCOPE_ALL;
    }
}
