<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\PerformanceSummary;
use App\Models\Profile;
use App\Services\Performance\PerformanceSummaryBuilder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class PerformanceSummaryController extends Controller
{
    protected const MONTH_ORDER = [
        'Januari' => 1,
        'Februari' => 2,
        'Maret' => 3,
        'April' => 4,
        'Mei' => 5,
        'Juni' => 6,
        'Juli' => 7,
        'Agustus' => 8,
        'September' => 9,
        'Oktober' => 10,
        'November' => 11,
        'Desember' => 12,
    ];
    /**
     * Daftar ringkasan kinerja untuk direktur (tabel performance_summary + nama karyawan).
     */
    public function index(Request $request)
    {
        $query = PerformanceSummary::query()
            ->with(['employee:id_employee,name'])
            ->orderByDesc('created_at');

        if ($request->filled('id_employee')) {
            $query->where('id_employee', $request->string('id_employee'));
        }

        if ($request->filled('periode_month')) {
            $query->where('periode_month', $request->string('periode_month'));
        }

        if ($request->filled('periode_year')) {
            $query->where('periode_year', $request->string('periode_year'));
        }

        if ($request->filled('search')) {
            $term = '%'.$request->string('search').'%';
            $query->whereHas('employee', function ($q) use ($term) {
                $q->where('name', 'like', $term);
            });
        }

        $rows = $query->get()->map(fn (PerformanceSummary $row) => $this->serializeSummaryRow($row));

        return response()->json([
            'status' => 'success',
            'data' => $rows,
        ], 200);
    }

    /**
     * Ringkasan kinerja untuk karyawan yang login (hanya baris milik sendiri).
     */
    public function indexSelf(Request $request, PerformanceSummaryBuilder $builder)
    {
        $user = $request->user();
        $employee = $builder->ensureEmployeeForUser($user);

        if (! $employee) {
            return response()->json([
                'status' => 'success',
                'data' => [],
                'message' => 'Data karyawan belum terhubung ke akun Anda.',
            ], 200);
        }

        $filterYear = $request->filled('periode_year')
            ? (int) $request->string('periode_year')->toString()
            : (int) now()->format('Y');

        $existingCount = PerformanceSummary::query()
            ->where('id_employee', $employee->id_employee)
            ->when($request->filled('periode_year'), function ($q) use ($request) {
                $q->where('periode_year', $request->string('periode_year'));
            })
            ->count();

        if ($existingCount === 0) {
            $builder->syncPeriodsWithDataForEmployee($employee, $filterYear);
        }

        $query = PerformanceSummary::query()
            ->with(['employee:id_employee,name'])
            ->where('id_employee', $employee->id_employee)
            ->orderByDesc('created_at');

        if ($request->filled('periode_month')) {
            $query->where('periode_month', $request->string('periode_month'));
        }

        if ($request->filled('periode_year')) {
            $query->where('periode_year', $request->string('periode_year'));
        }

        $rows = $query->get()->map(fn (PerformanceSummary $row) => $this->serializeSummaryRow($row));

        return response()->json([
            'status' => 'success',
            'data' => $rows,
        ], 200);
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeSummaryRow(PerformanceSummary $row): array
    {
        $task = (float) $row->task_score;
        $att = (float) $row->attendance_score;
        $ot = (float) $row->overtime_score;

        $taskWeighted = round($task * 0.60, 2);
        $attWeighted = round($att * 0.25, 2);
        $otWeighted = round($ot * 0.15, 2);
        $final = round($taskWeighted + $attWeighted + $otWeighted, 2);

        return [
            'id_performance' => $row->id_performance,
            'id_employee' => $row->id_employee,
            'employee_name' => $row->employee?->name ?? '—',
            'periode_month' => $row->periode_month,
            'periode_year' => $row->periode_year,
            'task_score' => $taskWeighted,
            'attendance_score' => $attWeighted,
            'overtime_score' => $otWeighted,
            'final_score' => $final,
        ];
    }

    /**
     * Opsi karyawan untuk filter (semua baris di employees).
     */
    public function employeeOptions()
    {
        $employees = Employee::query()
            ->orderBy('name')
            ->get(['id_employee', 'name']);

        return response()->json([
            'status' => 'success',
            'data' => $employees,
        ], 200);
    }

    /**
     * Cetak PDF (dompdf) untuk direktur menggunakan view yang sudah ada.
     */
    public function directorPdfReport(Request $request)
    {
        $periodeMonth = $request->string('periode_month')->toString();
        $periodeYear = $request->filled('periode_year')
            ? $request->string('periode_year')->toString()
            : now()->format('Y');
        $idEmployee = $request->string('id_employee')->toString();
        $search = $request->string('search')->toString();

        $query = PerformanceSummary::query()
            ->with(['employee:id_employee,name'])
            ->orderByDesc('created_at');

        if ($idEmployee !== '') {
            $query->where('id_employee', $idEmployee);
        }
        if ($periodeMonth !== '') {
            $query->where('periode_month', $periodeMonth);
        }
        if ($periodeYear !== '') {
            $query->where('periode_year', $periodeYear);
        }
        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->whereHas('employee', function ($q) use ($term) {
                $q->where('name', 'like', $term);
            });
        }

        $summaries = $query->get()
            ->map(fn (PerformanceSummary $row) => $this->serializeSummaryRow($row))
            ->sortBy(function (array $r) {
                $name = mb_strtolower((string) ($r['employee_name'] ?? ''), 'UTF-8');
                $year = (int) ($r['periode_year'] ?? 0);
                $month = (int) (self::MONTH_ORDER[(string) ($r['periode_month'] ?? '')] ?? 99);
                return [$name, $year, $month];
            })
            ->values()
            ->all();

        $printedAt = now();

        // dompdf lebih stabil kalau CSS di-inline (hindari asset URL).
        $css = '';
        $cssPath = public_path('css/director/performance-report-pdf.css');
        if (is_file($cssPath)) {
            $css = file_get_contents($cssPath) ?: '';
        }

        $pdf = Pdf::loadView('direktur.performance-report-pdf', [
            'is_pdf' => true,
            'inline_css' => $css,
            'summaries' => $summaries,
            'periode_month' => $periodeMonth,
            'periode_year' => $periodeYear,
            'id_employee' => $idEmployee,
            'search' => $search,
            'printed_at' => $printedAt,
        ])->setPaper('a4', 'landscape');

        $suffix = $periodeYear !== '' ? '-'.$periodeYear : '';
        $filename = 'laporan-kinerja'.$suffix.'.pdf';

        return $pdf->stream($filename);
    }

    /**
     * Cetak PDF (dompdf) untuk karyawan yang login (hanya data sendiri).
     */
    public function employeePdfReport(Request $request, PerformanceSummaryBuilder $builder)
    {
        $user = $request->user();
        $employee = $builder->ensureEmployeeForUser($user);

        if (! $employee) {
            abort(404, 'Data karyawan belum terhubung ke akun Anda.');
        }

        $periodeMonth = $request->string('periode_month')->toString();

        $periodeYear = $request->filled('periode_year')
            ? $request->string('periode_year')->toString()
            : now()->format('Y');

        $summaryCount = PerformanceSummary::query()
            ->where('id_employee', $employee->id_employee)
            ->when($periodeMonth !== '', fn ($q) => $q->where('periode_month', $periodeMonth))
            ->when($periodeYear !== '', fn ($q) => $q->where('periode_year', $periodeYear))
            ->count();

        if ($summaryCount === 0) {
            $builder->syncPeriodsWithDataForEmployee($employee, (int) $periodeYear);
        }

        $profile = Profile::query()
            ->where('id_user', $user->id)
            ->first();

        $query = PerformanceSummary::query()
            ->with(['employee:id_employee,name'])
            ->where('id_employee', $employee->id_employee)
            ->orderByDesc('created_at');

        if ($periodeMonth !== '') {
            $query->where('periode_month', $periodeMonth);
        }
        if ($periodeYear !== '') {
            $query->where('periode_year', $periodeYear);
        }

        $summaries = $query->get()
            ->map(fn (PerformanceSummary $row) => $this->serializeSummaryRow($row))
            ->sortBy(function (array $r) {
                $year = (int) ($r['periode_year'] ?? 0);
                $month = (int) (self::MONTH_ORDER[(string) ($r['periode_month'] ?? '')] ?? 99);
                return [$year, $month];
            })
            ->values()
            ->all();

        $printedAt = now();

        $css = '';
        $cssPath = public_path('css/director/performance-report-pdf.css');
        if (is_file($cssPath)) {
            $css = file_get_contents($cssPath) ?: '';
        }

        $pdf = Pdf::loadView('karyawan.performance-report-pdf', [
            'is_pdf' => true,
            'inline_css' => $css,
            'summaries' => $summaries,
            'employee_name' => $employee->name,
            'employee_nip' => $profile?->nip,
            'employee_position' => $employee->type,
            'employee_division' => null,
            'periode_month' => $periodeMonth,
            'periode_year' => $periodeYear,
            'printed_at' => $printedAt,
        ])->setPaper('a4', 'portrait');

        $suffix = $periodeYear !== '' ? '-'.$periodeYear : '';
        $filename = 'laporan-kinerja-saya'.$suffix.'.pdf';

        return $pdf->stream($filename);
    }
}
