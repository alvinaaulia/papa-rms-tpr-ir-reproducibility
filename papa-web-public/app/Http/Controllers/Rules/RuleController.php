<?php

namespace App\Http\Controllers\Rules;

use App\Http\Controllers\Controller;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

use App\Models\Rules\Rule;
use App\Models\Rules\RuleVersion;
use App\Models\Rules\SalaryComponent;
use App\Models\Rules\RuleVersionComponent;
use App\Models\Rules\PayrollRateKeyCatalog;
use App\Models\Rules\PayrollRateSetting;
use App\Models\Rules\CompanyTax;
use App\Models\SalaryGrade;
use App\Models\MasterSalary;
use App\Models\Salary;
use App\Models\User;

use App\Services\AuditLogger;
use App\Services\PayrollConfigurationExpiryService;
use App\Services\PayrollRuleEngineService;
use App\Services\RateResolverService;
use App\Services\RuleConflictAnalyzer;
use App\Services\RuleDefinitionValidator;
use App\Services\RuleRateDependencyService;

class RuleController extends Controller
{
    private const MAX_CONDITION_GROUP_DEPTH = 2;

    public function __construct(
        private readonly RuleRateDependencyService $ruleRateDependencyService,
        private readonly RateResolverService $rateResolverService,
        private readonly RuleDefinitionValidator $ruleDefinitionValidator,
        private readonly PayrollConfigurationExpiryService $expiryService
    ) {
    }

    /**
     * Require DIRECTOR role for approve/reject.
     */
    public function index()
    {
        $this->expiryService->expireExpiredConfigurations();

        $rules = Rule::with(['latestVersion'])
            ->withCount('versions')
            ->whereHas('versions')
            ->orderByDesc(
                RuleVersion::select('created_at')
                    ->whereColumn('rule_id', 'rules.id')
                    ->latest('version')
                    ->limit(1)
            )
            ->paginate(10);

        return view('rules.repository.rules-repository', [
            'rules' => $rules,
            'summary' => $this->ruleVersionStats(),
            'type_menu' => 'rules',
        ]);
    }

    public function create()
    {
        $this->expiryService->expireExpiredConfigurations();

        $components = SalaryComponent::where('is_active', true)
            ->orderBy('component_code')
            ->get();

        $availableRateOptions = $this->resolveUsableRateOptionsForDefinition();
        $availableRateKeys = collect($availableRateOptions)->pluck('rateKey')->values()->all();
        $conditionValueOptions = $this->resolveConditionValueOptionsForDefinition();

        return view('rules.repository.add-rules', [
            'components' => $components,
            'availableRateKeys' => $availableRateKeys,
            'availableRateOptions' => $availableRateOptions,
            'conditionValueOptions' => $conditionValueOptions,
            'type_menu' => 'rules',
        ]);
    }

    public function evaluationReport(Request $request)
    {
        $selectedDays = $this->resolveEvaluationWindowDays($request->query('days'));
        [$rules, $summary] = $this->buildEvaluationReportData($selectedDays);

        return view('rules.reports.evaluation-report', [
            'rules' => $rules,
            'summary' => $summary,
            'selectedDays' => $selectedDays,
            'type_menu' => 'rules-evaluation-report',
        ]);
    }

    public function directorEvaluationReport(Request $request)
    {
        $selectedDays = $this->resolveEvaluationWindowDays($request->query('days'));
        [$rules, $summary] = $this->buildEvaluationReportData($selectedDays);

        return view('rules.reports.director-evaluation-report', [
            'rules' => $rules,
            'summary' => $summary,
            'selectedDays' => $selectedDays,
            'type_menu' => 'rules-evaluation-report-director',
        ]);
    }

    public function exportEvaluationReportExcel(Request $request)
    {
        $selectedDays = $this->resolveEvaluationWindowDays($request->query('days'));
        [$rules, $summary] = $this->buildEvaluationReportData($selectedDays);
        $rows = $this->buildEvaluationExportRows($rules);
        $conclusions = $this->buildEvaluationConclusions($summary);
        $fileName = 'evaluation-report-' . now()->format('Ymd-His') . '.xls';

        $html = view('rules.reports.evaluation-export-table', [
            'rows' => $rows,
            'summary' => $summary,
            'conclusions' => $conclusions,
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ])->render();

        return response($html, 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }

    /**
     * Build evaluation dataset using existing persisted data only.
     *
     * @return array{0:\Illuminate\Support\Collection,1:array<string,mixed>}
     */
    private function buildEvaluationReportData(int $windowDays): array
    {
        $evaluationAt = now();
        $windowStart = $evaluationAt->copy()->subDays($windowDays)->startOfDay();

        $rules = Rule::with(['latestVersion'])
            ->withCount('versions')
            ->whereHas('versions')
            ->orderBy('name')
            ->get();

        $ruleVersions = RuleVersion::query()
            ->get(['id', 'rule_id', 'version', 'status', 'approval_status', 'definition', 'created_at', 'updated_at', 'approved_at']);

        $components = SalaryComponent::query()
            ->get(['component_code', 'is_active']);

        $componentByCode = $components->keyBy(
            fn ($component) => strtoupper(trim((string) $component->component_code))
        );

        $salaryResultsInWindow = Salary::query()
            ->whereDate('salary_date', '>=', $windowStart->toDateString())
            ->get(['rule_engine_result']);

        $salaryRuleResults = $salaryResultsInWindow
            ->filter(fn ($salary) => is_array($salary->rule_engine_result) && !empty($salary->rule_engine_result))
            ->values();

        // membuat peta versi rule berdasarkan ID untuk akses cepat
        $ruleVersionById = $ruleVersions->keyBy(fn (RuleVersion $ruleVersion) => (int) $ruleVersion->id);
        $activeRuleVersionIdsByActionCode = $ruleVersions
            ->where('status', RuleVersion::STATUS_ACTIVE)
            ->groupBy(function (RuleVersion $ruleVersion): string {
                $definition = is_array($ruleVersion->definition) ? $ruleVersion->definition : [];

                return strtoupper(trim((string) data_get($definition, 'action.code', '')));
            })
            ->filter(fn (Collection $versions, string $actionCode): bool => $actionCode !== '' && $versions->count() === 1)
            ->map(fn (Collection $versions): int => (int) $versions->first()->id);

        // menghitung jumlah penggunaan setiap versi rule berdasarkan action.code yang digunakan-
        // -di komponen hasil rule engine
        $usageByRuleVersionId = $salaryRuleResults
            ->flatMap(function ($salary) use ($ruleVersionById, $activeRuleVersionIdsByActionCode) {
                return collect(data_get($salary->rule_engine_result, 'components', []))
                    ->map(function ($component) use ($ruleVersionById, $activeRuleVersionIdsByActionCode): int {
                        $componentCode = strtoupper(trim((string) data_get($component, 'code', '')));
                        $sourceRuleId = (int) data_get($component, 'source_rule', 0);
                        $sourceRuleVersion = $ruleVersionById->get($sourceRuleId);
                        $sourceActionCode = $sourceRuleVersion
                            ? strtoupper(trim((string) data_get($sourceRuleVersion->definition, 'action.code', '')))
                            : '';

                        if ($sourceRuleVersion && $sourceActionCode === $componentCode) {
                            return $sourceRuleId;
                        }

                        return (int) ($activeRuleVersionIdsByActionCode->get($componentCode) ?? $sourceRuleId);
                    })
                    ->filter(fn ($id) => $id > 0)
                    ->values();
            })
            ->countBy();

        // menghitung jumlah slip gaji yang memiliki komponen hasil rule engine
        $payslipsWithRuleComponents = $salaryRuleResults
            ->filter(fn ($salary) => collect(data_get($salary->rule_engine_result, 'components', []))->isNotEmpty())
            ->count();

        $payslipsInWindow = $salaryResultsInWindow->count();
        $payslipsWithRuleEngineResult = $salaryRuleResults->count();
        $payslipsWithoutRuleEngineResult = max(0, $payslipsInWindow - $payslipsWithRuleEngineResult);

        // menghitung urutan eksekusi versi rule aktif berdasarkan prioritas dan ID versi
        $activeExecutionOrderByRuleVersionId = $ruleVersions
            ->where('status', RuleVersion::STATUS_ACTIVE)
            ->where('approval_status', RuleVersion::APPROVAL_APPROVED)
            ->filter(fn (RuleVersion $ruleVersion): bool => $this->ruleVersionAppliesAt($ruleVersion, $evaluationAt))
            ->sort(function (RuleVersion $leftVersion, RuleVersion $rightVersion) {
                $leftDefinition = is_array($leftVersion->definition) ? $leftVersion->definition : [];
                $rightDefinition = is_array($rightVersion->definition) ? $rightVersion->definition : [];

                $priorityComparison = $this->resolveRulePriorityRank($leftDefinition)
                    <=> $this->resolveRulePriorityRank($rightDefinition);
                if ($priorityComparison !== 0) {
                    return $priorityComparison;
                }

                return ((int) $leftVersion->id) <=> ((int) $rightVersion->id);
            })
            ->values()
            ->mapWithKeys(fn (RuleVersion $ruleVersion, int $index) => [
                (int) $ruleVersion->id => $index + 1,
            ]);

        // menghitung versi rule yang berlaku pada runtime untuk setiap rule berdasarkan tanggal evaluasi
        $runtimeVersionByRuleId = $ruleVersions
            ->where('status', RuleVersion::STATUS_ACTIVE)
            ->where('approval_status', RuleVersion::APPROVAL_APPROVED)
            ->filter(fn (RuleVersion $ruleVersion): bool => $this->ruleVersionAppliesAt($ruleVersion, $evaluationAt))
            ->sortByDesc('version')
            ->groupBy('rule_id')
            ->map(fn (Collection $versions): ?RuleVersion => $versions->first());

        // menghitung jumlah draft versi rule yang sudah kadaluarsa (lebih dari 7 hari)
        $staleDraftThreshold = now()->subDays(7);
        $staleDraftCount = $ruleVersions
            ->where('status', RuleVersion::STATUS_DRAFT)
            ->filter(fn ($version) => $version->created_at && $version->created_at->lte($staleDraftThreshold))
            ->count();

        // memetakan setiap rule dengan versi yang dievaluasi, status komponen, jumlah penggunaan, dan risiko
        $rules = $rules->map(function ($rule) use ($componentByCode, $usageByRuleVersionId, $staleDraftThreshold, $activeExecutionOrderByRuleVersionId, $runtimeVersionByRuleId, $evaluationAt) {
            $latestVersion = $rule->latestVersion;
            $runtimeVersion = $runtimeVersionByRuleId->get((int) $rule->id);
            $evaluatedVersion = $runtimeVersion ?? $latestVersion;
            $evaluatedDefinition = is_array($evaluatedVersion?->definition) ? $evaluatedVersion->definition : [];
            $actionCode = strtoupper(trim((string) data_get($evaluatedDefinition, 'action.code', '')));
            $evaluatedPriority = $this->resolveRulePriorityLabel($evaluatedDefinition);
            $missingRateKeys = $evaluatedVersion
                ? $this->ruleRateDependencyService->missingActiveRateKeys($evaluatedDefinition, $evaluationAt)
                : [];
            $mappedComponent = $actionCode !== '' ? $componentByCode->get($actionCode) : null;
            $componentStatus = 'NOT_SET';

            if ($actionCode !== '') {
                if (!$mappedComponent) {
                    $componentStatus = 'NOT_REGISTERED';
                } elseif ((bool) $mappedComponent->is_active) {
                    $componentStatus = 'ACTIVE';
                } else {
                    $componentStatus = 'INACTIVE';
                }
            }

            $usageCount = $evaluatedVersion ? (int) ($usageByRuleVersionId->get($evaluatedVersion->id, 0)) : 0;
            $activeExecutionOrder = null;
            if ($runtimeVersion) {
                $order = (int) ($activeExecutionOrderByRuleVersionId->get((int) $runtimeVersion->id, 0));
                $activeExecutionOrder = $order > 0 ? $order : null;
            }

            $riskLevel = 'LOW';
            $followUp = 'Pantau berkala';
            $isRuntime = $runtimeVersion !== null;
            $hasInvalidComponent = $isRuntime && $componentStatus !== 'ACTIVE';
            $hasMissingRates = $isRuntime && !empty($missingRateKeys);
            $isExecutable = $isRuntime && !$hasInvalidComponent && !$hasMissingRates;

            if (!$evaluatedVersion) {
                $riskLevel = 'HIGH';
                $followUp = 'Lengkapi versi aturan';
            } elseif ($hasInvalidComponent) {
                $riskLevel = 'HIGH';
                $followUp = 'Perbaiki action.code atau aktifkan komponennya';
            } elseif ($hasMissingRates) {
                $riskLevel = 'HIGH';
                $followUp = 'Aktifkan rate dependency: ' . implode(', ', $missingRateKeys);
            } elseif (!$isRuntime && ($latestVersion?->status ?? null) === RuleVersion::STATUS_ACTIVE && ($latestVersion?->approval_status ?? null) === RuleVersion::APPROVAL_APPROVED) {
                $riskLevel = 'MEDIUM';
                $followUp = 'Rule aktif tidak berlaku pada tanggal evaluasi';
            } elseif (!$isRuntime && ($latestVersion->approval_status ?? null) === RuleVersion::APPROVAL_REJECTED) {
                $riskLevel = 'HIGH';
                $followUp = 'Revisi aturan sebelum diajukan ulang';
            } elseif (!$isRuntime && ($latestVersion->approval_status ?? null) === RuleVersion::APPROVAL_PENDING) {
                $riskLevel = 'MEDIUM';
                $followUp = 'Menunggu keputusan approval direktur';
            } elseif (!$isRuntime && ($latestVersion->status ?? null) === RuleVersion::STATUS_DRAFT && $latestVersion->created_at && $latestVersion->created_at->lte($staleDraftThreshold)) {
                $riskLevel = 'MEDIUM';
                $followUp = 'Draft terlalu lama, perlu finalisasi';
            } elseif ($isRuntime && $usageCount === 0) {
                $riskLevel = 'MEDIUM';
                $followUp = 'Belum terlihat di slip, cek relevansi rule';
            }

            $rule->setRelation('evaluatedVersion', $evaluatedVersion);
            $rule->setAttribute('evaluation_version_source', $isRuntime ? 'runtime' : 'latest');
            $rule->setAttribute('evaluated_action_code', $actionCode ?: '-');
            $rule->setAttribute('evaluated_priority', $evaluatedPriority);
            $rule->setAttribute('evaluated_execution_order', $activeExecutionOrder);
            $rule->setAttribute('evaluated_component_status', $componentStatus);
            $rule->setAttribute('evaluated_missing_rate_keys', $missingRateKeys);
            $rule->setAttribute('evaluated_is_executable', $isExecutable);
            $rule->setAttribute('evaluated_usage_count', $usageCount);
            $rule->setAttribute('risk_level', $riskLevel);
            $rule->setAttribute('follow_up', $followUp);

            return $rule;
        });

        $activeRulesWithInvalidComponent = $rules
            ->filter(function ($rule) {
                return ($rule->evaluation_version_source ?? null) === 'runtime'
                    && ($rule->evaluated_component_status !== 'ACTIVE');
            })
            ->count();

        $activeRulesWithMissingRateDependency = $rules
            ->filter(function ($rule) {
                return ($rule->evaluation_version_source ?? null) === 'runtime'
                    && !empty($rule->evaluated_missing_rate_keys ?? []);
            })
            ->count();

        $missingRateDependencyKeys = $rules
            ->filter(fn ($rule) => ($rule->evaluation_version_source ?? null) === 'runtime')
            ->flatMap(fn ($rule) => $rule->evaluated_missing_rate_keys ?? [])
            ->unique()
            ->values();

        $executableActiveRules = $rules
            ->filter(function ($rule) {
                return ($rule->evaluation_version_source ?? null) === 'runtime'
                    && (bool) ($rule->evaluated_is_executable ?? false);
            })
            ->count();

        $blockedActiveRules = $rules
            ->filter(function ($rule) {
                return ($rule->evaluation_version_source ?? null) === 'runtime'
                    && !(bool) ($rule->evaluated_is_executable ?? false);
            })
            ->count();

        $activeRuleVersionIds = $ruleVersions
            ->where('status', RuleVersion::STATUS_ACTIVE)
            ->where('approval_status', RuleVersion::APPROVAL_APPROVED)
            ->filter(fn (RuleVersion $ruleVersion): bool => $this->ruleVersionAppliesAt($ruleVersion, $evaluationAt))
            ->pluck('id')
            ->values();

        $activeRulesUsedInPayslip = $activeRuleVersionIds
            ->filter(fn ($id) => (int) ($usageByRuleVersionId->get($id, 0)) > 0)
            ->count();

        $activeTaxRuleCount = $ruleVersions
            ->where('status', RuleVersion::STATUS_ACTIVE)
            ->where('approval_status', RuleVersion::APPROVAL_APPROVED)
            ->filter(fn (RuleVersion $ruleVersion): bool => $this->ruleVersionAppliesAt($ruleVersion, $evaluationAt))
            ->filter(function (RuleVersion $ruleVersion): bool {
                $definition = is_array($ruleVersion->definition) ? $ruleVersion->definition : [];

                return strtoupper(trim((string) data_get($definition, 'action.code', ''))) === 'TAX_FLAT'
                    && str_contains(
                        strtolower((string) data_get($definition, 'action.formula', '')),
                        'rates.tax_flat_amount'
                    );
            })
            ->count();

        $activeEffectiveTaxes = $this->countActiveEffectiveCompanyTaxes($evaluationAt);
        $taxRuntimeReady = $activeTaxRuleCount > 0 && $activeEffectiveTaxes > 0;
        $ruleEngineConnection = $this->resolveRuleEngineServerConnection();

        $summary = [
            'total_rules' => $rules->count(),
            'total_versions' => $ruleVersions->count(),
            'active_versions' => $ruleVersions->where('status', RuleVersion::STATUS_ACTIVE)->count(),
            'inactive_versions' => $ruleVersions->where('status', RuleVersion::STATUS_INACTIVE)->count(),
            'draft_versions' => $ruleVersions->where('status', RuleVersion::STATUS_DRAFT)->count(),
            'pending_approvals' => $ruleVersions->where('approval_status', RuleVersion::APPROVAL_PENDING)->count(),
            'approved_versions' => $ruleVersions->where('approval_status', RuleVersion::APPROVAL_APPROVED)->count(),
            'rejected_versions' => $ruleVersions->where('approval_status', RuleVersion::APPROVAL_REJECTED)->count(),
            'total_components' => $components->count(),
            'active_components' => $components->where('is_active', true)->count(),
            'inactive_components' => $components->where('is_active', false)->count(),
            'executable_active_rules' => $executableActiveRules,
            'blocked_active_rules' => $blockedActiveRules,
            'active_rules_with_invalid_component' => $activeRulesWithInvalidComponent,
            'active_rules_with_missing_rate_dependency' => $activeRulesWithMissingRateDependency,
            'missing_rate_dependency_keys' => $missingRateDependencyKeys->all(),
            'missing_rate_dependency_key_count' => $missingRateDependencyKeys->count(),
            'stale_drafts' => $staleDraftCount,
            'payslips_in_window' => $payslipsInWindow,
            'payslips_with_rule_engine_result' => $payslipsWithRuleEngineResult,
            'payslips_without_rule_engine_result' => $payslipsWithoutRuleEngineResult,
            'payslips_with_rule_components' => $payslipsWithRuleComponents,
            'active_tax_rules' => $activeTaxRuleCount,
            'active_effective_taxes' => $activeEffectiveTaxes,
            'tax_runtime_ready' => $taxRuntimeReady,
            'tax_runtime_ready_label' => $taxRuntimeReady ? 'Siap' : 'Belum',
            'rule_engine_server_connected' => $ruleEngineConnection['connected'],
            'rule_engine_server_label' => $ruleEngineConnection['label'],
            'rule_engine_server_url' => $ruleEngineConnection['url'],
            'active_rules_used_in_payslip' => $activeRulesUsedInPayslip,
            'high_risk_rules' => $rules->where('risk_level', 'HIGH')->count(),
            'medium_risk_rules' => $rules->where('risk_level', 'MEDIUM')->count(),
            'low_risk_rules' => $rules->where('risk_level', 'LOW')->count(),
            'rules_with_active_component' => $rules->where('evaluated_component_status', 'ACTIVE')->count(),
            'rules_with_inactive_component' => $rules->where('evaluated_component_status', 'INACTIVE')->count(),
            'rules_with_missing_component' => $rules->where('evaluated_component_status', 'NOT_REGISTERED')->count(),
            'rules_without_action_component' => $rules->where('evaluated_component_status', 'NOT_SET')->count(),
            'window_days' => $windowDays,
            'window_start' => $windowStart->toDateString(),
        ];

        return [$rules, $summary];
    }

    // menghitung jumlah pajak perusahaan yang aktif dan berlaku pada tanggal evaluasi
    private function countActiveEffectiveCompanyTaxes(Carbon $effectiveAt): int
    {
        if (!Schema::hasTable('company_taxes')) {
            return 0;
        }

        $effectiveDate = $effectiveAt->toDateString();

        return CompanyTax::query()
            ->where('is_active', true)
            ->when(Schema::hasColumn('company_taxes', 'approval_status'), function ($query): void {
                $query->where('approval_status', CompanyTax::APPROVAL_APPROVED);
            })
            ->where(function ($query) use ($effectiveDate): void {
                $query->whereNull('effective_date')
                    ->orWhereDate('effective_date', '<=', $effectiveDate);
            })
            ->where(function ($query) use ($effectiveDate): void {
                $query->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $effectiveDate);
            })
            ->count();
    }

