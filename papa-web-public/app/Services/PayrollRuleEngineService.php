<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use App\Models\Leave;
use App\Models\MasterSalary;
use App\Models\Overtime;
use App\Models\Profile;
use App\Models\Presence;
use App\Models\Rules\CompanyTax;
use App\Models\Rules\PayrollRateSetting;
use App\Models\Rules\RuleVersion;
use App\Models\Rules\SalaryComponent;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use App\Services\TemporalReplay\CanonicalJson;
use App\Services\TemporalReplay\ReplayCompatibilityRegistry;

class PayrollRuleEngineService
{
    public function __construct(
        private readonly RateResolverService $rateResolverService,
        private readonly RuleRateDependencyService $ruleRateDependencyService,
        private readonly PayrollFactsValidator $payrollFactsValidator,
        private readonly WorkScheduleService $workScheduleService
    ) {
    }

    /**
     * Execute ACTIVE payroll rules on Go rule-engine and return normalized breakdown.
     *
     * @throws \Illuminate\Validation\ValidationException
     */

    // - menentukan tanggal payroll
    // Menjalankan payroll rule engine setelah facts divalidasi dan dinormalisasi.
    // Di sini Laravel menyiapkan facts, rule aktif, dan mapping rule_version_id untuk Go engine.
    public function execute(array $facts, array $executionContext = []): array
    {
        $this->payrollFactsValidator->validate($facts);

        $salaryDate = $this->resolveSalaryDate($facts);
        $normalizedFacts = $this->normalizeFacts($facts);
        $ruleDefinitionsPayload = $this->loadActiveRuleDefinitions($salaryDate);
        $definitions = $ruleDefinitionsPayload['definitions'] ?? [];
        $ruleSourceMap = $ruleDefinitionsPayload['rule_version_map'] ?? [];
        $engineDefinitions = $this->normalizeBooleanValuesForGoEngine($definitions);
        $engineFacts = $this->normalizeBooleanValuesForGoEngine($normalizedFacts);

        $actionCodes = collect($engineDefinitions)
            ->map(fn ($def) => strtoupper(trim((string) data_get($def, 'action.code', ''))))
            ->filter()
            ->unique()
            ->values();

        $componentMap = $this->loadActiveComponentMap($actionCodes);

        $missingCodes = $actionCodes
            ->reject(fn ($code) => $componentMap->has($code))
            ->values()
            ->all();

        if (!empty($missingCodes)) {
            throw ValidationException::withMessages([
                'rules' => [
                    'Terdapat action.code yang tidak terdaftar atau tidak aktif pada salary_components: ' .
                        implode(', ', $missingCodes),
                ],
            ]);
        }

        $componentTypes = $this->componentTypesPayload($componentMap);
        $taxActionCodes = $this->extractTaxActionCodes($definitions);
        if (!empty($taxActionCodes) && data_get($engineFacts, 'rates.tax_flat_amount') === null) {
            $engineFacts['rates']['tax_flat_amount'] = '0';
        }

        // bentuk/susunan payload yang dikirim ke Go
        // bentuk ini harus sesuai dengan bentuk struct Go ExecuteRequest
        $payload = app(TypedPayrollRuleIrService::class)->buildExecutePayload(
            $engineDefinitions,
            $engineFacts,
            $componentTypes,
            'active-payroll-' . $salaryDate->toDateString()
        );

        $taxSource = strtolower(trim((string) data_get($facts, 'source.tax_source', '')));
        $manualTaxProvided = $taxSource === 'manual_override'
            || ($taxSource === '' && data_get($facts, 'rates.tax_flat_amount') !== null);
        $taxComputation = null;

        if (
            !$manualTaxProvided
            && empty($taxActionCodes)
            && $this->decimalGreaterThanZero(data_get($normalizedFacts, 'rates.tax_flat_amount', 0))
        ) {
            throw ValidationException::withMessages([
                'rules' => [
                    'Pajak company menghasilkan nominal potongan, tetapi tidak ada tax rule ACTIVE ' .
                    'yang menggunakan rates.tax_flat_amount.',
                ],
            ]);
        }

        if (!$manualTaxProvided && !empty($taxActionCodes)) {
            $preTaxFacts = $engineFacts;
            $preTaxFacts['rates']['tax_flat_amount'] = '0'; //menjalankan engine pertama kali dengan tax=0

            $preTaxPayload = app(TypedPayrollRuleIrService::class)->buildExecutePayload(
                $engineDefinitions,
                $preTaxFacts,
                $componentTypes,
                'active-payroll-pretax-' . $salaryDate->toDateString()
            );
            $preTaxResponse = $this->callRuleEngine($preTaxPayload);
            $preTaxComponents = collect($preTaxResponse['components'] ?? []);

            $preTaxCodes = $preTaxComponents
                ->map(fn ($item) => strtoupper(trim((string) data_get($item, 'code', ''))))
                ->filter()
                ->unique()
                ->values();

            // load component map untuk semua komponen yang dihasilkan oleh rule engine sebelum menghitung pajak
            $preTaxComponentMap = $componentMap;
            if ($preTaxCodes->isNotEmpty()) {
                $preTaxComponentMap = $preTaxComponentMap->merge($this->loadComponentMap($preTaxCodes));
            }

            // menghitung taxable income dari komponen-komponen yang dihasilkan oleh rule engine
            $taxableIncome = $this->calculateTaxableIncomeFromComponents(
                data_get($normalizedFacts, 'employee.basic_salary', 0),
                $preTaxComponents,
                $preTaxComponentMap
            );

            // menghitung pajak otomatis berdasarkan taxable income dan company tax yang berlaku
            $salaryDate = $this->resolveSalaryDate($facts);
            $autoTax = $this->calculateTaxFromCompanyTaxes(
                $salaryDate,
                $taxableIncome,
                $this->extractEmployeeTaxContext($normalizedFacts)
            );
            $computedTaxAmount = $this->decimalString($autoTax['amount'] ?? 0);

            // jika pajak otomatis menghasilkan nominal potongan, maka override facts untuk menjalankan engine kedua kali
            if ($this->decimalGreaterThanZero($computedTaxAmount)) {
                $normalizedFacts['rates']['tax_flat_amount'] = $this->decimalMaxZeroString($computedTaxAmount);
                $engineFacts = $this->normalizeBooleanValuesForGoEngine($normalizedFacts);
            }

            // menyimpan hasil perhitungan pajak otomatis untuk referensi di response
            $resolvedTaxVersionIds = collect($autoTax['resolved_tax_version_ids'] ?? [])
                ->map(fn ($id) => (int) $id)->filter(fn (int $id) => $id > 0)->unique()->sort()->values()->all();
            $normalizedFacts['source']['resolved_tax_version_ids'] = $resolvedTaxVersionIds;
            $normalizedFacts['source']['resolved_tax_versions'] = $autoTax['resolved_tax_versions'] ?? [];
            $engineFacts = $this->normalizeBooleanValuesForGoEngine($normalizedFacts);
            $taxComputation = [
                'mode' => 'taxable_components',
                'taxable_income' => $taxableIncome,
                'computed_tax' => $this->decimalString(data_get($normalizedFacts, 'rates.tax_flat_amount', 0)),
                'tax_action_codes' => array_values($taxActionCodes),
                'applied_taxes' => $autoTax['applied_taxes'] ?? [],
                'resolved_tax_version_ids' => $resolvedTaxVersionIds,
                'salary_date' => $salaryDate->toDateString(),
            ];

            $payload['facts'] = $engineFacts;
        }

        $temporalCapture = (bool) ($executionContext['temporal_capture'] ?? false);
        $engineResponse = $temporalCapture
            ? $this->callTemporalRuleEngine($payload, $executionContext)
            : $this->callRuleEngine($payload);

        // laravel membaca response Go
        $rawComponents = collect($engineResponse['components'] ?? []);
        $responseCodes = $rawComponents
            ->map(fn ($item) => strtoupper(trim((string) data_get($item, 'code', ''))))
            ->filter()
            ->unique()
            ->values();

        // load component map untuk semua komponen yang dihasilkan oleh rule engine
        if ($responseCodes->isNotEmpty()) {
            $componentMap = $componentMap->merge($this->loadComponentMap($responseCodes));
        }

        // memetakan komponen-komponen yang dihasilkan oleh rule engine ke format yang konsisten
        $components = $rawComponents
            ->map(function ($component) use ($componentMap, $ruleSourceMap) {
                $code = strtoupper(trim((string) data_get($component, 'code', '')));
                $amount = $this->decimalString(data_get($component, 'amount', 0));
                $rawSourceRule = (int) data_get($component, 'source_rule', 0);
                $sourceRule = $this->resolveComponentSourceRuleVersionId($component, $rawSourceRule, $code, $ruleSourceMap);
                $mapped = $componentMap->get($code);

                return [
                    'code' => $code,
                    'name' => $mapped?->component_name ?? $code,
                    'type' => $this->resolveComponentType($mapped, $code),
                    'amount' => $amount,
                    'source_rule' => $sourceRule,
                    'source_rule_engine' => $rawSourceRule,
                ];
            })
            ->values()
            ->all();

        $earnings = collect($components)
            ->where('type', 'EARNING')
            ->values()
            ->all();

        $deductions = collect($components)
            ->where('type', 'DEDUCTION')
            ->values()
            ->all();

        $summaryRaw = is_array($engineResponse['summary'] ?? null)
            ? $engineResponse['summary']
            : [];

        // menghitung summary gaji dari komponen-komponen yang dihasilkan oleh rule engine
        $basicSalary = $this->decimalString(data_get($summaryRaw, 'basic_salary', data_get($normalizedFacts, 'employee.basic_salary', 0)));
        $grossFromComponents = $this->decimalMoneyString(
            $this->decimal($basicSalary)->plus($this->sumDecimalAmounts($earnings))
        );
        $deductionsFromComponents = $this->decimalMoneyString($this->sumDecimalAmounts($deductions));
        $netFromComponents = $this->decimalMoneyString(
            $this->decimal($grossFromComponents)->minus($this->decimal($deductionsFromComponents))
        );

        // jika komponen-komponen dihasilkan oleh rule engine, gunakan hasil perhitungan dari komponen tersebut
        $grossSalary = !empty($components)
            ? $grossFromComponents
            : $this->decimalString(data_get($summaryRaw, 'gross_salary', $grossFromComponents));
        $totalDeductions = !empty($components)
            ? $deductionsFromComponents
            : $this->decimalString(data_get($summaryRaw, 'total_deductions', $deductionsFromComponents));
        $netSalary = !empty($components)
            ? $netFromComponents
            : $this->decimalString(data_get($summaryRaw, 'net_salary', $netFromComponents));

        return [
            'facts' => $normalizedFacts,
            'payload' => $payload,
            'engine_response' => $engineResponse,
            'blocked_rules' => $ruleDefinitionsPayload['blocked_rules'] ?? [],
            'tax_computation' => $taxComputation,
            'components' => $components,
            'earnings' => $earnings,
            'deductions' => $deductions,
            'summary' => [
                'basic_salary' => $basicSalary,
                'gross_salary' => $grossSalary,
                'total_deductions' => $totalDeductions,
                'net_salary' => $netSalary,
            ],
            'temporal' => $temporalCapture ? [
                'execution_uuid' => (string) data_get($engineResponse, 'execution_uuid'),
                'request_id' => (string) data_get($engineResponse, 'request_id'),
                'facts_sha256' => (string) data_get($engineResponse, 'provenance.facts_sha256'),
                'ruleset_sha256' => (string) data_get($engineResponse, 'provenance.ruleset_sha256'),
                'rule_version_ids' => data_get($engineResponse, 'provenance.rule_version_ids', []),
                'rate_version_ids' => data_get($engineResponse, 'provenance.rate_version_ids', []),
                'tax_version_ids' => data_get($engineResponse, 'provenance.tax_version_ids', []),
                'translator_version' => (string) data_get($engineResponse, 'provenance.translator_version'),
                'engine_version' => (string) data_get($engineResponse, 'provenance.engine_version'),
                'generated_grl' => (string) data_get($engineResponse, 'generated_grl'),
                'generated_grl_sha256' => (string) data_get($engineResponse, 'generated_grl_sha256'),
                'output_sha256' => (string) data_get($engineResponse, 'output_sha256'),
            ] : null,
        ];
    }

