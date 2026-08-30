<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\Overtime;
use App\Models\PerformanceSummary;
use App\Models\Presence;
use App\Services\Performance\TaskScoreCalculator;
use Carbon\Carbon;
use Illuminate\Console\Command;

class BuildPerformanceSummary extends Command
{
    protected $signature = 'performance:build-summary
                            {--month= : Bulan (1-12). Default: bulan sebelumnya}
                            {--year= : Tahun (YYYY). Default: tahun bulan sebelumnya}
                            {--work-start= : Jam mulai kerja untuk hitung telat (HH:MM). Default: config(performance.work_start)}
                            {--holidays= : List tanggal libur nasional (YYYY-MM-DD) dipisah koma. Default: config(performance.holidays)}
                            {--overtime-max-hours-per-day=5 : Maksimal jam lembur per hari}
                            {--dry-run : Hitung saja tanpa menulis ke DB}';

    protected $description = 'Agregasi bulanan performance_summary berdasarkan finished_at task';

    private const MONTHS_ID = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    public function handle(TaskScoreCalculator $taskScoreCalculator): int
    {
        [$month, $year] = $this->resolveMonthYear();

        $periodStart = Carbon::createFromDate($year, $month, 1)->startOfDay();
        $periodEndExclusive = (clone $periodStart)->addMonth();

        $monthLabel = self::MONTHS_ID[$month] ?? (string) $month;
        $yearLabel = (string) $year;

        $this->info("Build performance summary for {$monthLabel} {$yearLabel}");

        $employees = Employee::query()->get(['id_employee', 'id_user']);
        $count = 0;

        foreach ($employees as $employee) {
            $taskScore = $taskScoreCalculator->monthlyScoreForEmployee(
                $employee->id_employee,
                $periodStart,
                $periodEndExclusive
            );

            $attendanceScore = $this->attendanceFinalScoreForEmployee(
                (string) $employee->id_user,
                $periodStart,
                $periodEndExclusive,
                $this->resolveWorkStartTime(),
                $this->resolveHolidayDates()
            );

            $overtimeScore = $this->overtimeScoreForEmployee(
                (string) $employee->id_user,
                $periodStart,
                $periodEndExclusive,
                (int) $this->option('overtime-max-hours-per-day'),
                $this->resolveHolidayDates()
            );

            // Simpan maksimal 2 angka di belakang koma.
            $taskScore = round($taskScore, 2);
            $attendanceScore = round($attendanceScore, 2);
            $overtimeScore = round($overtimeScore, 2);

            if (!$this->option('dry-run')) {
                PerformanceSummary::updateOrCreate(
                    [
                        'id_employee' => $employee->id_employee,
                        'periode_month' => $monthLabel,
                        'periode_year' => $yearLabel,
                    ],
                    [
                        'task_score' => $taskScore,
                        'attendance_score' => $attendanceScore,
                        'overtime_score' => $overtimeScore,
                    ]
                );
            }

            $count++;
        }

        $this->info("Done. Employees processed: {$count}".($this->option('dry-run') ? ' (dry-run)' : ''));

        return self::SUCCESS;
    }

    /**
     * @return array{0:int,1:int}
     */
    private function resolveMonthYear(): array
    {
        $monthOpt = $this->option('month');
        $yearOpt = $this->option('year');

        if ($monthOpt && $yearOpt) {
            return [(int) $monthOpt, (int) $yearOpt];
        }

        $d = now()->subMonthNoOverflow();

        return [(int) $d->month, (int) $d->year];
    }

    /**
     * Skor absensi akhir:
     * - Hari kerja: Senin-Jumat, kecuali libur nasional
     * - Hari hadir: check_in ada dan tidak lebih dari 60 menit telat
     * - Potongan:
     *   1–10 menit: -1
     *   11–30 menit: -2
     *   31–60 menit: -3
     *   >60 menit: -5 (dianggap Alpha)
     *   Alpha (tidak hadir): -5
     * - Skor absensi bulanan = (hadir / hari kerja) * 100
     * - Skor absensi akhir = skor absensi bulanan - total potongan
     */
    private function attendanceFinalScoreForEmployee(
        string $idUser,
        Carbon $periodStart,
        Carbon $periodEndExclusive,
        string $workStartHHMM,
        array $holidayDates
    ): float
    {
        if ($idUser === '') {
            return 0.0;
        }

        $workdays = $this->listWorkdays($periodStart, $periodEndExclusive, $holidayDates);
        $totalWorkdays = count($workdays);
        if ($totalWorkdays <= 0) {
            return 0.0;
        }

        $presenceByDate = Presence::query()
            ->where('id_user', $idUser)
            ->whereBetween('date', [$periodStart->toDateString(), $periodEndExclusive->copy()->subDay()->toDateString()])
            ->get(['date', 'check_in'])
            ->keyBy(fn ($p) => Carbon::parse($p->date)->toDateString());

        $presentDays = 0;
        $totalPenalty = 0;

        foreach ($workdays as $dateStr) {
            $presence = $presenceByDate->get($dateStr);
            if (!$presence || empty($presence->check_in)) {
                // Alpha
                $totalPenalty += 5;
                continue;
            }

            $workStart = Carbon::parse($dateStr.' '.$workStartHHMM.':00');
            $checkIn = Carbon::parse($dateStr.' '.Carbon::parse($presence->check_in)->format('H:i:s'));

            $lateMinutes = 0;
            if ($checkIn->greaterThan($workStart)) {
                $lateMinutes = $workStart->diffInMinutes($checkIn);
            }

            if ($lateMinutes > 60) {
                // dianggap Alpha
                $totalPenalty += 5;
                continue;
            }

            // counted as hadir (termasuk telat <= 60)
            $presentDays++;

            if ($lateMinutes >= 1 && $lateMinutes <= 10) {
                $totalPenalty += 1;
            } elseif ($lateMinutes >= 11 && $lateMinutes <= 30) {
                $totalPenalty += 2;
            } elseif ($lateMinutes >= 31 && $lateMinutes <= 60) {
                $totalPenalty += 3;
            }
        }

        $monthly = round(($presentDays / $totalWorkdays) * 100, 6);
        $score = round($monthly - $totalPenalty, 6);
        if ($score < 0) {
            $score = 0.0;
        }
        if ($score > 100) {
            $score = 100.0;
        }

        return $score;
    }

