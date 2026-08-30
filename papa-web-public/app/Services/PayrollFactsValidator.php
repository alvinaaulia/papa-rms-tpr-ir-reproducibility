<?php

namespace App\Services;

use App\Models\Rules\CompanyTax;
use App\Models\Rules\PayrollRateSetting;
use App\Models\Rules\SalaryComponent;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PayrollFactsValidator
{
    /**
     * @param array<string,mixed> $facts
     */
    // Pintu utama validasi facts sebelum data dikirim ke payroll rule engine.
    public function validate(array $facts): void
    {
        $errors = [];

        $this->validateRoot($facts, $errors);
        $salaryDate = $this->parseOptionalDate(
            $facts['salary_date'] ?? data_get($facts, 'source.payroll_effective_date'),
            'facts.salary_date',
            $errors
        );

        $this->validateEmployee($facts['employee'] ?? null, $errors);
        $this->validateAttendance($facts['attendance'] ?? null, $errors);
        $this->validateRates($facts['rates'] ?? null, $salaryDate, $errors);
        $this->validateComponents($facts['components'] ?? [], $errors);
        $this->validateSource($facts['source'] ?? null, $errors);

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param array<string,mixed> $facts
     * @param array<string,array<int,string>> $errors
     */
    // Memastikan struktur root facts hanya berisi bagian yang dikenali sistem.
    private function validateRoot(array $facts, array &$errors): void
    {
        $this->addUnknownKeyErrors(
            $facts,
            ['salary_date', 'employee', 'attendance', 'rates', 'components', 'source'],
            'facts',
            $errors
        );
    }

    /**
     * @param array<string,array<int,string>> $errors
     */
    // Memvalidasi data karyawan yang dipakai sebagai dasar kondisi rule.
    private function validateEmployee(mixed $employee, array &$errors): void
    {
        if (!is_array($employee)) {
            $this->addError($errors, 'facts.employee', 'Data employee wajib berupa object.');
            return;
        }

        $this->addUnknownKeyErrors(
            $employee,
            [
                'status',
                'contract_type',
                'has_npwp',
                'ptkp_status',
                'grade',
                'join_date',
                'years_of_service',
                'performance_score',
                'basic_salary',
                'annual_bonus_eligible',
                'thr_eligible',
            ],
            'facts.employee',
            $errors
        );

        $this->validateRequiredStringOption(
            $employee,
            'status',
            ['aktif', 'active', 'nonaktif', 'inactive', 'tetap', 'karyawan_tetap', 'pegawai_tetap', 'permanent', 'freelance', 'freelancer', 'kontrak', 'contract'],
            'facts.employee.status',
            $errors
        );
        $this->validateRequiredStringOption(
            $employee,
            'contract_type',
            ['karyawan_tetap', 'tetap', 'pegawai_tetap', 'permanent', 'freelancer', 'freelance', 'kontrak', 'contract'],
            'facts.employee.contract_type',
            $errors
        );

        if (!array_key_exists('has_npwp', $employee)) {
            $this->addError($errors, 'facts.employee.has_npwp', 'Status NPWP wajib diisi.');
        } elseif (!$this->isBooleanLike($employee['has_npwp'])) {
            $this->addError($errors, 'facts.employee.has_npwp', 'Status NPWP harus boolean true/false.');
        }

        if (!array_key_exists('ptkp_status', $employee)) {
            $this->addError(
                $errors,
                'facts.employee.ptkp_status',
                'Status PTKP wajib valid, misalnya TK/0, TK/1, K/0, atau K/I/0.'
            );
        } elseif (!is_scalar($employee['ptkp_status'])) {
            $this->addError($errors, 'facts.employee.ptkp_status', 'Status PTKP harus berupa teks.');
        } else {
            $ptkpStatus = $employee['ptkp_status'];
            $normalizedPtkp = CompanyTax::normalizePtkpScope((string) $ptkpStatus);
            if ((string) $ptkpStatus === '' || $normalizedPtkp === CompanyTax::PTKP_SCOPE_ALL) {
                $this->addError(
                    $errors,
                    'facts.employee.ptkp_status',
                    'Status PTKP wajib valid, misalnya TK/0, TK/1, K/0, atau K/I/0.'
                );
            }
        }

        if (array_key_exists('grade', $employee) && !is_scalar($employee['grade'])) {
            $this->addError($errors, 'facts.employee.grade', 'Grade karyawan harus berupa teks.');
        }

        if (array_key_exists('join_date', $employee) && trim((string) $employee['join_date']) !== '') {
            $this->parseRequiredDate($employee['join_date'], 'facts.employee.join_date', $errors);
        }

        $this->validateNonNegativeNumber($employee, 'basic_salary', 'facts.employee.basic_salary', $errors, true);
        $this->validateNonNegativeInteger($employee, 'years_of_service', 'facts.employee.years_of_service', $errors, false);
        $this->validateNonNegativeNumber($employee, 'performance_score', 'facts.employee.performance_score', $errors, false);

        foreach (['annual_bonus_eligible', 'thr_eligible'] as $key) {
            if (array_key_exists($key, $employee) && !$this->isBooleanLike($employee[$key])) {
                $this->addError($errors, "facts.employee.{$key}", "{$key} harus boolean true/false.");
            }
        }
    }

    /**
     * @param array<string,array<int,string>> $errors
     */
    // Memvalidasi data kehadiran seperti hadir, absen, terlambat, cuti, dan lembur.
    private function validateAttendance(mixed $attendance, array &$errors): void
    {
        if (!is_array($attendance)) {
            $this->addError($errors, 'facts.attendance', 'Data attendance wajib berupa object.');
            return;
        }

        $this->addUnknownKeyErrors(
            $attendance,
            [
                'days_present',
                'work_hours',
                'work_minutes',
                'days_absent',
                'late_minutes',
                'unpaid_leave_days',
                'overtime_minutes',
                'overtime_hours',
            ],
            'facts.attendance',
            $errors
        );

        foreach (['days_present', 'work_minutes', 'days_absent', 'late_minutes', 'unpaid_leave_days', 'overtime_minutes', 'work_hours', 'overtime_hours'] as $key) {
            $this->validateNonNegativeNumber($attendance, $key, "facts.attendance.{$key}", $errors, true);
        }

        $this->validateMinuteHourConsistency(
            $attendance,
            'work_minutes',
            'work_hours',
            'facts.attendance.work_hours',
            $errors
        );
        $this->validateMinuteHourConsistency(
            $attendance,
            'overtime_minutes',
            'overtime_hours',
            'facts.attendance.overtime_hours',
            $errors
        );
    }

    /**
     * @param array<string,array<int,string>> $errors
     */
    // Memastikan setiap rate pada facts terdaftar, aktif, dan bernilai angka tidak negatif.
    private function validateRates(mixed $rates, ?Carbon $salaryDate, array &$errors): void
    {
        if (!is_array($rates)) {
            $this->addError($errors, 'facts.rates', 'Data rates wajib berupa object.');
            return;
        }

        if (empty($rates)) {
            $this->addError($errors, 'facts.rates', 'Data rates tidak boleh kosong.');
            return;
        }

        /** @var RateResolverService $rateResolver */
        $rateResolver = app(RateResolverService::class);
        $activeRateMap = array_merge($this->defaultRateMap(), $rateResolver->activeRateKeyMap($salaryDate));

        foreach ($rates as $key => $value) {
            $rateKey = (string) $key;
            $normalizedKey = PayrollRateSetting::normalizeRateKey($rateKey);
            $path = "facts.rates.{$rateKey}";

            if ($normalizedKey === '') {
                $this->addError($errors, $path, 'Nama rate tidak boleh kosong.');
                continue;
            }

            if ($normalizedKey !== $rateKey) {
                $this->addError($errors, $path, "Nama rate harus memakai format huruf kecil seperti {$normalizedKey}.");
            }

            if (!isset($activeRateMap[$normalizedKey])) {
                $this->addError($errors, $path, "Rate {$normalizedKey} tidak aktif atau tidak terdaftar.");
            }

            if (!is_numeric($value)) {
                $this->addError($errors, $path, "Nilai rate {$normalizedKey} harus angka.");
            } elseif ((float) $value < 0) {
                $this->addError($errors, $path, "Nilai rate {$normalizedKey} tidak boleh negatif.");
            }
        }
    }

    /**
     * @param array<string,array<int,string>> $errors
     */
    // Memvalidasi komponen gaji yang sudah ada agar kode dan nilainya aman dipakai dalam formula.
    private function validateComponents(mixed $components, array &$errors): void
    {
        if ($components === null) {
            return;
        }

        if (!is_array($components)) {
            $this->addError($errors, 'facts.components', 'Data components harus berupa object.');
            return;
        }

        if (empty($components)) {
            return;
        }

        $activeComponentMap = $this->activeComponentMap();
        foreach ($components as $key => $value) {
            $componentCode = (string) $key;
            $path = "facts.components.{$componentCode}";

            if ($componentCode === '' || strtoupper($componentCode) !== $componentCode || !preg_match('/^[A-Z][A-Z0-9_]*$/', $componentCode)) {
                $this->addError($errors, $path, 'Kode komponen harus huruf besar dan hanya berisi huruf, angka, atau underscore.');
                continue;
            }

            if (!isset($activeComponentMap[$componentCode])) {
                $this->addError($errors, $path, "Komponen {$componentCode} tidak aktif atau tidak terdaftar.");
            }

            if (!is_numeric($value)) {
                $this->addError($errors, $path, "Nilai komponen {$componentCode} harus angka.");
            } elseif ((float) $value < 0) {
                $this->addError($errors, $path, "Nilai komponen {$componentCode} tidak boleh negatif.");
            }
        }
    }

    /**
     * @param array<string,array<int,string>> $errors
     */
    // Memvalidasi sumber/periode facts agar tanggal payroll dan periode perhitungan konsisten.
    private function validateSource(mixed $source, array &$errors): void
    {
        if ($source === null) {
            return;
        }

        if (!is_array($source)) {
            $this->addError($errors, 'facts.source', 'Data source harus berupa object.');
            return;
        }

        foreach (['period_start', 'period_end', 'payroll_effective_date'] as $key) {
            if (array_key_exists($key, $source) && trim((string) $source[$key]) !== '') {
                $this->parseRequiredDate($source[$key], "facts.source.{$key}", $errors);
            }
        }

        $periodStart = $this->parseOptionalDate($source['period_start'] ?? null, 'facts.source.period_start', $errors);
        $periodEnd = $this->parseOptionalDate($source['period_end'] ?? null, 'facts.source.period_end', $errors);
        if ($periodStart && $periodEnd && $periodEnd->lt($periodStart)) {
            $this->addError($errors, 'facts.source.period_end', 'Tanggal akhir periode tidak boleh sebelum tanggal mulai periode.');
        }
    }

    /**
     * @return array<string,bool>
     */
    // Menyediakan rate bawaan yang tetap dikenali meskipun tidak berasal dari master tarif custom.
    private function defaultRateMap(): array
    {
        return [
            PayrollRateSetting::RATE_KEY_OVERTIME_PER_MINUTE => true,
            PayrollRateSetting::RATE_KEY_OVERTIME_PER_HOUR => true,
            PayrollRateSetting::RATE_KEY_LATE_DEDUCTION_PER_MINUTE => true,
            PayrollRateSetting::RATE_KEY_UNPAID_LEAVE_PER_DAY => true,
            PayrollRateSetting::RATE_KEY_PERFORMANCE_BONUS_AMOUNT => true,
            'tax_flat_amount' => true,
        ];
    }

    /**
     * @return array<string,bool>
     */
    // Mengambil daftar komponen aktif yang boleh muncul pada facts dan formula.
    private function activeComponentMap(): array
    {
        $builtIn = ['BASIC_SALARY', 'OVERTIME_PAY', 'TH_R', 'THR'];
        $components = [];

        if (Schema::hasTable((new SalaryComponent())->getTable())) {
            $components = SalaryComponent::query()
                ->where('is_active', true)
                ->pluck('component_code')
                ->map(fn ($code) => strtoupper(trim((string) $code)))
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        return array_fill_keys(array_values(array_unique(array_merge($builtIn, $components))), true);
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<int,string> $allowedKeys
     * @param array<string,array<int,string>> $errors
     */
    // Menandai field asing agar payload facts tidak membawa data yang tidak dikenali engine.
    private function addUnknownKeyErrors(array $payload, array $allowedKeys, string $path, array &$errors): void
    {
        $allowed = array_fill_keys($allowedKeys, true);
        foreach (array_keys($payload) as $key) {
            if (!isset($allowed[(string) $key])) {
                $this->addError($errors, "{$path}.{$key}", "Field {$path}.{$key} tidak dikenal.");
            }
        }
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<int,string> $allowedValues
     * @param array<string,array<int,string>> $errors
     */
    // Memastikan field teks wajib berisi salah satu nilai yang diizinkan.
    private function validateRequiredStringOption(array $payload, string $key, array $allowedValues, string $path, array &$errors): void
    {
        if (!array_key_exists($key, $payload)) {
            $this->addError($errors, $path, "Field {$path} wajib diisi.");
            return;
        }

        if (!is_scalar($payload[$key])) {
            $this->addError($errors, $path, "Field {$path} harus berupa teks.");
            return;
        }

        if (trim((string) $payload[$key]) === '') {
            $this->addError($errors, $path, "Field {$path} wajib diisi.");
            return;
        }

        $normalized = strtolower(trim((string) $payload[$key]));
        if (!in_array($normalized, $allowedValues, true)) {
            $this->addError($errors, $path, "Field {$path} memiliki nilai yang tidak valid.");
        }
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<string,array<int,string>> $errors
     */
    // Memastikan nilai angka tidak kosong saat wajib dan tidak bernilai negatif.
    private function validateNonNegativeNumber(array $payload, string $key, string $path, array &$errors, bool $required): void
    {
        if (!array_key_exists($key, $payload)) {
            if ($required) {
                $this->addError($errors, $path, "Field {$path} wajib diisi.");
            }
            return;
        }

        if (!is_numeric($payload[$key])) {
            $this->addError($errors, $path, "Field {$path} harus angka.");
            return;
        }

        if ((float) $payload[$key] < 0) {
            $this->addError($errors, $path, "Field {$path} tidak boleh negatif.");
        }
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<string,array<int,string>> $errors
     */
    // Memastikan nilai bilangan bulat tidak kosong saat wajib dan tidak bernilai negatif.
    private function validateNonNegativeInteger(array $payload, string $key, string $path, array &$errors, bool $required): void
    {
        if (!array_key_exists($key, $payload)) {
            if ($required) {
                $this->addError($errors, $path, "Field {$path} wajib diisi.");
            }
            return;
        }

        if (!is_numeric($payload[$key]) || (float) $payload[$key] != (int) $payload[$key]) {
            $this->addError($errors, $path, "Field {$path} harus angka bulat.");
            return;
        }

        if ((int) $payload[$key] < 0) {
            $this->addError($errors, $path, "Field {$path} tidak boleh negatif.");
        }
    }

    /**
     * @param array<string,mixed> $attendance
     * @param array<string,array<int,string>> $errors
     */
    // Memeriksa kesesuaian pasangan menit dan jam agar facts lembur/jam kerja tidak bertentangan.
    private function validateMinuteHourConsistency(
        array $attendance,
        string $minuteKey,
        string $hourKey,
        string $path,
        array &$errors
    ): void {
        if (!isset($attendance[$minuteKey], $attendance[$hourKey]) || !is_numeric($attendance[$minuteKey]) || !is_numeric($attendance[$hourKey])) {
            return;
        }

        $expectedHours = ((float) $attendance[$minuteKey]) / 60;
        $actualHours = (float) $attendance[$hourKey];
        if (abs($actualHours - $expectedHours) > 0.000000001) {
            $this->addError($errors, $path, "Nilai {$hourKey} tidak sesuai dengan {$minuteKey}.");
        }
    }

    /**
     * @param array<string,array<int,string>> $errors
     */
    // Memastikan tanggal wajib benar-benar terisi dan formatnya dapat dibaca.
    private function parseRequiredDate(mixed $value, string $path, array &$errors): ?Carbon
    {
        if ($value === null) {
            $this->addError($errors, $path, 'Tanggal wajib diisi.');
            return null;
        }

        return $this->parseOptionalDate($value, $path, $errors);
    }

    /**
     * @param array<string,array<int,string>> $errors
     */
    // Mengubah tanggal opsional menjadi Carbon jika terisi, atau melewati jika kosong.
    private function parseOptionalDate(mixed $value, string $path, array &$errors): ?Carbon
    {
        if ($value === null) {
            return null;
        }

        if (!is_scalar($value)) {
            $this->addError($errors, $path, 'Tanggal harus berupa teks tanggal.');
            return null;
        }

        if (trim((string) $value) === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->startOfDay();
        } catch (\Throwable) {
            $this->addError($errors, $path, 'Format tanggal tidak valid.');
            return null;
        }
    }

    // Mengecek apakah nilai dapat diperlakukan sebagai boolean true/false.
    private function isBooleanLike(mixed $value): bool
    {
        if (is_bool($value)) {
            return true;
        }

        if (is_int($value)) {
            return in_array($value, [0, 1], true);
        }

        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['0', '1', 'true', 'false'], true);
        }

        return false;
    }

    /**
     * @param array<string,array<int,string>> $errors
     */
    // Mengumpulkan pesan error validasi tanpa menggandakan pesan yang sama.
    private function addError(array &$errors, string $key, string $message): void
    {
        $errors[$key] ??= [];
        if (!in_array($message, $errors[$key], true)) {
            $errors[$key][] = $message;
        }
    }
}