    protected function callTemporalRuleEngine(array $payload, array $executionContext): array
    {
        $canonical = app(CanonicalJson::class);
        $executionUuid = (string) ($executionContext['execution_uuid'] ?? Str::uuid());
        $requestId = (string) ($executionContext['request_id'] ?? Str::uuid());
        $facts = (array) ($payload['facts'] ?? []);
        $ruleset = (array) ($payload['ruleset'] ?? []);
        $ruleVersionIds = collect($ruleset['rules'] ?? [])
            ->map(fn ($rule) => (int) data_get($rule, 'version_id', 0))
            ->filter(fn (int $id) => $id > 0)->unique()->sort()->values()->all();
        $rateVersionIds = collect(data_get($facts, 'source.resolved_rate_version_ids', []))
            ->map(fn ($id) => (int) $id)->filter(fn (int $id) => $id > 0)->unique()->sort()->values()->all();
        $taxVersionIds = collect(data_get($facts, 'source.resolved_tax_version_ids', []))
            ->map(fn ($id) => (int) $id)->filter(fn (int $id) => $id > 0)->unique()->sort()->values()->all();

        $request = [
            'mode' => 'TEMPORAL_REPLAY',
            'execution_uuid' => $executionUuid,
            'request_id' => $requestId,
            'manifest_version' => ReplayCompatibilityRegistry::MANIFEST_VERSION,
            'tpr_ir_schema_version' => (string) ($payload['schema_version'] ?? ''),
            'facts_snapshot' => $facts,
            'ruleset_snapshot' => $ruleset,
            'component_types_snapshot' => (array) ($payload['component_types'] ?? []),
            'expected_hashes' => [
                'facts_sha256' => $canonical->sha256($facts),
                'ruleset_sha256' => $canonical->sha256($ruleset),
            ],
            'version_identities' => [
                'rule_version_ids' => $ruleVersionIds,
                'rate_version_ids' => $rateVersionIds,
                'tax_version_ids' => $taxVersionIds,
                'binding_status' => [
                    'rule' => 'BOUND',
                    'rate' => $rateVersionIds === [] ? 'NOT_APPLICABLE' : 'BOUND',
                    'tax' => $taxVersionIds === [] ? 'NOT_APPLICABLE' : 'BOUND',
                ],
            ],
            'translator_version' => ReplayCompatibilityRegistry::TRANSLATOR_VERSION,
            'engine_version' => ReplayCompatibilityRegistry::ENGINE_VERSION,
            'rounding_policy' => (array) data_get($ruleset, 'rounding_policy', []),
        ];
        $endpoint = rtrim((string) config('services.rule_engine.url', 'http://localhost:8081'), '/') . '/replay';
        $response = $this->ruleEngineHttpClient()
            ->withBody($canonical->encode($request), 'application/json')
            ->post($endpoint);
        if (!$response->ok()) {
            throw new RuntimeException('Temporal rule engine gagal dipanggil (' . $response->status() . '): ' . $response->body());
        }
        $decoded = $response->json();
        if (!is_array($decoded)) {
            throw new RuntimeException('Response temporal rule engine tidak valid.');
        }

        return $decoded;
    }

    /**
     * @throws \RuntimeException
     */

    // memanggil rule engine Go dengan payload yang diberikan dan mengembalikan response sebagai array.
    protected function callRuleEngine(array $payload): array
    {
        $endpoint = rtrim((string) config('services.rule_engine.url', 'http://localhost:8081'), '/') . '/execute';
        $response = $this->ruleEngineHttpClient()->post($endpoint, $payload);

        if (!$response->ok()) {
            throw new RuntimeException(
                'Rule engine Go gagal dipanggil (' . $response->status() . '): ' . $response->body()
            );
        }

        $engineResponse = $response->json();
        if (!is_array($engineResponse)) {
            throw new RuntimeException('Response rule engine Go tidak valid.');
        }

        return $engineResponse;
    }

    private function ruleEngineHttpClient(): \Illuminate\Http\Client\PendingRequest
    {
        $request = Http::acceptJson()
            ->connectTimeout(max((int) config('services.rule_engine.connect_timeout_seconds', 2), 1))
            ->timeout(max((int) config('services.rule_engine.timeout_seconds', 10), 1));
        $token = trim((string) config('services.rule_engine.internal_token', ''));

        return $token === ''
            ? $request
            : $request->withHeaders(['X-Rule-Engine-Token' => $token]);
    }

    /**
     * Build payroll facts by reading attendance-related data from database
     * for the target payroll period.
     */

    // Membangun facts payroll dari database agar rule engine mendapat data karyawan dan absensi yang siap dihitung.
    public function buildFactsFromDatabase(MasterSalary $masterSalary, Carbon $salaryDate, array $overrides = []): array
    {
        [$periodStart, $periodEnd] = $this->resolvePayrollPeriod($masterSalary, $salaryDate);
        $payrollEffectiveDate = $salaryDate->copy()->startOfDay();
        $attendanceFromDb = $this->collectAttendanceMetrics((string) $masterSalary->id_user, $periodStart, $periodEnd);
        $resolvedContractType = $this->resolveEmployeeContractType($masterSalary, $overrides);
        $resolvedEmployeeStatus = $this->resolveEmployeeStatus($masterSalary, $resolvedContractType, $overrides);
        $annualBonusEligible = $this->resolveEmployeeEligibilityFlag(
            $masterSalary,
            $overrides,
            'employee.annual_bonus_eligible',
            'bonus_tahunan',
            true
        );
        $thrEligible = $this->resolveEmployeeEligibilityFlag(
            $masterSalary,
            $overrides,
            'employee.thr_eligible',
            'thr',
            true
        );
        $employeeTaxProfile = $this->resolveEmployeeTaxProfile(
            $masterSalary,
            $resolvedContractType,
            $overrides
        );

        $basicSalary = $this->decimalMaxZeroString($masterSalary->salary_amount ?? 0);
        $configuredRateContext = $this->resolveConfiguredPayrollRateContext($payrollEffectiveDate);
        $configuredRates = $configuredRateContext['values'];

        // Late minutes dari database boleh dioverride saat simulasi, tetapi default-nya tetap dari absensi asli.
        $manualAttendanceInput = [
            'days_present' => max((int) data_get($overrides, 'attendance.days_present', $attendanceFromDb['days_present']), 0),
            'work_minutes' => max((int) data_get($overrides, 'attendance.work_minutes', $attendanceFromDb['work_minutes']), 0),
            'days_absent' => max((int) data_get($overrides, 'attendance.days_absent', $attendanceFromDb['days_absent']), 0),
            'late_minutes' => max((int) data_get($overrides, 'attendance.late_minutes', $attendanceFromDb['late_minutes']), 0),
            'unpaid_leave_days' => max((int) data_get($overrides, 'attendance.unpaid_leave_days', $attendanceFromDb['unpaid_leave_days']), 0),
            'overtime_minutes' => max((int) data_get($overrides, 'attendance.overtime_minutes', $attendanceFromDb['overtime_minutes']), 0),
        ];
        $manualAttendanceInput['work_hours'] = max(
            (float) data_get($overrides, 'attendance.work_hours', $manualAttendanceInput['work_minutes'] / 60),
            0
        );
        $manualAttendanceInput['overtime_hours'] = $manualAttendanceInput['overtime_minutes'] / 60;

        $hasManualAttendanceInput = collect(['work_hours', 'work_minutes', 'late_minutes', 'unpaid_leave_days', 'overtime_minutes'])
            ->contains(fn ($key) => data_get($overrides, "attendance.{$key}") !== null);
        $preferManualAttendance = (bool) data_get($overrides, 'prefer_manual_attendance', false);

        $attendanceSource = 'database';
        // Facts attendance utama berasal dari hasil olah absensi database, termasuk late_minutes.
        $attendance = [
            'days_present' => $attendanceFromDb['days_present'],
            'work_hours' => $attendanceFromDb['work_hours'],
            'work_minutes' => $attendanceFromDb['work_minutes'],
            'days_absent' => $attendanceFromDb['days_absent'],
            'late_minutes' => $attendanceFromDb['late_minutes'],
            'unpaid_leave_days' => $attendanceFromDb['unpaid_leave_days'],
            'overtime_minutes' => $attendanceFromDb['overtime_minutes'],
            'overtime_hours' => $attendanceFromDb['overtime_hours'],
        ];

        if ($preferManualAttendance) {
            $attendance = $manualAttendanceInput;
            $attendanceSource = 'manual_override';
        } elseif (!$attendanceFromDb['has_records'] && $hasManualAttendanceInput) {
            $attendance = $manualAttendanceInput;
            $attendanceSource = 'manual_fallback';
        }

        $taxResolution = $this->resolveTaxFlatAmount(
            $masterSalary,
            $payrollEffectiveDate,
            $basicSalary,
            $overrides,
            $employeeTaxProfile
        );

        $manualOvertimePerHour = data_get($overrides, 'rates.overtime_per_hour');

        $rates = [];
        foreach ($configuredRates as $rateKey => $rateValue) {
            $normalizedRateKey = PayrollRateSetting::normalizeRateKey((string) $rateKey);
            if ($normalizedRateKey === '') {
                continue;
            }

            $rates[$normalizedRateKey] = $this->decimalMaxZeroString($rateValue);
        }

        $rates['tax_flat_amount'] = $taxResolution['amount'];

        $overrideRates = data_get($overrides, 'rates', []);
        if (is_array($overrideRates)) {
            foreach ($overrideRates as $rateKey => $rateValue) {
                $normalizedRateKey = PayrollRateSetting::normalizeRateKey((string) $rateKey);
                if ($normalizedRateKey === '') {
                    continue;
                }

                $rates[$normalizedRateKey] = $this->decimalMaxZeroString($rateValue);
            }
        }

        if ($manualOvertimePerHour !== null) {
            $rates['overtime_per_hour'] = $this->decimalMaxZeroString($manualOvertimePerHour);
        }

        // menyusun komponen-komponen gaji dasar yang dihitung dari fakta kehadiran dan rate yang berlaku
        $components = [
            'BASIC_SALARY' => $basicSalary,
            'TH_R' => $this->decimalMaxZeroString(data_get($overrides, 'components.TH_R', data_get($overrides, 'components.th_r', 0))),
            'THR' => $this->decimalMaxZeroString(data_get($overrides, 'components.THR', data_get($overrides, 'components.thr', 0))),
        ];
        if (array_key_exists('overtime_per_minute', $rates)) {
            $components['OVERTIME_PAY'] = $this->decimalMultiplyString($attendance['overtime_minutes'], $rates['overtime_per_minute']);
        } elseif (array_key_exists('overtime_per_hour', $rates)) {
            $components['OVERTIME_PAY'] = $this->decimalMultiplyString($attendance['overtime_hours'], $rates['overtime_per_hour']);
        }

        $overrideComponents = data_get($overrides, 'components', []);
        if (is_array($overrideComponents)) {
            foreach ($overrideComponents as $componentCode => $componentValue) {
                $normalizedComponentCode = strtoupper(trim((string) $componentCode));
                if ($normalizedComponentCode === '') {
                    continue;
                }

                $components[$normalizedComponentCode] = $this->decimalMaxZeroString($componentValue);
            }
        }

        return [
            'salary_date' => $payrollEffectiveDate->toDateString(),
            'employee' => [
                'status' => $resolvedEmployeeStatus,
                'contract_type' => $resolvedContractType,
                'has_npwp' => $employeeTaxProfile['has_npwp'],
                'ptkp_status' => $employeeTaxProfile['ptkp_status'],
                'grade' => (string) data_get($overrides, 'employee.grade', $masterSalary->tier_grade ?? ''),
                'join_date' => (string) data_get($overrides, 'employee.join_date', ''),
                'years_of_service' => max((int) data_get($overrides, 'employee.years_of_service', 0), 0),
                'performance_score' => max((float) data_get($overrides, 'employee.performance_score', $masterSalary->evaluation_score ?? 0), 0),
                'basic_salary' => $basicSalary,
                'annual_bonus_eligible' => $annualBonusEligible,
                'thr_eligible' => $thrEligible,
            ],
            'attendance' => $attendance,
            'rates' => $rates,
            'components' => $components,
            'source' => [
                'type' => (string) data_get($overrides, 'source.type', 'database'),
                'attendance_source' => $attendanceSource,
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'payroll_effective_date' => $payrollEffectiveDate->toDateString(),
                'work_start' => $attendanceFromDb['work_start'],
                'work_end' => $attendanceFromDb['work_end'],
                'work_schedule_source' => $attendanceFromDb['work_schedule_source'],
                'db_summary' => [
                    'presence_records' => $attendanceFromDb['presence_records'],
                    'work_minutes' => $attendanceFromDb['work_minutes'],
                    'approved_overtime_records' => $attendanceFromDb['approved_overtime_records'],
                    'approved_leave_records' => $attendanceFromDb['approved_leave_records'],
                    'period_workdays' => $attendanceFromDb['period_workdays'],
                ],
                'employee_tax_profile' => $employeeTaxProfile,
                'tax_source' => $taxResolution['source'],
                'applied_taxes' => $taxResolution['applied_taxes'],
                'resolved_rate_version_ids' => $configuredRateContext['version_ids'],
                'resolved_rate_versions' => $configuredRateContext['versions'],
                'resolved_tax_version_ids' => $taxResolution['resolved_tax_version_ids'] ?? [],
                'resolved_tax_versions' => $taxResolution['resolved_tax_versions'] ?? [],
            ],
        ];
    }

