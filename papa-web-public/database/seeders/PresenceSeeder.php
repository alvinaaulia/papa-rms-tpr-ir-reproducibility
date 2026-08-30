<?php

namespace Database\Seeders;

use App\Models\MasterSalary;
use App\Models\Presence;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class PresenceSeeder extends Seeder
{
    /**
     * Seed attendance data (absensi) for every employee.
     */
    public function run(): void
    {
        $masterSalaries = MasterSalary::query()
            ->where('status', 'active')
            ->orderByDesc('updated_at')
            ->get()
            ->unique('id_user')
            ->values();

        if ($masterSalaries->isEmpty()) {
            return;
        }

        foreach ($masterSalaries as $employeeIndex => $masterSalary) {
            $periodStart = $masterSalary->period_start
                ? Carbon::parse((string) $masterSalary->period_start)->startOfDay()
                : Carbon::today()->startOfMonth();
            $periodEnd = $masterSalary->period_end
                ? Carbon::parse((string) $masterSalary->period_end)->endOfDay()
                : Carbon::today()->endOfMonth();
            $employeeCategory = strtolower(trim((string) ($masterSalary->employee_category ?? 'karyawan_tetap')));
            $maxDays = $employeeCategory === 'freelancer' ? 10 : 12;
            $attendanceDates = $this->buildWorkingDatesInPeriod($periodStart, $periodEnd, $maxDays);

            foreach ($attendanceDates as $dateIndex => $date) {
                $checkInMinutes = (8 * 60) + ((($employeeIndex * 11) + ($dateIndex * 7)) % 41) - 10;
                $checkOutMinutes = (17 * 60) + ((($employeeIndex * 13) + ($dateIndex * 5)) % 76);
                if ($employeeCategory === 'freelancer') {
                    $checkOutMinutes -= 20;
                }

                if ($checkOutMinutes <= $checkInMinutes) {
                    $checkOutMinutes = $checkInMinutes + 510;
                }

                $notCheckedOut = (($employeeIndex + $dateIndex) % 17) === 0;

                Presence::updateOrCreate(
                    [
                        'id_user' => $masterSalary->id_user,
                        'date' => $date->toDateString(),
                    ],
                    [
                        'check_in' => $this->minutesToTime($checkInMinutes),
                        'check_out' => $notCheckedOut ? null : $this->minutesToTime($checkOutMinutes),
                        'work_time' => $notCheckedOut ? null : ($checkOutMinutes - $checkInMinutes),
                        'in_photo' => null,
                        'out_photo' => null,
                    ]
                );
            }
        }
    }

    /**
     * Build list of weekdays inside payroll period.
     *
     * @return array<int, Carbon>
     */
    private function buildWorkingDatesInPeriod(Carbon $periodStart, Carbon $periodEnd, int $maxDays): array
    {
        $dates = [];
        $cursor = $periodEnd->copy()->startOfDay();

        while ($cursor->gte($periodStart) && count($dates) < $maxDays) {
            if ($cursor->isWeekday()) {
                $dates[] = $cursor->copy();
            }

            $cursor->subDay();
        }

        return array_reverse($dates);
    }

    private function minutesToTime(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        return sprintf('%02d:%02d:00', $hours, $mins);
    }
}
