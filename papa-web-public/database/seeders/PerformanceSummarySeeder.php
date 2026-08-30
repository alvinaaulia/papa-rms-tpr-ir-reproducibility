<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Overtime;
use App\Models\PerformanceSummary;
use App\Models\Presence;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class PerformanceSummarySeeder extends Seeder
{
    /**
     * Bangun ringkasan kinerja dari data nyata (absensi, lembur, task).
     *
     * Seeder ini TIDAK lagi membuat skor sendiri. Skor dihitung memakai
     * command `performance:build-summary` yang mengagregasi:
     * - Task    : dari tabel tasks (finished_at)
     * - Absensi : dari tabel presence (check_in / keterlambatan)
     * - Lembur  : dari tabel overtime (status approved)
     */
    public function run(): void
    {
        $this->ensureEmployeesForKaryawan();

        if (Employee::query()->doesntExist()) {
            $this->command->warn('Tidak ada data employees. Jalankan user/karyawan terlebih dahulu atau pastikan ada user dengan role karyawan.');

            return;
        }

        $periods = $this->periodsToBuild();

        if (empty($periods)) {
            $this->command->warn('Tidak ada data absensi/lembur/task. Performance summary tidak dibangun.');

            return;
        }

        foreach ($periods as [$month, $year]) {
            Artisan::call('performance:build-summary', [
                '--month' => $month,
                '--year' => $year,
            ]);
        }

        $this->command->info(
            'Performance summary dibangun dari data absensi, lembur, dan task: '
            .PerformanceSummary::query()->count().' baris ('.count($periods).' periode).'
        );
    }

    /**
     * Pastikan setiap user karyawan punya baris employees agar FK performance_summary valid
     * dan agar absensi/lembur (berbasis id_user) bisa dipetakan ke employee.
     */
    private function ensureEmployeesForKaryawan(): void
    {
        $karyawan = User::query()->where('role', 'karyawan')->get();
        foreach ($karyawan as $user) {
            Employee::firstOrCreate(
                ['id_user' => $user->id],
                [
                    'name' => $user->name,
                    'type' => 'Staff',
                ]
            );
        }
    }

    /**
     * Kumpulkan seluruh periode (bulan, tahun) yang memiliki data sumber,
     * sehingga ringkasan hanya dibangun untuk periode yang benar-benar punya data.
     *
     * @return array<int, array{0:int,1:int}>
     */
    private function periodsToBuild(): array
    {
        $periods = [];

        $collect = function ($value) use (&$periods): void {
            if (empty($value)) {
                return;
            }
            $c = Carbon::parse($value);
            $periods[$c->year.'-'.$c->month] = [(int) $c->month, (int) $c->year];
        };

        Presence::query()->pluck('date')->each($collect);
        Overtime::query()->pluck('date')->each($collect);
        Task::query()->whereNotNull('finished_at')->pluck('finished_at')->each($collect);

        return array_values($periods);
    }
}
