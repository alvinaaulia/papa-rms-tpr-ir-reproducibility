<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PresencePdfController;
use App\Models\Presence;
use App\Models\Profile;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PresenceRecapController extends Controller
{
    protected const MONTH_NAMES = [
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
    /**
     * Direktur: rekap absensi semua karyawan.
     * Mendapat data semua karyawan (karyawan + pm) dalam periode tertentu.
     */
    public function getRecapDirector(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated'], 401);
        }

        $role = strtolower((string) ($user->role ?? ''));
        if (! in_array($role, ['direktur', 'director'], true)) {
            return response()->json(['status' => 'error', 'message' => 'Role tidak diizinkan'], 403);
        }

        return $this->getRecapAllEmployees($request);
    }

    /**
     * HRD: rekap absensi semua karyawan.
     * Mendapat data semua karyawan (karyawan + pm) dalam periode tertentu.
     */
    public function getRecapHRD(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated'], 401);
        }

        if (strtolower((string) ($user->role ?? '')) !== 'hrd') {
            return response()->json(['status' => 'error', 'message' => 'Role tidak diizinkan'], 403);
        }

        return $this->getRecapAllEmployees($request);
    }

    /**
     * Daftar karyawan untuk filter rekap (Direktur & HRD).
     */
    public function getEmployeeOptions(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated'], 401);
        }

        $role = strtolower((string) ($user->role ?? ''));
        if (! in_array($role, ['direktur', 'director', 'hrd'], true)) {
            return response()->json(['status' => 'error', 'message' => 'Role tidak diizinkan'], 403);
        }

        $employees = User::query()
            ->whereIn('role', ['karyawan', 'pm', 'project manager'])
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar karyawan berhasil diambil',
            'data' => $employees,
        ], 200);
    }

    /**
     * Cetak PDF rekap absensi (DomPDF) — Direktur.
     */
    public function pdfReportDirector(Request $request): Response
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated');
        }

        $role = strtolower((string) ($user->role ?? ''));
        if (! in_array($role, ['direktur', 'director'], true)) {
            abort(403, 'Role tidak diizinkan');
        }

        return $this->generatePdfReport($request, 'director');
    }

    /**
     * Cetak PDF rekap absensi (DomPDF) — Karyawan (data sendiri).
     */
    public function pdfReportEmployee(Request $request, PresencePdfController $pdfController): Response
    {
        return $pdfController->employee($request);
    }

    /**
     * Cetak PDF rekap absensi (DomPDF) — HRD.
     */
    public function pdfReportHRD(Request $request): Response
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated');
        }

        if (strtolower((string) ($user->role ?? '')) !== 'hrd') {
            abort(403, 'Role tidak diizinkan');
        }

        return $this->generatePdfReport($request, 'hrd');
    }

    /**
     * Karyawan & PM: rekap absensi sendiri.
     * Mendapat data absensi user yang login dalam periode tertentu.
     */
    public function getRecapEmployee(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated'], 401);
        }

        $role = strtolower((string) ($user->role ?? ''));
        $allowedRoles = ['karyawan', 'pm', 'project manager'];
        if (! in_array($role, $allowedRoles, true)) {
            return response()->json(['status' => 'error', 'message' => 'Role tidak diizinkan'], 403);
        }

        try {
            [$startDate, $endDate] = $this->parseDateRange($request);

            $presences = Presence::where('id_user', $user->id)
                ->whereBetween('date', [$startDate, $endDate])
                ->orderBy('date', 'asc')
                ->get();

            $records = $presences->map(function ($presence) {
                return $this->formatPresenceRecord($presence);
            });

            $summary = $this->buildSummary($presences);

            return response()->json([
                'status' => 'success',
                'message' => 'Rekap absensi berhasil diambil',
                'data' => [
                    'period' => [
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                    ],
                    'employee' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email ?? null,
                    ],
                    'records' => $records,
                    'summary' => $summary,
                    'printable' => true,
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengambil rekap absensi',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Logika bersama: rekap semua karyawan (untuk Direktur & HRD).
     */
    private function getRecapAllEmployees(Request $request): JsonResponse
    {
        try {
            [$startDate, $endDate] = $this->parseDateRange($request);
            $employees = $this->buildEmployeeRecapBlocks($request, $startDate, $endDate);

            return response()->json([
                'status' => 'success',
                'message' => 'Rekap absensi semua karyawan berhasil diambil',
                'data' => [
                    'period' => [
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                    ],
                    'employees' => $employees,
                    'printable' => true,
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengambil rekap absensi',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function generatePdfReport(Request $request, string $context): Response
    {
        [$startDate, $endDate] = $this->parseDateRange($request);
        $bulan = (int) $request->get('bulan', now()->month);
        $tahun = (int) $request->get('tahun', now()->year);
        $employees = $this->buildEmployeeRecapBlocks($request, $startDate, $endDate, true);

        $cssPath = match ($context) {
            'hrd' => public_path('css/hrd/pdf-presence.css'),
            'employee' => public_path('css/pdf-presence.css'),
            default => public_path('css/director/pdf-presence.css'),
        };

        $css = is_file($cssPath) ? (file_get_contents($cssPath) ?: '') : '';

        $bulanName = self::MONTH_NAMES[$bulan] ?? (string) $bulan;

        $pdf = Pdf::loadView('shared.presence-recap-pdf', [
            'is_pdf' => true,
            'inline_css' => $css,
            'employees' => $employees,
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'bulan' => $bulanName,
            'tahun' => $tahun,
            'printed_at' => now(),
        ])->setPaper('a4', 'portrait');

        $filename = 'rekap-absensi-'.strtolower($bulanName).'-'.$tahun.'.pdf';

        return $pdf->stream($filename);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildEmployeeRecapBlocks(Request $request, string $startDate, string $endDate, bool $includeProfile = false): array
    {
        $idUser = $request->string('id_user')->toString();

        $presences = Presence::with([
            'user' => function ($q) {
                $q->select('id', 'name', 'email', 'role');
            },
        ])
            ->whereHas('user', function ($q) {
                $q->whereIn('role', ['karyawan', 'pm', 'project manager']);
            })
            ->when($idUser !== '', fn ($q) => $q->where('id_user', $idUser))
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date', 'asc')
            ->orderBy('id_user')
            ->get();

        $groupedByEmployee = $presences->groupBy('id_user');
        $profiles = collect();

        if ($includeProfile && $groupedByEmployee->isNotEmpty()) {
            $profiles = Profile::query()
                ->whereIn('id_user', $groupedByEmployee->keys()->all())
                ->get(['id_user', 'nip', 'nik', 'type_of_employment'])
                ->keyBy('id_user');
        }

        $employees = [];
        foreach ($groupedByEmployee as $userId => $userPresences) {
            $u = $userPresences->first()->user;
            $records = $userPresences->map(fn ($p) => $this->formatPresenceRecord($p))->values();
            $summary = $this->buildSummary($userPresences);
            $profile = $profiles->get($userId);

            $employeeData = [
                'id' => $u->id ?? $userId,
                'name' => $u->name ?? '-',
                'email' => $u->email ?? null,
            ];

            if ($includeProfile) {
                $employeeData['nip'] = $profile?->nip ?: ($profile?->nik ?: '-');
                $employeeData['position'] = $profile?->type_of_employment ?: ($u->role ?? '-');
            }

            $employees[] = [
                'employee' => $employeeData,
                'records' => $records,
                'summary' => $summary,
            ];
        }

        return $employees;
    }

    private function parseDateRange(Request $request): array
    {
        if ($request->has('start_date') && $request->has('end_date')) {
            $start = Carbon::parse($request->start_date)->format('Y-m-d');
            $end = Carbon::parse($request->end_date)->format('Y-m-d');
            return [$start, $end];
        }

        $bulan = $request->get('bulan'); // 1-12
        $tahun = $request->get('tahun', now()->year);

        if ($bulan !== null && $bulan !== '') {
            $start = Carbon::createFromDate((int) $tahun, (int) $bulan, 1)->format('Y-m-d');
            $end = Carbon::createFromDate((int) $tahun, (int) $bulan, 1)->endOfMonth()->format('Y-m-d');
            return [$start, $end];
        }

        $start = now()->startOfMonth()->format('Y-m-d');
        $end = now()->endOfMonth()->format('Y-m-d');

        return [$start, $end];
    }

    public function formatPresenceRecord(Presence $presence): array
    {
        $user = $presence->relationLoaded('user') ? $presence->user : null;
        $date = $presence->date instanceof \Carbon\Carbon
            ? $presence->date
            : Carbon::parse($presence->date);

        $checkIn = $presence->check_in;
        $checkOut = $presence->check_out;
        $totalHours = $this->calculateTotalHours($checkIn, $checkOut, $presence->work_time ?? null);
        $status = $this->getAttendanceStatus($checkIn, $checkOut);

        $hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $dayName = $hari[$date->dayOfWeek] ?? '-';

        $record = [
            'attendance_id' => $presence->id_presence,
            'date' => $date->format('Y-m-d'),
            'day_name' => $dayName,
            'check_in' => $checkIn ? Carbon::parse($checkIn)->format('H:i') : null,
            'check_out' => $checkOut ? Carbon::parse($checkOut)->format('H:i') : null,
            'total_hours' => $totalHours,
            'status' => $status,
        ];

        if ($user) {
            $record['employee_name'] = $user->name;
        }

        return $record;
    }

    public function buildSummary($presences): array
    {
        $totalDays = $presences->count();
        $present = $presences->filter(fn ($p) => $p->check_in !== null)->count();
        $complete = $presences->filter(fn ($p) => $p->check_in !== null && $p->check_out !== null)->count();
        $totalMinutes = $presences->sum(fn ($p) => $p->work_time ?? 0);

        return [
            'total_days_recorded' => $totalDays,
            'days_present' => $present,
            'days_complete' => $complete,
            'total_hours_minutes' => $this->formatMinutesToHours($totalMinutes),
        ];
    }

    private function calculateTotalHours($checkIn, $checkOut, ?int $workTime): string
    {
        if (! $checkIn || ! $checkOut) {
            return '-';
        }
        if ($workTime !== null && $workTime > 0) {
            $h = (int) floor($workTime / 60);
            $m = $workTime % 60;
            return sprintf('%d jam %02d menit', $h, $m);
        }
        $ci = Carbon::parse($checkIn);
        $co = Carbon::parse($checkOut);
        $total = $ci->diffInMinutes($co);
        $h = (int) floor($total / 60);
        $m = $total % 60;
        return sprintf('%d jam %02d menit', $h, $m);
    }

    private function getAttendanceStatus($checkIn, $checkOut): string
    {
        if (! $checkIn) {
            return 'Tidak Hadir';
        }
        if (! $checkOut) {
            return 'Hadir (Belum Check Out)';
        }
        return 'Hadir';
    }

    private function formatMinutesToHours(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0 jam 0 menit';
        }
        $h = (int) floor($minutes / 60);
        $m = $minutes % 60;
        return sprintf('%d jam %02d menit', $h, $m);
    }
}
