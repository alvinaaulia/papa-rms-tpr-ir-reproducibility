<?php

namespace App\Services;

use App\Models\WorkScheduleSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class WorkScheduleService
{
    public const DAYS = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    /**
     * @return array{
     *     day_of_week:int|null,
     *     day_name:string|null,
     *     is_working_day:bool,
     *     work_start:string,
     *     work_end:string,
     *     work_start_minutes:int,
     *     work_end_minutes:int,
     *     work_duration_minutes:int,
     *     effective_date:string|null,
     *     source:string,
     *     setting:?WorkScheduleSetting
     * }
     */
    // Mengambil jadwal kerja untuk hari ini atau tanggal efektif yang diberikan.
    public function current(?Carbon $effectiveAt = null): array
    {
        return $this->forDate($effectiveAt ?? Carbon::today());
    }

    /**
     * @return array{
     *     day_of_week:int|null,
     *     day_name:string|null,
     *     is_working_day:bool,
     *     work_start:string,
     *     work_end:string,
     *     work_start_minutes:int,
     *     work_end_minutes:int,
     *     work_duration_minutes:int,
     *     source:string,
     *     setting:?WorkScheduleSetting
     * }|null
     */
    // Mengambil jadwal kerja tanpa melempar error jika belum ada konfigurasi.
    public function currentOrNull(?Carbon $effectiveAt = null): ?array
    {
        return $this->forDateOrNull($effectiveAt ?? Carbon::today());
    }

    /**
     * @return array{
     *     day_of_week:int|null,
     *     day_name:string|null,
     *     is_working_day:bool,
     *     work_start:string,
     *     work_end:string,
     *     work_start_minutes:int,
     *     work_end_minutes:int,
     *     work_duration_minutes:int,
     *     source:string,
     *     setting:?WorkScheduleSetting
     * }
     */
    // Mengambil jadwal kerja tanggal tertentu dan wajib mengembalikan jadwal yang valid.
    public function forDate(Carbon $date): array
    {
        $schedule = $this->forDateOrNull($date);
        if ($schedule !== null) {
            return $schedule;
        }

        throw ValidationException::withMessages([
            'work_schedule' => [
                'Jam masuk dan jam pulang belum dikonfigurasi. Atur dahulu di halaman Pengaturan Jam Kerja.',
            ],
        ]);
    }

    /**
     * @return array{
     *     day_of_week:int|null,
     *     day_name:string|null,
     *     is_working_day:bool,
     *     work_start:string,
     *     work_end:string,
     *     work_start_minutes:int,
     *     work_end_minutes:int,
     *     work_duration_minutes:int,
     *     source:string,
     *     setting:?WorkScheduleSetting
     * }|null
     */
    // Mengambil jadwal kerja per tanggal; prioritasnya setting harian database lalu fallback config.
    public function forDateOrNull(Carbon $date): ?array
    {
        $dayOfWeek = (int) $date->dayOfWeekIso;
        $setting = $this->latestActiveSetting($date, $dayOfWeek);
        if ($setting) {
            return $this->scheduleFromTimes(
                (string) $setting->work_start,
                (string) $setting->work_end,
                'database',
                $setting,
                $dayOfWeek,
                (bool) ($setting->is_working_day ?? true)
            );
        }

        return $this->scheduleFromConfig($dayOfWeek);
    }

    /**
     * @return array<int,array{
     *     day_of_week:int|null,
     *     day_name:string|null,
     *     is_working_day:bool,
     *     work_start:string,
     *     work_end:string,
     *     work_start_minutes:int,
     *     work_end_minutes:int,
     *     work_duration_minutes:int,
     *     source:string,
     *     setting:?WorkScheduleSetting
     * }|null>
     */
    // menyusun jadwal satu minggu dengan memperhitungkan setting aktif tiap hari.
    public function weeklySchedule(?Carbon $effectiveAt = null): array
    {
        $baseDate = ($effectiveAt ?? Carbon::today())->copy()->startOfWeek(Carbon::MONDAY);
        $schedule = [];

        foreach (self::DAYS as $dayOfWeek => $dayName) {
            $date = $baseDate->copy()->addDays($dayOfWeek - 1);
            $schedule[$dayOfWeek] = $this->forDateOrNull($date);
        }

        return $schedule;
    }

    /**
     * @return array<int,array{
     *     day_of_week:int|null,
     *     day_name:string|null,
     *     is_working_day:bool,
     *     work_start:string,
     *     work_end:string,
     *     work_start_minutes:int,
     *     work_end_minutes:int,
     *     work_duration_minutes:int,
     *     source:string,
     *     setting:?WorkScheduleSetting
     * }|null>
     */
    // mengambil hanya jadwal mingguan yang benar-benar tersimpan di database.
    public function storedWeeklySchedule(?Carbon $effectiveAt = null): array
    {
        $effectiveAt ??= Carbon::today();
        $schedule = [];

        foreach (self::DAYS as $dayOfWeek => $dayName) {
            $schedule[$dayOfWeek] = $this->storedScheduleForDay($dayOfWeek, $effectiveAt);
        }

        return $schedule;
    }

    /**
     * @return array{
     *     day_of_week:int|null,
     *     day_name:string|null,
     *     is_working_day:bool,
     *     work_start:string,
     *     work_end:string,
     *     work_start_minutes:int,
     *     work_end_minutes:int,
     *     work_duration_minutes:int,
     *     source:string,
     *     setting:?WorkScheduleSetting
     * }|null
     */
    // mengambil setting tersimpan untuk satu hari, misalnya Senin saja atau Jumat saja.
    public function storedScheduleForDay(int $dayOfWeek, ?Carbon $effectiveAt = null): ?array
    {
        $setting = $this->latestSpecificActiveSetting($effectiveAt ?? Carbon::today(), $dayOfWeek);
        if (!$setting) {
            return null;
        }

        return $this->scheduleFromTimes(
            (string) $setting->work_start,
            (string) $setting->work_end,
            'database',
            $setting,
            $dayOfWeek,
            (bool) ($setting->is_working_day ?? true)
        );
    }

    // mengambil setting jam kerja terbaru untuk ditampilkan sebagai informasi umum.
    public function latestSetting(): ?WorkScheduleSetting
    {
        if (!Schema::hasTable((new WorkScheduleSetting())->getTable())) {
            return null;
        }

        return WorkScheduleSetting::query()
            ->orderByDesc('is_active')
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->first();
    }

    // mencari setting aktif paling relevan berdasarkan tanggal berlaku dan hari kerja.
    private function latestActiveSetting(?Carbon $effectiveAt = null, ?int $dayOfWeek = null): ?WorkScheduleSetting
    {
        if (!Schema::hasTable((new WorkScheduleSetting())->getTable())) {
            return null;
        }

        $effectiveAt ??= Carbon::today();
        $query = fn () => WorkScheduleSetting::query()
            ->where('is_active', true)
            ->where(function ($query) use ($effectiveAt) {
                $query->whereNull('effective_date')
                    ->orWhereDate('effective_date', '<=', $effectiveAt->toDateString());
            })
            ->orderByRaw('effective_date IS NULL ASC')
            ->orderByDesc('effective_date')
            ->orderByDesc('id');

        if ($dayOfWeek !== null && Schema::hasColumn((new WorkScheduleSetting())->getTable(), 'day_of_week')) {
            $specific = $this->latestSpecificActiveSetting($effectiveAt, $dayOfWeek);

            if ($specific) {
                return $specific;
            }

            $initialSpecific = $this->earliestSpecificActiveSetting($dayOfWeek);
            if ($initialSpecific) {
                return $initialSpecific;
            }
        }

        $general = $query()
            ->when(
                Schema::hasColumn((new WorkScheduleSetting())->getTable(), 'day_of_week'),
                fn ($query) => $query->whereNull('day_of_week')
            )
            ->first();

        if ($general) {
            return $general;
        }

        return $this->earliestGeneralActiveSetting();
    }

    // mencari setting aktif khusus untuk hari tertentu agar jam kerja bisa berbeda per hari.
    private function latestSpecificActiveSetting(Carbon $effectiveAt, int $dayOfWeek): ?WorkScheduleSetting
    {
        if (!Schema::hasTable((new WorkScheduleSetting())->getTable())
            || !Schema::hasColumn((new WorkScheduleSetting())->getTable(), 'day_of_week')) {
            return null;
        }

        return WorkScheduleSetting::query()
            ->where('is_active', true)
            ->where('day_of_week', $dayOfWeek)
            ->where(function ($query) use ($effectiveAt) {
                $query->whereNull('effective_date')
                    ->orWhereDate('effective_date', '<=', $effectiveAt->toDateString());
            })
            ->orderByRaw('effective_date IS NULL ASC')
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->first();
    }

    // mengambil jadwal aktif paling awal sebagai baseline ketika sistem baru pertama kali dikonfigurasi.
    private function earliestSpecificActiveSetting(int $dayOfWeek): ?WorkScheduleSetting
    {
        if (!Schema::hasTable((new WorkScheduleSetting())->getTable())
            || !Schema::hasColumn((new WorkScheduleSetting())->getTable(), 'day_of_week')) {
            return null;
        }

        return WorkScheduleSetting::query()
            ->where('is_active', true)
            ->where('day_of_week', $dayOfWeek)
            ->orderByRaw('effective_date IS NULL DESC')
            ->orderBy('effective_date')
            ->orderBy('id')
            ->first();
    }

    // mengambil jadwal umum aktif paling awal sebagai fallback awal bila tidak ada jadwal khusus hari.
    private function earliestGeneralActiveSetting(): ?WorkScheduleSetting
    {
        if (!Schema::hasTable((new WorkScheduleSetting())->getTable())) {
            return null;
        }

        return WorkScheduleSetting::query()
            ->where('is_active', true)
            ->when(
                Schema::hasColumn((new WorkScheduleSetting())->getTable(), 'day_of_week'),
                fn ($query) => $query->whereNull('day_of_week')
            )
            ->orderByRaw('effective_date IS NULL DESC')
            ->orderBy('effective_date')
            ->orderBy('id')
            ->first();
    }

    /**
     * @return array{
     *     day_of_week:int|null,
     *     day_name:string|null,
     *     is_working_day:bool,
     *     work_start:string,
     *     work_end:string,
     *     work_start_minutes:int,
     *     work_end_minutes:int,
     *     work_duration_minutes:int,
     *     source:string,
     *     setting:null
     * }|null
     */
    // fallback jadwal dari config lama jika belum ada pengaturan jam kerja di database.
    private function scheduleFromConfig(?int $dayOfWeek = null): ?array
    {
        $workStart = trim((string) config('payroll.work_start', ''));
        $workEnd = trim((string) config('payroll.work_end', ''));

        if ($workStart === '' || $workEnd === '') {
            return null;
        }

        return $this->scheduleFromTimes($workStart, $workEnd, 'config', null, $dayOfWeek);
    }

    /**
     * @return array{
     *     day_of_week:int|null,
     *     day_name:string|null,
     *     is_working_day:bool,
     *     work_start:string,
     *     work_end:string,
     *     work_start_minutes:int,
     *     work_end_minutes:int,
     *     work_duration_minutes:int,
     *     source:string,
     *     setting:?WorkScheduleSetting
     * }
     */
    // mengubah jam masuk/pulang menjadi struktur jadwal termasuk durasi dan status hari libur.
    private function scheduleFromTimes(
        string $workStart,
        string $workEnd,
        string $source,
        ?WorkScheduleSetting $setting,
        ?int $dayOfWeek = null,
        bool $isWorkingDay = true
    ): array {
        $start = $this->normalizeTime($workStart);
        $end = $this->normalizeTime($workEnd);

        if ($start === null || $end === null) {
            throw ValidationException::withMessages([
                'work_schedule' => [
                    'Format jam kerja tidak valid. Gunakan format HH:MM.',
                ],
            ]);
        }

        $startMinutes = $this->timeToMinutes($start); //diambil dari database
        $endMinutes = $this->timeToMinutes($end);
        $duration = $endMinutes - $startMinutes;

        // untuk handle check out tengah malam/shift malam/lembur
        if ($duration <= 0) {
            $duration += 24 * 60;
        }
        if (!$isWorkingDay) {
            $duration = 0;
        }

        return [
            'day_of_week' => $dayOfWeek,
            'day_name' => $dayOfWeek ? (self::DAYS[$dayOfWeek] ?? null) : null,
            'is_working_day' => $isWorkingDay,
            'work_start' => $start,
            'work_end' => $end,
            'work_start_minutes' => $startMinutes,
            'work_end_minutes' => $endMinutes,
            'work_duration_minutes' => $duration,
            'effective_date' => $setting?->effective_date?->toDateString(),
            'source' => $source,
            'setting' => $setting,
        ];
    }

    // menormalisasi input jam ke format HH:MM dan menolak format jam yang tidak valid.
    public function normalizeTime(string $time): ?string
    {
        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', trim($time), $matches) !== 1) {
            return null;
        }

        $hours = (int) $matches[1];
        $minutes = (int) $matches[2];
        if ($hours < 0 || $hours > 23 || $minutes < 0 || $minutes > 59) {
            return null;
        }

        return sprintf('%02d:%02d', $hours, $minutes);
    }

    // mengubah jam HH:MM menjadi total menit agar mudah dibandingkan saat hitung terlambat.
    public function timeToMinutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $this->normalizeTime($time) ?? '00:00'));

        return ($hours * 60) + $minutes;
    }
}