    // memeriksa apakah versi rule berlaku pada tanggal evaluasi tertentu
    private function ruleVersionAppliesAt(RuleVersion $ruleVersion, Carbon $evaluationAt): bool
    {
        $definition = is_array($ruleVersion->definition) ? $ruleVersion->definition : [];
        $effectiveDate = $evaluationAt->toDateString();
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
     * Check whether Laravel can reach the configured Go rule-engine server.
     */

    // untuk memeriksa apakah Laravel dapat terhubung ke server rule-engine Go yang dikonfigurasi.
    private function resolveRuleEngineServerConnection(): array
    {
        $url = rtrim((string) config('services.rule_engine.url', 'http://localhost:8081'), '/');
        $parts = parse_url($url);
        $host = is_array($parts) ? trim((string) ($parts['host'] ?? '')) : '';
        $scheme = is_array($parts) ? strtolower(trim((string) ($parts['scheme'] ?? 'http'))) : 'http';
        $port = is_array($parts) && isset($parts['port'])
            ? (int) $parts['port']
            : ($scheme === 'https' ? 443 : 80);
        $serverLabel = $port === 8081 ? 'server 8081' : "server {$port}";

        // jika host kosong atau port tidak valid, kembalikan status tidak terhubung
        if ($host === '' || $port <= 0) {
            return [
                'connected' => false,
                'label' => "Payroll tidak terhubung ke rule-engine ({$serverLabel})",
                'url' => $url,
            ];
        }

        // mencoba membuat koneksi socket ke host dan port yang ditentukan dengan timeout 0,75 detik
        $errorNumber = 0;
        $errorMessage = '';
        $connection = @stream_socket_client(
            "tcp://{$host}:{$port}",
            $errorNumber,
            $errorMessage,
            0.75,
            STREAM_CLIENT_CONNECT
        );

        // memeriksa apakah koneksi berhasil dibuat dan menutupnya jika berhasil
        $connected = is_resource($connection);
        if ($connected) {
            fclose($connection);
        }

        // mengembalikan status koneksi, label, dan URL server rule-engine
        return [
            'connected' => $connected,
            'label' => $connected
                ? "Payroll terhubung ke rule-engine ({$serverLabel})"
                : "Payroll tidak terhubung ke rule-engine ({$serverLabel})",
            'url' => $url,
        ];
    }

    // mengubah input hari evaluasi menjadi integer dan memvalidasinya terhadap daftar yang diizinkan
    private function resolveEvaluationWindowDays(mixed $daysInput): int
    {
        $allowed = [30, 90, 180, 365];
        $days = (int) $daysInput;

        return in_array($days, $allowed, true) ? $days : 30;
    }

    /**
     * @param \Illuminate\Support\Collection<int,\App\Models\Rules\Rule> $rules
     * @return array<int,array<int,string|int>>
     */

    // membangun baris data untuk ekspor laporan evaluasi ke format Excel
    private function buildEvaluationExportRows($rules): array
    {
        return $rules->map(function ($rule) {
            $evaluatedVersion = $rule->evaluatedVersion ?? $rule->latestVersion;

            return [
                (string) $rule->name,
                $evaluatedVersion ? ('Versi ' . $evaluatedVersion->version) : '-',
                (string) ($evaluatedVersion?->status ?? '-'),
                (string) ($evaluatedVersion?->approval_status ?: 'BELUM DIAJUKAN'),
                (string) ($rule->evaluated_action_code ?? '-'),
                (string) ($rule->evaluated_priority ?? 'NORMAL'),
                $rule->evaluated_execution_order ? ('#' . $rule->evaluated_execution_order) : '-',
                (string) ($rule->evaluated_component_status ?? 'NOT_SET'),
                (int) ($rule->evaluated_usage_count ?? 0),
                (int) ($rule->versions_count ?? 0),
                (string) ($rule->risk_level ?? 'LOW'),
                (string) ($rule->follow_up ?? '-'),
            ];
        })->values()->all();
    }

    // mengubah label prioritas rule menjadi string yang valid (HIGH, NORMAL, LOW)
    private function resolveRulePriorityLabel(array $definition): string
    {
        $priority = strtoupper(trim((string) data_get($definition, 'meta.priority', 'NORMAL')));

        return in_array($priority, ['HIGH', 'NORMAL', 'LOW'], true)
            ? $priority
            : 'NORMAL';
    }

    // mengubah label prioritas rule menjadi peringkat numerik untuk tujuan pengurutan-
    // - (0 untuk HIGH, 1 untuk NORMAL, 2 untuk LOW)
    private function resolveRulePriorityRank(array $definition): int
    {
        return match ($this->resolveRulePriorityLabel($definition)) {
            'HIGH' => 0,
            'LOW' => 2,
            default => 1,
        };
    }

    /**
     * @param array<string,mixed> $summary
     * @return array<int,array{area:string,status:string,detail:string,recommendation:string}>
     */

    // membangun kesimpulan evaluasi berdasarkan ringkasan data yang dihitung sebelumnya
    private function buildEvaluationConclusions(array $summary): array
    {
        $conclusions = [];

        $activeVersions = (int) ($summary['active_versions'] ?? 0);
        $executableActiveRules = (int) ($summary['executable_active_rules'] ?? 0);
        $blockedActiveRules = (int) ($summary['blocked_active_rules'] ?? 0);
        $invalidActiveRules = (int) ($summary['active_rules_with_invalid_component'] ?? 0);
        $rulesMissingRates = (int) ($summary['active_rules_with_missing_rate_dependency'] ?? 0);
        $missingRateKeys = (array) ($summary['missing_rate_dependency_keys'] ?? []);
        $staleDrafts = (int) ($summary['stale_drafts'] ?? 0);
        $pendingApprovals = (int) ($summary['pending_approvals'] ?? 0);
        $highRiskRules = (int) ($summary['high_risk_rules'] ?? 0);
        $payslipsWithRuleComponents = (int) ($summary['payslips_with_rule_components'] ?? 0);
        $payslipsInWindow = (int) ($summary['payslips_in_window'] ?? 0);
        $payslipsWithRuleEngineResult = (int) ($summary['payslips_with_rule_engine_result'] ?? 0);
        $payslipsWithoutRuleEngineResult = (int) ($summary['payslips_without_rule_engine_result'] ?? 0);
        $activeRulesUsedInPayslip = (int) ($summary['active_rules_used_in_payslip'] ?? 0);
        $taxRuntimeReady = (bool) ($summary['tax_runtime_ready'] ?? false);
        $activeTaxRules = (int) ($summary['active_tax_rules'] ?? 0);
        $activeEffectiveTaxes = (int) ($summary['active_effective_taxes'] ?? 0);

        if ($blockedActiveRules > 0) {
            $conclusions[] = [
                'area' => 'Executable Rule',
                'status' => 'Perlu Tindakan',
                'detail' => "{$blockedActiveRules} dari {$activeVersions} rule aktif belum executable ({$invalidActiveRules} komponen, {$rulesMissingRates} rate dependency).",
                'recommendation' => 'Perbaiki komponen atau rate dependency sebelum rule dipakai untuk payroll.',
            ];
        } else {
            $conclusions[] = [
                'area' => 'Executable Rule',
                'status' => 'Baik',
                'detail' => "{$executableActiveRules} rule aktif lolos validasi komponen dan rate dependency.",
                'recommendation' => 'Pertahankan validasi ini saat menambah atau mengubah rule aktif.',
            ];
        }

        if ($rulesMissingRates > 0) {
            $rateList = empty($missingRateKeys) ? '-' : implode(', ', $missingRateKeys);
            $conclusions[] = [
                'area' => 'Rate Dependency',
                'status' => 'Perlu Tindakan',
                'detail' => "{$rulesMissingRates} rule aktif kehilangan rate aktif: {$rateList}.",
                'recommendation' => 'Aktifkan versi tarif yang dibutuhkan atau revisi formula rule.',
            ];
        } else {
            $conclusions[] = [
                'area' => 'Rate Dependency',
                'status' => 'Baik',
                'detail' => 'Tidak ada rule aktif yang kehilangan dependency rates.*.',
                'recommendation' => 'Jaga approval tarif agar dependency tidak kosong pada periode payroll.',
            ];
        }

        if ($highRiskRules > 0) {
            $conclusions[] = [
                'area' => 'Risiko Aturan',
                'status' => 'Perlu Tindakan',
                'detail' => "Masih terdapat {$highRiskRules} rule dengan risiko HIGH.",
                'recommendation' => 'Prioritaskan perbaikan rule berisiko tinggi dan validasi ulang sebelum activate.',
            ];
        } else {
            $conclusions[] = [
                'area' => 'Risiko Aturan',
                'status' => 'Baik',
                'detail' => 'Tidak ada rule dengan risiko HIGH pada versi terbaru.',
                'recommendation' => 'Lanjutkan monitoring berkala pada rule risiko MEDIUM.',
            ];
        }

        if (!$taxRuntimeReady) {
            $conclusions[] = [
                'area' => 'Kesiapan Pajak',
                'status' => 'Perlu Tindakan',
                'detail' => "{$activeTaxRules} tax rule aktif dan {$activeEffectiveTaxes} pajak aktif efektif.",
                'recommendation' => 'Pastikan rule TAX_FLAT aktif dan company_taxes approved+aktif sebelum periode payroll.',
            ];
        } else {
            $conclusions[] = [
                'area' => 'Kesiapan Pajak',
                'status' => 'Baik',
                'detail' => "{$activeTaxRules} tax rule aktif dan {$activeEffectiveTaxes} pajak aktif efektif tersedia.",
                'recommendation' => 'Validasi hasil pajak lewat simulasi payroll sebelum penerbitan slip.',
            ];
        }

        if ($staleDrafts > 0 || $pendingApprovals > 0) {
            $conclusions[] = [
                'area' => 'Pipeline Approval',
                'status' => 'Perlu Tindakan',
                'detail' => "{$staleDrafts} draft > 7 hari dan {$pendingApprovals} pending approval.",
                'recommendation' => 'Tetapkan SLA revisi/approval agar antrean tidak menghambat perubahan rule.',
            ];
        } else {
            $conclusions[] = [
                'area' => 'Pipeline Approval',
                'status' => 'Baik',
                'detail' => 'Tidak ada backlog signifikan pada draft lama maupun pending approval.',
                'recommendation' => 'Pertahankan ritme approval saat volume perubahan meningkat.',
            ];
        }

        if ($payslipsWithoutRuleEngineResult > 0) {
            $conclusions[] = [
                'area' => 'Bukti Engine Slip',
                'status' => 'Perlu Tindakan',
                'detail' => "{$payslipsWithoutRuleEngineResult} dari {$payslipsInWindow} slip periode laporan tidak menyimpan rule_engine_result.",
                'recommendation' => 'Audit slip tersebut dan proses ulang bila dibuat sebelum rule-engine wajib dipakai.',
            ];
        } elseif ($payslipsWithRuleComponents > 0) {
            $conclusions[] = [
                'area' => 'Bukti Pemakaian Slip',
                'status' => 'Tercatat',
                'detail' => "{$payslipsWithRuleComponents} dari {$payslipsWithRuleEngineResult} slip ber-engine menyimpan komponen rule, melibatkan {$activeRulesUsedInPayslip} rule aktif.",
                'recommendation' => 'Bandingkan nominal slip dengan simulasi untuk memastikan output payroll sesuai.',
            ];
        } else {
            $detail = $payslipsInWindow === 0
                ? 'Belum ada slip dalam periode laporan yang bisa menjadi bukti pemakaian rule-engine.'
                : "{$payslipsWithRuleEngineResult} slip periode laporan menyimpan hasil engine, tetapi belum ada komponen rule yang tereksekusi.";
            $recommendation = $payslipsInWindow === 0
                ? 'Buat slip payroll setelah rule-engine tersedia agar evaluasi memiliki data aktual.'
                : 'Jalankan simulasi atau cek kondisi rule agar komponen yang relevan ikut tereksekusi.';

            $conclusions[] = [
                'area' => 'Bukti Pemakaian Slip',
                'status' => 'Belum Ada',
                'detail' => $detail,
                'recommendation' => $recommendation,
            ];
        }

        return $conclusions;
    }

    public function directorApprovalIndex()
    {
        $summary = $this->ruleVersionStats();

        $rules = Rule::with([
                'latestVersion',
                'versions' => function ($query) {
                    $query->latest('version');
                },
            ])
            ->withCount([
                'versions as pending_versions_count' => function ($query) {
                    $query->where('approval_status', RuleVersion::APPROVAL_PENDING);
                },
                'versions',
            ])
            ->whereHas('versions')
            ->orderBy('name')
            ->paginate(10, ['*'], 'rules_page');

        $pendingVersions = RuleVersion::with(['rule', 'salaryComponents'])
            ->where('approval_status', RuleVersion::APPROVAL_PENDING)
            ->latest('created_at')
            ->paginate(10);

        return view('rules.approval.index', [
            'rules' => $rules,
            'pendingVersions' => $pendingVersions,
            'summary' => $summary,
            'type_menu' => 'rule-approval-director',
        ]);
    }

    /**
     * @return array<string,int>
     */

    // menghitung statistik versi rule berdasarkan status dan approval_status
    private function ruleVersionStats(): array
    {
        return [
            'total_versions' => RuleVersion::query()->count(),
            'active_versions' => RuleVersion::query()
                ->where('status', RuleVersion::STATUS_ACTIVE)
                ->count(),
            'draft_versions' => RuleVersion::query()
                ->where('status', RuleVersion::STATUS_DRAFT)
                ->count(),
            'inactive_versions' => RuleVersion::query()
                ->whereIn('status', [RuleVersion::STATUS_INACTIVE, RuleVersion::STATUS_ARCHIVED, RuleVersion::STATUS_EXPIRED])
                ->count(),
            'pending_versions' => RuleVersion::query()
                ->where('approval_status', RuleVersion::APPROVAL_PENDING)
                ->count(),
            'approved_versions' => RuleVersion::query()
                ->where('approval_status', RuleVersion::APPROVAL_APPROVED)
                ->count(),
            'rejected_versions' => RuleVersion::query()
                ->where('approval_status', RuleVersion::APPROVAL_REJECTED)
                ->count(),
        ];
    }

    public function directorApprovalShow(RuleVersion $ruleVersion)
    {
        $ruleVersion->load([
            'rule',
            'salaryComponents',
            'creator.profiles',
            'approver.profiles',
            'rejector.profiles',
        ]);

        $versions = RuleVersion::with(['rule', 'salaryComponents'])
            ->where('rule_id', $ruleVersion->rule_id)
            ->latest('version')
            ->get();

        return view('rules.approval.detail', [
            'ruleVersion' => $ruleVersion,
            'versions' => $versions,
            'type_menu' => 'rule-approval-director',
        ]);
    }

    public function show(RuleVersion $ruleVersion)
    {
        $this->expiryService->expireExpiredConfigurations();
        $ruleVersion->refresh();

        $ruleVersion->load(['rule', 'salaryComponents']);

        $versions = RuleVersion::with('salaryComponents')
            ->where('rule_id', $ruleVersion->rule_id)
            ->latest('version')
            ->get();

        return view('rules.repository.rule-detail', [
            'ruleVersion' => $ruleVersion,
            'versions' => $versions,
            'type_menu' => 'rules',
        ]);
    }

    // menampilkan halaman edit untuk versi rule tertentu, dengan memeriksa status dan approval_status
    public function edit(RuleVersion $ruleVersion)
    {
        $ruleVersion->load(['rule', 'salaryComponents']);

        if ($ruleVersion->approval_status === RuleVersion::APPROVAL_APPROVED) {
            return redirect()
                ->route('hrd.rules.show', $ruleVersion)
                ->with('error', 'Versi aturan yang sudah approved tidak dapat diedit.');
        }

        if ($ruleVersion->status !== RuleVersion::STATUS_DRAFT) {
            return redirect()
                ->route('hrd.rules.show', $ruleVersion)
                ->with('error', 'Hanya versi dengan status DRAFT yang dapat diedit.');
        }

        $components = SalaryComponent::where('is_active', true)
            ->orderBy('component_code')
            ->get();

        $availableRateOptions = $this->resolveUsableRateOptionsForDefinition();
        $availableRateKeys = collect($availableRateOptions)->pluck('rateKey')->values()->all();
        $conditionValueOptions = $this->resolveConditionValueOptionsForDefinition();

        return view('rules.repository.edit-rule', [
            'ruleVersion' => $ruleVersion,
            'components' => $components,
            'availableRateKeys' => $availableRateKeys,
            'availableRateOptions' => $availableRateOptions,
            'conditionValueOptions' => $conditionValueOptions,
            'type_menu' => 'rules',
        ]);
    }

    // membuat versi baru dari versi rule yang sedang aktif dengan memeriksa status dan draft yang ada
    public function storeVersion(Request $request, RuleVersion $ruleVersion)
    {
        $ruleVersion->load(['rule', 'salaryComponents']);

        if (!in_array($ruleVersion->status, [RuleVersion::STATUS_ACTIVE, RuleVersion::STATUS_EXPIRED], true)) {
            return redirect()
                ->route('hrd.rules.show', $ruleVersion)
                ->with('error', 'Versi baru hanya dapat dibuat dari aturan yang aktif atau expired.');
        }

        $existingDraft = RuleVersion::where('rule_id', $ruleVersion->rule_id)
            ->where('status', RuleVersion::STATUS_DRAFT)
            ->latest('version')
            ->first();

        if ($existingDraft) {
            if ($existingDraft->approval_status === RuleVersion::APPROVAL_APPROVED) {
                return redirect()
                    ->route('hrd.rules.show', $existingDraft)
                    ->with(
                        'error',
                        "Versi {$existingDraft->version} sudah approved dan perlu diaktifkan sebelum membuat versi baru."
                    );
            }

            return redirect()
                ->route('hrd.rules.edit', $existingDraft)
                ->with(
                    'error',
                    "Tidak dapat membuat versi baru karena masih ada draft versi {$existingDraft->version}. " .
                        "Silakan lanjutkan atau ajukan draft tersebut terlebih dahulu."
                );
        }

        // membuat versi baru dari versi rule
        return DB::transaction(function () use ($request, $ruleVersion) {
            $nextVersionNumber = (int) RuleVersion::where('rule_id', $ruleVersion->rule_id)->max('version') + 1;

            // membuat versi baru dengan status DRAFT dan approval_status PENDING
            $newVersion = RuleVersion::create([
                'rule_id' => $ruleVersion->rule_id,
                'version' => $nextVersionNumber,
                'status' => RuleVersion::STATUS_DRAFT,
                'approval_status' => RuleVersion::APPROVAL_PENDING,
                'definition' => $ruleVersion->definition,
                'created_by' => $request->user()?->id,
                'approved_by' => null,
                'approved_at' => null,
                'rejected_by' => null,
                'rejected_at' => null,
                'decision_notes' => null,
                'activated_at' => null,
            ]);

            // menyalin komponen gaji dari versi rule lama ke versi baru
            $componentIds = $ruleVersion->salaryComponents
                ->pluck('component_id')
                ->filter()
                ->unique()
                ->values();

            foreach ($componentIds as $componentId) {
                RuleVersionComponent::create([
                    'rule_version_id' => $newVersion->id,
                    'component_id' => $componentId,
                ]);
            }

            AuditLogger::log(
                $request,
                'RULE_VERSION_CREATE',
                $newVersion->id,
                null,
                [
                    'rule_id' => $ruleVersion->rule_id,
                    'source_rule_version_id' => $ruleVersion->id,
                    'version' => $newVersion->version,
                    'status' => $newVersion->status,
                    'approval_status' => $newVersion->approval_status,
                    'definition' => $newVersion->definition,
                    'component_ids' => $componentIds->all(),
                ],
                'Created new draft rule version from existing version'
            );

            // mengarahkan pengguna ke halaman edit versi baru dengan pesan sukses
            return redirect()
                ->route('hrd.rules.edit', [
                    'ruleVersion' => $newVersion,
                    'from_new' => 1,
                    'source_version_id' => $ruleVersion->id,
                ])
                ->with('success', "Draft versi {$newVersion->version} berhasil dibuat. Silakan edit dulu sebelum diajukan.");
        });
    }

    // membatalkan pembuatan versi baru dari versi rule yang sedang aktif, hanya berlaku untuk draft baru
    public function cancelVersionCreation(Request $request, RuleVersion $ruleVersion)
    {
        if (!$request->boolean('from_new')) {
            return redirect()
                ->route('hrd.rules.show', $ruleVersion)
                ->with('error', 'Pembatalan hanya berlaku untuk draft versi baru yang baru dibuat.');
        }

        if ($ruleVersion->status !== RuleVersion::STATUS_DRAFT) {
            return redirect()
                ->route('hrd.rules.show', $ruleVersion)
                ->with('error', 'Hanya versi DRAFT yang dapat dibatalkan.');
        }

        $sourceVersionId = (int) $request->input('source_version_id');
        $redirectUrl = route('hrd.rules');

        if ($sourceVersionId > 0) {
            $sourceVersion = RuleVersion::where('id', $sourceVersionId)
                ->where('rule_id', $ruleVersion->rule_id)
                ->first();

            if ($sourceVersion) {
                $redirectUrl = route('hrd.rules.show', $sourceVersion);
            }
        }

        $before = $ruleVersion->load(['rule', 'salaryComponents'])->toArray();
        $deletedVersionNumber = $ruleVersion->version;
        $deletedRuleVersionId = $ruleVersion->id;

        $ruleVersion->delete();

        AuditLogger::log(
            $request,
            'RULE_VERSION_DISABLE',
            $deletedRuleVersionId,
            $before,
            null,
            'Cancelled draft rule version creation'
        );

        return redirect($redirectUrl)->with(
            'success',
            "Pembuatan draft versi {$deletedVersionNumber} dibatalkan dan data tidak disimpan."
        );
    }

    // memperbarui versi rule yang ada dengan memeriksa status dan approval_status serta menangani -
    // - pengajuan untuk approval jika diminta
    public function updateVersion(Request $request, RuleVersion $ruleVersion): JsonResponse
    {
        if ($ruleVersion->approval_status === RuleVersion::APPROVAL_APPROVED) {
            abort(422, 'Versi aturan yang sudah approved tidak dapat diedit.');
        }

        if ($ruleVersion->status !== RuleVersion::STATUS_DRAFT) {
            abort(422, 'Hanya versi DRAFT yang dapat diedit.');
        }

        // memeriksa apakah pengguna ingin mengajukan versi rule untuk approval setelah menyimpan
        $submitAfterSave = filter_var($request->input('submit_after_save', false), FILTER_VALIDATE_BOOLEAN);
        $data = $this->validateRulePayload($request);
        $component = $this->findActiveComponent($data['definition']['action']['code']);

        // memeriksa apakah semua rate yang direferensikan dalam definisi rule tersedia dan dapat digunakan
        if ($submitAfterSave) {
            $duplicateVersion = $this->findDuplicateRuleVersionByNameTargetComponentAndFormula($data, (int) $ruleVersion->rule_id);

            if ($duplicateVersion) {
                return $this->duplicateRuleResponse($duplicateVersion);
            }

            $this->assertReferencedRatesAreUsable(
                (array) ($data['definition'] ?? []),
                null,
                'submit',
                $request,
                $ruleVersion
            );
        }

        // melakukan pembaruan versi rule dalam transaksi database untuk memastikan konsistensi data
        return DB::transaction(function () use ($request, $ruleVersion, $data, $component, $submitAfterSave) {
            $before = $ruleVersion->load(['rule', 'salaryComponents'])->toArray();

            $ruleUpdatePayload = [
                'name' => $data['name'],
            ];

            if (Schema::hasColumn('rules', 'description')) {
                $ruleUpdatePayload['description'] = $data['description'] ?? null;
            }

            $ruleVersion->rule->update($ruleUpdatePayload);

            $ruleVersion->update([
                'definition' => $data['definition'],
                'created_by' => $request->user()?->id ?? $ruleVersion->created_by,
                'approval_status' => $submitAfterSave ? RuleVersion::APPROVAL_PENDING : $ruleVersion->approval_status,
                'approved_by' => null,
                'approved_at' => null,
                'rejected_by' => null,
                'rejected_at' => null,
                'decision_notes' => null,
            ]);

            RuleVersionComponent::where('rule_version_id', $ruleVersion->id)->delete();

            RuleVersionComponent::create([
                'rule_version_id' => $ruleVersion->id,
                'component_id' => $component->component_id,
            ]);

            AuditLogger::log(
                $request,
                'RULE_VERSION_UPDATE',
                $ruleVersion->id,
                $before,
                $ruleVersion->fresh()->load(['rule', 'salaryComponents'])->toArray(),
                $submitAfterSave
                    ? 'Updated draft rule version and submitted for approval'
                    : 'Updated draft rule version'
            );

            if ($submitAfterSave) {
                AuditLogger::log(
                    $request,
                    'RULE_VERSION_SUBMIT',
                    $ruleVersion->id,
                    $before,
                    $ruleVersion->fresh()->toArray(),
                    'Submitted updated draft rule version for director approval'
                );
            }

            return response()->json([
                'message' => $submitAfterSave
                    ? 'Perubahan berhasil disimpan dan diajukan untuk approval.'
                    : 'Draft versi berhasil disimpan.',
                'redirect_url' => route('hrd.rules.show', $ruleVersion),
                'rule_version_id' => $ruleVersion->id,
                'version' => $ruleVersion->version,
                'status' => $ruleVersion->status,
                'approval_status' => $ruleVersion->approval_status,
            ]);
        });
    }

    // Memvalidasi payload form rule sebelum disimpan atau diajukan ke approval.
    private function validateRulePayload(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
            'definition' => 'required|array',
            'definition.conditions' => 'required|array|min:1',
            'definition.action' => 'required|array',
            'definition.action.type' => 'required|string',
            'definition.action.code' => 'required|string|max:50',
            'definition.action.formula' => 'required|string',
            'definition.meta' => 'nullable|array',
            'definition.meta.effective_date' => 'nullable|date',
            'definition.meta.end_date' => 'nullable|date',
        ]);

