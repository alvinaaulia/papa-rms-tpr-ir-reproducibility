<?php

namespace App\Http\Controllers\Api\DataMaster;

use App\Http\Controllers\Controller;
use App\Models\SalaryGrade;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class SalaryGradeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $query = SalaryGrade::query();
            $hasEmploymentCategory = Schema::hasColumn('salary_grades', 'employment_category');
            $usageCountByCode = $this->getGradeUsageCountByCode();

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            if ($hasEmploymentCategory && $request->filled('employment_category')) {
                $query->where('employment_category', $request->employment_category);
            }

            if ($hasEmploymentCategory) {
                $query->orderBy('employment_category');
            }

            $grades = $query->orderBy('min_score')->get();

            $grades->transform(function ($grade) use ($hasEmploymentCategory, $usageCountByCode) {
                if (!$hasEmploymentCategory) {
                    $grade->employment_category = 'karyawan_tetap';
                }

                $gradeCode = strtoupper(trim((string) $grade->grade_code));
                $usageCount = $usageCountByCode[$gradeCode] ?? 0;
                $isUsed = $usageCount > 0;

                $grade->is_used_in_master_salary = $isUsed;
                $grade->master_salary_usage_count = $usageCount;
                $grade->can_edit = ! $isUsed;
                $grade->can_delete = ! $isUsed;
                $grade->can_deactivate = $isUsed && $grade->status === 'active';

                return $grade;
            });

            return response()->json([
                'success' => true,
                'data' => $grades,
                'message' => 'Data tier/grade gaji berhasil diambil',
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error fetching salary grades: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data tier/grade gaji',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        $hasEmploymentCategory = Schema::hasColumn('salary_grades', 'employment_category');

        $rules = [
            'grade_code' => 'required|string|max:30|unique:salary_grades,grade_code',
            'grade_name' => 'required|string|max:100',
            'min_score' => 'required|integer|min:0|max:100',
            'max_score' => 'required|integer|min:0|max:100|gte:min_score',
            'base_salary' => 'required|numeric|between:0,999999999999.99',
            'status' => 'required|in:active,inactive',
            'description' => 'nullable|string|max:1000',
        ];

        if ($hasEmploymentCategory) {
            $rules['employment_category'] = 'required|in:karyawan_tetap,freelancer';
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        if (
            $request->status === 'active' &&
            $this->hasOverlappingRange(
                (int) $request->min_score,
                (int) $request->max_score,
                $hasEmploymentCategory ? (string) $request->employment_category : null
            )
        ) {
            return response()->json([
                'success' => false,
                'message' => $hasEmploymentCategory
                    ? 'Rentang skor bertabrakan dengan tier/grade aktif lainnya pada kategori yang sama'
                    : 'Rentang skor bertabrakan dengan tier/grade aktif lainnya',
            ], 422);
        }

        try {
            $payload = [
                'grade_code' => strtoupper(trim((string) $request->grade_code)),
                'grade_name' => trim((string) $request->grade_name),
                'min_score' => $request->min_score,
                'max_score' => $request->max_score,
                'base_salary' => $request->base_salary,
                'status' => $request->status,
                'description' => $request->description,
            ];

            if ($hasEmploymentCategory) {
                $payload['employment_category'] = trim((string) $request->employment_category);
            }

            $grade = SalaryGrade::create($payload);

            if (!$hasEmploymentCategory && empty($grade->employment_category)) {
                $grade->employment_category = 'karyawan_tetap';
            }

            AuditLogger::log(
                $request,
                'SALARY_GRADE_CREATE',
                null,
                null,
                ['salary_grade' => $this->buildGradeAuditPayload($grade)],
                "Created salary grade {$grade->grade_code}"
            );

            return response()->json([
                'success' => true,
                'data' => $grade,
                'message' => 'Tier/grade gaji berhasil ditambahkan',
            ], 201);
        } catch (\Exception $e) {
            Log::error('Error creating salary grade: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menambahkan tier/grade gaji',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, $id): JsonResponse
    {
        $grade = SalaryGrade::find($id);

        if (!$grade) {
            return response()->json([
                'success' => false,
                'message' => 'Tier/grade gaji tidak ditemukan',
            ], 404);
        }

        if ($this->isGradeUsedInMasterSalary((string) $grade->grade_code)) {
            return response()->json([
                'success' => false,
                'message' => 'Tier/grade sudah digunakan pada data master gaji karyawan. Data tidak dapat diedit, hanya dapat dinonaktifkan.',
            ], 422);
        }

        $hasEmploymentCategory = Schema::hasColumn('salary_grades', 'employment_category');

        $rules = [
            'grade_code' => 'required|string|max:30|unique:salary_grades,grade_code,' . $grade->id_salary_grade . ',id_salary_grade',
            'grade_name' => 'required|string|max:100',
            'min_score' => 'required|integer|min:0|max:100',
            'max_score' => 'required|integer|min:0|max:100|gte:min_score',
            'base_salary' => 'required|numeric|between:0,999999999999.99',
            'status' => 'required|in:active,inactive',
            'description' => 'nullable|string|max:1000',
        ];

        if ($hasEmploymentCategory) {
            $rules['employment_category'] = 'required|in:karyawan_tetap,freelancer';
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        if (
            $request->status === 'active' &&
            $this->hasOverlappingRange(
                (int) $request->min_score,
                (int) $request->max_score,
                $hasEmploymentCategory ? (string) $request->employment_category : null,
                (int) $grade->id_salary_grade
            )
        ) {
            return response()->json([
                'success' => false,
                'message' => $hasEmploymentCategory
                    ? 'Rentang skor bertabrakan dengan tier/grade aktif lainnya pada kategori yang sama'
                    : 'Rentang skor bertabrakan dengan tier/grade aktif lainnya',
            ], 422);
        }

        try {
            $before = $this->buildGradeAuditPayload($grade);

            $payload = [
                'grade_code' => strtoupper(trim((string) $request->grade_code)),
                'grade_name' => trim((string) $request->grade_name),
                'min_score' => $request->min_score,
                'max_score' => $request->max_score,
                'base_salary' => $request->base_salary,
                'status' => $request->status,
                'description' => $request->description,
            ];

            if ($hasEmploymentCategory) {
                $payload['employment_category'] = trim((string) $request->employment_category);
            }

            $grade->update($payload);
            $grade->refresh();

            if (!$hasEmploymentCategory && empty($grade->employment_category)) {
                $grade->employment_category = 'karyawan_tetap';
            }

            AuditLogger::log(
                $request,
                'SALARY_GRADE_UPDATE',
                null,
                ['salary_grade' => $before],
                ['salary_grade' => $this->buildGradeAuditPayload($grade)],
                "Updated salary grade {$grade->grade_code}"
            );

            return response()->json([
                'success' => true,
                'data' => $grade,
                'message' => 'Tier/grade gaji berhasil diperbarui',
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error updating salary grade: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui tier/grade gaji',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        try {
            $grade = SalaryGrade::find($id);

            if (!$grade) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tier/grade gaji tidak ditemukan',
                ], 404);
            }

            if ($this->isGradeUsedInMasterSalary((string) $grade->grade_code)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tier/grade sudah digunakan pada data master gaji karyawan dan tidak dapat dihapus. Silakan nonaktifkan tier/grade ini.',
                ], 422);
            }

            $before = $this->buildGradeAuditPayload($grade);
            $gradeCode = (string) $grade->grade_code;
            $grade->delete();

            AuditLogger::log(
                $request,
                'SALARY_GRADE_DELETE',
                null,
                ['salary_grade' => $before],
                null,
                "Deleted salary grade {$gradeCode}"
            );

            return response()->json([
                'success' => true,
                'message' => 'Tier/grade gaji berhasil dihapus',
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error deleting salary grade: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus tier/grade gaji',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function deactivate(Request $request, $id): JsonResponse
    {
        try {
            $grade = SalaryGrade::find($id);

            if (! $grade) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tier/grade gaji tidak ditemukan',
                ], 404);
            }

            if (! $this->isGradeUsedInMasterSalary((string) $grade->grade_code)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tier/grade ini belum pernah digunakan pada master gaji. Anda dapat mengedit atau menghapusnya.',
                ], 422);
            }

            if ($grade->status === 'inactive') {
                return response()->json([
                    'success' => true,
                    'data' => $grade,
                    'message' => 'Tier/grade sudah dalam status non aktif.',
                ], 200);
            }

            $before = $this->buildGradeAuditPayload($grade);
            $grade->update(['status' => 'inactive']);
            $grade->refresh();

            AuditLogger::log(
                $request,
                'SALARY_GRADE_DEACTIVATE',
                null,
                ['salary_grade' => $before],
                ['salary_grade' => $this->buildGradeAuditPayload($grade)],
                "Deactivated salary grade {$grade->grade_code}"
            );

            return response()->json([
                'success' => true,
                'data' => $grade,
                'message' => 'Tier/grade berhasil dinonaktifkan.',
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error deactivating salary grade: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menonaktifkan tier/grade gaji',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function resolve(Request $request): JsonResponse
    {
        $hasEmploymentCategory = Schema::hasColumn('salary_grades', 'employment_category');

        $rules = [
            'score' => 'required|numeric|min:0|max:100',
        ];

        if ($hasEmploymentCategory) {
            $rules['employment_category'] = 'required|in:karyawan_tetap,freelancer';
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        $score = (float) $request->score;

        $query = SalaryGrade::where('status', 'active')
            ->where('min_score', '<=', $score)
            ->where('max_score', '>=', $score);

        if ($hasEmploymentCategory) {
            $query->where('employment_category', $request->employment_category);
        }

        $grade = $query->orderBy('min_score')->first();

        if (!$grade) {
            return response()->json([
                'success' => false,
                'message' => $hasEmploymentCategory
                    ? 'Belum ada tier/grade aktif yang cocok dengan skor dan kategori karyawan tersebut'
                    : 'Belum ada tier/grade aktif yang cocok dengan skor tersebut',
            ], 404);
        }

        if (!$hasEmploymentCategory) {
            $grade->employment_category = 'karyawan_tetap';
        }

        return response()->json([
            'success' => true,
            'data' => $grade,
            'message' => 'Tier/grade berhasil ditentukan',
        ], 200);
    }

    private function hasOverlappingRange(int $minScore, int $maxScore, ?string $employmentCategory = null, ?int $ignoreId = null): bool
    {
        $query = SalaryGrade::where('status', 'active');

        if ($employmentCategory !== null && Schema::hasColumn('salary_grades', 'employment_category')) {
            $query->where('employment_category', $employmentCategory);
        }

        $query->where(function ($q) use ($minScore, $maxScore) {
            $q->whereBetween('min_score', [$minScore, $maxScore])
                ->orWhereBetween('max_score', [$minScore, $maxScore])
                ->orWhere(function ($inner) use ($minScore, $maxScore) {
                    $inner->where('min_score', '<=', $minScore)
                        ->where('max_score', '>=', $maxScore);
                });
        });

        if ($ignoreId) {
            $query->where('id_salary_grade', '!=', $ignoreId);
        }

        return $query->exists();
    }

    private function isGradeUsedInMasterSalary(string $gradeCode): bool
    {
        if (
            !Schema::hasTable('master_salary') ||
            !Schema::hasColumn('master_salary', 'tier_grade')
        ) {
            return false;
        }

        $normalized = strtoupper(trim($gradeCode));
        if ($normalized === '') {
            return false;
        }

        return DB::table('master_salary')
            ->whereNotNull('tier_grade')
            ->whereRaw('UPPER(TRIM(tier_grade)) = ?', [$normalized])
            ->exists();
    }

    private function getGradeUsageCountByCode(): array
    {
        if (
            !Schema::hasTable('master_salary') ||
            !Schema::hasColumn('master_salary', 'tier_grade')
        ) {
            return [];
        }

        $rows = DB::table('master_salary')
            ->selectRaw('UPPER(TRIM(tier_grade)) as tier_grade_key, COUNT(*) as total_usage')
            ->whereNotNull('tier_grade')
            ->whereRaw("TRIM(tier_grade) <> ''")
            ->groupByRaw('UPPER(TRIM(tier_grade))')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $key = (string) ($row->tier_grade_key ?? '');
            if ($key === '') {
                continue;
            }

            $map[$key] = (int) ($row->total_usage ?? 0);
        }

        return $map;
    }

    private function buildGradeAuditPayload(SalaryGrade $grade): array
    {
        $employmentCategory = $grade->employment_category;

        if ($employmentCategory === null && !Schema::hasColumn('salary_grades', 'employment_category')) {
            $employmentCategory = 'karyawan_tetap';
        }

        return [
            'id_salary_grade' => (int) $grade->id_salary_grade,
            'grade_code' => (string) $grade->grade_code,
            'grade_name' => (string) $grade->grade_name,
            'employment_category' => $employmentCategory,
            'min_score' => (int) $grade->min_score,
            'max_score' => (int) $grade->max_score,
            'base_salary' => $grade->base_salary !== null ? (string) $grade->base_salary : null,
            'status' => (string) $grade->status,
            'description' => $grade->description,
            'is_used_in_master_salary' => $this->isGradeUsedInMasterSalary((string) $grade->grade_code),
        ];
    }
}