    // menentukan jenis kontrak karyawan berdasarkan data master salary dan override yang diberikan
    private function resolveEmployeeContractType(MasterSalary $masterSalary, array $overrides): string
    {
        $overrideContractType = strtolower(trim((string) data_get($overrides, 'employee.contract_type', '')));
        if ($overrideContractType !== '') {
            return $this->normalizeEmployeeContractType($overrideContractType);
        }

        $masterSalaryCategory = strtolower(trim((string) ($masterSalary->employee_category ?? '')));
        if ($masterSalaryCategory !== '') {
            return $this->normalizeEmployeeContractType($masterSalaryCategory);
        }

        return 'karyawan_tetap';
    }

    // menormalisasi jenis kontrak karyawan menjadi format standar ('karyawan_tetap' atau 'freelancer')
    private function normalizeEmployeeContractType(string $contractType): string
    {
        $normalized = strtolower(trim($contractType));

        if (in_array($normalized, ['karyawan_tetap', 'tetap', 'pegawai_tetap', 'permanent'], true)) {
            return 'karyawan_tetap';
        }

        if (in_array($normalized, ['freelancer', 'freelance', 'kontrak', 'contract'], true)) {
            return 'freelancer';
        }

        return $normalized;
    }

    // menentukan status karyawan berdasarkan data master salary, jenis kontrak, dan override yang diberikan
    private function resolveEmployeeStatus(MasterSalary $masterSalary, string $contractType, array $overrides): string
    {
        $masterSalaryStatus = strtolower(trim((string) ($masterSalary->status ?? 'active')));
        if (!in_array($masterSalaryStatus, ['active', 'aktif'], true)) {
            return 'nonaktif';
        }

        $overrideStatus = strtolower(trim((string) data_get($overrides, 'employee.status', '')));
        if ($overrideStatus !== '') {
            return $this->normalizeEmployeeStatus($overrideStatus, $contractType);
        }

        return $this->statusFromContractType($contractType) ?? 'tetap';
    }

    /**
     * @param array<string,mixed> $overrides
     */
    private function resolveEmployeeEligibilityFlag(
        MasterSalary $masterSalary,
        array $overrides,
        string $overrideKey,
        string $notesKey,
        bool $default
    ): bool {
        $overrideValue = data_get($overrides, $overrideKey);
        if ($overrideValue !== null) {
            return $this->normalizeBooleanFlag($overrideValue);
        }

        $notes = (string) ($masterSalary->assessment_notes ?? '');
        if ($notes !== '' && preg_match('/'.preg_quote($notesKey, '/').'\s*=\s*(YA|TIDAK|YES|NO|TRUE|FALSE|1|0)/i', $notes, $matches) === 1) {
            return $this->normalizeBooleanFlag($matches[1]);
        }

        return $default;
    }

    // menormalisasi status karyawan menjadi format standar ('aktif', 'nonaktif', 'tetap', atau 'freelance')
    private function normalizeEmployeeStatus(string $status, ?string $contractType = null): string
    {
        $normalized = strtolower(trim($status));
        $contractStatus = $contractType
            ? $this->statusFromContractType($this->normalizeEmployeeContractType($contractType))
            : null;

        if (in_array($normalized, ['aktif', 'active'], true)) {
            return $contractStatus ?? 'aktif';
        }

        if (in_array($normalized, ['nonaktif', 'inactive'], true)) {
            return 'nonaktif';
        }

        if (in_array($normalized, ['tetap', 'karyawan_tetap', 'pegawai_tetap', 'permanent'], true)) {
            return $contractStatus ?? 'tetap';
        }

        if (in_array($normalized, ['freelance', 'freelancer', 'kontrak', 'contract'], true)) {
            return $contractStatus ?? 'freelance';
        }

        return $normalized;
    }

    // menentukan status karyawan berdasarkan jenis kontrak yang diberikan
    private function statusFromContractType(string $contractType): ?string
    {
        return match ($this->normalizeEmployeeContractType($contractType)) {
            'freelancer' => 'freelance',
            'karyawan_tetap' => 'tetap',
            default => null,
        };
    }

    /**
     * @return array{contract_type:string,has_npwp:bool,ptkp_status:string}
     */

    // menentukan profil pajak karyawan berdasarkan data master salary, jenis kontrak, dan override yang diberikan
    private function resolveEmployeeTaxProfile(
        MasterSalary $masterSalary,
        string $resolvedContractType,
        array $overrides
    ): array {
        $profile = null;
        if (Schema::hasTable((new Profile())->getTable())) {
            $profile = Profile::query()
                ->where('id_user', (string) $masterSalary->id_user)
                ->first(['npwp_number', 'ptkp_status']);
        }

        $hasNpwpOverride = data_get($overrides, 'employee.has_npwp');
        $hasNpwp = $hasNpwpOverride !== null
            ? $this->normalizeBooleanFlag($hasNpwpOverride)
            : trim((string) ($profile?->npwp_number ?? '')) !== '';

        $rawPtkpStatus = (string) data_get(
            $overrides,
            'employee.ptkp_status',
            (string) ($profile?->ptkp_status ?? CompanyTax::PTKP_SCOPE_TK0)
        );
        $ptkpStatus = CompanyTax::normalizePtkpScope($rawPtkpStatus);
        if ($ptkpStatus === CompanyTax::PTKP_SCOPE_ALL) {
            $ptkpStatus = CompanyTax::PTKP_SCOPE_TK0;
        }

        return [
            'contract_type' => $this->normalizeEmployeeContractType($resolvedContractType),
            'has_npwp' => $hasNpwp,
            'ptkp_status' => $ptkpStatus,
        ];
    }

    /**
     * @return array{
     *     definitions:array<int,array<string,mixed>>,
     *     blocked_rules:array<int,array<string,mixed>>,
     *     rule_version_map?:array<string,mixed>
     * }
     *
     * @throws \Illuminate\Validation\ValidationException
     */