        // Membersihkan input agar format nama, tanggal, action, dan formula konsisten.
        $data['name'] = Str::of((string) $data['name'])->squish()->value();
        $data['description'] = Str::of((string) ($data['description'] ?? ''))->squish()->value();
        $data['definition']['meta'] = is_array($data['definition']['meta'] ?? null)
            ? $data['definition']['meta']
            : [];
        $data['definition']['meta']['description'] = $data['description'];
        $data['definition']['meta']['priority'] = strtoupper(trim((string) ($data['definition']['meta']['priority'] ?? 'NORMAL')));
        $data['definition']['meta']['effective_date'] = blank($data['definition']['meta']['effective_date'] ?? null)
            ? null
            : Carbon::parse($data['definition']['meta']['effective_date'])->toDateString();
        $data['definition']['meta']['end_date'] = blank($data['definition']['meta']['end_date'] ?? null)
            ? null
            : Carbon::parse($data['definition']['meta']['end_date'])->toDateString();
        if (
            $data['definition']['meta']['effective_date'] !== null
            && $data['definition']['meta']['end_date'] !== null
            && $data['definition']['meta']['end_date'] < $data['definition']['meta']['effective_date']
        ) {
            throw ValidationException::withMessages([
                'definition.meta.end_date' => ['Tanggal berakhir tidak boleh sebelum tanggal berlaku.'],
            ]);
        }
        $data['definition']['action']['code'] = strtoupper(trim($data['definition']['action']['code']));
        $data['definition']['action']['type'] = strtoupper(trim((string) $data['definition']['action']['type']));
        $data['definition']['action']['formula'] = Str::of((string) $data['definition']['action']['formula'])
            ->replaceMatches('/\s+/', ' ')
            ->trim()
            ->value();
        $this->assertConditionGroupDepth((array) ($data['definition']['conditions'] ?? []));
        $this->ruleDefinitionValidator->validate(
            (array) ($data['definition'] ?? []),
            $this->ruleDefinitionValidationDate((array) ($data['definition'] ?? [])),
            'save'
        );
        $this->assertReferencedRatesAreUsable((array) ($data['definition'] ?? []), null, 'save');

