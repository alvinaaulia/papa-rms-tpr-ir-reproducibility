<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Models\WorkScheduleSetting;
use App\Services\AuditLogger;
use App\Services\WorkScheduleService;
use App\Models\Rules\PayrollRateSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class WorkScheduleSettingController extends Controller
{
    public function __construct(
        private readonly WorkScheduleService $workScheduleService
    ) {
    }

    // Menampilkan halaman pengaturan jam kerja harian untuk HRD.
    public function edit()
    {
        $weeklySchedule = $this->workScheduleService->storedWeeklySchedule();

        return view('hrd.payroll.work-schedule-settings', [
            'type_menu' => 'work-schedule-settings',
            'days' => WorkScheduleService::DAYS,
            'weeklySchedule' => $weeklySchedule,
            'defaultWorkStart' => '08:00',
            'defaultWorkEnd' => '17:00',
        ]);
    }

    // Menyimpan pengaturan jam masuk, jam pulang, dan status masuk/libur untuk hari tertentu.
    public function update(Request $request)
    {
        $data = $request->validate([
            'day_of_week' => ['required', 'integer', 'between:1,7'],
            'is_working_day' => ['required', 'boolean'],
            'work_start' => ['required', 'date_format:H:i'],
            'work_end' => ['required', 'date_format:H:i'],
            'effective_date' => ['nullable', 'date'],
        ], [
            'day_of_week.required' => 'Hari wajib diisi.',
            'day_of_week.between' => 'Hari tidak valid.',
            'is_working_day.required' => 'Status hari wajib dipilih.',
            'is_working_day.boolean' => 'Status hari tidak valid.',
            'work_start.required' => 'Jam masuk wajib diisi.',
            'work_start.date_format' => 'Format jam masuk harus HH:MM.',
            'work_end.required' => 'Jam pulang wajib diisi.',
            'work_end.date_format' => 'Format jam pulang harus HH:MM.',
            'effective_date.date' => 'Tanggal berlaku tidak valid.',
        ]);

        // Jika hari tersebut masuk kerja, jam masuk dan jam pulang tidak boleh sama.
        if ((bool) $data['is_working_day'] && $data['work_start'] === $data['work_end']) {
            throw ValidationException::withMessages([
                'work_end' => ['Jam pulang tidak boleh sama dengan jam masuk.'],
            ]);
        }

        return DB::transaction(function () use ($request, $data) {
            // Simpan sebagai record baru agar perubahan jam kerja tetap punya riwayat.
            $dayOfWeek = (int) $data['day_of_week'];
            $before = $this->workScheduleService->storedScheduleForDay($dayOfWeek);
            $before = $before ? Arr::except($before, ['setting']) : null;

            $setting = WorkScheduleSetting::create([
                'day_of_week' => $dayOfWeek,
                'is_working_day' => (bool) $data['is_working_day'],
                'work_start' => $data['work_start'],
                'work_end' => $data['work_end'],
                'effective_date' => $data['effective_date'] ?? PayrollRateSetting::businessNow()->toDateString(),
                'is_active' => true,
                'created_by' => $request->user()?->id,
                'updated_by' => $request->user()?->id,
            ]);

            AuditLogger::log(
                $request,
                'WORK_SCHEDULE_SETTING_UPDATE',
                null,
                $before,
                $setting->toArray(),
                'Updated daily work schedule setting'
            );

            return redirect()
                ->route('hrd.work-schedule-settings.edit')
                ->with('success', 'Pengaturan jam kerja berhasil disimpan.');
        });
    }
}