    // memuat definisi rule ACTIVE dari database, memvalidasi status dan dependensi rate, -
    // - dan mengembalikan array berisi definisi yang valid dan rule yang diblokir
    protected function loadActiveRuleDefinitions(?Carbon $salaryDate = null): array
    {
        $salaryDate ??= Carbon::now(PayrollRateSetting::businessTimezone());
        $effectiveDate = $salaryDate->toDateString();

        $rules = RuleVersion::query()
            ->where('status', RuleVersion::STATUS_ACTIVE)
            ->orderBy('id')
            ->get();

        if ($rules->isEmpty()) {
            throw ValidationException::withMessages([
                'rules' => ['Belum ada rule ACTIVE. Aktifkan rule terlebih dahulu di repositori rules.'],
            ]);
        }

        $activeComponentCodes = SalaryComponent::query()
            ->where('is_active', true)
            ->pluck('component_code')
            ->map(fn ($code) => strtoupper(trim((string) $code)))
            ->filter()
            ->unique()
            ->values();

        $validRules = [];
        $blockedRules = [];

        // memvalidasi setiap rule ACTIVE, memeriksa status approval, -
        // - tanggal berlaku, action.code, dan dependensi rate
        foreach ($rules as $ruleVersion) {
            $definition = is_array($ruleVersion->definition) ? $ruleVersion->definition : [];
            $actionCode = strtoupper(trim((string) data_get($definition, 'action.code', '')));

            if ($ruleVersion->approval_status !== RuleVersion::APPROVAL_APPROVED) {
                $blockedRules[] = [
                    'rule_version_id' => $ruleVersion->id,
                    'reason' => 'Rule ACTIVE belum berstatus APPROVED.',
                    'action_code' => $actionCode,
                    'missing_rate_keys' => [],
                ];
                continue;
            }

            if (!$this->ruleDefinitionAppliesAt($definition, $salaryDate)) {
                $blockedRules[] = [
                    'rule_version_id' => $ruleVersion->id,
                    'reason' => "Rule ACTIVE tidak berlaku pada tanggal {$effectiveDate}.",
                    'action_code' => $actionCode,
                    'missing_rate_keys' => [],
                ];
                continue;
            }

            if ($actionCode === '' || !$activeComponentCodes->contains($actionCode)) {
                $blockedRules[] = [
                    'rule_version_id' => $ruleVersion->id,
                    'reason' => 'action.code tidak aktif atau tidak terdaftar di salary_components.',
                    'action_code' => $actionCode,
                    'missing_rate_keys' => [],
                ];
                continue;
            }

            $missingRateKeys = $this->ruleRateDependencyService->missingActiveRateKeys($definition, $salaryDate);
            if (!empty($missingRateKeys)) {
                $blockedRules[] = [
                    'rule_version_id' => $ruleVersion->id,
                    'reason' => 'Dependency rate tidak memiliki versi ACTIVE.',
                    'action_code' => $actionCode,
                    'missing_rate_keys' => $missingRateKeys,
                ];

                AuditLogger::log(
                    null,
                    'RULE_DEPENDENCY_INVALID',
                    $ruleVersion->id,
                    ['definition' => $definition],
                    ['missing_rate_keys' => $missingRateKeys],
                    "Rule dependency invalid at runtime: {$ruleVersion->id}",
                    [
                        'rate_key' => $missingRateKeys[0] ?? null,
                        'reason' => 'Runtime validation failed: no ACTIVE rate version found.',
                    ]
                );

                AuditLogger::log(
                    null,
                    'RULE_EXECUTE_BLOCKED_BY_INACTIVE_RATE',
                    $ruleVersion->id,
                    ['definition' => $definition],
                    ['missing_rate_keys' => $missingRateKeys],
                    "Rule execution blocked for RuleVersion#{$ruleVersion->id}",
                    [
                        'rate_key' => $missingRateKeys[0] ?? null,
                        'reason' => 'Rule skipped because dependency rate is inactive/unavailable.',
                    ]
                );
                continue;
            }

            $activeRateVersions = $this->ruleRateDependencyService->activeRateVersionsByKey($definition, $salaryDate);
            foreach ($activeRateVersions as $rateKey => $activeRateVersion) {
                AuditLogger::log(
                    null,
                    'RULE_EXECUTE_WITH_RATE_VERSION',
                    $ruleVersion->id,
                    ['definition' => $definition],
                    [
                        'rate_key' => $rateKey,
                        'rate_version_id' => $activeRateVersion->rate_setting_id,
                        'rate_value' => $activeRateVersion->rate_value,
                        'rate_version' => $activeRateVersion->version,
                    ],
                    "Rule runtime resolved ACTIVE rate {$rateKey} v{$activeRateVersion->version}.",
                    [
                        'rate_key' => $rateKey,
                        'rate_version_id' => $activeRateVersion->rate_setting_id,
                        'new_value' => $activeRateVersion->rate_value,
                        'reason' => 'Runtime rate resolution by active version.',
                    ]
                );
            }

            $validRules[] = $ruleVersion;
        }

        // jika tidak ada rule ACTIVE yang valid maka lemparkan exception dengan detail alasan pemblokiran
        if (empty($validRules)) {
            $blockedReason = collect($blockedRules)
                ->map(function (array $blockedRule): string {
                    $missingKeys = $blockedRule['missing_rate_keys'] ?? [];
                    $missingKeysLabel = empty($missingKeys) ? '-' : implode(', ', $missingKeys);
                    return "RuleVersion#{$blockedRule['rule_version_id']}: {$blockedRule['reason']} ({$missingKeysLabel})";
                })
                ->values()
                ->implode(' | ');

            $message = 'Tidak ada rule ACTIVE yang executable.';
            if ($blockedReason !== '') {
                $message .= ' Detail block: ' . $blockedReason . '.';
            }

            throw ValidationException::withMessages([
                'rules' => [
                    $message,
                ],
            ]);
        }

        // mengurutkan rule ACTIVE yang valid berdasarkan prioritas dan ID-
        // - untuk memastikan urutan eksekusi yang konsisten
        $sortedRules = collect($validRules)
            ->sort(function (RuleVersion $leftRule, RuleVersion $rightRule) {
                $leftDefinition = is_array($leftRule->definition) ? $leftRule->definition : [];
                $rightDefinition = is_array($rightRule->definition) ? $rightRule->definition : [];

                $priorityComparison = $this->resolveRulePriorityRank($leftDefinition) <=> $this->resolveRulePriorityRank($rightDefinition);
                if ($priorityComparison !== 0) {
                    return $priorityComparison;
                }

                // Fallback deterministik agar urutan eksekusi tidak berubah-ubah.
                return ((int) $leftRule->id) <=> ((int) $rightRule->id);
            })
            ->values();

        // membangun array definisi rule yang akan dikirim ke rule engine Go
        $definitions = $sortedRules
            ->map(function (RuleVersion $ruleVersion) {
                $definition = is_array($ruleVersion->definition) ? $ruleVersion->definition : [];

                if (isset($definition['action']['code']) && is_string($definition['action']['code'])) {
                    $definition['action']['code'] = strtoupper(trim($definition['action']['code']));
                }

                $definition['meta'] = is_array($definition['meta'] ?? null)
                    ? $definition['meta']
                    : [];
                $definition['meta']['rule_version_id'] = (int) $ruleVersion->id;
                $definition['meta']['rule_id'] = (int) $ruleVersion->rule_id;
                $definition['meta']['version'] = (int) $ruleVersion->version;

                return $definition;
            })
            ->values()
            ->all();

        return [
            'definitions' => $definitions,
            'blocked_rules' => $blockedRules,
            'rule_version_map' => $this->buildRuleVersionSourceMap($sortedRules),
        ];
    }

    /**
     * @param Collection<int,RuleVersion> $sortedRules
     * @return array{
     *     by_zero_based_index:array<int,int>,
     *     by_one_based_index:array<int,int>,
     *     by_rule_version_id:array<int,int>,
     *     by_action_code:array<string,int>
     * }
     */

    // membangun peta sumber rule version untuk memetakan indeks, ID, dan action.code ke rule version ID
    private function buildRuleVersionSourceMap(Collection $sortedRules): array
    {
        $byZeroBasedIndex = [];
        $byOneBasedIndex = [];
        $byRuleVersionId = [];
        $actionCodeBuckets = [];

        foreach ($sortedRules->values() as $index => $ruleVersion) {
            $ruleVersionId = (int) $ruleVersion->id;
            $byZeroBasedIndex[$index] = $ruleVersionId;
            $byOneBasedIndex[$index + 1] = $ruleVersionId;
            $byRuleVersionId[$ruleVersionId] = $ruleVersionId;

            $definition = is_array($ruleVersion->definition) ? $ruleVersion->definition : [];
            $actionCode = strtoupper(trim((string) data_get($definition, 'action.code', '')));
            if ($actionCode !== '') {
                $actionCodeBuckets[$actionCode] ??= [];
                $actionCodeBuckets[$actionCode][] = $ruleVersionId;
            }
        }

        $byActionCode = [];
        foreach ($actionCodeBuckets as $actionCode => $ruleVersionIds) {
            if (count($ruleVersionIds) === 1) {
                $byActionCode[$actionCode] = $ruleVersionIds[0];
            }
        }

        return [
            'by_zero_based_index' => $byZeroBasedIndex,
            'by_one_based_index' => $byOneBasedIndex,
            'by_rule_version_id' => $byRuleVersionId,
            'by_action_code' => $byActionCode,
        ];
    }

    /**
     * @param array<string,mixed> $ruleSourceMap
     */

    // menentukan ID rule version yang sesuai untuk komponen tertentu berdasarkan indeks,-
    // - ID, atau action.code dari rule source
    private function resolveComponentSourceRuleVersionId(mixed $component, int $rawSourceRule, string $actionCode, array $ruleSourceMap): int
    {
        if ($ruleSourceMap === []) {
            return $rawSourceRule;
        }

        $byRuleVersionId = (array) ($ruleSourceMap['by_rule_version_id'] ?? []);
        $explicitRuleVersionId = (int) (
            data_get($component, 'rule_version_id')
            ?? data_get($component, 'source_rule_version_id')
            ?? data_get($component, 'meta.rule_version_id')
            ?? data_get($component, 'metadata.rule_version_id')
            ?? 0
        );
        if ($explicitRuleVersionId > 0 && isset($byRuleVersionId[$explicitRuleVersionId])) {
            return (int) $byRuleVersionId[$explicitRuleVersionId];
        }

        // jika action.code diberikan, periksa apakah ada rule version ID yang sesuai di peta sumber
        $byActionCode = (array) ($ruleSourceMap['by_action_code'] ?? []);
        if ($actionCode !== '' && isset($byActionCode[$actionCode])) {
            return (int) $byActionCode[$actionCode];
        }

        // jika rawSourceRule adalah indeks berbasis 1, periksa peta sumber by_one_based_index
        $byOneBasedIndex = (array) ($ruleSourceMap['by_one_based_index'] ?? []);
        if (isset($byOneBasedIndex[$rawSourceRule])) {
            return (int) $byOneBasedIndex[$rawSourceRule];
        }

        // jika rawSourceRule adalah indeks berbasis 0, periksa peta sumber by_zero_based_index
        $byZeroBasedIndex = (array) ($ruleSourceMap['by_zero_based_index'] ?? []);
        if (isset($byZeroBasedIndex[$rawSourceRule])) {
            return (int) $byZeroBasedIndex[$rawSourceRule];
        }

        return $rawSourceRule;
    }

