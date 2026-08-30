<?php

namespace Database\Seeders;

use App\Models\WorkScheduleSetting;
use Illuminate\Database\Seeder;

class WorkScheduleSettingSeeder extends Seeder
{
    public function run(): void
    {
        foreach (range(1, 7) as $dayOfWeek) {
            WorkScheduleSetting::query()->firstOrCreate(
                [
                    'day_of_week' => $dayOfWeek,
                    'effective_date' => null,
                ],
                [
                    'is_working_day' => $dayOfWeek <= 5,
                    'work_start' => '08:00',
                    'work_end' => '17:00',
                    'is_active' => true,
                ]
            );
        }
    }
}
