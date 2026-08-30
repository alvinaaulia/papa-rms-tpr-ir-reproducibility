<?php

namespace App\Console;

use App\Models\Rules\PayrollRateSetting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Build ringkasan kinerja untuk bulan sebelumnya (tanggal 1, jam 00:10)
        $schedule->command('performance:build-summary')->monthlyOn(1, '00:10');

        $schedule->command('tasks:notify-overdue')->dailyAt('08:00');

        $schedule->command('payroll:expire-configurations')
            ->dailyAt('00:05')
            ->timezone(PayrollRateSetting::businessTimezone())
            ->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