    // memeriksa apakah definisi rule berlaku pada tanggal gaji yang diberikan berdasarkan-
    // - tanggal efektif dan tanggal berakhir
    private function ruleDefinitionAppliesAt(array $definition, Carbon $salaryDate): bool
    {
        $effectiveDate = $salaryDate->toDateString();
        $startsAt = data_get($definition, 'meta.effective_date');
        $endsAt = data_get($definition, 'meta.end_date');

        try {
            if (!blank($startsAt) && Carbon::parse((string) $startsAt)->toDateString() > $effectiveDate) {
                return false;
            }

            if (!blank($endsAt) && Carbon::parse((string) $endsAt)->toDateString() < $effectiveDate) {
                return false;
            }
        } catch (\Throwable) {
            return false;
        }

        return true;
    }

    /**
     * Rank prioritas rule untuk urutan eksekusi.
     * HIGH dijalankan lebih dulu, lalu NORMAL, lalu LOW.
     */

    // menentukan peringkat prioritas rule untuk urutan eksekusi. HIGH dijalankan lebih dulu,-
    // - lalu NORMAL, lalu LOW.
    private function resolveRulePriorityRank(array $definition): int
    {
        $priority = strtoupper(trim((string) data_get($definition, 'meta.priority', 'NORMAL')));

        return match ($priority) {
            'HIGH' => 0,
            'LOW' => 2,
            default => 1,
        };
    }

    // memuat peta komponen gaji aktif dari database berdasarkan kode komponen yang diberikan
    protected function loadActiveComponentMap(Collection $codes): Collection
    {
        if ($codes->isEmpty()) {
            return collect();
        }

        return SalaryComponent::query()
            ->whereIn('component_code', $codes->all())
            ->where('is_active', true)
            ->get()
            ->keyBy(fn ($item) => strtoupper(trim((string) $item->component_code)))
            ->toBase();
    }

    // memuat peta komponen gaji dari database berdasarkan kode komponen yang diberikan-
    // - tanpa memeriksa status aktif
    protected function loadComponentMap(Collection $codes): Collection
    {
        if ($codes->isEmpty()) {
            return collect();
        }

        return SalaryComponent::query()
            ->whereIn('component_code', $codes->all())
            ->get()
            ->keyBy(fn ($item) => strtoupper(trim((string) $item->component_code)))
            ->toBase();
    }

    private function componentTypesPayload(Collection $componentMap): array
    {
        return $componentMap
            ->mapWithKeys(function ($component): array {
                $code = strtoupper(trim((string) ($component->component_code ?? '')));
                $type = strtoupper(trim((string) ($component->component_type ?? '')));

                if ($code === '' || !in_array($type, ['EARNING', 'DEDUCTION'], true)) {
                    return [];
                }

                return [$code => $type];
            })
            ->all();
    }

    /**
     * @param array<int,array<string,mixed>> $definitions
     * @return array<int,string>
     */