    /**
     * Nilai lembur (0-100):
     * - Maks 5 jam per hari (cap)
     * - Maks per bulan = jumlah hari kerja * 5 jam
     * - Nilai lembur = (total jam aktual / max jam bulanan) * 100
     */
    private function overtimeScoreForEmployee(
        string $idUser,
        Carbon $periodStart,
        Carbon $periodEndExclusive,
        int $maxHoursPerDay,
        array $holidayDates
    ): float
    {
        if ($idUser === '') {
            return 0.0;
        }

        if ($maxHoursPerDay <= 0) {
            return 0.0;
        }

        $workdays = $this->listWorkdays($periodStart, $periodEndExclusive, $holidayDates);
        $totalWorkdays = count($workdays);
        if ($totalWorkdays <= 0) {
            return 0.0;
        }

        $maxMinutesPerDay = $maxHoursPerDay * 60;
        $maxMonthlyMinutes = $totalWorkdays * $maxMinutesPerDay;
        if ($maxMonthlyMinutes <= 0) {
            return 0.0;
        }

        // total_overtime diasumsikan menit (sesuai migration integer total_overtime)
        $rows = Overtime::query()
            ->where('id_user', $idUser)
            ->where('status', 'approved')
            ->whereBetween('date', [$periodStart->toDateString(), $periodEndExclusive->copy()->subDay()->toDateString()])
            ->get(['date', 'total_overtime']);

        $minutesByDate = [];
        foreach ($rows as $r) {
            $d = Carbon::parse($r->date)->toDateString();
            $minutesByDate[$d] = ($minutesByDate[$d] ?? 0) + (int) $r->total_overtime;
        }

        $totalActualMinutes = 0;
        foreach ($minutesByDate as $d => $minutes) {
            $totalActualMinutes += min($maxMinutesPerDay, max(0, (int) $minutes));
        }

        $score = round(($totalActualMinutes / $maxMonthlyMinutes) * 100, 6);
        if ($score < 0) {
            $score = 0.0;
        }
        if ($score > 100) {
            $score = 100.0;
        }

        return $score;
    }

    private function resolveWorkStartTime(): string
    {
        $opt = (string) ($this->option('work-start') ?? '');
        $opt = trim($opt);
        if ($opt !== '') {
            return $opt;
        }

        $cfg = (string) config('performance.work_start', '08:00');

        return $cfg !== '' ? $cfg : '08:00';
    }

    /**
     * @return string[] tanggal YYYY-MM-DD
     */
    private function resolveHolidayDates(): array
    {
        $opt = (string) ($this->option('holidays') ?? '');
        $opt = trim($opt);
        if ($opt !== '') {
            $parts = array_filter(array_map('trim', explode(',', $opt)));

            return array_values(array_unique($parts));
        }

        $cfg = config('performance.holidays', []);
        if (!is_array($cfg)) {
            return [];
        }

        $cfg = array_filter(array_map('trim', $cfg));

        return array_values(array_unique($cfg));
    }

    /**
     * @return string[] daftar tanggal hari kerja YYYY-MM-DD (Senin-Jumat, minus libur nasional)
     */
    private function listWorkdays(Carbon $periodStart, Carbon $periodEndExclusive, array $holidayDates): array
    {
        $holidaySet = array_fill_keys($holidayDates, true);

        $d = $periodStart->copy()->startOfDay();
        $end = $periodEndExclusive->copy()->startOfDay();
        $out = [];

        while ($d->lessThan($end)) {
            $dateStr = $d->toDateString();
            if ($d->isWeekday() && !isset($holidaySet[$dateStr])) {
                $out[] = $dateStr;
            }
            $d->addDay();
        }

        return $out;
    }
}

