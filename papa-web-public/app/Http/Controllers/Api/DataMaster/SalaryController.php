<?php

namespace App\Http\Controllers\Api\DataMaster;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use App\Http\Controllers\Controller;
use App\Exceptions\TemporalReplayException;
use App\Models\MasterSalary;
use App\Models\Salary;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PayrollRuleEngineService;
use App\Services\TemporalReplay\TemporalPayrollReplayService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SalaryController extends Controller
{
    public function __construct(
        private PayrollRuleEngineService $payrollRuleEngineService,
        private TemporalPayrollReplayService $temporalReplayService
    ) {
    }

    public function index()
    {
        return $this->getSalaryHistory();
    }

    public function getByUser(Request $request, string $id)
    {
        $authUser = $request->user();
        if (!$this->canAccessUserScopedResource($authUser, $id)) {
            return $this->ownershipForbiddenResponse();
        }

        try {
            $salaries = Salary::with(['masterSalary.user'])
                ->whereHas('masterSalary', function ($query) use ($id) {
                    $query->where('id_user', $id);
                })
                ->orderByDesc('salary_date')
                ->orderByDesc('ID_salary')
                ->get()
                ->map(fn (Salary $salary) => $this->formatSalaryHistoryItem($salary))
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Riwayat slip gaji karyawan berhasil diambil',
                'data' => $salaries,
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error retrieving salary history by user: ' . $e->getMessage(), [
                'user_id' => $id,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat riwayat slip gaji karyawan',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateTransferProof(Request $request, string $id)
    {
        return response()->json([
            'success' => false,
            'message' => 'Slip gaji yang sudah tergenerate tidak dapat diedit. Buat ulang slip jika ada koreksi.',
        ], 409);
    }

    public function getPendingPayments(Request $request)
    {
        $authUser = $request->user();
        $isPrivileged = $this->isPrivilegedPayrollRole($authUser);

        try {
            $targetDate = $request->input('salary_date', now()->toDateString());
            $date = Carbon::parse($targetDate);

            $masterSalaries = MasterSalary::with([
                    'user:id,name',
                    'salaries:ID_salary,ID_master_salary,salary_date',
                ])
                ->where('status', 'active')
                ->whereHas('user')
                ->when(!$isPrivileged && $authUser, function ($query) use ($authUser) {
                    $query->where('id_user', $authUser->id);
                })
                ->orderByDesc('updated_at')
                ->get();

            $pendingSalaries = $masterSalaries
                ->flatMap(function (MasterSalary $masterSalary) use ($date) {
                    return collect($this->eligiblePayrollCycles($masterSalary, $date))
                        ->map(fn (array $cycle) => $this->buildPendingPaymentItem(
                            $masterSalary,
                            $cycle['salary_date'],
                            $cycle
                        ));
                })
                ->sortBy([
                    ['salary_date', 'asc'],
                    ['employee_name', 'asc'],
                ])
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Daftar karyawan menunggu pembayaran berhasil diambil',
                'data' => $pendingSalaries,
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving pending salary payments: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat daftar karyawan menunggu pembayaran',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * @return array<int,array{
     *     salary_date: Carbon,
     *     visibility_start: Carbon,
     *     anchor_day: int,
     *     cycle_month: string
     * }>
     */
    private function eligiblePayrollCycles(MasterSalary $masterSalary, Carbon $targetDate): array
    {
        $anchorDate = $this->resolvePayrollAnchorDate($masterSalary, $targetDate);
        $anchorDay = max(1, min((int) $anchorDate->day, 31));
        $cursor = $anchorDate->copy()->startOfMonth();
        $lastMonth = $targetDate->copy()->startOfMonth();
        $cycles = [];

        while ($cursor->lte($lastMonth)) {
            $payday = $this->paydayForMonth($cursor, $anchorDay);
            $visibilityStart = $payday->copy()->subDays(7)->startOfDay();

            if ($targetDate->copy()->startOfDay()->gte($visibilityStart)
                && !$this->hasPayslipForPayrollMonth($masterSalary, $payday)
            ) {
                $cycles[] = [
                    'salary_date' => $payday,
                    'visibility_start' => $visibilityStart,
                    'anchor_day' => $anchorDay,
                    'cycle_month' => $payday->format('Y-m'),
                ];
            }

            $cursor->addMonthNoOverflow();
        }

        return array_slice($cycles, -24);
    }

    private function resolvePayrollAnchorDate(MasterSalary $masterSalary, Carbon $fallbackDate): Carbon
    {
        foreach ([$masterSalary->created_at, $masterSalary->period_end, $masterSalary->period_start] as $candidate) {
            if ($candidate) {
                try {
                    return Carbon::parse($candidate)->startOfDay();
                } catch (\Throwable) {
                    continue;
                }
            }
        }

        return $fallbackDate->copy()->startOfDay();
    }

    private function paydayForMonth(Carbon $month, int $anchorDay): Carbon
    {
        $payday = $month->copy()->startOfMonth();
        $day = min($anchorDay, $payday->daysInMonth);

        return $payday->day($day)->startOfDay();
    }

    private function hasPayslipForPayrollMonth(MasterSalary $masterSalary, Carbon $payday): bool
    {
        return $masterSalary->salaries
            ->contains(function (Salary $salary) use ($payday): bool {
                if (!$salary->salary_date) {
                    return false;
                }

                $salaryDate = Carbon::parse($salary->salary_date);

                return $salaryDate->year === $payday->year
                    && $salaryDate->month === $payday->month;
            });
    }

    private function isPayrollDateEligibleForGeneration(
        MasterSalary $masterSalary,
        Carbon $salaryDate,
        Carbon $today
    ): bool {
        $anchorDate = $this->resolvePayrollAnchorDate($masterSalary, $today);
        $salaryDate = $salaryDate->copy()->startOfDay();

        if ($salaryDate->lt($anchorDate->copy()->startOfMonth())) {
            return true;
        }

        $expectedPayday = $this->paydayForMonth(
            $salaryDate->copy()->startOfMonth(),
            max(1, min((int) $anchorDate->day, 31))
        );

        if (!$salaryDate->isSameDay($expectedPayday)) {
            return false;
        }

        return $today->copy()->startOfDay()->gte($expectedPayday->copy()->subDays(7));
    }

    private function buildPendingPaymentItem(MasterSalary $masterSalary, Carbon $salaryDate, array $cycle = []): array
    {
        $basicSalary = $this->decimalMaxZeroString($masterSalary->salary_amount ?? 0);
        $fallbackPph21 = '0';
        $fallbackNet = $basicSalary;
        $resolvedRates = [
            'late_deduction_per_minute' => null,
            'unpaid_leave_per_day' => null,
            'overtime_per_minute' => null,
            'tax_flat_amount' => null,
        ];

        $grossSalary = $basicSalary;
        $totalDeductions = $fallbackPph21;
        $netSalary = $fallbackNet;
        $taxDeduction = $fallbackPph21;
        $ruleDeduction = '0';
        $ruleEarning = '0';
        $ruleBreakdown = [
            'earnings' => [],
            'deductions' => [],
        ];
        $calculationStatus = 'rule_engine_unavailable';
        $calculationWarning = null;
        $calculationWarningCode = null;

        try {
            $facts = $this->payrollRuleEngineService->buildFactsFromDatabase($masterSalary, $salaryDate);
            foreach (array_keys($resolvedRates) as $rateKey) {
                $value = data_get($facts, "rates.{$rateKey}");
                $resolvedRates[$rateKey] = $value === null ? null : $this->decimalMaxZeroString($value);
            }
            $calculation = $this->payrollRuleEngineService->execute($facts);
            $calculationStatus = 'rule_engine_applied';

            $earnings = collect(data_get($calculation, 'earnings', []));
            $deductions = collect(data_get($calculation, 'deductions', []));
            $taxKeywords = ['PPH', 'BPJS', 'TAX', 'JHT', 'JP', 'JKM', 'JKK'];
            $isTaxComponent = function (array $item) use ($taxKeywords): bool {
                $haystack = strtoupper(
                    trim((string) data_get($item, 'code', '')) . ' ' .
                    trim((string) data_get($item, 'name', ''))
                );

                foreach ($taxKeywords as $keyword) {
                    if (str_contains($haystack, $keyword)) {
                        return true;
                    }
                }

                return false;
            };

            $grossSalary = $this->decimalMaxZeroString(data_get($calculation, 'summary.gross_salary', $basicSalary));
            $totalDeductions = $this->decimalMaxZeroString(data_get($calculation, 'summary.total_deductions', $fallbackPph21));
            $netSalary = $this->decimalMaxZeroString(
                data_get($calculation, 'summary.net_salary', $this->decimal($grossSalary)->minus($this->decimal($totalDeductions)))
            );
            $taxDeduction = $this->decimalMoneyString($this->sumDecimalAmounts(
                $deductions->filter(fn ($item) => is_array($item) && $isTaxComponent($item))->all()
            ));
            $ruleDeduction = $this->decimalMoneyString($this->sumDecimalAmounts(
                $deductions->filter(fn ($item) => is_array($item) && !$isTaxComponent($item))->all()
            ));
            $ruleEarning = $this->decimalMoneyString($this->sumDecimalAmounts($earnings->all()));
            $ruleBreakdown = [
                'earnings' => $earnings->all(),
                'deductions' => $deductions->all(),
            ];
        } catch (\Throwable $e) {
            [$calculationWarningCode, $calculationWarning] = $this->classifyPendingCalculationFailure($e);

            Log::warning('Pending payroll fallback to master_salary values', [
                'id_master_salary' => $masterSalary->id_master_salary,
                'salary_date' => $salaryDate->toDateString(),
                'message' => $e->getMessage(),
            ]);
        }

        return [
            'id_master_salary' => $masterSalary->id_master_salary,
            'employee_name' => $masterSalary->user->name ?? 'N/A',
            'salary_amount' => $this->decimalMaxZeroString($netSalary),
            'basic_salary' => $this->decimalMaxZeroString($basicSalary),
            'master_salary_amount' => $this->decimalMaxZeroString($basicSalary),
            'pph21' => $this->decimalMaxZeroString($totalDeductions),
            'total_deductions' => $this->decimalMaxZeroString($totalDeductions),
            'tax_deduction' => $this->decimalMaxZeroString($taxDeduction),
            'rule_deduction' => $this->decimalMaxZeroString($ruleDeduction),
            'rule_earning' => $this->decimalMaxZeroString($ruleEarning),
            'net_salary' => $this->decimalMaxZeroString($netSalary),
            'calculation_status' => $calculationStatus,
            'calculation_warning' => $calculationWarning,
            'calculation_warning_code' => $calculationWarningCode,
            'can_generate_payslip' => $calculationStatus === 'rule_engine_applied',
            'status' => $masterSalary->status,
            'salary_date' => $salaryDate->toDateString(),
            'payroll_cycle_month' => (string) ($cycle['cycle_month'] ?? $salaryDate->format('Y-m')),
            'payroll_visibility_start' => isset($cycle['visibility_start'])
                ? $cycle['visibility_start']->toDateString()
                : $salaryDate->copy()->subDays(7)->toDateString(),
            'payroll_anchor_day' => (int) ($cycle['anchor_day'] ?? $salaryDate->day),
            'rule_breakdown' => $ruleBreakdown,
            'default_rates' => $resolvedRates,
        ];
    }

    public function getSalaryHistory()
    {
        try {
            /** @var User|null $authUser */
            $authUser = auth()->user();
            $isPrivileged = $this->isPrivilegedPayrollRole($authUser);

            $salaries = Salary::with(['masterSalary.user'])
                ->whereHas('masterSalary.user')
                ->when(!$isPrivileged && $authUser, function ($query) use ($authUser) {
                    $query->whereHas('masterSalary', function ($masterSalaryQuery) use ($authUser) {
                        $masterSalaryQuery->where('id_user', $authUser->id);
                    });
                })
                ->orderByDesc('salary_date')
                ->orderByDesc('ID_salary')
                ->get()
                ->map(fn (Salary $salary) => $this->formatSalaryHistoryItem($salary));

            return response()->json([
                'success' => true,
                'message' => 'Riwayat slip gaji berhasil diambil',
                'data' => $salaries,
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving salary history: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat data riwayat slip gaji',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function getSalaryDetail(Request $request, $id)
    {
        try {
            $salary = Salary::with(['masterSalary.user'])
                ->where('ID_salary', $id)
                ->first();

            if (!$salary) {
                return response()->json([
                    'success' => false,
                    'message' => 'Slip gaji tidak ditemukan',
                ], 404);
            }

            /** @var User|null $authUser */
            $authUser = $request->user();
            $salaryOwnerId = (string) data_get($salary, 'masterSalary.id_user', '');
            if (!$this->canAccessUserScopedResource($authUser, $salaryOwnerId)) {
                return $this->ownershipForbiddenResponse();
            }

            $masterSalary = $salary->masterSalary;
            $user = $masterSalary?->user;

            $storedRuleEngineResult = is_array($salary->rule_engine_result) ? $salary->rule_engine_result : [];
            $storedCalculationFacts = is_array($salary->calculation_facts) ? $salary->calculation_facts : [];
            $basicSalary = $this->decimalMaxZeroString(
                data_get($storedCalculationFacts, 'employee.basic_salary')
                ?? data_get($storedRuleEngineResult, 'summary.basic_salary')
                ?? $masterSalary?->salary_amount
                ?? 0
            );
            $grossSalary = $this->decimalMaxZeroString($salary->gross_salary ?? $basicSalary);
            $netSalary = $this->decimalMaxZeroString($salary->salary_amount);
            $breakdown = $this->normalizeBreakdown($storedRuleEngineResult);

            $totalDeductions = $this->decimalMaxZeroString($salary->total_deductions ?? $breakdown['total_deductions']);
            if (!$this->decimalGreaterThanZero($totalDeductions) && $this->decimalGreaterThanZero($grossSalary)) {
                $totalDeductions = $this->decimalSubtractMaxZeroString($grossSalary, $netSalary);
            }

            return response()->json([
                'success' => true,
                'message' => 'Detail slip gaji berhasil diambil',
                'data' => [
                    'id_salary' => $salary->ID_salary,
                    'id_master_salary' => $masterSalary?->id_master_salary,
                    'salary_amount' => $netSalary,
                    'basic_salary' => $basicSalary,
                    'master_salary_amount' => $basicSalary,
                    'salary_date' => $this->formatDateOnly($salary->salary_date),
                    'transfer_proof' => $salary->transfer_proof,
                    'gross_salary' => $grossSalary,
                    'pph21' => $this->taxDeductionFromBreakdown($breakdown['deductions']),
                    'net_salary' => $netSalary,
                    'total_deductions' => $totalDeductions,
                    'position' => $masterSalary?->position ?? 'N/A',
                    'employee_name' => $user?->name ?? 'N/A',
                    'earnings' => $breakdown['earnings'],
                    'deductions' => $breakdown['deductions'],
                    'calculation_facts' => $storedCalculationFacts,
                    'rule_engine_result' => $storedRuleEngineResult,
                    'tax_computation' => data_get($storedRuleEngineResult, 'tax_computation'),
                    'tax_source' => (string) data_get($storedCalculationFacts, 'source.tax_source', ''),
                    'created_at' => $salary->created_at,
                ],
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error retrieving salary detail: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat detail slip gaji',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request)
    {
        /** @var User|null $authUser */
        $authUser = $request->user();
        if (!$this->isPrivilegedPayrollRole($authUser)) {
            return $this->payrollPrivilegeForbiddenResponse();
        }

        $validator = Validator::make($request->all(), [
            'id_master_salary' => 'required|exists:master_salary,id_master_salary',
            'salary_date' => 'required|date',
            'transfer_proof' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
            'years_of_service' => 'nullable|integer|min:0|max:60',
            'overtime_minutes' => 'nullable|integer|min:0|max:50000',
            'late_minutes' => 'nullable|integer|min:0|max:50000',
            'unpaid_leave_days' => 'nullable|integer|min:0|max:31',
            'late_deduction_per_minute' => 'nullable|numeric|min:0|max:1000000000',
            'unpaid_leave_per_day' => 'nullable|numeric|min:0|max:1000000000',
            'overtime_per_minute' => 'nullable|numeric|min:0|max:1000000000',
            'overtime_per_hour' => 'nullable|numeric|min:0|max:1000000000',
            'tax_flat_amount' => 'nullable|numeric|min:0|max:1000000000',
            'th_r' => 'nullable|numeric|min:0|max:1000000000',
            'thr' => 'nullable|numeric|min:0|max:1000000000',
            'use_manual_attendance' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        $proofPath = null;
        try {
            $masterSalary = MasterSalary::find($request->id_master_salary);

            if (!$masterSalary) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data master gaji tidak ditemukan',
                ], 404);
            }

            if (!$this->canAccessUserScopedResource($authUser, (string) ($masterSalary->id_user ?? ''))) {
                return $this->ownershipForbiddenResponse();
            }

            $salaryDate = Carbon::parse($request->salary_date);
            if (!$this->isPayrollDateEligibleForGeneration($masterSalary, $salaryDate, Carbon::now())) {
                return response()->json([
                    'success' => false,
                    'message' => 'Slip gaji hanya dapat dibuat mulai H-7 dari tanggal gajian bulanan karyawan.',
                ], 422);
            }

            $existingSalary = Salary::where('ID_master_salary', $request->id_master_salary)
                ->whereYear('salary_date', $salaryDate->year)
                ->whereMonth('salary_date', $salaryDate->month)
                ->first();

            if ($existingSalary) {
                return response()->json([
                    'success' => false,
                    'message' => 'Slip gaji untuk karyawan ini pada periode tersebut sudah pernah dibuat.',
                ], 422);
            }

            if ($request->hasFile('transfer_proof')) {
                $file = $request->file('transfer_proof');
                $filename = time() . '_' . $file->getClientOriginalName();
                $proofPath = $file->storeAs('transfer_proofs', $filename, 'public');
            }

            $facts = $this->buildCalculationFacts($request, $masterSalary);
            $executionUuid = (string) Str::uuid();
            $requestId = (string) Str::uuid();
            $calculation = $this->payrollRuleEngineService->execute($facts, [
                'temporal_capture' => true,
                'execution_uuid' => $executionUuid,
                'request_id' => $requestId,
            ]);

            $grossSalary = $this->decimalMaxZeroString(data_get($calculation, 'summary.gross_salary', $masterSalary->salary_amount ?? 0));
            $totalDeductions = $this->decimalMaxZeroString(data_get($calculation, 'summary.total_deductions', 0));
            $netSalary = $this->decimalMaxZeroString(
                data_get($calculation, 'summary.net_salary', $this->decimal($grossSalary)->minus($this->decimal($totalDeductions)))
            );

            $ruleResult = [
                'components' => data_get($calculation, 'components', []),
                'earnings' => data_get($calculation, 'earnings', []),
                'deductions' => data_get($calculation, 'deductions', []),
                'summary' => [
                    'basic_salary' => $this->decimalMaxZeroString(data_get($calculation, 'summary.basic_salary', 0)),
                    'gross_salary' => $grossSalary,
                    'total_deductions' => $totalDeductions,
                    'net_salary' => $netSalary,
                ],
                'tax_computation' => data_get($calculation, 'tax_computation'),
                'engine_response' => data_get($calculation, 'engine_response', []),
            ];

            [$salary, $manifest] = DB::transaction(function () use (
                $request,
                $masterSalary,
                $calculation,
                $ruleResult,
                $netSalary,
                $grossSalary,
                $totalDeductions,
                $proofPath
            ): array {
                $salary = Salary::create([
                    'ID_master_salary' => $request->id_master_salary,
                    'salary_amount' => $netSalary,
                    'gross_salary' => $grossSalary,
                    'total_deductions' => $totalDeductions,
                    'calculation_facts' => data_get($calculation, 'facts', []),
                    'rule_engine_result' => $ruleResult,
                    'salary_date' => $request->salary_date,
                    'transfer_proof' => $proofPath,
                ]);
                $manifest = $this->temporalReplayService->captureOriginalExecution($salary, $masterSalary, $calculation);

                return [$salary, $manifest];
            }, 3);

            $salary->load('masterSalary.user');
            AuditLogger::log(
                $request,
                'PAYSLIP_CREATE',
                null,
                null,
                [
                    'salary' => $salary->toArray(),
                    'summary' => [
                        'gross_salary' => $grossSalary,
                        'total_deductions' => $totalDeductions,
                        'net_salary' => $netSalary,
                    ],
                ],
                "Created payslip {$salary->ID_salary}"
            );

            return response()->json([
                'success' => true,
                'message' => 'Slip gaji berhasil ditambahkan dengan perhitungan rule-engine.',
                'data' => [
                    'id_salary' => $salary->ID_salary,
                    'employee_name' => $salary->masterSalary?->user?->name ?? 'N/A',
                    'gross_salary' => $grossSalary,
                    'total_deductions' => $totalDeductions,
                    'net_salary' => $netSalary,
                    'salary_date' => $this->formatDateOnly($salary->salary_date),
                    'transfer_proof' => $salary->transfer_proof,
                    'earnings' => $ruleResult['earnings'],
                    'deductions' => $ruleResult['deductions'],
                    'calculation_source' => data_get($calculation, 'facts.source', []),
                    'execution_uuid' => $manifest->execution_uuid,
                    'temporal_manifest_id' => $manifest->getKey(),
                ],
            ], 201);
        } catch (TemporalReplayException $e) {
            if ($proofPath !== null) {
                Storage::disk('public')->delete($proofPath);
            }
            Log::error('Temporal payroll capture rejected.', $e->toArray());

            return response()->json(['success' => false] + $e->toArray(), 422);
        } catch (ValidationException $e) {
            if ($proofPath !== null) {
                Storage::disk('public')->delete($proofPath);
            }
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?? 'Validasi rules payroll gagal.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            if ($proofPath !== null) {
                Storage::disk('public')->delete($proofPath);
            }
            Log::error('Error creating salary: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan sistem',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function destroy(Request $request, $id)
    {
        /** @var User|null $authUser */
        $authUser = $request->user();
        if (!$this->isPrivilegedPayrollRole($authUser)) {
            return $this->payrollPrivilegeForbiddenResponse();
        }

        try {
            $salary = Salary::with('masterSalary')
                ->where('ID_salary', $id)
                ->first();

            if (!$salary) {
                return response()->json([
                    'success' => false,
                    'message' => 'Slip gaji tidak ditemukan',
                ], 404);
            }

            $salaryOwnerId = (string) data_get($salary, 'masterSalary.id_user', '');
            if (!$this->canAccessUserScopedResource($authUser, $salaryOwnerId)) {
                return $this->ownershipForbiddenResponse();
            }

            if ($salary->transfer_proof && Storage::disk('public')->exists($salary->transfer_proof)) {
                Storage::disk('public')->delete($salary->transfer_proof);
            }

            $before = $salary->toArray();
            $salary->delete();
            AuditLogger::log(
                $request,
                'PAYSLIP_DELETE',
                null,
                ['salary' => $before],
                null,
                "Deleted payslip {$id}"
            );

            return response()->json([
                'success' => true,
                'message' => 'Slip gaji berhasil dihapus',
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error deleting salary: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus data slip gaji',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function buildCalculationFacts(Request $request, MasterSalary $masterSalary): array
    {
        $salaryDate = Carbon::parse((string) $request->input('salary_date', now()->toDateString()));
        $attendanceOverrides = [];
        foreach (['late_minutes', 'unpaid_leave_days', 'overtime_minutes'] as $key) {
            if ($request->filled($key)) {
                $attendanceOverrides[$key] = (int) $request->input($key, 0);
            }
        }

        $rateOverrides = [];
        foreach (['late_deduction_per_minute', 'unpaid_leave_per_day', 'overtime_per_minute', 'overtime_per_hour', 'tax_flat_amount'] as $key) {
            if ($request->filled($key)) {
                $rateOverrides[$key] = $this->decimalMaxZeroString($request->input($key, 0));
            }
        }

        $componentOverrides = [];
        foreach (['th_r' => 'TH_R', 'thr' => 'THR'] as $inputKey => $componentKey) {
            if ($request->filled($inputKey)) {
                $componentOverrides[$componentKey] = $this->decimalMaxZeroString($request->input($inputKey, 0));
            }
        }

        $overrides = [
            'employee' => [
                'grade' => (string) ($masterSalary->tier_grade ?? ''),
                'years_of_service' => (int) $request->input('years_of_service', 0),
            ],
            'prefer_manual_attendance' => filter_var(
                $request->input('use_manual_attendance', false),
                FILTER_VALIDATE_BOOLEAN
            ),
        ];

        if (!empty($attendanceOverrides)) {
            $overrides['attendance'] = $attendanceOverrides;
        }

        if (!empty($rateOverrides)) {
            $overrides['rates'] = $rateOverrides;
        }

        if (!empty($componentOverrides)) {
            $overrides['components'] = $componentOverrides;
        }

        return $this->payrollRuleEngineService->buildFactsFromDatabase($masterSalary, $salaryDate, $overrides);
    }

    private function normalizeBreakdown(array $ruleEngineResult): array
    {
        $normalizeItems = function ($items, string $type): Collection {
            return collect($items)
                ->filter(fn ($item) => is_array($item))
                ->map(function ($item) use ($type) {
                    return [
                        'code' => (string) data_get($item, 'code', $type),
                        'name' => (string) data_get($item, 'name', data_get($item, 'code', $type)),
                        'type' => (string) data_get($item, 'type', $type),
                        'amount' => $this->decimalMaxZeroString(data_get($item, 'amount', 0)),
                    ];
                })
                ->filter(fn ($item) => !$this->decimalIsZero($item['amount']))
                ->values();
        };

        $earnings = $normalizeItems(data_get($ruleEngineResult, 'earnings', []), 'EARNING')
            ->reject(fn ($item) => strtoupper((string) $item['code']) === 'BASIC_SALARY')
            ->values();
        $deductions = $normalizeItems(data_get($ruleEngineResult, 'deductions', []), 'DEDUCTION');

        $totalDeductions = $this->decimalMaxZeroString(
            data_get($ruleEngineResult, 'summary.total_deductions', $this->sumDecimalAmounts($deductions->all()))
        );

        return [
            'earnings' => $earnings->all(),
            'deductions' => $deductions->all(),
            'total_deductions' => $totalDeductions,
        ];
    }

    private function taxDeductionFromBreakdown(array $deductions): string
    {
        $taxKeywords = ['PPH', 'BPJS', 'TAX', 'JHT', 'JP', 'JKM', 'JKK'];
        $taxItems = collect($deductions)->filter(function ($item) use ($taxKeywords): bool {
            $haystack = strtoupper(
                trim((string) data_get($item, 'code', '')) . ' ' .
                trim((string) data_get($item, 'name', ''))
            );

            foreach ($taxKeywords as $keyword) {
                if (str_contains($haystack, $keyword)) {
                    return true;
                }
            }

            return false;
        });

        return $this->decimalMoneyString($this->sumDecimalAmounts($taxItems->all()));
    }

    private function formatDateOnly(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof Carbon) {
            return $value->toDateString();
        }

        try {
            return Carbon::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function formatSalaryHistoryItem(Salary $salary): array
    {
        $masterSalary = $salary->masterSalary;
        $basicSalary = $this->decimalMaxZeroString($masterSalary?->salary_amount ?? 0);
        $grossSalary = $this->decimalMaxZeroString($salary->gross_salary ?? $basicSalary);
        $fallbackDeduction = $this->decimalSubtractMaxZeroString($grossSalary, $salary->salary_amount);
        $totalDeductions = $this->decimalMaxZeroString($salary->total_deductions ?? $fallbackDeduction);
        $netSalary = $this->decimalMaxZeroString($salary->salary_amount);

        return [
            'id' => $salary->ID_salary,
            'id_salary' => $salary->ID_salary,
            'id_master_salary' => $salary->ID_master_salary,
            'salary_amount' => $netSalary,
            'basic_salary' => $basicSalary,
            'master_salary_amount' => $basicSalary,
            'gross_salary' => $grossSalary,
            'total_deductions' => $totalDeductions,
            'salary_date' => $this->formatDateOnly($salary->salary_date),
            'transfer_proof' => $salary->transfer_proof,
            'created_at' => $salary->created_at,
            'updated_at' => $salary->updated_at,
            'employee_name' => $masterSalary?->user?->name ?? 'N/A',
            'position' => $masterSalary?->position ?? 'N/A',
            'net_salary' => $netSalary,
        ];
    }

    private function isPrivilegedPayrollRole(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $user->hasRole('hrd', 'direktur', 'director');
    }

    private function canAccessUserScopedResource(?User $authUser, string $ownerUserId): bool
    {
        if (!$authUser) {
            return false;
        }

        if ($this->isPrivilegedPayrollRole($authUser)) {
            return true;
        }

        return $ownerUserId !== '' && $authUser->id === $ownerUserId;
    }

    private function ownershipForbiddenResponse()
    {
        return response()->json([
            'success' => false,
            'message' => 'Forbidden. Anda hanya dapat mengakses data milik sendiri.',
        ], 403);
    }

    private function payrollPrivilegeForbiddenResponse()
    {
        return response()->json([
            'success' => false,
            'message' => 'Forbidden. Aksi payroll ini hanya dapat dilakukan oleh HRD atau Direktur.',
        ], 403);
    }

    private function firstValidationMessage(\Throwable $exception): ?string
    {
        if ($exception instanceof ValidationException) {
            return collect($exception->errors())->flatten()->first();
        }

        $message = trim((string) $exception->getMessage());

        return $message !== '' ? $message : null;
    }

    /**
     * @return array{0:string,1:string}
     */
    private function classifyPendingCalculationFailure(\Throwable $exception): array
    {
        $message = $this->firstValidationMessage($exception)
            ?? 'Perhitungan rule engine belum dapat dijalankan. Lengkapi konfigurasi payroll sebelum membuat slip.';
        $lowerMessage = strtolower($message);

        if (str_contains($lowerMessage, 'jam masuk') || str_contains($lowerMessage, 'jam pulang')) {
            return ['work_schedule_missing', $message];
        }

        if (
            str_contains($lowerMessage, 'curl error 7')
            || str_contains($lowerMessage, 'failed to connect')
            || str_contains($lowerMessage, 'could not connect')
            || str_contains($lowerMessage, 'connection refused')
        ) {
            return [
                'rule_engine_connection_failed',
                'Layanan rule engine belum berjalan atau belum bisa dihubungi. Jalankan server rule engine terlebih dahulu agar pajak dan komponen rule dapat dihitung sebelum slip dibuat.',
            ];
        }

        return ['rule_engine_unavailable', $message];
    }

    private function decimal(mixed $value): BigDecimal
    {
        if ($value instanceof BigDecimal) {
            return $value;
        }

        if ($value === null || $value === '') {
            return BigDecimal::zero();
        }

        if (is_bool($value)) {
            return BigDecimal::of($value ? '1' : '0');
        }

        return BigDecimal::of((string) $value);
    }

    private function decimalString(mixed $value): string
    {
        return (string) $this->decimal($value);
    }

    private function decimalMoneyString(mixed $value): string
    {
        return (string) $this->decimal($value)->toScale(2, RoundingMode::HALF_UP);
    }

    private function decimalMaxZeroString(mixed $value): string
    {
        $decimal = $this->decimal($value);

        return $this->decimalMoneyString($decimal->isLessThan(BigDecimal::zero()) ? BigDecimal::zero() : $decimal);
    }

    private function decimalGreaterThanZero(mixed $value): bool
    {
        return $this->decimal($value)->isGreaterThan(BigDecimal::zero());
    }

    private function decimalIsZero(mixed $value): bool
    {
        return $this->decimal($value)->compareTo(BigDecimal::zero()) === 0;
    }

    private function decimalSubtractMaxZeroString(mixed $left, mixed $right): string
    {
        $result = $this->decimal($left)->minus($this->decimal($right));

        return $this->decimalMaxZeroString($result);
    }

    private function decimalDivideString(mixed $dividend, mixed $divisor, int $scale = 2): string
    {
        $divisorDecimal = $this->decimal($divisor);
        if (!$divisorDecimal->isGreaterThan(BigDecimal::zero())) {
            return '0.00';
        }

        return $this->decimalMoneyString(
            $this->decimal($dividend)->dividedBy($divisorDecimal, $scale, RoundingMode::HALF_UP)
        );
    }

    /**
     * @param array<int,array<string,mixed>> $items
     */
    private function sumDecimalAmounts(array $items): BigDecimal
    {
        $sum = BigDecimal::zero();
        foreach ($items as $item) {
            $sum = $sum->plus($this->decimal(data_get($item, 'amount', 0)));
        }

        return $sum;
    }
}
