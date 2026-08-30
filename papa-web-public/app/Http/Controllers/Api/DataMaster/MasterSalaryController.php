<?php

namespace App\Http\Controllers\Api\DataMaster;

use App\Models\MasterSalary;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class MasterSalaryController extends Controller
{
    public function index(): JsonResponse
    {
        try {
            $hasEmployeeCategory = Schema::hasColumn('master_salary', 'employee_category');

            $masterSalary = MasterSalary::with('user:id,name')
                ->orderByDesc('updated_at')
                ->get();

            if (!$hasEmployeeCategory) {
                $masterSalary->transform(function ($item) {
                    $item->employee_category = 'karyawan_tetap';
                    return $item;
                });
            }

            Log::info('Master salaries data:', ['count' => $masterSalary->count()]);

            return response()->json([
                'success' => true,
                'data' => $masterSalary,
                'message' => 'Data master salary berhasil diambil'
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error fetching master salaries: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data master salary',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getByUser(string $id): JsonResponse
    {
        try {
            $hasEmployeeCategory = Schema::hasColumn('master_salary', 'employee_category');

            $masterSalaries = MasterSalary::with('user:id,name')
                ->where('id_user', $id)
                ->orderByDesc('updated_at')
                ->get();

            if (!$hasEmployeeCategory) {
                $masterSalaries->transform(function ($item) {
                    $item->employee_category = 'karyawan_tetap';
                    return $item;
                });
            }

            return response()->json([
                'success' => true,
                'data' => $masterSalaries,
                'message' => 'Data master salary berdasarkan user berhasil diambil',
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error fetching master salary by user: ' . $e->getMessage(), [
                'user_id' => $id,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data master salary berdasarkan user',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function getAllUsers(): JsonResponse
    {
        try {
            $activeMasterSalaryByUser = MasterSalary::query()
                ->where('status', 'active')
                ->get(['id_user', 'id_master_salary'])
                ->keyBy('id_user');

            $users = User::query()
                ->select('id', 'name', 'email', 'role')
                ->orderBy('name')
                ->get()
                ->map(function (User $user) use ($activeMasterSalaryByUser) {
                    $activeMasterSalary = $activeMasterSalaryByUser->get((string) $user->id);

                    return [
                        'id' => (string) $user->id,
                        'name' => (string) $user->name,
                        'email' => (string) $user->email,
                        'role' => (string) $user->role,
                        'has_active_master_salary' => $activeMasterSalary !== null,
                        'active_master_salary_id' => $activeMasterSalary?->id_master_salary,
                    ];
                })
                ->values();

            return response()->json([
                'success' => true,
                'data' => $users,
                'message' => 'Data user berhasil diambil',
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error fetching users for master salary: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data user',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        $hasEmployeeCategory = Schema::hasColumn('master_salary', 'employee_category');

        $rules = [
            'id_user' => 'required|uuid|exists:users,id',
            'salary_amount' => 'required|numeric|between:0,999999999999.99',
            'status' => 'required|in:active,inactive',
            'tier_grade' => 'nullable|string|max:50',
            'evaluation_score' => 'nullable|numeric|min:0|max:100',
            'period_start' => 'nullable|date',
            'period_end' => 'nullable|date|after_or_equal:period_start',
            'assessment_notes' => 'nullable|string|max:2000',
        ];

        if ($hasEmployeeCategory) {
            $rules['employee_category'] = 'required|in:karyawan_tetap,freelancer';
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors()
            ], 422);
        }

        DB::beginTransaction();
        try {
            $autoInactivatedBefore = collect();
            $autoInactivatedAfter = collect();

            if ($request->status === 'active') {
                $autoInactivatedBefore = MasterSalary::with('user:id,name')
                    ->where('id_user', $request->id_user)
                    ->where('status', 'active')
                    ->get();

                $autoInactivatedIds = $autoInactivatedBefore
                    ->pluck('id_master_salary')
                    ->values()
                    ->all();

                if (!empty($autoInactivatedIds)) {
                    MasterSalary::whereIn('id_master_salary', $autoInactivatedIds)
                        ->update(['status' => 'inactive']);

                    $autoInactivatedAfter = MasterSalary::with('user:id,name')
                        ->whereIn('id_master_salary', $autoInactivatedIds)
                        ->get();
                }
            }

            $pph21 = '0';
            $netSalary = (string) $request->salary_amount;

            $payload = [
                'id_user' => $request->id_user,
                'salary_amount' => $request->salary_amount,
                'pph21' => $pph21,
                'net_salary' => $netSalary,
                'tier_grade' => $request->tier_grade,
                'evaluation_score' => $request->evaluation_score,
                'period_start' => $request->period_start,
                'period_end' => $request->period_end,
                'assessment_notes' => $request->assessment_notes,
                'status' => $request->status,
            ];

            if ($hasEmployeeCategory) {
                $payload['employee_category'] = $request->employee_category;
            }

            $masterSalary = MasterSalary::create($payload);
            $masterSalary->load('user:id,name');

            if (!$hasEmployeeCategory && empty($masterSalary->employee_category)) {
                $masterSalary->employee_category = 'karyawan_tetap';
            }

            if ($autoInactivatedBefore->isNotEmpty()) {
                AuditLogger::log(
                    $request,
                    'MASTER_SALARY_AUTO_INACTIVATE',
                    null,
                    [
                        'master_salaries' => $autoInactivatedBefore
                            ->map(fn (MasterSalary $item) => $this->buildMasterSalaryAuditPayload($item, $hasEmployeeCategory))
                            ->values()
                            ->all(),
                    ],
                    [
                        'master_salaries' => $autoInactivatedAfter
                            ->map(fn (MasterSalary $item) => $this->buildMasterSalaryAuditPayload($item, $hasEmployeeCategory))
                            ->values()
                            ->all(),
                    ],
                    "Auto-inactivated previous active master salary for user {$request->id_user}"
                );
            }

            AuditLogger::log(
                $request,
                'MASTER_SALARY_CREATE',
                null,
                null,
                ['master_salary' => $this->buildMasterSalaryAuditPayload($masterSalary, $hasEmployeeCategory)],
                "Created master salary {$masterSalary->id_master_salary}"
            );

            DB::commit();

            Log::info('Master salary created:', [
                'id_master_salary' => $masterSalary->id_master_salary,
                'employee_category' => $masterSalary->employee_category,
                'gross_salary' => $request->salary_amount,
                'pph21' => $pph21,
                'net_salary' => $netSalary
            ]);

            return response()->json([
                'success' => true,
                'data' => $masterSalary,
                'message' => 'Master salary berhasil dibuat dengan perhitungan PPh 21'
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error creating master salary: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat master salary',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        $hasEmployeeCategory = Schema::hasColumn('master_salary', 'employee_category');

        $rules = [
            'salary_amount' => 'required|numeric|min:0',
            'status' => 'required|in:active,inactive',
            'tier_grade' => 'nullable|string|max:50',
            'evaluation_score' => 'nullable|numeric|min:0|max:100',
            'period_start' => 'nullable|date',
            'period_end' => 'nullable|date|after_or_equal:period_start',
            'assessment_notes' => 'nullable|string|max:2000',
        ];

        if ($hasEmployeeCategory) {
            $rules['employee_category'] = 'required|in:karyawan_tetap,freelancer';
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        DB::beginTransaction();
        try {
            $masterSalary = MasterSalary::with('user:id,name')->find($id);

            if (!$masterSalary) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Data master gaji tidak ditemukan',
                ], 404);
            }

            $before = $this->buildMasterSalaryAuditPayload($masterSalary, $hasEmployeeCategory);
            $autoInactivatedBefore = collect();
            $autoInactivatedAfter = collect();

            if ($request->status === 'active') {
                $autoInactivatedBefore = MasterSalary::with('user:id,name')
                    ->where('id_user', $masterSalary->id_user)
                    ->where('status', 'active')
                    ->where('id_master_salary', '!=', $masterSalary->id_master_salary)
                    ->get();

                $autoInactivatedIds = $autoInactivatedBefore
                    ->pluck('id_master_salary')
                    ->values()
                    ->all();

                if (!empty($autoInactivatedIds)) {
                    MasterSalary::whereIn('id_master_salary', $autoInactivatedIds)
                        ->update(['status' => 'inactive']);

                    $autoInactivatedAfter = MasterSalary::with('user:id,name')
                        ->whereIn('id_master_salary', $autoInactivatedIds)
                        ->get();
                }
            }

            $masterSalary->salary_amount = $request->salary_amount;
            $masterSalary->status = $request->status;
            if ($hasEmployeeCategory) {
                $masterSalary->employee_category = $request->employee_category;
            }
            $masterSalary->tier_grade = $request->tier_grade;
            $masterSalary->evaluation_score = $request->evaluation_score;
            $masterSalary->period_start = $request->period_start;
            $masterSalary->period_end = $request->period_end;
            $masterSalary->assessment_notes = $request->assessment_notes;

            $masterSalary->pph21 = 0;
            $masterSalary->net_salary = $request->salary_amount;

            $masterSalary->save();
            $masterSalary->refresh()->load('user:id,name');

            if (!$hasEmployeeCategory && empty($masterSalary->employee_category)) {
                $masterSalary->employee_category = 'karyawan_tetap';
            }

            if ($autoInactivatedBefore->isNotEmpty()) {
                AuditLogger::log(
                    $request,
                    'MASTER_SALARY_AUTO_INACTIVATE',
                    null,
                    [
                        'master_salaries' => $autoInactivatedBefore
                            ->map(fn (MasterSalary $item) => $this->buildMasterSalaryAuditPayload($item, $hasEmployeeCategory))
                            ->values()
                            ->all(),
                    ],
                    [
                        'master_salaries' => $autoInactivatedAfter
                            ->map(fn (MasterSalary $item) => $this->buildMasterSalaryAuditPayload($item, $hasEmployeeCategory))
                            ->values()
                            ->all(),
                    ],
                    "Auto-inactivated other active master salary for user {$masterSalary->id_user}"
                );
            }

            AuditLogger::log(
                $request,
                'MASTER_SALARY_UPDATE',
                null,
                ['master_salary' => $before],
                ['master_salary' => $this->buildMasterSalaryAuditPayload($masterSalary, $hasEmployeeCategory)],
                "Updated master salary {$masterSalary->id_master_salary}"
            );

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Data master gaji berhasil diupdate',
                'data' => [
                    'id_master_salary' => $masterSalary->id_master_salary,
                    'employee_name' => $masterSalary->user->name ?? 'N/A',
                    'salary_amount' => $masterSalary->salary_amount,
                    'pph21' => $masterSalary->pph21,
                    'net_salary' => $masterSalary->net_salary,
                    'employee_category' => $masterSalary->employee_category,
                    'tier_grade' => $masterSalary->tier_grade,
                    'evaluation_score' => $masterSalary->evaluation_score,
                    'period_start' => $masterSalary->period_start,
                    'period_end' => $masterSalary->period_end,
                    'assessment_notes' => $masterSalary->assessment_notes,
                    'status' => $masterSalary->status,
                ],
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error updating master salary: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan sistem',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function show($id): JsonResponse
    {
        try {
            $hasEmployeeCategory = Schema::hasColumn('master_salary', 'employee_category');
            $masterSalary = MasterSalary::with([
                'user:id,name',
                'salaries' => function ($query) {
                    $query
                        ->select('ID_salary', 'ID_master_salary', 'salary_amount', 'salary_date', 'created_at')
                        ->orderByDesc('salary_date')
                        ->orderByDesc('created_at');
                },
            ])->find($id);

            if (!$masterSalary) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data master salary tidak ditemukan'
                ], 404);
            }

            if (!$hasEmployeeCategory) {
                $masterSalary->employee_category = 'karyawan_tetap';
            }

            return response()->json([
                'success' => true,
                'data' => $masterSalary,
                'message' => 'Data master salary berhasil diambil'
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error fetching master salary: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data master salary',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        DB::beginTransaction();
        try {
            $hasEmployeeCategory = Schema::hasColumn('master_salary', 'employee_category');
            $masterSalary = MasterSalary::with('user:id,name')->find($id);

            if (!$masterSalary) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Data master salary tidak ditemukan'
                ], 404);
            }

            $before = $this->buildMasterSalaryAuditPayload($masterSalary, $hasEmployeeCategory);
            $masterSalary->delete();

            AuditLogger::log(
                $request,
                'MASTER_SALARY_DELETE',
                null,
                ['master_salary' => $before],
                null,
                "Deleted master salary {$id}"
            );

            DB::commit();
            Log::info('Master salary deleted successfully:', ['id' => $id]);

            return response()->json([
                'success' => true,
                'message' => 'Master salary berhasil dihapus'
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Error deleting master salary: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus master salary',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    private function buildMasterSalaryAuditPayload(MasterSalary $masterSalary, ?bool $hasEmployeeCategory = null): array
    {
        $masterSalary->loadMissing('user:id,name');
        $hasEmployeeCategory = $hasEmployeeCategory ?? Schema::hasColumn('master_salary', 'employee_category');

        $formatDate = function ($value): ?string {
            if ($value instanceof \DateTimeInterface) {
                return $value->format('Y-m-d');
            }

            if ($value === null || $value === '') {
                return null;
            }

            return (string) $value;
        };

        return [
            'id_master_salary' => (int) $masterSalary->id_master_salary,
            'id_user' => (string) $masterSalary->id_user,
            'employee_name' => $masterSalary->user->name ?? null,
            'employee_category' => $hasEmployeeCategory
                ? (string) $masterSalary->employee_category
                : ((string) ($masterSalary->employee_category ?: 'karyawan_tetap')),
            'salary_amount' => $masterSalary->salary_amount !== null ? (string) $masterSalary->salary_amount : null,
            'pph21' => $masterSalary->pph21 !== null ? (string) $masterSalary->pph21 : null,
            'net_salary' => $masterSalary->net_salary !== null ? (string) $masterSalary->net_salary : null,
            'tier_grade' => $masterSalary->tier_grade,
            'evaluation_score' => $masterSalary->evaluation_score !== null ? (float) $masterSalary->evaluation_score : null,
            'period_start' => $formatDate($masterSalary->period_start),
            'period_end' => $formatDate($masterSalary->period_end),
            'assessment_notes' => $masterSalary->assessment_notes,
            'status' => (string) $masterSalary->status,
        ];
    }
}
