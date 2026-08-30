<?php

namespace App\Http\Controllers\Rules;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Rules\RuleAuditLog;
use App\Support\AuditTrailPresenter;
use App\Support\RoleNormalizer;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class AuditTrailController extends Controller
{
    public function index(Request $request)
    {
        return $this->renderIndex(
            $request,
            'rules.audit.index',
            'audit-trail',
            'hrd.audit-trail',
            'hrd.audit-trail.detail'
        );
    }

    public function directorIndex(Request $request)
    {
        return $this->renderIndex(
            $request,
            'rules.audit.director-index',
            'audit-trail-director',
            'audit-trail-director',
            'audit-trail-detail-director'
        );
    }

    public function show(RuleAuditLog $auditTrail)
    {
        $auditTrail->load(['user', 'ruleVersion.rule']);

        return view('rules.audit.detail', [
            'log' => $auditTrail,
            'backRouteName' => 'hrd.audit-trail',
            'type_menu' => 'audit-trail',
        ]);
    }

    public function directorShow(RuleAuditLog $auditTrail)
    {
        $auditTrail->load(['user', 'ruleVersion.rule']);

        return view('rules.audit.director-detail', [
            'log' => $auditTrail,
            'backRouteName' => 'audit-trail-director',
            'type_menu' => 'audit-trail-director',
        ]);
    }

    private function renderIndex(
        Request $request,
        string $view,
        string $typeMenu,
        string $indexRouteName,
        string $detailRouteName
    ) {
        $filters = $this->resolveFilters($request);
        $query = $this->buildFilteredQuery($filters);

        if ($request->query('export') === 'csv') {
            return $this->exportCsv($query);
        }

        $logs = (clone $query)
            ->with(['user', 'ruleVersion.rule'])
            ->orderByDesc('action_date')
            ->orderByDesc('audit_log_id')
            ->paginate(10)
            ->withQueryString();

        $actionTypes = $this->applyAllowedActorScope(RuleAuditLog::query())
            ->whereNotNull('action_type')
            ->distinct()
            ->orderBy('action_type')
            ->pluck('action_type');

        $users = User::query()
            ->whereIn('role', $this->allowedActorStorageRoles())
            ->whereIn('id', RuleAuditLog::query()->select('user_id')->whereNotNull('user_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        return view($view, [
            'logs' => $logs,
            'filters' => $filters,
            'actionTypes' => $actionTypes,
            'users' => $users,
            'entityTypes' => $this->entityTypes(),
            'type_menu' => $typeMenu,
            'indexRouteName' => $indexRouteName,
            'detailRouteName' => $detailRouteName,
        ]);
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function buildFilteredQuery(array $filters): Builder
    {
        $query = $this->applyAllowedActorScope(RuleAuditLog::query());
        $dateFrom = Carbon::parse($filters['date_from'])->startOfDay();
        $dateTo = Carbon::parse($filters['date_to'])->endOfDay();

        $query->where(function (Builder $dateQuery) use ($dateFrom, $dateTo) {
            $dateQuery
                ->whereBetween('action_date', [$dateFrom, $dateTo])
                ->orWhere(function (Builder $fallbackQuery) use ($dateFrom, $dateTo) {
                    $fallbackQuery
                        ->whereNull('action_date')
                        ->whereBetween('created_at', [$dateFrom, $dateTo]);
                });
        });

        if ($filters['event_type'] !== '') {
            $query->where('action_type', $filters['event_type']);
        }

        if ($filters['user_id'] !== '') {
            $query->where('user_id', $filters['user_id']);
        }

        $this->applyEntityTypeFilter($query, $filters['entity_type']);

        if ($filters['keyword'] !== '') {
            $keyword = '%' . addcslashes($filters['keyword'], '%_\\') . '%';
            $query->where(function (Builder $keywordQuery) use ($keyword) {
                $keywordQuery
                    ->where('notes', 'like', $keyword)
                    ->orWhere('action_type', 'like', $keyword)
                    ->orWhere('ip_address', 'like', $keyword)
                    ->orWhere('rate_key', 'like', $keyword)
                    ->orWhereHas('user', fn (Builder $userQuery) => $userQuery->where('name', 'like', $keyword))
                    ->orWhereHas(
                        'ruleVersion.rule',
                        fn (Builder $ruleQuery) => $ruleQuery->where('name', 'like', $keyword)
                    );
            });
        }

        return $query;
    }

    private function applyAllowedActorScope(Builder $query): Builder
    {
        return $query->whereHas('user', function (Builder $userQuery) {
            $userQuery->whereIn('role', $this->allowedActorStorageRoles());
        });
    }

    /**
     * Include legacy aliases so older user rows remain visible.
     *
     * @return array<int, string>
     */
    private function allowedActorStorageRoles(): array
    {
        return [
            RoleNormalizer::HRD,
            'psdm',
            RoleNormalizer::DIRECTOR,
            'director',
        ];
    }

    private function applyEntityTypeFilter(Builder $query, string $entityType): void
    {
        if ($entityType === '' || !array_key_exists($entityType, $this->entityTypes())) {
            return;
        }

        $query->where(function (Builder $entityQuery) use ($entityType) {
            match ($entityType) {
                'rule' => $entityQuery
                    ->where('action_type', 'like', 'RULE%')
                    ->orWhere('action_type', 'like', 'AUTO_RULE%'),
                'component' => $entityQuery->where('action_type', 'like', 'COMPONENT%'),
                'tax' => $entityQuery->where('action_type', 'like', 'TAX%'),
                'rate_setting' => $entityQuery
                    ->where('action_type', 'like', 'PAYROLL_RATE%')
                    ->orWhere('action_type', 'like', 'RATE_VERSION%'),
                'salary_grade' => $entityQuery->where('action_type', 'like', 'SALARY_GRADE%'),
                'master_salary' => $entityQuery->where('action_type', 'like', 'MASTER_SALARY%'),
                'payslip' => $entityQuery->where('action_type', 'like', 'PAYSLIP%'),
                'leave' => $entityQuery->where('action_type', 'like', 'LEAVE%'),
                'task' => $entityQuery->where('action_type', 'like', 'TASK%'),
                'payroll' => $entityQuery
                    ->where('action_type', 'like', 'PAYROLL%')
                    ->where('action_type', 'not like', 'PAYROLL_RATE%'),
                default => null,
            };
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveFilters(Request $request): array
    {
        $defaultDays = $this->resolveAuditWindowDays($request->query('days'));
        $defaultTo = today();
        $defaultFrom = today()->subDays($defaultDays - 1);

        $dateFrom = $this->parseDate($request->query('date_from')) ?? $defaultFrom;
        $dateTo = $this->parseDate($request->query('date_to')) ?? $defaultTo;

        if ($dateFrom->greaterThan($dateTo)) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        return [
            'event_type' => trim((string) $request->query('event_type', '')),
            'entity_type' => trim((string) $request->query('entity_type', '')),
            'user_id' => trim((string) $request->query('user_id', '')),
            'date_from' => $dateFrom->toDateString(),
            'date_to' => $dateTo->toDateString(),
            'keyword' => trim((string) $request->query('keyword', '')),
        ];
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', trim($value))->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function exportCsv(Builder $query)
    {
        $fileName = 'audit-logs-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Waktu',
                'User',
                'Role',
                'Event Type',
                'Entity Type',
                'Entity ID',
                'Deskripsi',
                'IP Address',
            ]);

            (clone $query)
                ->with(['user', 'ruleVersion.rule'])
                ->orderByDesc('action_date')
                ->orderByDesc('audit_log_id')
                ->chunk(500, function ($logs) use ($output) {
                    foreach ($logs as $log) {
                        fputcsv($output, [
                            optional($log->action_date ?? $log->created_at)->format('Y-m-d H:i:s'),
                            $log->user?->name ?? 'System',
                            $log->user?->role_display ?? '-',
                            $log->action_type,
                            AuditTrailPresenter::entityTypeLabel($log->action_type),
                            AuditTrailPresenter::entityId($log),
                            $log->notes ?? AuditTrailPresenter::actionLabel($log->action_type),
                            $log->ip_address ?? '-',
                        ]);
                    }
                });

            fclose($output);
        }, $fileName, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, string>
     */
    private function entityTypes(): array
    {
        return [
            'rule' => 'Rule / Rule Version',
            'component' => 'Komponen Gaji',
            'tax' => 'Aturan Pajak',
            'rate_setting' => 'Master Tarif',
            'salary_grade' => 'Tier / Grade Gaji',
            'master_salary' => 'Master Gaji',
            'payslip' => 'Slip Gaji',
            'payroll' => 'Eksekusi Payroll',
            'leave' => 'Cuti',
            'task' => 'Task',
        ];
    }

    private function resolveAuditWindowDays(mixed $daysInput): int
    {
        $allowed = [7, 30, 90, 180, 365];
        $days = (int) $daysInput;

        return in_array($days, $allowed, true) ? $days : 30;
    }
}
