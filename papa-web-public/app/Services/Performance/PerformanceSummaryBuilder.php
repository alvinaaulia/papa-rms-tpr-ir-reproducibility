<?php

namespace App\Services\Performance;

use App\Models\Employee;
use App\Models\Overtime;
use App\Models\PerformanceSummary;
use App\Models\Presence;
use App\Models\Task;
use Carbon\Carbon;

class PerformanceSummaryBuilder
{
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

    public function __construct(
        private readonly TaskScoreCalculator $taskScoreCalculator,
    ) {}

    public function ensureEmployeeForUser(\App\Models\User $user): ?Employee
    {
        if (! $user->id) {
            return null;
        }

        return Employee::firstOrCreate(
            ['id_user' => $user->id],
            [
                'name' => $user->name ?: 'Karyawan',
                'type' => 'Staff',
            ]
        );
    }

    /**
     * Bangun ringkasan untuk periode yang punya data sumber (absensi, lembur, task).
     *
     * @return int jumlah periode yang diproses
     */
    public function syncPeriodsWithDataForEmployee(Employee $employee, ?int $year = null): int
    {
        $periods = $this->periodsWithDataForEmployee($employee, $year);
        $count = 0;

        foreach ($periods as [$month, $periodYear]) {
            $this->buildForEmployee($employee, $month, $periodYear);
            $count++;
        }

        return $count;
    }

    public function buildForEmployee(Employee $employee, int $month, int $year): PerformanceSummary
    {
        $periodStart = Carbon::createFromDate($year, $month, 1)->startOfDay();
        $periodEndExclusive = (clone $periodStart)->addMonth();

        $monthLabel = self::MONTHS_ID[$month] ?? (string) $month;
        $yearLabel = (string) $year;

        $taskScore = round($this->taskScoreCalculator->monthlyScoreForEmployee(
            $employee->id_employee,
            $periodStart,
            $periodEndExclusive
        ), 2);

        $attendanceScore = round($this->attendanceFinalScoreForEmployee(
            (string) $employee->id_user,
            $periodStart,
            $periodEndExclusive,
            $this->resolveWorkStartTime(),
            $this->resolveHolidayDates()
        ), 2);

        $overtimeScore = round($this->overtimeScoreForEmployee(
            (string) $employee->id_user,
            $periodStart,
            $periodEndExclusive,
            (int) config('performance.overtime_max_hours_per_day', 5),
            $this->resolveHolidayDates()
        ), 2);

        return PerformanceSummary::updateOrCreate(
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

    /**
     * @return array<int, array{0:int,1:int}>
     */
    public function periodsWithDataForEmployee(Employee $employee, ?int $year = null): array
    {
        $idUser = (string) $employee->id_user;
        $periods = [];

        $collect = function ($value) use (&$periods): void {
            if (empty($value)) {
                return;
            }
            $c = Carbon::parse($value);
            $periods[$c->year.'-'.$c->month] = [(int) $c->month, (int) $c->year];
        };

        Presence::query()->where('id_user', $idUser)->pluck('date')->each($collect);
        Overtime::query()->where('id_user', $idUser)->pluck('date')->each($collect);
        Task::query()
            ->where('id_employee', $employee->id_employee)
            ->whereNotNull('finished_at')
            ->pluck('finished_at')
            ->each($collect);

        $values = array_values($periods);

        if ($year !== null) {
            $values = array_values(array_filter(
                $values,
                fn (array $p) => (int) $p[1] === $year
            ));
        }

        return $values;
    }

    private function attendanceFinalScoreForEmployee(
        string $idUser,
        Carbon $periodStart,
        Carbon $periodEndExclusive,
        string $workStartHHMM,
        array $holidayDates
    ): float {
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
            if (! $presence || empty($presence->check_in)) {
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
                $totalPenalty += 5;
                continue;
            }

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

        return max(0.0, min(100.0, $score));
    }

    private function overtimeScoreForEmployee(
        string $idUser,
        Carbon $periodStart,
        Carbon $periodEndExclusive,
        int $maxHoursPerDay,
        array $holidayDates
    ): float {
        if ($idUser === '' || $maxHoursPerDay <= 0) {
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
        foreach ($minutesByDate as $minutes) {
            $totalActualMinutes += min($maxMinutesPerDay, max(0, (int) $minutes));
        }

        $score = round(($totalActualMinutes / $maxMonthlyMinutes) * 100, 6);

        return max(0.0, min(100.0, $score));
    }

    private function resolveWorkStartTime(): string
    {
        $cfg = (string) config('performance.work_start', '08:00');

        return $cfg !== '' ? $cfg : '08:00';
    }

    /**
     * @return string[]
     */
    private function resolveHolidayDates(): array
    {
        $cfg = config('performance.holidays', []);
        if (! is_array($cfg)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('trim', $cfg))));
    }

    /**
     * @return string[]
     */
    private function listWorkdays(Carbon $periodStart, Carbon $periodEndExclusive, array $holidayDates): array
    {
        $holidaySet = array_fill_keys($holidayDates, true);

        $d = $periodStart->copy()->startOfDay();
        $end = $periodEndExclusive->copy()->startOfDay();
        $out = [];

        while ($d->lessThan($end)) {
            $dateStr = $d->toDateString();
            if ($d->isWeekday() && ! isset($holidaySet[$dateStr])) {
                $out[] = $dateStr;
            }
            $d->addDay();
        }

        return $out;
    }
}