    //mengecek apakah ada formula RATES.TAX_FLAT_AMOUNT di definitions
    private function extractTaxActionCodes(array $definitions): array
    {
        return collect($definitions)
            ->filter(fn ($definition) => is_array($definition))
            ->filter(function (array $definition) {
                $formula = strtoupper((string) data_get($definition, 'action.formula', ''));
                return str_contains($formula, 'RATES.TAX_FLAT_AMOUNT');
            })
            ->map(fn (array $definition) => strtoupper(trim((string) data_get($definition, 'action.code', ''))))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    //menghitung taxable income dari komponen-komponen yang ada
    private function calculateTaxableIncomeFromComponents(
        mixed $basicSalary,
        Collection $engineComponents,
        Collection $componentMap
    ): string {
        $taxableEarnings = $this->decimalMaxZero($basicSalary);

        $additionalTaxable = $engineComponents
            ->reduce(function (BigDecimal $carry, $component) use ($componentMap) {
                $code = strtoupper(trim((string) data_get($component, 'code', '')));
                $amount = $this->decimalMaxZero(data_get($component, 'amount', 0));
                $mapped = $componentMap->get($code);

                if (!$mapped) {
                    return $carry;
                }

                $type = $this->resolveComponentType($mapped, $code);
                $isTaxable = (bool) ($mapped->is_taxable ?? false);

                if ($type !== 'EARNING' || !$isTaxable) {
                    return $carry;
                }

                return $carry->plus($amount);
            }, BigDecimal::zero());

        return $this->decimalMoneyString($taxableEarnings->plus($additionalTaxable));
    }

    // menentukan tanggal gaji yang berlaku berdasarkan fakta yang diberikan-
    // - dengan fallback ke tanggal saat ini jika tidak ada tanggal yang valid
    private function resolveSalaryDate(array $facts): Carbon
    {
        $candidate = (string) (
            data_get(
                $facts,
                'source.payroll_effective_date',
                data_get($facts, 'salary_date', data_get($facts, 'source.period_end', ''))
            )
        );

        try {
            if (trim($candidate) !== '') {
                return Carbon::parse($candidate);
            }
        } catch (\Throwable) {
            // ignore invalid date and fallback to now
        }

        return Carbon::now(PayrollRateSetting::businessTimezone());
    }

    // menentukan jenis komponen gaji (EARNING atau DEDUCTION) berdasarkan data komponen dari database.
    private function resolveComponentType(?object $component, string $code): string
    {
        $type = strtoupper(trim((string) ($component?->component_type ?? '')));

        return in_array($type, ['EARNING', 'DEDUCTION'], true) ? $type : 'UNKNOWN';
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */

    // menentukan periode penggajian berdasarkan data master salary dan tanggal gaji yang diberikan,-
    // - dengan fallback ke awal dan akhir bulan jika tidak ada konfigurasi yang valid
    private function resolvePayrollPeriod(MasterSalary $masterSalary, Carbon $salaryDate): array
    {
        $fallbackStart = $salaryDate->copy()->startOfMonth()->startOfDay();
        $fallbackEnd = $salaryDate->copy()->endOfMonth()->endOfDay();

        $periodStart = $fallbackStart;
        $periodEnd = $fallbackEnd;

        if ($masterSalary->period_start && $masterSalary->period_end) {
            $configuredStart = Carbon::parse($masterSalary->period_start)->startOfDay();
            $configuredEnd = Carbon::parse($masterSalary->period_end)->endOfDay();

            if ($salaryDate->betweenIncluded($configuredStart, $configuredEnd)
                || $salaryDate->isSameMonth($configuredEnd)
            ) {
                $periodStart = $configuredStart;
                $periodEnd = $configuredEnd;
            }
        }

        if ($periodEnd->lt($periodStart)) {
            $periodStart = $fallbackStart;
            $periodEnd = $fallbackEnd;
        }

        return [$periodStart, $periodEnd];
    }

    /**
     * @return array<string, string>
     */

    // memuat dan menormalisasi rate payroll yang dikonfigurasi di database untuk tanggal gaji yang diberikan,-
    // - mengembalikan array dengan rate_key sebagai kunci dan nilai rate yang dinormalisasi sebagai nilai
    private function resolveConfiguredPayrollRates(Carbon $salaryDate): array
    {
        return $this->resolveConfiguredPayrollRateContext($salaryDate)['values'];
    }

    /** @return array{values:array<string,string>,version_ids:array<int,int>,versions:array<int,array<string,mixed>>} */
    private function resolveConfiguredPayrollRateContext(Carbon $salaryDate): array
    {
        if (!Schema::hasTable('payroll_rate_settings')) {
            return ['values' => [], 'version_ids' => [], 'versions' => []];
        }

        // memuat semua rate payroll yang berlaku pada tanggal gaji yang diberikan,-
        // - mengurutkan berdasarkan versi dan tanggal persetujuan
        $rows = PayrollRateSetting::query()
            ->usableAt($salaryDate)
            ->when(
                PayrollRateSetting::tableHasColumn('version'),
                fn ($query) => $query->orderByDesc('version')
            )
            ->when(
                PayrollRateSetting::tableHasColumn('approved_at'),
                fn ($query) => $query->orderByDesc('approved_at')
            )
            ->orderByDesc('rate_setting_id')
            ->get(['rate_setting_id', 'rate_key', 'rate_value', 'unit', 'version', 'effective_from', 'effective_until']);

        $resolved = [];
        $versionIds = [];
        $versions = [];
        foreach ($rows as $row) {
            $rateKey = PayrollRateSetting::normalizeRateKey((string) ($row->rate_key ?? ''));
            if ($rateKey === '' || array_key_exists($rateKey, $resolved)) {
                continue;
            }

            if ($row->rate_value === null) {
                continue;
            }

            $sourceUnit = PayrollRateSetting::normalizeUnit((string) ($row->unit ?? ''));
            $normalizedValue = $this->normalizeConfiguredRateValueByKey(
                $rateKey,
                $row->rate_value,
                $sourceUnit
            );

            $resolved[$rateKey] = $normalizedValue;
            $versionId = (int) $row->rate_setting_id;
            $versionIds[] = $versionId;
            $versions[] = [
                'rate_version_id' => $versionId,
                'rate_key' => $rateKey,
                'version' => (int) ($row->version ?? 0),
                'value' => $normalizedValue,
                'unit' => PayrollRateSetting::normalizeUnit((string) ($row->unit ?? '')),
                'effective_from' => $row->effective_from?->toDateString(),
                'effective_until' => $row->effective_until?->toDateString(),
            ];
        }

        sort($versionIds, SORT_NUMERIC);
        usort($versions, fn (array $left, array $right) => $left['rate_version_id'] <=> $right['rate_version_id']);
        return ['values' => $resolved, 'version_ids' => array_values(array_unique($versionIds)), 'versions' => $versions];
    }

    // menormalisasi nilai rate yang dikonfigurasi berdasarkan rate_key dan unit sumber,-
    // - mengembalikan nilai yang dinormalisasi dalam unit kanonik
    private function normalizeConfiguredRateValueByKey(string $rateKey, mixed $rateValue, string $sourceUnit): string
    {
        $normalizedKey = PayrollRateSetting::normalizeRateKey($rateKey);
        $targetUnit = PayrollRateSetting::canonicalUnitForRateKey($normalizedKey);
        $safeValue = $this->decimalMaxZeroString($rateValue);

        if ($targetUnit === null) {
            return $safeValue;
        }

        $effectiveSourceUnit = $sourceUnit !== ''
            ? $sourceUnit
            : $targetUnit;

        return $this->convertRateUnitValue($safeValue, $effectiveSourceUnit, $targetUnit);
    }

    // mengonversi nilai rate dari satu unit ke unit lain, menggunakan basis konversi kanonik
    private function convertRateUnitValue(mixed $value, string $fromUnit, string $toUnit): string
    {
        $safeValue = $this->decimalMaxZero($value);
        if (!$safeValue->isGreaterThan(BigDecimal::zero())) {
            return '0';
        }

        if ($fromUnit === $toUnit) {
            return $this->decimalString($safeValue);
        }

        // Canonical conversion basis:
        // 1 day = 8 hours, 1 hour = 60 minutes.
        $minutesPerHour = '60';
        $minutesPerDay = '480';

        $toPerMinute = match ($fromUnit) {
            PayrollRateSetting::UNIT_IDR_PER_MINUTE => $safeValue,
            PayrollRateSetting::UNIT_IDR_PER_HOUR => $this->decimalDivide($safeValue, $minutesPerHour),
            PayrollRateSetting::UNIT_IDR_PER_DAY => $this->decimalDivide($safeValue, $minutesPerDay),
            default => $safeValue,
        };

        $converted = match ($toUnit) {
            PayrollRateSetting::UNIT_IDR_PER_MINUTE => $toPerMinute,
            PayrollRateSetting::UNIT_IDR_PER_HOUR => $toPerMinute->multipliedBy($minutesPerHour),
            PayrollRateSetting::UNIT_IDR_PER_DAY => $toPerMinute->multipliedBy($minutesPerDay),
            default => $safeValue,
        };

        return $this->decimalString($converted);
    }

    /**
     * Resolve tax amount priority:
     * 1) manual override in request payload
     * 2) active company_taxes effective for salary date
     * 3) if no active company_taxes, default to 0 (do not fallback to master_salary.pph21)
     *
     * @return array{amount:float,source:string,applied_taxes:array<int,array<string,mixed>>}
     */

    // menghitung jumlah pajak flat berdasarkan prioritas: 1) manual override, 2) company_taxes aktif,-
    // - 3) default ke 0
    private function resolveTaxFlatAmount(
        MasterSalary $masterSalary,
        Carbon $salaryDate,
        mixed $baseIncome,
        array $overrides,
        array $employeeTaxContext = []
    ): array {
        $manualTax = data_get($overrides, 'rates.tax_flat_amount');
        if ($manualTax !== null) {
            return [
                'amount' => $this->decimalMaxZeroString($manualTax),
                'source' => 'manual_override',
                'applied_taxes' => [],
                'resolved_tax_version_ids' => [],
                'resolved_tax_versions' => [],
            ];
        }

        // jika tidak ada manual override, periksa apakah ada company_taxes yang aktif dan berlaku-
        // - pada tanggal gaji
        $taxFromCompany = $this->calculateTaxFromCompanyTaxes($salaryDate, $baseIncome, $employeeTaxContext);
        $hasActiveCompanyTaxes = (bool) ($taxFromCompany['has_active_taxes'] ?? false);
        $taxAmountFromCompany = $this->decimalMaxZeroString($taxFromCompany['amount'] ?? 0);

        if ($hasActiveCompanyTaxes) {
            return [
                'amount' => $taxAmountFromCompany,
                'source' => $this->decimalGreaterThanZero($taxAmountFromCompany) ? 'company_taxes' : 'company_taxes_filtered_zero',
                'applied_taxes' => $taxFromCompany['applied_taxes'],
                'resolved_tax_version_ids' => $taxFromCompany['resolved_tax_version_ids'] ?? [],
                'resolved_tax_versions' => $taxFromCompany['resolved_tax_versions'] ?? [],
            ];
        }

        return [
            'amount' => '0',
            'source' => 'no_company_taxes',
            'applied_taxes' => [],
            'resolved_tax_version_ids' => [],
            'resolved_tax_versions' => [],
        ];
    }

    /**
     * @return array{amount:float,applied_taxes:array<int,array<string,mixed>>,has_active_taxes:bool}
     */

    //menghitung pajak dari company_taxes yang aktif dan berlaku pada tanggal gaji
    protected function calculateTaxFromCompanyTaxes(
        Carbon $salaryDate,
        mixed $baseIncome,
        array $employeeTaxContext = []
    ): array
    {
        $baseIncome = $this->decimalMaxZero($baseIncome);
        $resolvedTaxContext = $this->extractEmployeeTaxContext($employeeTaxContext);

        // ambil semua company_taxes yang aktif dan berlaku pada tanggal gaji
        $taxes = CompanyTax::query()
            ->where('is_active', true)
            ->where(function ($query) use ($salaryDate) {
                $query->whereNull('effective_date')
                    ->orWhereDate('effective_date', '<=', $salaryDate->toDateString());
            })
            ->where(function ($query) use ($salaryDate) {
                $query->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $salaryDate->toDateString());
            })
            ->orderBy('tax_type')
            ->orderByRaw('COALESCE(income_min, 0) ASC')
            ->get();

        // jika tidak ada company_taxes yang aktif, maka pajak default adalah 0
        if ($taxes->isEmpty()) {
            return [
                'amount' => '0',
                'applied_taxes' => [],
                'has_active_taxes' => false,
                'resolved_tax_version_ids' => [],
                'resolved_tax_versions' => [],
            ];
        }

        $resolvedTaxVersions = $taxes->map(fn (CompanyTax $tax) => [
            'tax_version_id' => (int) $tax->tax_id,
            'tax_code' => (string) $tax->tax_code,
            'version' => (int) ($tax->version ?? 0),
            'effective_from' => $tax->effective_date?->toDateString(),
            'effective_until' => $tax->end_date?->toDateString(),
        ])->sortBy('tax_version_id')->values()->all();
        $resolvedTaxVersionIds = collect($resolvedTaxVersions)->pluck('tax_version_id')->all();

        // jika baseIncome <= 0, maka pajak adalah 0
        if (!$baseIncome->isGreaterThan(BigDecimal::zero())) {
            return [
                'amount' => '0',
                'applied_taxes' => [],
                'has_active_taxes' => true,
                'resolved_tax_version_ids' => $resolvedTaxVersionIds,
                'resolved_tax_versions' => $resolvedTaxVersions,
            ];
        }

        // filter company_taxes yang berlaku untuk employee berdasarkan context (contract_type, has_npwp, ptkp_status)
        $applicableTaxes = $taxes
            ->filter(fn ($tax) => $this->isTaxApplicableToEmployee($tax, $resolvedTaxContext))
            ->values();

        // jika tidak ada company_taxes yang berlaku untuk employee, maka pajak adalah 0
        if ($applicableTaxes->isEmpty()) {
            return [
                'amount' => '0',
                'applied_taxes' => [],
                'has_active_taxes' => true,
                'resolved_tax_version_ids' => $resolvedTaxVersionIds,
                'resolved_tax_versions' => $resolvedTaxVersions,
            ];
        }

        $total = BigDecimal::zero();
        $applied = [];

        //menghitung pajak progressive
        $progressiveGroups = $applicableTaxes
            ->where('calculation_method', 'PROGRESSIVE')
            ->groupBy(fn ($tax) => strtoupper((string) $tax->tax_type));

        foreach ($progressiveGroups as $taxType => $brackets) {
            $sortedBrackets = $brackets->sort(function ($left, $right): int {
                return $this->decimalMaxZero($left->income_min ?? 0)
                    ->compareTo($this->decimalMaxZero($right->income_min ?? 0));
            });

            foreach ($sortedBrackets as $tax) {
                $min = $this->decimalMaxZero($tax->income_min ?? 0);
                $max = $tax->income_max !== null ? $this->decimalMaxZero($tax->income_max) : null;
                $rate = $this->decimalMaxZero($tax->tax_rate ?? 0);

                if (!$rate->isGreaterThan(BigDecimal::zero()) || $baseIncome->isLessThanOrEqualTo($min)) {
                    continue;
                }

                $upperBound = $max === null || $baseIncome->isLessThan($max) ? $baseIncome : $max;
                $taxable = $upperBound->minus($min);
                if (!$taxable->isGreaterThan(BigDecimal::zero())) {
                    continue;
                }

                $amount = $taxable->multipliedBy($rate)->dividedBy('100');
                if (!$amount->isGreaterThan(BigDecimal::zero())) {
                    continue;
                }

                $total = $total->plus($amount);
                $applied[] = [
                    'tax_code' => (string) $tax->tax_code,
                    'tax_version_id' => (int) $tax->tax_id,
                    'tax_version' => (int) ($tax->version ?? 0),
                    'tax_type' => $taxType,
                    'method' => 'PROGRESSIVE',
                    'rate' => $this->decimalString($rate),
                    'employment_scope' => CompanyTax::normalizeEmploymentScope((string) ($tax->employment_scope ?? '')),
                    'npwp_scope' => CompanyTax::normalizeNpwpScope((string) ($tax->npwp_scope ?? '')),
                    'ptkp_scope' => CompanyTax::normalizePtkpScope((string) ($tax->ptkp_scope ?? '')),
                    'taxable_base' => $this->decimalMoneyString($taxable),
                    'amount' => $this->decimalMoneyString($amount),
                ];
            }
        }

        //menghitung pajak non-progressive
        $nonProgressiveTaxes = $applicableTaxes->where('calculation_method', '!=', 'PROGRESSIVE');
        foreach ($nonProgressiveTaxes as $tax) {
            $method = strtoupper((string) $tax->calculation_method);
            $rate = $this->decimalMaxZero($tax->tax_rate ?? 0);
            $min = $this->decimalMaxZero($tax->income_min ?? 0);
            $max = $tax->income_max !== null ? $this->decimalMaxZero($tax->income_max) : null;

            $amount = BigDecimal::zero();
            $taxableBase = BigDecimal::zero();

            if ($method === 'FIXED') {
                if ($this->isIncomeInRange($baseIncome, $min, $max)) {
                    $amount = $rate;
                    $taxableBase = $baseIncome;
                }
            } elseif ($method === 'PERCENTAGE') {
                if ($this->isIncomeInRange($baseIncome, $min, $max)) {
                    $taxableBase = $baseIncome;
                    $amount = $taxableBase->multipliedBy($rate)->dividedBy('100');
                }
            }
            // elseif ($method === 'GROSS_UP') {
            //     $taxableBase = $this->calculateTaxableBaseByBracket($baseIncome, $min, $max);
            //     $amount = $taxableBase * ($rate / 100);
            // }

            if (!$amount->isGreaterThan(BigDecimal::zero())) {
                continue;
            }

            $total = $total->plus($amount);
            $applied[] = [
                'tax_code' => (string) $tax->tax_code,
                'tax_version_id' => (int) $tax->tax_id,
                'tax_version' => (int) ($tax->version ?? 0),
                'tax_type' => strtoupper((string) $tax->tax_type),
                'method' => $method,
                'rate' => $this->decimalString($rate),
                'employment_scope' => CompanyTax::normalizeEmploymentScope((string) ($tax->employment_scope ?? '')),
                'npwp_scope' => CompanyTax::normalizeNpwpScope((string) ($tax->npwp_scope ?? '')),
                'ptkp_scope' => CompanyTax::normalizePtkpScope((string) ($tax->ptkp_scope ?? '')),
                'taxable_base' => $this->decimalMoneyString($taxableBase),
                'amount' => $this->decimalMoneyString($amount),
            ];
        }

        return [
            'amount' => $this->decimalMaxZeroString($total),
            'applied_taxes' => $applied,
            'has_active_taxes' => true,
            'resolved_tax_version_ids' => $resolvedTaxVersionIds,
            'resolved_tax_versions' => $resolvedTaxVersions,
        ];
    }

    //mengecek apakah income berada dalam range min dan max
    private function isIncomeInRange(BigDecimal $income, BigDecimal $min, ?BigDecimal $max): bool
    {
        if ($income->isLessThan($min)) {
            return false;
        }

        if ($max !== null && $income->isGreaterThan($max)) {
            return false;
        }

        return true;
    }

    //menghitung taxable base untuk pajak gross up berdasarkan bracket min dan max
    private function calculateTaxableBaseByBracket(BigDecimal $income, BigDecimal $min, ?BigDecimal $max): BigDecimal
    {
        if ($income->isLessThanOrEqualTo($min)) {
            return BigDecimal::zero();
        }

        $upperBound = $max === null || $income->isLessThan($max) ? $income : $max;
        $taxable = $upperBound->minus($min);

        return $taxable->isLessThan(BigDecimal::zero()) ? BigDecimal::zero() : $taxable;
    }

    /**
     * @param array<string,mixed> $facts
     * @return array{contract_type:string,has_npwp:bool,ptkp_status:string}
     */

    //mengambil konteks pajak karyawan dari data facts
    private function extractEmployeeTaxContext(array $facts): array
    {
        $contractType = $this->normalizeEmployeeContractType(
            (string) data_get(
                $facts,
                'employee.contract_type',
                (string) data_get($facts, 'contract_type', 'karyawan_tetap')
            )
        );

        $hasNpwp = $this->normalizeBooleanFlag(
            data_get($facts, 'employee.has_npwp', data_get($facts, 'has_npwp', false))
        );

        $ptkpStatus = CompanyTax::normalizePtkpScope(
            (string) data_get(
                $facts,
                'employee.ptkp_status',
                (string) data_get($facts, 'ptkp_status', CompanyTax::PTKP_SCOPE_TK0)
            )
        );
        if ($ptkpStatus === CompanyTax::PTKP_SCOPE_ALL) {
            $ptkpStatus = CompanyTax::PTKP_SCOPE_TK0;
        }

        return [
            'contract_type' => $contractType,
            'has_npwp' => $hasNpwp,
            'ptkp_status' => $ptkpStatus,
        ];
    }

    /**
     * @param array{contract_type:string,has_npwp:bool,ptkp_status:string} $employeeTaxContext
     */

    //mengecek apakah company_tax berlaku untuk karyawan berdasarkan konteks pajak karyawan
    private function isTaxApplicableToEmployee(CompanyTax $tax, array $employeeTaxContext): bool
    {
        $employmentScope = CompanyTax::normalizeEmploymentScope((string) ($tax->employment_scope ?? ''));
        $npwpScope = CompanyTax::normalizeNpwpScope((string) ($tax->npwp_scope ?? ''));
        $ptkpScope = CompanyTax::normalizePtkpScope((string) ($tax->ptkp_scope ?? ''));

        return $this->taxMatchesEmploymentScope($employmentScope, $employeeTaxContext['contract_type'])
            && $this->taxMatchesNpwpScope($npwpScope, $employeeTaxContext['has_npwp'])
            && $this->taxMatchesPtkpScope($ptkpScope, $employeeTaxContext['ptkp_status']);
    }

    //mengecek apakah employment_scope pada company_tax sesuai dengan contract_type karyawan
    private function taxMatchesEmploymentScope(string $employmentScope, string $contractType): bool
    {
        if ($employmentScope === CompanyTax::EMPLOYMENT_SCOPE_ALL) {
            return true;
        }

        $resolvedContractType = $this->normalizeEmployeeContractType($contractType);
        if ($employmentScope === CompanyTax::EMPLOYMENT_SCOPE_PERMANENT) {
            return $resolvedContractType === 'karyawan_tetap';
        }

        if ($employmentScope === CompanyTax::EMPLOYMENT_SCOPE_FREELANCER) {
            return $resolvedContractType === 'freelancer';
        }

        return true;
    }

    //mengecek apakah npwp_scope pada company_tax sesuai dengan has_npwp karyawan
    private function taxMatchesNpwpScope(string $npwpScope, bool $hasNpwp): bool
    {
        if ($npwpScope === CompanyTax::NPWP_SCOPE_ALL) {
            return true;
        }

        if ($npwpScope === CompanyTax::NPWP_SCOPE_WITH_NPWP) {
            return $hasNpwp;
        }

        if ($npwpScope === CompanyTax::NPWP_SCOPE_WITHOUT_NPWP) {
            return !$hasNpwp;
        }

        return true;
    }

    //mengecek apakah ptkp_scope pada company_tax sesuai dengan ptkp_status karyawan
    private function taxMatchesPtkpScope(string $ptkpScope, string $ptkpStatus): bool
    {
        if ($ptkpScope === CompanyTax::PTKP_SCOPE_ALL) {
            return true;
        }

        return $ptkpScope === CompanyTax::normalizePtkpScope($ptkpStatus);
    }

    //mengubah nilai boolean dari berbagai tipe data menjadi boolean yang konsisten
    private function normalizeBooleanFlag(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return ((float) $value) > 0;
        }

        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if (in_array($normalized, ['1', 'true', 'yes', 'y', 'ya', 'iya', 'on', 'npwp', 'punya_npwp', 'dengan_npwp'], true)) {
                return true;
            }

            if (in_array($normalized, ['0', 'false', 'no', 'n', 'tidak', 'off', 'non_npwp', 'tanpa_npwp', 'without_npwp'], true)) {
                return false;
            }
        }