        return $data;
    }

    /**
     * Gunakan effective_date rule sebagai tanggal validasi dependency jika tersedia.
     *
     * @param array<string,mixed> $definition
     */
    private function ruleDefinitionValidationDate(array $definition, ?Carbon $fallback = null): ?Carbon
    {
        $effectiveDate = data_get($definition, 'meta.effective_date');
        if (blank($effectiveDate)) {
            return $fallback;
        }

        try {
            return Carbon::parse((string) $effectiveDate)->startOfDay();
        } catch (\Throwable) {
            return $fallback;
        }
    }

    /**
     * Batasi nested group conditions maksimal 2 tingkat.
     */

    // Membatasi kedalaman group kondisi agar struktur rule tetap mudah dibaca dan diproses.
    private function assertConditionGroupDepth(array $conditions): void
    {
        $maxDepth = $this->getConditionGroupDepth($conditions, 0);
        if ($maxDepth > self::MAX_CONDITION_GROUP_DEPTH) {
            throw ValidationException::withMessages([
                'definition.conditions' => [
                    'Maksimal tingkat group kondisi adalah ' . self::MAX_CONDITION_GROUP_DEPTH . '.',
                ],
            ]);
        }
    }

    // Menghitung kedalaman group kondisi secara rekursif untuk mendukung validasi batas nested.
    private function getConditionGroupDepth(array $node, int $depth): int
    {
        $rules = $node['rules'] ?? null;
        if (!is_array($rules)) {
            return $depth;
        }

        $maxDepth = $depth;
        foreach ($rules as $rule) {
            if (!is_array($rule)) {
                continue;
            }

            if (isset($rule['rules']) && is_array($rule['rules'])) {
                $nestedDepth = $this->getConditionGroupDepth($rule, $depth + 1);
                if ($nestedDepth > $maxDepth) {
                    $maxDepth = $nestedDepth;
                }
            }
        }

        return $maxDepth;
    }

    // Memastikan komponen target action adalah komponen gaji aktif yang boleh diisi rule.
    private function findActiveComponent(string $actionCode): SalaryComponent
    {
        $component = SalaryComponent::where('component_code', $actionCode)
            ->where('is_active', true)
            ->first();

        if (!$component) {
            throw ValidationException::withMessages([
                'definition.action.code' => [
                    "Component code '{$actionCode}' tidak ditemukan di salary_components atau tidak aktif."
                ],
            ]);
        }

        return $component;
    }

    // memeriksa apakah pengguna saat ini memiliki peran DIRECTOR sebelum mengizinkan tindakan tertentu
    private function requireDirector(Request $request): void
    {
        $u = $request->user();
        $role = strtolower((string) ($u->role ?? ''));
        if (!$u || !in_array($role, ['director', 'direktur'], true)) {
            abort(403, 'Only DIRECTOR can approve/reject rules.');
        }
    }

    // Mengecek duplikasi rule berdasarkan nama aturan, komponen target, dan rumus yang sama.
    private function findDuplicateRuleVersionByNameTargetComponentAndFormula(array $payload, ?int $ignoreRuleId = null): ?RuleVersion
    {
        $targetRuleName = $this->normalizeRuleNameForSignature((string) ($payload['name'] ?? ''));
        $targetComponentCode = strtoupper(trim((string) data_get($payload, 'definition.action.code', '')));
        $targetFormula = $this->normalizeFormulaForSignature((string) data_get($payload, 'definition.action.formula', ''));

        if ($targetRuleName === '' || $targetComponentCode === '' || $targetFormula === '') {
            return null;
        }

        $versions = RuleVersion::query()
            ->with(['rule:id,name'])
            ->when($ignoreRuleId !== null, function ($query) use ($ignoreRuleId) {
                $query->where('rule_id', '!=', $ignoreRuleId);
            })
            ->orderByDesc('id')
            ->get([
                'id',
                'rule_id',
                'version',
                'status',
                'approval_status',
                'definition',
            ]);

        foreach ($versions as $version) {
            $candidateRuleName = $this->normalizeRuleNameForSignature((string) data_get($version, 'rule.name', ''));
            if ($candidateRuleName !== $targetRuleName) {
                continue;
            }

            $definition = is_array($version->definition) ? $version->definition : [];
            $candidateComponentCode = strtoupper(trim((string) data_get($definition, 'action.code', '')));

            if ($candidateComponentCode !== $targetComponentCode) {
                continue;
            }

            $candidateFormula = $this->normalizeFormulaForSignature(
                (string) data_get($definition, 'action.formula', '')
            );

            if (hash_equals($targetFormula, $candidateFormula)) {
                return $version;
            }
        }

        return null;
    }

    // Membuat response validasi saat rule baru terbukti sama dengan rule lain.
    private function duplicateRuleResponse(RuleVersion $duplicateVersion): JsonResponse
    {
        $recommendedUrl = $duplicateVersion->status === RuleVersion::STATUS_DRAFT
            ? route('hrd.rules.edit', $duplicateVersion)
            : route('hrd.rules.show', $duplicateVersion);

        return response()->json([
            'message' => 'Aturan dengan nama, komponen target, dan rumus yang sama sudah ada. Silakan gunakan aturan yang sudah ada atau ubah nama/komponen target/rumus sebelum diajukan approval.',
            'duplicate_rule' => [
                'rule_id' => $duplicateVersion->rule_id,
                'rule_name' => (string) data_get($duplicateVersion, 'rule.name', ''),
                'rule_version_id' => $duplicateVersion->id,
                'version' => $duplicateVersion->version,
                'status' => $duplicateVersion->status,
                'approval_status' => $duplicateVersion->approval_status,
                'target_component_code' => (string) data_get($duplicateVersion->definition, 'action.code', ''),
                'recommended_url' => $recommendedUrl,
                'detail_url' => route('hrd.rules.show', $duplicateVersion),
            ],
        ], 422);
    }

    // Menormalisasi nama rule agar perbedaan huruf besar/kecil dan spasi tidak membuat duplikat lolos.
    private function normalizeRuleNameForSignature(string $name): string
    {
        return Str::of($name)->squish()->lower()->value();
    }

    // Menormalisasi rumus agar perbedaan spasi seperti "a * b" dan "a*b" tetap dianggap sama.
    private function normalizeFormulaForSignature(string $formula): string
    {
        $normalized = Str::of($formula)->replaceMatches('/\s+/', ' ')->trim()->value();
        $normalized = preg_replace('/\s*([()+\-*\/])\s*/', '$1', $normalized) ?? $normalized;

        return Str::lower($normalized);
    }

    /**
     * CREATE rule + first version (DRAFT, approval PENDING).
     * Also maps the rule_version to a salary component based on action.code.
     */

    // membuat rule baru beserta versi pertamanya (DRAFT, approval PENDING) dan memetakan versi-
    // - rule ke komponen gaji berdasarkan action.code
    public function store(Request $request)
    {
        $data = $this->validateRulePayload($request);
        $component = $this->findActiveComponent($data['definition']['action']['code']);

        return DB::transaction(function () use ($request, $data, $component) {
            $duplicateVersion = $this->findDuplicateRuleVersionByNameTargetComponentAndFormula($data);

            if ($duplicateVersion) {
                return $this->duplicateRuleResponse($duplicateVersion);
            }

            $ruleCreatePayload = [
                'name' => $data['name'],
            ];

            if (Schema::hasColumn('rules', 'description')) {
                $ruleCreatePayload['description'] = $data['description'] ?? null;
            }

            // 1) buat rule master baru
            $rule = Rule::create($ruleCreatePayload);

            // 2) buat rule version pertama dengan status DRAFT dan approval_status PENDING
            $version = RuleVersion::create([
                'rule_id' => $rule->id,
                'version' => 1,
                'status' => RuleVersion::STATUS_DRAFT,
                'approval_status' => RuleVersion::APPROVAL_PENDING,
                'definition' => $data['definition'],
                'created_by' => $request->user()?->id,
            ]);

            // 3) map rule_version -> component_id
            RuleVersionComponent::create([
                'rule_version_id' => $version->id,
                'component_id' => $component->component_id,
            ]);

            AuditLogger::log(
                $request,
                'RULE_CREATE',
                $version->id,
                null,
                ['rule_id' => $rule->id, 'rule_name' => $rule->name],
                "Created rule master"
            );

            AuditLogger::log(
                $request,
                'RULE_VERSION_CREATE',
                $version->id,
                null,
                [
                    'rule_id' => $rule->id,
                    'version' => $version->version,
                    'status' => $version->status,
                    'approval_status' => $version->approval_status,
                    'definition' => $version->definition,
                    'component_code' => $component->component_code,
                    'component_id' => $component->component_id,
                ],
                "Created first rule version and automatically submitted for approval"
            );

            AuditLogger::log(
                $request,
                'RULE_VERSION_SUBMIT',
                $version->id,
                [
                    'approval_status' => null,
                    'status' => null,
                ],
                [
                    'rule_id' => $rule->id,
                    'version' => $version->version,
                    'status' => $version->status,
                    'approval_status' => $version->approval_status,
                    'component_code' => $component->component_code,
                ],
                'Submitted new rule version for director approval'
            );

            return response()->json([
                'message' => 'Aturan berhasil disimpan dan otomatis diajukan ke direktur untuk approval',
                'rule_id' => $rule->id,
                'rule_version_id' => $version->id,
                'version' => $version->version,
                'status' => $version->status,
                'approval_status' => $version->approval_status,
                'component_code' => $component->component_code,
                'component_id' => $component->component_id,
            ], 201);
        });
    }

    //
    public function submitVersion(Request $request, RuleVersion $ruleVersion)
    {
        if ($ruleVersion->status !== RuleVersion::STATUS_DRAFT) {
            abort(422, 'Only DRAFT versions can be submitted.');
        }

        // memeriksa apakah semua rate yang direferensikan dalam definisi rule tersedia dan dapat digunakan
        $definition = is_array($ruleVersion->definition) ? $ruleVersion->definition : [];
        $ruleVersion->loadMissing('rule');
        $duplicateVersion = $this->findDuplicateRuleVersionByNameTargetComponentAndFormula([
            'name' => (string) ($ruleVersion->rule?->name ?? ''),
            'definition' => $definition,
        ], (int) $ruleVersion->rule_id);

        if ($duplicateVersion) {
            return $this->duplicateRuleResponse($duplicateVersion);
        }

        $this->ruleDefinitionValidator->validate(
            $definition,
            $this->ruleDefinitionValidationDate($definition),
            'submit'
        );
        $this->assertNoActiveRuleConflicts($definition, $ruleVersion);
        $this->assertReferencedRatesAreUsable($definition, null, 'submit', $request, $ruleVersion);

        $before = $ruleVersion->toArray();

        $ruleVersion->update([
            'approval_status' => RuleVersion::APPROVAL_PENDING,
            'decision_notes' => null,
            'approved_by' => null,
            'approved_at' => null,
            'rejected_by' => null,
            'rejected_at' => null,
        ]);

        AuditLogger::log(
            $request,
            'RULE_VERSION_SUBMIT',
            $ruleVersion->id,
            $before,
            $ruleVersion->fresh()->toArray(),
            'Submitted rule version for director approval'
        );

        return response()->json([
            'message' => 'Rule version submitted for approval',
            'rule_version' => $ruleVersion->fresh(),
        ]);
    }

    /**
     * DIRECTOR: Approve a rule version.
     */
    public function approveVersion(Request $request, RuleVersion $ruleVersion)
    {
        $this->requireDirector($request);
        $this->assertRuleVersionPendingApproval($ruleVersion);

        $definition = is_array($ruleVersion->definition) ? $ruleVersion->definition : [];
        $this->ruleDefinitionValidator->validate(
            $definition,
            $this->ruleDefinitionValidationDate($definition),
            'approve'
        );
        $this->assertNoActiveRuleConflicts($definition, $ruleVersion);
        $this->assertReferencedRatesAreUsable($definition, null, 'approve', $request, $ruleVersion);

        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $before = $ruleVersion->toArray();

        $ruleVersion->update([
            'approval_status' => RuleVersion::APPROVAL_APPROVED,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'rejected_by' => null,
            'rejected_at' => null,
            'decision_notes' => $data['notes'] ?? null,
        ]);

        AuditLogger::log(
            $request,
            'RULE_VERSION_APPROVE',
            $ruleVersion->id,
            $before,
            $ruleVersion->fresh()->toArray(),
            'Director approved rule version'
        );

        return response()->json([
            'message' => 'Rule version approved',
            'rule_version' => $ruleVersion->fresh(),
        ]);
    }

    public function approveVersionWeb(Request $request, RuleVersion $ruleVersion)
    {
        $this->approveVersion($request, $ruleVersion);

        return redirect()
            ->route('rule-approval-detail-director', $ruleVersion)
            ->with('success', 'Rule version berhasil di-approve.');
    }

    /**
     * DIRECTOR: Reject a rule version (notes required).
     */
    public function rejectVersion(Request $request, RuleVersion $ruleVersion)
    {
        $this->requireDirector($request);
        $this->assertRuleVersionPendingApproval($ruleVersion);

        $data = $request->validate([
            'notes' => ['required', 'string', 'max:1000'],
        ]);

        $before = $ruleVersion->toArray();

        $ruleVersion->update([
            'approval_status' => RuleVersion::APPROVAL_REJECTED,
            'rejected_by' => $request->user()->id,
            'rejected_at' => now(),
            'approved_by' => null,
            'approved_at' => null,
            'decision_notes' => $data['notes'],
        ]);

        AuditLogger::log(
            $request,
            'RULE_VERSION_REJECT',
            $ruleVersion->id,
            $before,
            $ruleVersion->fresh()->toArray(),
            'Director rejected rule version'
        );

        return response()->json([
            'message' => 'Rule version rejected',
            'rule_version' => $ruleVersion->fresh(),
        ]);
    }

    public function rejectVersionWeb(Request $request, RuleVersion $ruleVersion)
    {
        $this->rejectVersion($request, $ruleVersion);

        return redirect()
            ->route('rule-approval-detail-director', $ruleVersion)
            ->with('success', 'Rule version berhasil di-reject.');
    }

    // memastikan bahwa versi rule memiliki status approval PENDING sebelum di-approve atau di-reject
    private function assertRuleVersionPendingApproval(RuleVersion $ruleVersion): void
    {
        if ($ruleVersion->approval_status === RuleVersion::APPROVAL_PENDING) {
            return;
        }

        throw ValidationException::withMessages([
            'approval_status' => [
                'Hanya versi aturan dengan status approval PENDING yang dapat disetujui atau ditolak.',
            ],
        ]);
    }

    // mengaktifkan versi rule yang sudah disetujui (approval APPROVED) dan memeriksa apakah-
    // - semua rate yang direferensikan tersedia
    public function activate(Request $request, Rule $rule, int $version)
    {
        $rv = DB::transaction(function () use ($request, $rule, $version): RuleVersion {
            // Serialise rule-set changes. Conflict validation and activation
            // must observe the same locked state.
            Rule::query()->lockForUpdate()->get(['id']);

            $lockedRule = Rule::query()->whereKey($rule->getKey())->lockForUpdate()->firstOrFail();
            $candidate = RuleVersion::query()
                ->where('rule_id', $lockedRule->getKey())
                ->where('version', $version)
                ->lockForUpdate()
                ->firstOrFail();
            $before = $candidate->toArray();
            $definition = is_array($candidate->definition) ? $candidate->definition : [];

            $this->ruleDefinitionValidator->validate(
                $definition,
                $this->ruleDefinitionValidationDate($definition),
                'activate'
            );
            $this->assertNoActiveRuleConflicts($definition, $candidate);
            $this->assertReferencedRatesAreUsable($definition, null, 'activate', $request, $candidate);
            $candidate->activate();
            $after = $candidate->fresh()->toArray();

            AuditLogger::log(
                $request,
                'RULE_VERSION_ACTIVATE',
                $candidate->id,
                $before,
                $after,
                'Activated approved rule version'
            );

            return $candidate->fresh();
        }, 3);

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Rule version activated',
                'rule_id' => $rule->id,
                'version' => $version,
                'rule_version' => $rv->fresh(),
            ]);
        }

        return redirect()
            ->route('hrd.rules.show', $rv)
            ->with('success', 'Rule versi ' . $version . ' berhasil diaktifkan.');
    }

    /**
     * Disable a rule version (set INACTIVE).
     */
    /** Reject conflicts before submit, approval, and activation. */
    private function assertNoActiveRuleConflicts(array $candidateDefinition, RuleVersion $candidate): void
    {
        $activeDefinitions = RuleVersion::query()
            ->where('status', RuleVersion::STATUS_ACTIVE)
            ->where('approval_status', RuleVersion::APPROVAL_APPROVED)
            // Activation replaces the active version of the same rule master.
            ->where('rule_id', '!=', $candidate->rule_id)
            ->pluck('definition')
            ->filter(fn ($definition): bool => is_array($definition))
            ->values()
            ->all();

        app(RuleConflictAnalyzer::class)->validateDefinitionSet([
            ...$activeDefinitions,
            $candidateDefinition,
        ]);
    }

    public function disableVersion(Request $request, RuleVersion $ruleVersion)
    {
        if ($ruleVersion->status !== RuleVersion::STATUS_ACTIVE) {
            if ($request->wantsJson()) {
                return response()->json([
                    'message' => 'Hanya aturan yang sedang aktif yang dapat dinonaktifkan.',
                ], 422);
            }

            return redirect()
                ->route('hrd.rules.show', $ruleVersion)
                ->with('error', 'Hanya aturan yang sedang aktif yang dapat dinonaktifkan.');
        }

        $before = $ruleVersion->toArray();

        $ruleVersion->update(['status' => RuleVersion::STATUS_INACTIVE]);

        $after = $ruleVersion->fresh()->toArray();

        AuditLogger::log(
            $request,
            'RULE_VERSION_DISABLE',
            $ruleVersion->id,
            $before,
            $after,
            "Disabled rule version (set to INACTIVE)"
        );

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Rule version disabled (INACTIVE)',
                'rule_version' => $ruleVersion->fresh(),
            ]);
        }

        return redirect()
            ->route('hrd.rules.show', $ruleVersion)
            ->with('success', 'Aturan berhasil dinonaktifkan.');
    }

    /**
     * Simulate a draft/new rule definition using sample facts loaded from database.
     */
    // Memvalidasi draft rule lalu menjalankan simulasi memakai facts database atau facts uji sistem.
    public function simulateDraft(Request $request): JsonResponse
    {
        $data = $request->validate([
            'definition' => 'required|array',
            'definition.conditions' => 'required|array|min:1',
            'definition.action' => 'required|array',
            'definition.action.type' => 'required|string',
            'definition.action.code' => 'required|string|max:50',
            'definition.action.formula' => 'required|string',
            'salary_date' => 'nullable|date',
        ]);
        $this->assertConditionGroupDepth((array) ($data['definition']['conditions'] ?? []));

        $salaryDate = Carbon::parse((string) ($data['salary_date'] ?? now()->toDateString()));
        $definition = $data['definition'];
        $definition['action']['code'] = strtoupper(trim((string) $definition['action']['code']));
        $definition['action']['type'] = strtoupper(trim((string) ($definition['action']['type'] ?? '')));
        $definition['action']['formula'] = Str::of((string) ($definition['action']['formula'] ?? ''))
            ->replaceMatches('/\s+/', ' ')
            ->trim()
            ->value();
        $this->ruleDefinitionValidator->validate($definition, $salaryDate, 'simulate');
        $this->assertReferencedRatesAreUsable($definition, $salaryDate, 'simulate');

        // maksimal total sample karyawannya adalah 10
        $sampleMasterSalaries = $this->loadSimulationMasterSalarySamples($salaryDate, 10);
        $realSampleCount = $sampleMasterSalaries->count();

        // menyiapkan payload untuk engine simulasi dan menghitung hasil simulasi-
        // - untuk setiap sample karyawan
        $targetCode = strtoupper((string) $definition['action']['code']);
        $ruleForEngine = $this->normalizeDefinitionForGoEngine($definition);
        $ruleEngineService = app(PayrollRuleEngineService::class);
        $engineModeCounter = [
            'go_engine' => 0,
            'php_fallback' => 0,
        ];
        $matchCount = 0;
        $totalActionCount = 0;
        $processedSampleCount = 0;
        $sampleResults = [];
        $skippedSamples = [];
        $firstPayload = null;
        $firstEngineResponse = null;
        $lastEngineError = null;

        $processSimulationEntry = function (
            MasterSalary $sampleMasterSalary,
            array $overrides = [],
            string $sampleSource = 'database',
            string $sampleSourceLabel = 'Data asli database'
        ) use (
            $salaryDate,
            $definition,
            $ruleForEngine,
            $ruleEngineService,
            $targetCode,
            &$engineModeCounter,
            &$matchCount,
            &$totalActionCount,
            &$processedSampleCount,
            &$sampleResults,
            &$skippedSamples,
            &$firstPayload,
            &$firstEngineResponse,
            &$lastEngineError
        ): void {
            if (! $sampleMasterSalary->user) {
                $skippedSamples[] = [
                    'master_salary_id' => $sampleMasterSalary->id_master_salary,
                    'employee_id' => $sampleMasterSalary->id_user,
                    'sample_source' => $sampleSource,
                    'reason' => 'User karyawan tidak ditemukan.',
                ];

                return;
            }

            if ($sampleSource === 'system_test') {
                $facts = $this->buildSystemTestFacts($sampleMasterSalary, $salaryDate, $overrides, $sampleSourceLabel);
            } else {
                try {
                    $facts = $ruleEngineService->buildFactsFromDatabase(
                        $sampleMasterSalary,
                        $salaryDate,
                        $overrides
                    );
                } catch (\Throwable $e) {
                    $skippedSamples[] = [
                        'master_salary_id' => $sampleMasterSalary->id_master_salary,
                        'employee_id' => $sampleMasterSalary->id_user,
                        'employee_name' => $sampleMasterSalary->user?->name,
                        'sample_source' => $sampleSource,
                        'reason' => 'Gagal membangun facts dari database: '.$e->getMessage(),
                    ];

                    return;
                }
            }

            if ($sampleSource !== 'database') {
                data_set($facts, 'source.type', $sampleSource);
                data_set($facts, 'source.sample_source_label', $sampleSourceLabel);
            }

            $processedSampleCount++;

            $componentType = SalaryComponent::query()
                ->where('component_code', $targetCode)
                ->value('component_type');

            $payload = [
                'rules' => [$ruleForEngine],
                'facts' => $facts,
                'component_types' => in_array(strtoupper((string) $componentType), ['EARNING', 'DEDUCTION'], true)
                    ? [$targetCode => strtoupper((string) $componentType)]
                    : [],
            ];

            if ($firstPayload === null) {
                $firstPayload = $payload;
            }

            $engineResponse = null;
            $engineMode = 'go_engine';
            $engineError = null;

            // mencoba mengirim payload ke rule engine eksternal (Go engine) untuk simulasi
            try {
                $endpoint = rtrim((string) config('services.rule_engine.url', 'http://localhost:8081'), '/').'/execute';
                $response = Http::timeout(15)->acceptJson()->post($endpoint, $payload);

                if ($response->ok() && is_array($response->json())) {
                    $engineResponse = $response->json();
                } else {
                    $engineMode = 'php_fallback';
                    $engineError = 'Rule engine tidak tersedia / response tidak valid.';
                }
            } catch (\Throwable $e) {
                $engineMode = 'php_fallback';
                $engineError = $e->getMessage();
            }

            if (!is_array($engineResponse)) {
                $engineResponse = $this->simulateWithPhpFallback($definition, $facts, (string) $componentType);
            }

            if ($firstEngineResponse === null) {
                $firstEngineResponse = $engineResponse;
            }

            if ($engineError) {
                $lastEngineError = $engineError;
            }

            // menghitung jumlah aksi yang cocok dengan target code dari hasil engine
            $components = collect($engineResponse['components'] ?? []);
            $matchedByTargetCode = $components->contains(
                fn($component) => strtoupper((string) data_get($component, 'code', '')) === $targetCode
            );

            if ($matchedByTargetCode) {
                $matchCount++;
            }

            $actionCount = $components->count();
            $basicSalary = $this->decimalMaxZeroString(data_get($facts, 'employee.basic_salary', ($sampleMasterSalary->salary_amount ?? 0)));
            $summary = is_array($engineResponse['summary'] ?? null) ? $engineResponse['summary'] : [];
            $componentTotal = $this->decimalMoneyString($this->sumDecimalAmounts($components->all()));
            $grossSalary = $this->decimalMaxZeroString(
                data_get($summary, 'gross_salary', $this->decimal($basicSalary)->plus($this->decimal($componentTotal)))
            );
            $totalDeductions = $this->decimalMaxZeroString(data_get($summary, 'total_deductions', 0));
            $netSalary = $this->decimalMaxZeroString(
                data_get($summary, 'net_salary', $this->decimal($grossSalary)->minus($this->decimal($totalDeductions)))
            );
            $totalActionCount += $actionCount;
            $engineModeCounter[$engineMode] = ($engineModeCounter[$engineMode] ?? 0) + 1;

            $sampleResults[] = [
                'master_salary_id' => $sampleMasterSalary->id_master_salary,
                'employee_id' => $sampleMasterSalary->id_user,
                'employee_name' => $sampleMasterSalary->user?->name,
                'employee_role' => strtolower((string) ($sampleMasterSalary->user?->role ?? '')),
                'salary_amount' => $this->decimalMaxZeroString($sampleMasterSalary->salary_amount ?? 0),
                'matched' => $matchedByTargetCode,
                'action_count' => $actionCount,
                'engine_mode' => $engineMode,
                'generated_components' => $components
                    ->map(fn($component): array => [
                        'code' => strtoupper((string) data_get($component, 'code', '')),
                        'amount' => $this->decimalMaxZeroString(data_get($component, 'amount', 0)),
                        'source_rule' => data_get($component, 'source_rule'),
                    ])
                    ->values()
                    ->all(),
                'salary_summary' => [
                    'basic_salary' => $basicSalary,
                    'gross_salary' => $grossSalary,
                    'total_deductions' => $totalDeductions,
                    'net_salary' => $netSalary,
                ],
                'sample_source' => $sampleSource,
                'sample_source_label' => $sampleSourceLabel,
                'attendance_source' => (string) data_get($facts, 'source.attendance_source', 'unknown'),
                'facts_summary' => [
                    'employee_status' => data_get($facts, 'employee.status', '-'),
                    'contract_type' => data_get($facts, 'employee.contract_type', '-'),
                    'employee_grade' => data_get($facts, 'employee.grade', '-'),
                    'join_date' => data_get($facts, 'employee.join_date', '-'),
                    'years_of_service' => (float) data_get($facts, 'employee.years_of_service', 0),
                    'performance_score' => (float) data_get($facts, 'employee.performance_score', 0),
                    'basic_salary' => $this->decimalMaxZeroString(data_get($facts, 'employee.basic_salary', ($sampleMasterSalary->salary_amount ?? 0))),
                    'days_present' => (float) data_get($facts, 'attendance.days_present', 0),
                    'work_hours' => (float) data_get($facts, 'attendance.work_hours', 0),
                    'work_minutes' => (float) data_get($facts, 'attendance.work_minutes', 0),
                    'late_minutes' => (float) data_get($facts, 'attendance.late_minutes', 0),
                    'days_absent' => (float) data_get($facts, 'attendance.days_absent', 0),
                    'unpaid_leave_days' => (float) data_get($facts, 'attendance.unpaid_leave_days', 0),
                    'overtime_minutes' => (float) data_get($facts, 'attendance.overtime_minutes', 0),
                    'overtime_hours' => (float) data_get($facts, 'attendance.overtime_hours', 0),
                    'rates' => (array) data_get($facts, 'rates', []),
                    'components' => (array) data_get($facts, 'components', []),
                ],
                'source_summary' => [
                    'period_start' => data_get($facts, 'source.period_start'),
                    'period_end' => data_get($facts, 'source.period_end'),
                    'presence_records' => (int) data_get($facts, 'source.db_summary.presence_records', 0),
                    'approved_overtime_records' => (int) data_get($facts, 'source.db_summary.approved_overtime_records', 0),
                    'approved_leave_records' => (int) data_get($facts, 'source.db_summary.approved_leave_records', 0),
                ],
            ];
        };

        // menjalankan simulasi untuk setiap sample karyawan asli
        foreach ($sampleMasterSalaries as $sampleMasterSalary) {
            $processSimulationEntry(
                $sampleMasterSalary,
                [],
                $realSampleCount > 0 ? 'database' : 'system_test',
                $realSampleCount > 0 ? 'Data asli database' : 'Data Uji Sistem'
            );
        }

        if ($realSampleCount === 0 || $matchCount === 0) {
            $baseMasterSalary = $sampleMasterSalaries->first() ?? $this->makeSystemTestMasterSalary($salaryDate);
            foreach ($this->buildSystemTestSimulationEntries($definition, $salaryDate, $baseMasterSalary, 20) as $entry) {
                $processSimulationEntry(
                    $entry['master_salary'],
                    $entry['overrides'],
                    'system_test',
                    $entry['label']
                );
            }
        }

        if ($processedSampleCount === 0) {
            return response()->json([
                'message' => 'Data sample ditemukan, tetapi semuanya tidak valid untuk simulasi.',
                'skipped_samples' => $skippedSamples,
            ], 422);
        }

        // menghitung jumlah total sample, jumlah yang cocok, dan jumlah yang tidak cocok
        $totalSamples = $processedSampleCount;
        $notMatchedCount = max($totalSamples - $matchCount, 0);
        $systemTestSampleCount = collect($sampleResults)
            ->where('sample_source', 'system_test')
            ->count();
        $overallEngineMode = $engineModeCounter['php_fallback'] > 0 ? 'mixed' : 'go_engine';
        if ($engineModeCounter['go_engine'] === 0) {
            $overallEngineMode = 'php_fallback';
        }

        return response()->json([
            'message' => 'Simulasi berhasil dijalankan.',
            'simulation' => [
                'total_samples' => $totalSamples,
                'matched_samples' => $matchCount,
                'not_matched_samples' => $notMatchedCount,
                'action_count' => $totalActionCount,
                'target_code' => $targetCode,
                'engine_mode' => $overallEngineMode,
                'engine_mode_breakdown' => $engineModeCounter,
                'salary_date' => $salaryDate->toDateString(),
                'processed_samples' => $processedSampleCount,
                'skipped_samples' => count($skippedSamples),
                'real_samples' => $realSampleCount,
                'system_test_samples' => $systemTestSampleCount,
                'used_system_test_samples' => $systemTestSampleCount > 0,
            ],
            'samples' => $sampleResults,
            'skipped_samples' => $skippedSamples,
            'sent' => $firstPayload,
            'engine_response' => $firstEngineResponse,
            'engine_error' => $lastEngineError,
        ]);
    }

    /**
     * @param array<string,mixed> $definition
     */

    // Memastikan semua rates.* yang disebut di formula memiliki versi aktif sebelum rule diproses.
    private function assertReferencedRatesAreUsable(
        array $definition,
        ?Carbon $salaryDate = null,
        string $context = 'save',
        ?Request $request = null,
        ?RuleVersion $ruleVersion = null
    ): void
    {
        $missingRateKeys = $this->ruleRateDependencyService->missingActiveRateKeys($definition, $salaryDate);
        if (empty($missingRateKeys)) {
            return;
        }

        if ($request) {
            AuditLogger::log(
                $request,
                'RULE_DEPENDENCY_INVALID',
                $ruleVersion?->id,
                ['definition' => $definition],
                ['missing_rate_keys' => $missingRateKeys, 'context' => $context],
                'Blocked rule workflow because one or more rate dependencies have no ACTIVE version.',
                [
                    'rate_key' => $missingRateKeys[0] ?? null,
                    'reason' => strtoupper($context) . ': missing ACTIVE rate dependency.',
                ]
            );
        }

        $message = $this->buildRateDependencyValidationMessage($missingRateKeys, $context);

        throw ValidationException::withMessages([
            'definition.action.formula' => [
                $message,
            ],
        ]);
    }

    /**
     * @param array<int,string> $missingRateKeys
     */

    // Membuat pesan error yang sesuai dengan tahap proses: save, submit, approve, activate, atau execute.
    private function buildRateDependencyValidationMessage(array $missingRateKeys, string $context): string
    {
        $firstRateKey = $missingRateKeys[0] ?? 'UNKNOWN_RATE';

        return match ($context) {
            'submit' => "Rule tidak dapat dikirim ke approval karena rate '{$firstRateKey}' tidak memiliki versi aktif.",
            'approve' => "Rule tidak dapat disetujui karena dependency rate '{$firstRateKey}' sedang nonaktif.",
            'activate' => "Rule tidak dapat diaktifkan karena rate '{$firstRateKey}' tidak memiliki versi aktif.",
            'execute' => "Rule tidak dapat dieksekusi karena dependency rate '{$firstRateKey}' sedang nonaktif.",
            default => 'Rule menggunakan rate tanpa versi ACTIVE: ' . implode(', ', $missingRateKeys) . '.',
        };
    }

    /**
     * @return array<int,string>
     */

    // Mengambil daftar rate aktif yang boleh dipilih di rule builder.
    private function resolveUsableRateKeysForDefinition(?Carbon $salaryDate = null): array
    {
        return array_values(array_filter(
            array_keys($this->rateResolverService->activeRateKeyMap($salaryDate)),
            static fn (string $rateKey): bool => $rateKey !== 'tax_flat_amount'
        ));
    }

    /**
     * @return array<string,array<int,array{value:string,label:string}>>
     */
    // Menyediakan pilihan value kondisi agar input value mengikuti field yang dipilih user.
    private function resolveConditionValueOptionsForDefinition(): array
    {
        $gradeOptions = [];

        if (Schema::hasTable('salary_grades')) {
            $gradeOptions = SalaryGrade::query()
                ->when(Schema::hasColumn('salary_grades', 'status'), fn($query) => $query->where('status', 'active'))
                ->orderBy('grade_code')
                ->get(['grade_code', 'grade_name'])
                ->map(fn(SalaryGrade $grade): array => [
                    'value' => (string) $grade->grade_code,
                    'label' => trim((string) $grade->grade_code . ' - ' . (string) $grade->grade_name),
                ])
                ->values()
                ->all();
        }

        return [
            'employee.status' => [
                ['value' => 'tetap', 'label' => 'Tetap'],
                ['value' => 'freelance', 'label' => 'Freelance'],
                ['value' => 'aktif', 'label' => 'Aktif'],
                ['value' => 'nonaktif', 'label' => 'Nonaktif'],
            ],
            'employee.contract_type' => [
                ['value' => 'karyawan_tetap', 'label' => 'Karyawan Tetap'],
                ['value' => 'freelancer', 'label' => 'Freelancer'],
            ],
            'employee.has_npwp' => [
                ['value' => 'true', 'label' => 'Ya'],
                ['value' => 'false', 'label' => 'Tidak'],
            ],
            'employee.ptkp_status' => [
                ['value' => 'TK/0', 'label' => 'TK/0'],
                ['value' => 'TK/1', 'label' => 'TK/1'],
                ['value' => 'TK/2', 'label' => 'TK/2'],
                ['value' => 'TK/3', 'label' => 'TK/3'],
                ['value' => 'K/0', 'label' => 'K/0'],
                ['value' => 'K/1', 'label' => 'K/1'],
                ['value' => 'K/2', 'label' => 'K/2'],
                ['value' => 'K/3', 'label' => 'K/3'],
            ],
            'employee.grade' => $gradeOptions,
        ];
    }

    /**
     * @return array<int,array{
     *   value:string,
     *   rateKey:string,
     *   label:string,
     *   unit:string,
     *   rateType:string,
     *   source:string
     * }>
     */

    // Menyiapkan metadata rate aktif untuk dropdown variable formula di rule builder.
    private function resolveUsableRateOptionsForDefinition(?Carbon $salaryDate = null): array
    {
        $usableRateKeys = $this->resolveUsableRateKeysForDefinition($salaryDate);
        if ($usableRateKeys === []) {
            return [];
        }

        if (!Schema::hasTable('payroll_rate_settings')) {
            $fallbackOptions = PayrollRateSetting::keyOptions();

            return collect($usableRateKeys)
                ->map(function (string $rateKey) use ($fallbackOptions): array {
                    $option = $fallbackOptions[$rateKey] ?? [];

                    return [
                        'value' => "rates.{$rateKey}",
                        'rateKey' => $rateKey,
                        'label' => (string) ($option['label'] ?? PayrollRateSetting::humanizeRateKey($rateKey)),
                        'unit' => (string) ($option['unit'] ?? ''),
                        'rateType' => (string) ($option['rate_type'] ?? ''),
                        'source' => 'SYSTEM',
                    ];
                })
                ->values()
                ->all();
        }

        $columns = ['rate_setting_id', 'rate_key', 'rate_name'];
        foreach (['unit', 'rate_type', 'version', 'approved_at'] as $column) {
            if (PayrollRateSetting::tableHasColumn($column)) {
                $columns[] = $column;
            }
        }

        $query = PayrollRateSetting::query()
            ->whereIn('rate_key', $usableRateKeys)
            ->usableAt($salaryDate);

        if (PayrollRateSetting::tableHasColumn('version')) {
            $query->orderByDesc('version');
        }
        if (PayrollRateSetting::tableHasColumn('approved_at')) {
            $query->orderByDesc('approved_at');
        }

        $rates = $query
            ->orderByDesc('rate_setting_id')
            ->get(array_values(array_unique($columns)))
            ->unique(fn (PayrollRateSetting $rate): string => PayrollRateSetting::normalizeRateKey((string) $rate->rate_key))
            ->values();

        $catalogByKey = collect();
        if (Schema::hasTable('payroll_rate_key_catalog')) {
            $catalogByKey = PayrollRateKeyCatalog::query()
                ->whereIn('rate_key', $rates->pluck('rate_key')->filter()->values())
                ->get(['rate_key', 'label', 'is_system'])
                ->keyBy(fn (PayrollRateKeyCatalog $catalog): string => PayrollRateSetting::normalizeRateKey((string) $catalog->rate_key));
        }

        return $rates
            ->map(function (PayrollRateSetting $rate) use ($catalogByKey): array {
                $rateKey = PayrollRateSetting::normalizeRateKey((string) $rate->rate_key);
                $catalog = $catalogByKey->get($rateKey);
                $label = trim((string) $rate->rate_name);
                if ($label === '') {
                    $label = trim((string) ($catalog?->label ?? ''));
                }
                if ($label === '') {
                    $label = PayrollRateSetting::humanizeRateKey($rateKey);
                }

                return [
                    'value' => "rates.{$rateKey}",
                    'rateKey' => $rateKey,
                    'label' => $label,
                    'unit' => (string) ($rate->unit ?? ''),
                    'rateType' => (string) ($rate->rate_type ?? ''),
                    'source' => (bool) ($catalog?->is_system ?? false) ? 'SYSTEM' : 'CUSTOM',
                ];
            })
            ->sortBy(fn (array $option): string => mb_strtolower($option['label']))
            ->values()
            ->all();
    }

    /**
     * Load simulation samples from real and existing employee data.
     * Only active master_salary with valid linked employee are considered.
     *
     * @return Collection<int, MasterSalary>
     */

    // mengambil sampel master_salary dari data karyawan yang nyata dan sudah ada,-
    // -hanya master_salary yang aktif dengan id_user yang valid yang dipertimbangkan
    // Mengambil sample karyawan asli yang bisa dipakai untuk simulasi rule.
    private function loadSimulationMasterSalarySamples(Carbon $salaryDate, int $maxSamples = 10): Collection
    {
        // mengambil kandidat master_salary yang aktif dengan id_user yang valid dan salary_amount > 0
        $candidates = MasterSalary::query()
            ->with(['user:id,name,role'])
            ->where('status', 'active')
            ->whereNotNull('id_user')
            ->where('salary_amount', '>', 0)
            ->whereHas('user', function ($query) {
                $query->whereRaw('LOWER(role) IN (?, ?, ?)', ['karyawan', 'project manager', 'pm']);
            })
            ->orderByDesc('updated_at')
            ->get();

        if ($candidates->isEmpty()) {
            return collect();
        }

        // mengelompokkan kandidat berdasarkan id_user dan memilih record terbaru yang periodenya cocok -
        // - dengan salary_date simulasi
        $selectedByEmployee = $candidates
            ->groupBy('id_user')
            ->map(function (Collection $group) use ($salaryDate) {
                return $group
                    ->sortByDesc(function (MasterSalary $item) use ($salaryDate) {
                        $periodStart = $item->period_start ? Carbon::parse($item->period_start)->startOfDay() : null;
                        $periodEnd = $item->period_end ? Carbon::parse($item->period_end)->endOfDay() : null;
                        $coversSalaryDate = false;

                        if ($periodStart && $periodEnd && !$periodEnd->lt($periodStart)) {
                            $coversSalaryDate = $salaryDate->betweenIncluded($periodStart, $periodEnd);
                        }

                        // Prioritaskan record yang periodenya cocok dengan salary_date simulasi.
                        return ($coversSalaryDate ? 1 : 0) * 1000000000 + (int) $item->updated_at?->timestamp;
                    })
                    ->first();
            })
            ->filter()
            ->values();

        return $selectedByEmployee
            ->sortByDesc(fn(MasterSalary $item) => (int) $item->updated_at?->timestamp)
            ->take(max($maxSamples, 1)) // minimal 1
            ->values();
    }

    // Membuat master salary dummy saat database belum memiliki sample yang cocok untuk simulasi.
    private function makeSystemTestMasterSalary(Carbon $salaryDate): MasterSalary
    {
        $masterSalary = new MasterSalary();
        $masterSalary->forceFill([
            'id_master_salary' => 0,
            'id_user' => 0,
            'salary_amount' => 5000000,
            'status' => 'active',
            'employee_category' => 'karyawan_tetap',
            'tier_grade' => 'A',
            'evaluation_score' => 85,
            'period_start' => $salaryDate->copy()->startOfMonth()->toDateString(),
            'period_end' => $salaryDate->copy()->endOfMonth()->toDateString(),
            'updated_at' => now(),
        ]);

        $user = new User([
            'name' => 'Data Uji Sistem',
            'role' => 'karyawan',
        ]);
        $user->id = 0;

        $masterSalary->setRelation('user', $user);

        return $masterSalary;
    }

    /**
     * @return array<int,array{master_salary:MasterSalary,overrides:array<string,mixed>,label:string}>
     */
    // Menyusun daftar sample uji sistem agar rule tetap bisa dites dengan facts yang beragam.
    private function buildSystemTestSimulationEntries(
        array $definition,
        Carbon $salaryDate,
        ?MasterSalary $baseMasterSalary,
        int $maxSamples = 20
    ): array {
        $masterSalary = $baseMasterSalary ?? $this->makeSystemTestMasterSalary($salaryDate);
        $baseOverrides = $this->defaultSystemTestOverrides($salaryDate);
        $conditionOverrides = $this->buildOverridesForConditionTree((array) ($definition['conditions'] ?? []), $salaryDate);

        $scenarios = [
            [
                'label' => 'Data Uji Sistem 01 - Sesuai Kondisi Rule',
                'overrides' => $conditionOverrides,
            ],
            [
                'label' => 'Data Uji Sistem 02 - Karyawan Tetap Hadir Normal',
                'overrides' => [
                    'employee' => ['status' => 'tetap', 'contract_type' => 'karyawan_tetap', 'grade' => 'A', 'basic_salary' => 5000000],
                    'attendance' => ['days_present' => 22, 'work_minutes' => 10560, 'work_hours' => 176, 'days_absent' => 0, 'late_minutes' => 0, 'unpaid_leave_days' => 0, 'overtime_minutes' => 0, 'overtime_hours' => 0],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 03 - Karyawan Tetap Terlambat Ringan',
                'overrides' => [
                    'employee' => ['status' => 'tetap', 'contract_type' => 'karyawan_tetap', 'grade' => 'B', 'basic_salary' => 4500000],
                    'attendance' => ['days_present' => 22, 'work_minutes' => 10470, 'work_hours' => 174.5, 'late_minutes' => 15],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 04 - Karyawan Tetap Terlambat Berat',
                'overrides' => [
                    'employee' => ['status' => 'tetap', 'contract_type' => 'karyawan_tetap', 'grade' => 'C', 'basic_salary' => 4200000],
                    'attendance' => ['days_present' => 21, 'work_minutes' => 10080, 'work_hours' => 168, 'late_minutes' => 90],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 05 - Ada Absen',
                'overrides' => [
                    'employee' => ['status' => 'tetap', 'contract_type' => 'karyawan_tetap', 'grade' => 'B'],
                    'attendance' => ['days_present' => 20, 'days_absent' => 2, 'work_minutes' => 9600, 'work_hours' => 160],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 06 - Ada Cuti Tanpa Bayar',
                'overrides' => [
                    'employee' => ['status' => 'tetap', 'contract_type' => 'karyawan_tetap', 'grade' => 'A'],
                    'attendance' => ['days_present' => 21, 'unpaid_leave_days' => 1, 'work_minutes' => 10080, 'work_hours' => 168],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 07 - Lembur Karyawan Tetap',
                'overrides' => [
                    'employee' => ['status' => 'tetap', 'contract_type' => 'karyawan_tetap', 'grade' => 'A'],
                    'attendance' => ['days_present' => 22, 'overtime_minutes' => 120, 'overtime_hours' => 2, 'work_minutes' => 10680, 'work_hours' => 178],
                    'rates' => ['overtime_per_hour' => 100000, 'overtime_per_minute' => 1666.67],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 08 - Lembur Freelancer',
                'overrides' => [
                    'employee' => ['status' => 'freelance', 'contract_type' => 'freelancer', 'grade' => 'FREELANCE', 'basic_salary' => 3500000],
                    'attendance' => ['days_present' => 12, 'work_minutes' => 5760, 'work_hours' => 96, 'overtime_minutes' => 180, 'overtime_hours' => 3],
                    'rates' => ['overtime_per_hour' => 125000, 'overtime_per_minute' => 2083.33],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 09 - Freelancer Tanpa Lembur',
                'overrides' => [
                    'employee' => ['status' => 'freelance', 'contract_type' => 'freelancer', 'grade' => 'FREELANCE', 'basic_salary' => 3000000],
                    'attendance' => ['days_present' => 10, 'work_minutes' => 4800, 'work_hours' => 80, 'overtime_minutes' => 0, 'overtime_hours' => 0],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 10 - Freelancer Telat dan Lembur',
                'overrides' => [
                    'employee' => ['status' => 'freelance', 'contract_type' => 'freelancer', 'grade' => 'FREELANCE', 'basic_salary' => 3800000],
                    'attendance' => ['days_present' => 14, 'late_minutes' => 25, 'overtime_minutes' => 240, 'overtime_hours' => 4, 'work_minutes' => 6960, 'work_hours' => 116],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 11 - Grade A Gaji Tinggi',
                'overrides' => [
                    'employee' => ['status' => 'tetap', 'contract_type' => 'karyawan_tetap', 'grade' => 'A', 'basic_salary' => 8000000, 'performance_score' => 92],
                    'attendance' => ['days_present' => 22, 'overtime_minutes' => 60, 'overtime_hours' => 1],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 12 - Grade B Gaji Menengah',
                'overrides' => [
                    'employee' => ['status' => 'tetap', 'contract_type' => 'karyawan_tetap', 'grade' => 'B', 'basic_salary' => 5500000, 'performance_score' => 78],
                    'attendance' => ['days_present' => 21, 'late_minutes' => 10],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 13 - Grade C Gaji Awal',
                'overrides' => [
                    'employee' => ['status' => 'tetap', 'contract_type' => 'karyawan_tetap', 'grade' => 'C', 'basic_salary' => 3500000, 'performance_score' => 68],
                    'attendance' => ['days_present' => 20, 'late_minutes' => 35, 'days_absent' => 1],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 14 - Masa Kerja Lama',
                'overrides' => [
                    'employee' => ['status' => 'tetap', 'contract_type' => 'karyawan_tetap', 'grade' => 'A', 'years_of_service' => 8, 'join_date' => $salaryDate->copy()->subYears(8)->toDateString(), 'basic_salary' => 7000000],
                    'attendance' => ['days_present' => 22],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 15 - Karyawan Baru',
                'overrides' => [
                    'employee' => ['status' => 'tetap', 'contract_type' => 'karyawan_tetap', 'grade' => 'C', 'years_of_service' => 0, 'join_date' => $salaryDate->copy()->subMonths(3)->toDateString(), 'basic_salary' => 3200000],
                    'attendance' => ['days_present' => 18, 'days_absent' => 1],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 16 - Tanpa NPWP',
                'overrides' => [
                    'employee' => ['status' => 'tetap', 'contract_type' => 'karyawan_tetap', 'has_npwp' => false, 'ptkp_status' => 'TK/0', 'basic_salary' => 6000000],
                    'attendance' => ['days_present' => 22],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 17 - PTKP K/1',
                'overrides' => [
                    'employee' => ['status' => 'tetap', 'contract_type' => 'karyawan_tetap', 'has_npwp' => true, 'ptkp_status' => 'K/1', 'basic_salary' => 6500000],
                    'attendance' => ['days_present' => 22],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 18 - Performa Tinggi',
                'overrides' => [
                    'employee' => ['status' => 'tetap', 'contract_type' => 'karyawan_tetap', 'grade' => 'A', 'performance_score' => 96, 'basic_salary' => 7500000],
                    'attendance' => ['days_present' => 22, 'overtime_minutes' => 90, 'overtime_hours' => 1.5],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 19 - Performa Rendah',
                'overrides' => [
                    'employee' => ['status' => 'tetap', 'contract_type' => 'karyawan_tetap', 'grade' => 'C', 'performance_score' => 55, 'basic_salary' => 3600000],
                    'attendance' => ['days_present' => 18, 'days_absent' => 2, 'late_minutes' => 120],
                ],
            ],
            [
                'label' => 'Data Uji Sistem 20 - Kombinasi Potongan dan Lembur',
                'overrides' => [
                    'employee' => ['status' => 'freelance', 'contract_type' => 'freelancer', 'grade' => 'FREELANCE', 'basic_salary' => 4200000, 'performance_score' => 82],
                'attendance' => [
                        'days_present' => 16,
                        'work_minutes' => 7680,
                        'work_hours' => 128,
                    'days_absent' => 1,
                        'late_minutes' => 40,
                    'unpaid_leave_days' => 1,
                        'overtime_minutes' => 300,
                        'overtime_hours' => 5,
                ],
                    'rates' => ['late_deduction_per_minute' => 1500, 'unpaid_leave_per_day' => 190000, 'overtime_per_hour' => 130000, 'overtime_per_minute' => 2166.67],
                ],
            ],
        ];

        $entries = [];
        foreach ($scenarios as $scenario) {
            $scenarioOverrides = array_replace_recursive($baseOverrides, (array) ($scenario['overrides'] ?? []));
            $label = (string) ($scenario['label'] ?? 'Data Uji Sistem');

            $entries[] = [
                'master_salary' => $this->cloneMasterSalaryForSystemTest($masterSalary, $scenarioOverrides, $label),
                'overrides' => $scenarioOverrides,
                'label' => $label,
            ];
        }

        return array_slice($entries, 0, max($maxSamples, 20));
    }

    /**
     * @return array<string,mixed>
     */
    // Menyediakan nilai default facts uji seperti status karyawan, absensi, tarif, dan komponen.
    private function defaultSystemTestOverrides(Carbon $salaryDate): array
    {
        return [
            'prefer_manual_attendance' => true,
            'employee' => [
                'status' => 'aktif',
                'contract_type' => 'karyawan_tetap',
                'has_npwp' => true,
                'ptkp_status' => 'TK/0',
                'grade' => 'A',
                'join_date' => $salaryDate->copy()->subYears(2)->toDateString(),
                'years_of_service' => 2,
                'performance_score' => 85,
            ],
            'attendance' => [
                'days_present' => 22,
                'work_minutes' => 10560,
                'work_hours' => 176,
                'days_absent' => 0,
                'late_minutes' => 0,
                'unpaid_leave_days' => 0,
                'overtime_minutes' => 0,
            ],
            'rates' => [
                'late_deduction_per_minute' => 1000,
                'unpaid_leave_per_day' => 150000,
                'overtime_per_minute' => 2000,
                'overtime_per_hour' => 120000,
            ],
            'components' => [
                'THR' => 500000,
                'TH_R' => 500000,
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    // Mengubah override sample menjadi facts lengkap yang siap dibaca rule engine.
    private function buildSystemTestFacts(
        MasterSalary $masterSalary,
        Carbon $salaryDate,
        array $overrides,
        string $sampleSourceLabel
    ): array {
        $overrides = array_replace_recursive($this->defaultSystemTestOverrides($salaryDate), $overrides);
        $periodStart = $masterSalary->period_start
            ? Carbon::parse($masterSalary->period_start)->startOfDay()
            : $salaryDate->copy()->startOfMonth();
        $periodEnd = $masterSalary->period_end
            ? Carbon::parse($masterSalary->period_end)->endOfDay()
            : $salaryDate->copy()->endOfMonth();

        $basicSalary = $this->decimalMaxZeroString(data_get($overrides, 'employee.basic_salary', $masterSalary->salary_amount ?? 5000000));
        if (!$this->decimalGreaterThanZero($basicSalary)) {
            $basicSalary = '5000000';
        }

        $attendance = [
            'days_present' => max((float) data_get($overrides, 'attendance.days_present', 22), 0),
            'work_hours' => max((float) data_get($overrides, 'attendance.work_hours', 176), 0),
            'work_minutes' => max((float) data_get($overrides, 'attendance.work_minutes', 10560), 0),
            'days_absent' => max((float) data_get($overrides, 'attendance.days_absent', 0), 0),
            'late_minutes' => max((float) data_get($overrides, 'attendance.late_minutes', 0), 0),
            'unpaid_leave_days' => max((float) data_get($overrides, 'attendance.unpaid_leave_days', 0), 0),
            'overtime_minutes' => max((float) data_get($overrides, 'attendance.overtime_minutes', 0), 0),
            'overtime_hours' => max((float) data_get($overrides, 'attendance.overtime_hours', 0), 0),
        ];

        if ($attendance['overtime_hours'] <= 0 && $attendance['overtime_minutes'] > 0) {
            $attendance['overtime_hours'] = $attendance['overtime_minutes'] / 60;
        }
        if ($attendance['work_hours'] <= 0 && $attendance['work_minutes'] > 0) {
            $attendance['work_hours'] = $attendance['work_minutes'] / 60;
        }
        if ($attendance['work_minutes'] <= 0 && $attendance['work_hours'] > 0) {
            $attendance['work_minutes'] = $attendance['work_hours'] * 60;
        }

        $rates = array_replace([
            'late_deduction_per_minute' => '1000',
            'unpaid_leave_per_day' => $this->decimalMaxString($this->decimalDivide($basicSalary, '22'), '150000'),
            'overtime_per_minute' => '2000',
            'overtime_per_hour' => '120000',
            'tax_flat_amount' => '0',
        ], $this->rateResolverService->configuredRateValues($salaryDate));
        foreach ($rates as $rateKey => $rateValue) {
            $rates[$rateKey] = $this->decimalMaxZeroString($rateValue);
        }

        $overrideRates = data_get($overrides, 'rates', []);
        if (is_array($overrideRates)) {
            foreach ($overrideRates as $rateKey => $rateValue) {
                $normalizedRateKey = PayrollRateSetting::normalizeRateKey((string) $rateKey);
                if ($normalizedRateKey !== '') {
                    $rates[$normalizedRateKey] = $this->decimalMaxZeroString($rateValue);
                }
            }
        }

        if (
            !$this->decimalGreaterThanZero($rates['overtime_per_hour'] ?? 0)
            && $this->decimalGreaterThanZero($rates['overtime_per_minute'] ?? 0)
        ) {
            $rates['overtime_per_hour'] = $this->decimalMoneyString($this->decimal($rates['overtime_per_minute'])->multipliedBy('60'));
        }
        if (
            !$this->decimalGreaterThanZero($rates['overtime_per_minute'] ?? 0)
            && $this->decimalGreaterThanZero($rates['overtime_per_hour'] ?? 0)
        ) {
            $rates['overtime_per_minute'] = $this->decimalMoneyString($this->decimalDivide($rates['overtime_per_hour'], '60'));
        }

        $components = [
            'BASIC_SALARY' => $basicSalary,
            'OVERTIME_PAY' => $this->decimalMoneyString($this->decimal($attendance['overtime_minutes'])->multipliedBy($this->decimal($rates['overtime_per_minute'] ?? 0))),
            'TH_R' => '500000',
            'THR' => '500000',
        ];

        $overrideComponents = data_get($overrides, 'components', []);
        if (is_array($overrideComponents)) {
            foreach ($overrideComponents as $componentCode => $componentValue) {
                $normalizedComponentCode = strtoupper(trim((string) $componentCode));
                if ($normalizedComponentCode !== '') {
                    $components[$normalizedComponentCode] = $this->decimalMaxZeroString($componentValue);
                }
            }
        }

        $contractType = (string) data_get($overrides, 'employee.contract_type', 'karyawan_tetap');
        $status = (string) data_get($overrides, 'employee.status', $contractType === 'freelancer' ? 'freelance' : 'tetap');

        return [
            'salary_date' => $salaryDate->copy()->startOfDay()->toDateString(),
            'employee' => [
                'status' => $this->normalizeConditionComparableValue('employee.status', $status),
                'contract_type' => $this->normalizeConditionComparableValue('employee.contract_type', $contractType),
                'has_npwp' => $this->toBoolean(data_get($overrides, 'employee.has_npwp', true), true),
                'ptkp_status' => (string) data_get($overrides, 'employee.ptkp_status', 'TK/0'),
                'grade' => (string) data_get($overrides, 'employee.grade', 'A'),
                'join_date' => (string) data_get($overrides, 'employee.join_date', $salaryDate->copy()->subYears(2)->toDateString()),
                'years_of_service' => max((int) data_get($overrides, 'employee.years_of_service', 2), 0),
                'performance_score' => max((int) data_get($overrides, 'employee.performance_score', 85), 0),
                'basic_salary' => $basicSalary,
            ],
            'attendance' => $attendance,
            'rates' => $rates,
            'components' => $components,
            'source' => [
                'type' => 'system_test',
                'sample_source_label' => $sampleSourceLabel,
                'attendance_source' => 'system_test',
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'payroll_effective_date' => $salaryDate->copy()->startOfDay()->toDateString(),
                'work_start' => '08:00',
                'work_end' => '17:00',
                'work_schedule_source' => 'system_test',
                'db_summary' => [
                    'presence_records' => 0,
                    'work_minutes' => $attendance['work_minutes'],
                    'approved_overtime_records' => $attendance['overtime_minutes'] > 0 ? 1 : 0,
                    'approved_leave_records' => $attendance['unpaid_leave_days'] > 0 ? 1 : 0,
                    'period_workdays' => 22,
                ],
                'employee_tax_profile' => [
                    'contract_type' => $contractType,
                    'has_npwp' => $this->toBoolean(data_get($overrides, 'employee.has_npwp', true), true),
                    'ptkp_status' => (string) data_get($overrides, 'employee.ptkp_status', 'TK/0'),
                ],
                'tax_source' => 'system_test',
                'applied_taxes' => [],
            ],
        ];
    }

    // Menyalin master salary asli ke object sementara agar simulasi tidak mengubah database.
    private function cloneMasterSalaryForSystemTest(MasterSalary $source, array $overrides, string $name): MasterSalary
    {
        $salaryAmount = $this->decimalMaxZeroString(data_get($overrides, 'employee.basic_salary', $source->salary_amount ?? 5000000));
        if (!$this->decimalGreaterThanZero($salaryAmount)) {
            $salaryAmount = '5000000';
        }

        $clone = new MasterSalary();
        $clone->forceFill(array_merge($source->getAttributes(), [
            'id_master_salary' => $source->id_master_salary ?: 0,
            'id_user' => $source->id_user ?: 0,
            'salary_amount' => $salaryAmount,
            'status' => 'active',
            'employee_category' => (string) data_get($overrides, 'employee.contract_type', $source->employee_category ?? 'karyawan_tetap'),
            'tier_grade' => (string) data_get($overrides, 'employee.grade', $source->tier_grade ?? 'A'),
            'evaluation_score' => (int) data_get($overrides, 'employee.performance_score', $source->evaluation_score ?? 85),
        ]));

        $sourceUser = $source->user;
        $user = new User([
            'name' => $name,
            'role' => 'karyawan',
        ]);
        $user->id = $sourceUser?->id ?? 0;

        $clone->setRelation('user', $user);

        return $clone;
    }

    /**
     * @return array<string,mixed>
     */
    // Membuat facts uji yang mengikuti kondisi rule agar simulasi punya sample yang memenuhi aturan.
    private function buildOverridesForConditionTree(array $node, Carbon $salaryDate): array
    {
        if (isset($node['rules']) && is_array($node['rules'])) {
            $type = strtoupper((string) ($node['type'] ?? 'AND'));
            $rules = array_values(array_filter($node['rules'], 'is_array'));

            if ($type === 'OR') {
                return $rules === []
                    ? []
                    : $this->buildOverridesForConditionTree((array) $rules[0], $salaryDate);
            }

            $overrides = [];
            foreach ($rules as $child) {
                $overrides = array_replace_recursive(
                    $overrides,
                    $this->buildOverridesForConditionTree((array) $child, $salaryDate)
                );
            }

            return $overrides;
        }

        $field = trim((string) ($node['field'] ?? ''));
        if ($field === '') {
            return [];
        }

        $operator = strtoupper(trim((string) ($node['operator'] ?? '==')));
        $value = $this->resolveSystemTestValueForCondition($field, $operator, $node['value'] ?? null, $salaryDate);

        $overrides = [];
        if (str_starts_with($field, 'attendance.')) {
            $overrides['prefer_manual_attendance'] = true;
        }

        data_set($overrides, $field, $value);

        if ($field === 'attendance.overtime_minutes') {
            data_set($overrides, 'attendance.overtime_hours', ((float) $value) / 60);
        }

        if ($field === 'attendance.work_hours') {
            data_set($overrides, 'attendance.work_minutes', ((float) $value) * 60);
        }

        if ($field === 'attendance.work_minutes') {
            data_set($overrides, 'attendance.work_hours', ((float) $value) / 60);
        }

        return $overrides;
    }

    // Menentukan nilai sample yang cocok dengan field, operator, dan value kondisi.
    private function resolveSystemTestValueForCondition(string $field, string $operator, mixed $expected, Carbon $salaryDate): mixed
    {
        $field = strtolower(trim($field));

        if (in_array($operator, ['IN', 'NOT_IN'], true)) {
            $pool = is_array($expected) ? array_values($expected) : [$expected];
            $expected = $pool[0] ?? null;
        }

        if ($field === 'employee.join_date') {
            return match ($operator) {
                '>', '>=' => $this->dateValueForCondition($expected, 1, $salaryDate),
                '<', '<=' => $this->dateValueForCondition($expected, -1, $salaryDate),
                '!=' => $salaryDate->copy()->subYear()->toDateString(),
                default => $this->dateValueForCondition($expected, 0, $salaryDate),
            };
        }

        if ($field === 'employee.has_npwp') {
            return $operator === '!=' ? !$this->toBoolean($expected, true) : $this->toBoolean($expected, true);
        }

        if ($this->isNumericSimulationField($field)) {
            $number = is_numeric($expected) ? (float) $expected : 0.0;

            return match ($operator) {
                '>' => $number + $this->numericStepForField($field),
                '>=' => $number,
                '<' => max($number - $this->numericStepForField($field), 0),
                '<=' => max($number, 0),
                '!=' => $number + $this->numericStepForField($field),
                default => $number > 0 ? $number : $this->defaultPositiveValueForField($field),
            };
        }

        if ($operator === '!=' || $operator === 'NOT_IN') {
            return $this->alternativeStringValueForField($field, (string) $expected);
        }

        if ($operator === 'CONTAINS') {
            return trim((string) $expected) !== '' ? (string) $expected : $this->defaultStringValueForField($field);
        }

        return trim((string) $expected) !== '' ? (string) $expected : $this->defaultStringValueForField($field);
    }

    // Mengecek apakah field simulasi seharusnya diperlakukan sebagai angka.
    private function isNumericSimulationField(string $field): bool
    {
        return str_starts_with($field, 'attendance.')
            || str_starts_with($field, 'rates.')
            || str_starts_with($field, 'components.')
            || in_array($field, [
                'employee.years_of_service',
                'employee.performance_score',
                'employee.basic_salary',
            ], true);
    }

    // Menentukan selisih angka aman untuk membuat sample kondisi lebih besar/kecil.
    private function numericStepForField(string $field): float
    {
        return match ($field) {
            'attendance.late_minutes',
            'attendance.overtime_minutes',
            'attendance.work_minutes' => 30,
            'attendance.work_hours' => 1,
            'employee.basic_salary' => 500000,
            default => 1,
        };
    }

    // Memberikan angka default positif untuk field numeric saat kondisi tidak memberi nilai jelas.
    private function defaultPositiveValueForField(string $field): float
    {
        return match ($field) {
            'attendance.late_minutes' => 30,
            'attendance.overtime_minutes' => 120,
            'attendance.overtime_hours' => 2,
            'attendance.unpaid_leave_days',
            'attendance.days_absent' => 1,
            'attendance.days_present' => 20,
            'attendance.work_minutes' => 9600,
            'attendance.work_hours' => 160,
            'employee.basic_salary' => 5000000,
            'employee.performance_score' => 85,
            'employee.years_of_service' => 2,
            default => 1000,
        };
    }

    // Memberikan teks default untuk field string saat kondisi tidak memberi nilai jelas.
    private function defaultStringValueForField(string $field): string
    {
        return match ($field) {
            'employee.status' => 'aktif',
            'employee.contract_type' => 'karyawan_tetap',
            'employee.ptkp_status' => 'TK/0',
            'employee.grade' => 'A',
            default => 'sample',
        };
    }

    // Memberikan teks pembanding saat operator membutuhkan nilai yang tidak sama.
    private function alternativeStringValueForField(string $field, string $expected): string
    {
        $expected = strtolower(trim($expected));

        return match ($field) {
            'employee.status' => $expected === 'aktif' ? 'nonaktif' : 'aktif',
            'employee.contract_type' => $expected === 'freelancer' ? 'karyawan_tetap' : 'freelancer',
            'employee.ptkp_status' => $expected === 'tk/0' ? 'K/0' : 'TK/0',
            'employee.grade' => $expected === 'a' ? 'B' : 'A',
            default => $expected === 'sample' ? 'contoh' : 'sample',
        };
    }

    // Mengubah input campuran menjadi boolean agar facts simulasi tetap konsisten.
    private function toBoolean(mixed $value, bool $default = true): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $normalized = strtolower(trim((string) $value));
        if (in_array($normalized, ['true', '1', 'yes', 'ya'], true)) {
            return true;
        }
        if (in_array($normalized, ['false', '0', 'no', 'tidak'], true)) {
            return false;
        }

        return $default;
    }

    // Membuat tanggal sample yang sesuai dengan operator kondisi tanggal.
    private function dateValueForCondition(mixed $expected, int $dayOffset, Carbon $fallbackDate): string
    {
        try {
            $date = trim((string) $expected) !== ''
                ? Carbon::parse((string) $expected)
                : $fallbackDate->copy();
        } catch (\Throwable) {
            $date = $fallbackDate->copy();
        }

        return $date->addDays($dayOffset)->toDateString();
    }

    // Fallback simulasi jika Go rule engine tidak tersedia, memakai PHP untuk membaca kondisi dan formula.
    private function simulateWithPhpFallback(array $definition, array $facts, string $componentType = ''): array
    {
        $conditions = $definition['conditions'] ?? [];
        $action = $definition['action'] ?? [];
        $matched = $this->evaluateRuleNode($conditions, $facts);

        $components = [];
        if ($matched) {
            $code = strtoupper((string) ($action['code'] ?? 'UNKNOWN_COMPONENT'));
            $amount = $this->evaluateFormula((string) ($action['formula'] ?? '0'), $facts);
            $components[] = [
                'code' => $code,
                'amount' => $amount,
                'source_rule' => (int) data_get($definition, 'meta.rule_version_id', 1),
            ];
        }

        $basicSalary = $this->decimalMaxZeroString(data_get($facts, 'employee.basic_salary', 0));
        $componentSum = $this->decimal($this->sumDecimalAmounts($components));
        $normalizedComponentType = strtoupper(trim($componentType));
        $earningTotal = $normalizedComponentType === 'EARNING'
            ? $componentSum
            : $this->decimal('0');
        $deductionTotal = $normalizedComponentType === 'DEDUCTION'
            ? $componentSum
            : $this->decimal('0');
        $grossSalary = $this->decimal($basicSalary)->plus($earningTotal);
        $netSalary = $grossSalary->minus($deductionTotal);

        return [
            'components' => $components,
            'summary' => [
                'basic_salary' => $basicSalary,
                'gross_salary' => $this->decimalMoneyString($grossSalary),
                'total_deductions' => $this->decimalMoneyString($deductionTotal),
                'net_salary' => $this->decimalMoneyString($netSalary),
            ],
        ];
    }

    // Mengevaluasi kondisi rule secara rekursif terhadap facts simulasi.
    private function evaluateRuleNode($node, array $facts): bool
    {
        if (!is_array($node) || empty($node)) {
            return false;
        }

        // jika node memiliki sub-rules, evaluasi secara rekursif berdasarkan tipe (AND/OR)
        if (isset($node['rules']) && is_array($node['rules'])) {
            $type = strtoupper((string) ($node['type'] ?? 'AND'));
            $children = $node['rules'];

            if (empty($children)) {
                return false;
            }

            if ($type === 'OR') {
                foreach ($children as $child) {
                    if ($this->evaluateRuleNode($child, $facts)) {
                        return true;
                    }
                }
                return false;
            }

            foreach ($children as $child) {
                if (!$this->evaluateRuleNode($child, $facts)) {
                    return false;
                }
            }
            return true;
        }

        // jika node adalah kondisi tunggal maka evaluasi berdasarkan field, operator, dan nilai yang diberikan
        $field = (string) ($node['field'] ?? '');
        $operator = strtoupper((string) ($node['operator'] ?? '=='));
        $expected = $node['value'] ?? null;
        $actual = data_get($facts, $field);
        $normalizedActual = $this->normalizeConditionComparableValue($field, $actual);

        switch ($operator) {
            case '==':
                return $normalizedActual === $this->normalizeConditionComparableValue($field, $expected);
            case '!=':
                return $normalizedActual !== $this->normalizeConditionComparableValue($field, $expected);
            case '>':
                return (float) $actual > (float) $expected;
            case '<':
                return (float) $actual < (float) $expected;
            case '>=':
                return (float) $actual >= (float) $expected;
            case '<=':
                return (float) $actual <= (float) $expected;
            case 'IN':
                $pool = is_array($expected) ? $expected : [$expected];
                $normalizedPool = array_map(
                    fn($item) => $this->normalizeConditionComparableValue($field, $item),
                    $pool
                );
                return in_array($normalizedActual, $normalizedPool, true);
            case 'NOT_IN':
                $pool = is_array($expected) ? $expected : [$expected];
                $normalizedPool = array_map(
                    fn($item) => $this->normalizeConditionComparableValue($field, $item),
                    $pool
                );
                return !in_array($normalizedActual, $normalizedPool, true);
            case 'CONTAINS':
                if (is_array($actual)) {
                    $normalizedArray = array_map(
                        fn($item) => $this->normalizeConditionComparableValue($field, $item),
                        $actual
                    );
                    return in_array($this->normalizeConditionComparableValue($field, $expected), $normalizedArray, true);
                }
                return str_contains(
                    strtolower((string) $normalizedActual),
                    strtolower((string) $this->normalizeConditionComparableValue($field, $expected))
                );
            default:
                return false;
        }
    }

    // Menormalkan nilai kondisi agar perbandingan string, boolean, tanggal, dan angka konsisten.
    private function normalizeConditionComparableValue(string $field, $value)
    {
        if (is_string($value)) {
            $normalizedField = strtolower(trim($field));
            $normalizedValue = strtolower(trim($value));
            $normalizedUnderscoreValue = str_replace(' ', '_', $normalizedValue);

            if ($normalizedField === 'employee.status') {
                if (in_array($normalizedUnderscoreValue, ['tetap', 'karyawan_tetap', 'pegawai_tetap', 'permanent'], true)) {
                    return 'tetap';
                }
                if (in_array($normalizedUnderscoreValue, ['freelance', 'freelancer', 'karyawan_freelance', 'kontrak', 'contract'], true)) {
                    return 'freelance';
                }
                if (in_array($normalizedUnderscoreValue, ['aktif', 'active'], true)) {
                    return 'aktif';
                }
                if (in_array($normalizedUnderscoreValue, ['nonaktif', 'inactive'], true)) {
                    return 'nonaktif';
                }
            }

            if ($normalizedField === 'employee.contract_type') {
                if (in_array($normalizedUnderscoreValue, ['tetap', 'karyawan_tetap', 'pegawai_tetap', 'permanent'], true)) {
                    return 'karyawan_tetap';
                }
                if (in_array($normalizedUnderscoreValue, ['freelance', 'freelancer', 'karyawan_freelance', 'kontrak', 'contract'], true)) {
                    return 'freelancer';
                }
            }

            return $normalizedValue;
        }

        if (is_bool($value) || is_numeric($value) || $value === null) {
            return $value;
        }

        return strtolower(trim((string) $value));
    }

    // Menghitung formula sederhana dengan mengganti variable facts menjadi nilai aktual.
    private function evaluateFormula(string $formula, array $facts): string
    {
        try {
            $tokens = $this->tokenizeDecimalFormula($formula, $facts);
            $values = [];
            $operators = [];

            foreach ($tokens as $token) {
                if ($token instanceof BigDecimal) {
                    $values[] = $token;
                    continue;
                }

                if ($token === '(') {
                    $operators[] = $token;
                    continue;
                }

                if ($token === ')') {
                    while (!empty($operators) && end($operators) !== '(') {
                        $this->applyDecimalOperator($values, array_pop($operators));
                    }
                    array_pop($operators);
                    continue;
                }

                while (
                    !empty($operators)
                    && end($operators) !== '('
                    && $this->decimalOperatorPrecedence(end($operators)) >= $this->decimalOperatorPrecedence($token)
                ) {
                    $this->applyDecimalOperator($values, array_pop($operators));
                }
                $operators[] = $token;
            }

            while (!empty($operators)) {
                $this->applyDecimalOperator($values, array_pop($operators));
            }

            return $this->decimalMoneyString($values[0] ?? BigDecimal::zero());
        } catch (\Throwable) {
            return '0';
        }
    }

    /**
     * @return array<int,BigDecimal|string>
     */
    private function tokenizeDecimalFormula(string $formula, array $facts): array
    {
        $tokens = [];
        $length = strlen($formula);
        $index = 0;
        $expectValue = true;

        while ($index < $length) {
            $char = $formula[$index];

            if (ctype_space($char)) {
                $index++;
                continue;
            }

            if ($char === '-' && $expectValue) {
                $nextIndex = $index + 1;
                while ($nextIndex < $length && ctype_space($formula[$nextIndex])) {
                    $nextIndex++;
                }

                if ($nextIndex >= $length || preg_match('/[0-9.]/', $formula[$nextIndex]) !== 1) {
                    $tokens[] = BigDecimal::zero();
                    $tokens[] = '-';
                    $index++;
                    $expectValue = true;
                    continue;
                }
            }

            if (preg_match('/[0-9.]/', $char) === 1 || ($char === '-' && $expectValue)) {
                $start = $index;
                $index++;
                while ($index < $length && preg_match('/[0-9.]/', $formula[$index]) === 1) {
                    $index++;
                }
                $tokens[] = $this->decimal(substr($formula, $start, $index - $start));
                $expectValue = false;
                continue;
            }

            if (preg_match('/[A-Za-z_]/', $char) === 1) {
                $start = $index;
                $index++;
                while ($index < $length && preg_match('/[A-Za-z0-9_.]/', $formula[$index]) === 1) {
                    $index++;
                }
                $tokens[] = $this->decimal(data_get($facts, substr($formula, $start, $index - $start), 0));
                $expectValue = false;
                continue;
            }

            if (in_array($char, ['+', '-', '*', '/', '(', ')'], true)) {
                $tokens[] = $char;
                $index++;
                $expectValue = $char !== ')';
                continue;
            }

            throw new \InvalidArgumentException('Formula contains unsupported character.');
        }

        return $tokens;
    }

    private function decimalOperatorPrecedence(string $operator): int
    {
        return in_array($operator, ['*', '/'], true) ? 2 : 1;
    }

    /**
     * @param array<int,BigDecimal> $values
     */
    private function applyDecimalOperator(array &$values, string $operator): void
    {
        $right = array_pop($values) ?? BigDecimal::zero();
        $left = array_pop($values) ?? BigDecimal::zero();

        $values[] = match ($operator) {
            '+' => $left->plus($right),
            '-' => $left->minus($right),
            '*' => $left->multipliedBy($right),
            '/' => $right->isEqualTo(BigDecimal::zero())
                ? BigDecimal::zero()
                : $left->dividedBy($right, 12, RoundingMode::HALF_UP),
            default => BigDecimal::zero(),
        };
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

    private function decimalDivide(mixed $dividend, mixed $divisor, int $scale = 2): BigDecimal
    {
        $divisorDecimal = $this->decimal($divisor);
        if (!$divisorDecimal->isGreaterThan(BigDecimal::zero())) {
            return BigDecimal::zero();
        }

        return $this->decimal($dividend)->dividedBy($divisorDecimal, $scale, RoundingMode::HALF_UP);
    }

    private function decimalMaxString(mixed $left, mixed $right): string
    {
        $leftDecimal = $this->decimal($left);
        $rightDecimal = $this->decimal($right);

        return $this->decimalMoneyString($leftDecimal->isGreaterThan($rightDecimal) ? $leftDecimal : $rightDecimal);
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

    /**
     * Go engine expects:
     * {
     *   "conditions": [ { "field": "...", "operator": "...", "value": ... } ],
     *   "action": { ... }
     * }
     * while builder stores nested condition tree. This normalizes it.
     */

    // Mengubah definisi rule dari builder Laravel ke format payload yang dipahami Go rule engine.
    private function normalizeDefinitionForGoEngine(array $definition): array
    {
        $action = is_array($definition['action'] ?? null) ? $definition['action'] : [];
        $code = strtoupper(trim((string) ($action['code'] ?? '')));

        return [
            'meta' => is_array($definition['meta'] ?? null) ? $definition['meta'] : [],
            'conditions' => $this->normalizeConditionTreeForGoEngine($definition['conditions'] ?? []),
            'action' => [
                'type' => (string) ($action['type'] ?? ''),
                'code' => $code,
                'formula' => (string) ($action['formula'] ?? ''),
            ],
        ];
    }

    // Mengubah pohon kondisi Laravel menjadi struktur kondisi standar untuk Go rule engine.
    private function normalizeConditionTreeForGoEngine($node)
    {
        if (!is_array($node) || empty($node)) {
            return [];
        }

        // jika node adalah array list (daftar), maka setiap child dinormalisasi-
        // - secara rekursif dan difilter untuk menghapus node kosong
        if (array_is_list($node)) {
            return collect($node)
                ->map(fn ($child) => $this->normalizeConditionTreeForGoEngine($child))
                ->filter(function ($child) {
                    if (!is_array($child)) {
                        return false;
                    }

                    if (array_is_list($child)) {
                        return !empty($child);
                    }

                    if (isset($child['rules']) && is_array($child['rules'])) {
                        return !empty($child['rules']);
                    }

                    return isset($child['field'], $child['operator']);
                })
                ->values()
                ->all();
        }

        // jika node memiliki sub-rules, maka tipe (AND/OR) ditentukan dan setiap child dinormalisasi-
        // - secara rekursif dan difilter untuk menghapus node kosong
        if (isset($node['rules']) && is_array($node['rules'])) {
            $type = strtoupper(trim((string) ($node['type'] ?? 'AND')));
            if (!in_array($type, ['AND', 'OR'], true)) {
                $type = 'AND';
            }

            // setiap child dinormalisasi secara rekursif dan difilter untuk menghapus node kosong
            $children = collect($node['rules'])
                ->map(fn ($child) => $this->normalizeConditionTreeForGoEngine($child))
                ->filter(function ($child) {
                    if (!is_array($child)) {
                        return false;
                    }

                    if (array_is_list($child)) {
                        return !empty($child);
                    }

                    if (isset($child['rules']) && is_array($child['rules'])) {
                        return !empty($child['rules']);
                    }

                    return isset($child['field'], $child['operator']);
                })
                ->values()
                ->all();

            return [
                'type' => $type,
                'rules' => $children,
            ];
        }

        // jika node adalah kondisi tunggal, maka field, operator, dan value diekstraksi-
        // - dan dikembalikan dalam format yang diharapkan
        if (!isset($node['field'], $node['operator'])) {
            return [];
        }

        return [
            'field' => (string) $node['field'],
            'operator' => (string) $node['operator'],
            'value' => $node['value'] ?? null,
        ];
    }

    /**
     * Execute payroll rules:
     * - delegate to PayrollRuleEngineService so API execution uses the same
     *   runtime guards as payroll generation.
     */

    // Endpoint eksekusi rule: validasi facts minimal lalu delegasi ke service rule engine payroll.
    public function execute(Request $request)
    {
        $data = $request->validate([
            'facts' => 'required|array',
            'facts.employee' => 'required|array',
            'facts.attendance' => 'required|array',
            'facts.rates' => 'required|array',
        ]);

        $calculation = app(PayrollRuleEngineService::class)->execute($data['facts']);

        AuditLogger::log(
            $request,
            'RULE_EXECUTE',
            null,
            ['sent' => $calculation['payload'] ?? null],
            [
                'engine_response' => $calculation['engine_response'] ?? null,
                'blocked_rules' => $calculation['blocked_rules'] ?? [],
            ],
            "Executed payroll rules"
        );

        return response()->json([
            'sent' => $calculation['payload'] ?? null,
            'engine_response' => $calculation['engine_response'] ?? null,
            'blocked_rules' => $calculation['blocked_rules'] ?? [],
            'components' => $calculation['components'] ?? [],
            'earnings' => $calculation['earnings'] ?? [],
            'deductions' => $calculation['deductions'] ?? [],
            'summary' => $calculation['summary'] ?? null,
            'tax_computation' => $calculation['tax_computation'] ?? null,
            'status' => 200,
        ]);
    }
}