        return (bool) $value;
    }

    // Go engine membandingkan kondisi sebagai nilai teks, sehingga boolean dikirim sebagai "true"/"false".
    private function normalizeBooleanValuesForGoEngine(mixed $value): mixed
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->normalizeBooleanValuesForGoEngine($item);
            }
        }

        return $value;
    }

    /**
     * @return array{
     *     days_present:int,
     *     work_hours:float,
     *     work_minutes:int,
     *     days_absent:int,
     *     late_minutes:int,
     *     unpaid_leave_days:int,
     *     overtime_minutes:int,
     *     overtime_hours:float,
     *     presence_records:int,
     *     approved_overtime_records:int,
     *     approved_leave_records:int,
     *     period_workdays:int,
     *     work_start:string,
     *     work_end:string,
     *     work_schedule_source:string,
     *     has_records:bool
     * }
     */
    // Mengambil dan merangkum absensi karyawan untuk membentuk facts attendance payroll.
    private function collectAttendanceMetrics(string $userId, Carbon $periodStart, Carbon $periodEnd): array
    {
        $periodStartDate = $periodStart->toDateString();
        $periodEndDate = $periodEnd->toDateString();

        $presences = Presence::query()
            ->where('id_user', $userId)
            ->whereBetween('date', [$periodStartDate, $periodEndDate])
            ->get(['date', 'check_in', 'check_out', 'work_time']);

        // hanya presensi pada hari kerja terjadwal yang dihitung sebagai kehadiran payroll.
        $workingDayPresences = $presences
            ->filter(fn ($presence) => !empty($presence->date) && $this->isScheduledWorkingDay(Carbon::parse($presence->date)))
            ->values();

        $daysPresent = $workingDayPresences
            ->filter(fn ($presence) => !empty($presence->check_in))
            ->count();

        $workMinutes = (int) $workingDayPresences->reduce(function (int $carry, $presence): int {
            $configuredMinutes = max((int) ($presence->work_time ?? 0), 0);
            if ($configuredMinutes > 0) {
                return $carry + $configuredMinutes;
            }

            $checkInMinutes = $this->timeToMinutes($presence->check_in);
            $checkOutMinutes = $this->timeToMinutes($presence->check_out);
            if ($checkInMinutes === null || $checkOutMinutes === null || $checkOutMinutes <= $checkInMinutes) {
                return $carry;
            }

            return $carry + ($checkOutMinutes - $checkInMinutes);
        }, 0);

        // late minutes dihitung dari jam masuk per hari, bukan dari jam kerja yang di-hardcode.
        $lateMinutes = $this->calculateLateMinutes($workingDayPresences);

        $approvedOvertimeQuery = Overtime::query()
            ->where('id_user', $userId)
            ->whereBetween('date', [$periodStartDate, $periodEndDate]);

        if (Schema::hasColumn('overtime', 'status_hrd')) {
            $approvedOvertimeQuery->where('status_hrd', 'approved');
        } else {
            $approvedOvertimeQuery->where('status', 'approved');
        }

        if (Schema::hasColumn('overtime', 'status_director')) {
            $approvedOvertimeQuery->where('status_director', 'approved');
        }

        $approvedOvertimes = $approvedOvertimeQuery->get(['total_overtime']);

        $overtimeMinutes = (int) $approvedOvertimes->sum('total_overtime');

        $leaveMetrics = $this->calculateApprovedLeaveMetrics($userId, $periodStart, $periodEnd);
        $periodWorkdays = $this->countWorkingDaysInRange($periodStart, $periodEnd);
        $daysAbsent = max($periodWorkdays - $daysPresent - $leaveMetrics['approved_leave_days'], 0);

        return [
            'days_present' => $daysPresent,
            'work_hours' => $workMinutes / 60,
            'work_minutes' => $workMinutes,
            'days_absent' => $daysAbsent,
            'late_minutes' => $lateMinutes,
            'unpaid_leave_days' => $leaveMetrics['unpaid_leave_days'],
            'overtime_minutes' => $overtimeMinutes,
            'overtime_hours' => $overtimeMinutes / 60,
            'presence_records' => $presences->count(),
            'approved_overtime_records' => $approvedOvertimes->count(),
            'approved_leave_records' => $leaveMetrics['approved_leave_records'],
            'period_workdays' => $periodWorkdays,
            'work_start' => 'per_day',
            'work_end' => 'per_day',
            'work_schedule_source' => 'database_or_config_per_day',
            'has_records' => $presences->isNotEmpty()
                || $approvedOvertimes->isNotEmpty()
                || $leaveMetrics['approved_leave_records'] > 0,
        ];
    }

    // menghitung total menit keterlambatan dari selisih check-in dengan jam masuk pada jadwal hari itu.
    private function calculateLateMinutes(Collection $presences): int
    {
        $totalLateMinutes = 0;

        foreach ($presences as $presence) {
            if (empty($presence->check_in) || empty($presence->date)) {
                continue;
            }

            // ambil jadwal sesuai tanggal presensi agar Senin, Jumat, atau hari lain bisa punya jam berbeda.
            $workSchedule = $this->workScheduleService->forDate(Carbon::parse($presence->date));
            if (!$workSchedule['is_working_day']) {
                continue;
            }

            // jika check-in melewati jam masuk hari tersebut, selisihnya menjadi late_minutes.
            $workStartMinutes = (int) $workSchedule['work_start_minutes'];
            $checkInMinutes = $this->timeToMinutes($presence->check_in);
            if ($checkInMinutes !== null && $checkInMinutes > $workStartMinutes) {
                $totalLateMinutes += ($checkInMinutes - $workStartMinutes);
            }
        }

        return $totalLateMinutes;
    }

    /**
     * @return array{approved_leave_days:int, unpaid_leave_days:int, approved_leave_records:int}
     */
    private function calculateApprovedLeaveMetrics(string $userId, Carbon $periodStart, Carbon $periodEnd): array
    {
        $periodStartDate = $periodStart->toDateString();
        $periodEndDate = $periodEnd->toDateString();

        $leaves = Leave::query()
            ->where('id_user', $userId)
            ->where('status_hrd', 'approved')
            ->where('status_director', 'approved')
            ->where(function ($query) use ($periodStartDate, $periodEndDate) {
                $query->whereBetween('start_of_leave', [$periodStartDate, $periodEndDate])
                    ->orWhereBetween('end_of_leave', [$periodStartDate, $periodEndDate])
                    ->orWhere(function ($nested) use ($periodStartDate, $periodEndDate) {
                        $nested->where('start_of_leave', '<=', $periodStartDate)
                            ->where('end_of_leave', '>=', $periodEndDate);
                    });
            })
            ->get(['leave_type', 'start_of_leave', 'end_of_leave']);

        $approvedLeaveDays = 0;
        $unpaidLeaveDays = 0;

        foreach ($leaves as $leave) {
            $leaveStart = Carbon::parse($leave->start_of_leave)->startOfDay();
            $leaveEnd = Carbon::parse($leave->end_of_leave)->endOfDay();
            $overlapDays = $this->calculateOverlapWorkingDays($leaveStart, $leaveEnd, $periodStart, $periodEnd);

            if ($overlapDays <= 0) {
                continue;
            }

            $approvedLeaveDays += $overlapDays;

            if ($this->isUnpaidLeaveType((string) $leave->leave_type)) {
                $unpaidLeaveDays += $overlapDays;
            }
        }

        return [
            'approved_leave_days' => $approvedLeaveDays,
            'unpaid_leave_days' => $unpaidLeaveDays,
            'approved_leave_records' => $leaves->count(),
        ];
    }

    private function isUnpaidLeaveType(string $leaveType): bool
    {
        $normalized = strtolower(trim($leaveType));

        return str_contains($normalized, 'tanpa dibayar')
            || str_contains($normalized, 'unpaid');
    }

    private function calculateOverlapWorkingDays(
        Carbon $rangeStart,
        Carbon $rangeEnd,
        Carbon $periodStart,
        Carbon $periodEnd
    ): int {
        $start = $rangeStart->greaterThan($periodStart) ? $rangeStart->copy() : $periodStart->copy();
        $end = $rangeEnd->lessThan($periodEnd) ? $rangeEnd->copy() : $periodEnd->copy();

        if ($end->lt($start)) {
            return 0;
        }

        $cursor = $start->startOfDay();
        $limit = $end->copy()->startOfDay();
        $total = 0;

        while ($cursor->lte($limit)) {
            if ($this->isScheduledWorkingDay($cursor)) {
                $total++;
            }
            $cursor->addDay();
        }

        return $total;
    }

    // Menghitung jumlah hari kerja dalam periode payroll berdasarkan pengaturan jam kerja.
    private function countWorkingDaysInRange(Carbon $periodStart, Carbon $periodEnd): int
    {
        $cursor = $periodStart->copy()->startOfDay();
        $end = $periodEnd->copy()->startOfDay();
        $total = 0;

        while ($cursor->lte($end)) {
            if ($this->isScheduledWorkingDay($cursor)) {
                $total++;
            }
            $cursor->addDay();
        }

        return $total;
    }

    // Menentukan apakah tanggal tertentu termasuk hari kerja menurut jadwal database/config.
    private function isScheduledWorkingDay(Carbon $date): bool
    {
        $schedule = $this->workScheduleService->forDate($date);
        if (!$schedule['is_working_day']) {
            return false;
        }

        if ($schedule['source'] === 'config') {
            return $date->isWeekday();
        }

        return true;
    }

    // Mengubah check-in/check-out menjadi menit agar bisa dibandingkan dengan jam masuk jadwal.
    private function timeToMinutes(mixed $time): ?int
    {
        if (!is_string($time) || trim($time) === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', trim($time), $matches) === 1) {
            $hours = (int) $matches[1];
            $minutes = (int) $matches[2];

            if ($hours >= 0 && $hours <= 23 && $minutes >= 0 && $minutes <= 59) {
                return ($hours * 60) + $minutes;
            }
        }

        try {
            $parsed = Carbon::parse($time);
            return (((int) $parsed->format('H')) * 60) + (int) $parsed->format('i');
        } catch (\Throwable) {
            return null;
        }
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

    private function decimalMaxZero(mixed $value): BigDecimal
    {
        $decimal = $this->decimal($value);

        return $decimal->isLessThan(BigDecimal::zero()) ? BigDecimal::zero() : $decimal;
    }

    private function decimalMaxZeroString(mixed $value): string
    {
        return $this->decimalMoneyString($this->decimalMaxZero($value));
    }

    private function decimalGreaterThanZero(mixed $value): bool
    {
        return $this->decimal($value)->isGreaterThan(BigDecimal::zero());
    }

    private function decimalDivide(mixed $dividend, mixed $divisor, int $scale = 2): BigDecimal
    {
        $divisorDecimal = $this->decimal($divisor);
        if (!$divisorDecimal->isGreaterThan(BigDecimal::zero())) {
            return BigDecimal::zero();
        }

        return $this->decimal($dividend)->dividedBy($divisorDecimal, $scale, RoundingMode::HALF_UP);
    }

    private function decimalDivideString(mixed $dividend, mixed $divisor, int $scale = 2): string
    {
        return $this->decimalMoneyString($this->decimalDivide($dividend, $divisor, $scale));
    }

    private function decimalMultiplyString(mixed $left, mixed $right): string
    {
        return $this->decimalMoneyString($this->decimal($left)->multipliedBy($this->decimal($right)));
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

    // Menormalisasi facts agar struktur employee, attendance, rates, dan components konsisten untuk Go engine.
    private function normalizeFacts(array $facts): array
    {
        $basicSalary = $this->decimalMaxZeroString(data_get($facts, 'employee.basic_salary', 0));
        $componentFacts = data_get($facts, 'components', []);
        $rateFacts = data_get($facts, 'rates', []);
        $overtimeMinutes = max((int) data_get($facts, 'attendance.overtime_minutes', 0), 0);
        $workMinutes = max((int) data_get($facts, 'attendance.work_minutes', 0), 0);
        $workHours = max((float) data_get($facts, 'attendance.work_hours', $workMinutes / 60), 0);
        $normalizedPtkpStatus = CompanyTax::normalizePtkpScope(
            (string) data_get($facts, 'employee.ptkp_status', CompanyTax::PTKP_SCOPE_TK0)
        );
        if ($normalizedPtkpStatus === CompanyTax::PTKP_SCOPE_ALL) {
            $normalizedPtkpStatus = CompanyTax::PTKP_SCOPE_TK0;
        }
        $normalizedComponents = [
            'BASIC_SALARY' => $basicSalary,
        ];

        if (is_array($componentFacts)) {
            foreach ($componentFacts as $key => $value) {
                $normalizedComponents[strtoupper((string) $key)] = $this->decimalMaxZeroString($value);
            }
        }

        $normalizedRates = [];
        if (is_array($rateFacts)) {
            foreach ($rateFacts as $key => $value) {
                $normalizedKey = PayrollRateSetting::normalizeRateKey((string) $key);
                if ($normalizedKey === '') {
                    continue;
                }

                $normalizedRates[$normalizedKey] = $this->decimalMaxZeroString($value);
            }
        }

        $normalizedContractType = $this->normalizeEmployeeContractType(
            (string) data_get($facts, 'employee.contract_type', '')
        );
        $normalizedStatus = $this->normalizeEmployeeStatus(
            (string) data_get($facts, 'employee.status', 'active'),
            $normalizedContractType
        );

        $normalized = [
            'employee' => [
                'status' => $normalizedStatus,
                'contract_type' => $normalizedContractType,
                'has_npwp' => $this->normalizeBooleanFlag(data_get($facts, 'employee.has_npwp', false)),
                'ptkp_status' => $normalizedPtkpStatus,
                'grade' => (string) data_get($facts, 'employee.grade', ''),
                'join_date' => (string) data_get($facts, 'employee.join_date', ''),
                'years_of_service' => (int) data_get($facts, 'employee.years_of_service', 0),
                'performance_score' => max((float) data_get($facts, 'employee.performance_score', 0), 0),
                'basic_salary' => $basicSalary,
                'annual_bonus_eligible' => $this->normalizeBooleanFlag(data_get($facts, 'employee.annual_bonus_eligible', true)),
                'thr_eligible' => $this->normalizeBooleanFlag(data_get($facts, 'employee.thr_eligible', true)),
            ],
            'attendance' => [
                'days_present' => max((int) data_get($facts, 'attendance.days_present', 0), 0),
                'work_hours' => $workHours,
                'work_minutes' => $workMinutes,
                'days_absent' => max((int) data_get($facts, 'attendance.days_absent', 0), 0),
                'late_minutes' => max((int) data_get($facts, 'attendance.late_minutes', 0), 0),
                'unpaid_leave_days' => max((int) data_get($facts, 'attendance.unpaid_leave_days', 0), 0),
                'overtime_hours' => max((float) data_get($facts, 'attendance.overtime_hours', $overtimeMinutes / 60), 0),
                'overtime_minutes' => $overtimeMinutes,
            ],
            'rates' => $normalizedRates,
            'components' => $normalizedComponents,
        ];

        $salaryDate = (string) data_get($facts, 'salary_date', '');
        if ($salaryDate !== '') {
            $normalized['salary_date'] = $salaryDate;
        }

        $source = data_get($facts, 'source');
        if (is_array($source)) {
            $normalized['source'] = $source;
        }

        return $normalized;
    }
}
