<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\Leave;
use App\Models\Overtime;
use App\Models\Presence;
use App\Models\Project;
use App\Models\ProjectTeam;
use App\Models\Rules\CompanyTax;
use App\Models\Rules\PayrollRateSetting;
use App\Models\Rules\Rule;
use App\Models\Rules\RuleVersion;
use App\Models\Rules\SalaryComponent;
use App\Models\Salary;
use App\Models\Task;
use App\Models\User;
use App\Support\ProjectAccess;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function hrd(): View
    {
        return view('dashboard-HRD', [
            'type_menu' => 'dashboard-hrd',
            'dashboardData' => $this->buildDashboardData(),
        ]);
    }

    public function director(): View
    {
        return view('dashboard-director', [
            'type_menu' => 'dashboard-director',
            'dashboardData' => $this->buildDashboardData(),
        ]);
    }

    public function employee(): View
    {
        return view('dashboard-employee', [
            'type_menu' => 'dashboard-employee',
            'dashboardData' => $this->buildEmployeeDashboardData(auth()->user()),
        ]);
    }

    public function pm(): View
    {
        return view('dashboard-PM', [
            'type_menu' => 'dashboard-PM',
            'dashboardData' => $this->buildPmDashboardData(auth()->user()),
        ]);
    }

    private function buildDashboardData(): array
    {
        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();

        $ruleVersionQuery = RuleVersion::query();
        $taxQuery = CompanyTax::query();
        $rateQuery = PayrollRateSetting::query();
        $payslipMonthQuery = Salary::query()
            ->whereDate('salary_date', '>=', $monthStart->toDateString())
            ->whereDate('salary_date', '<=', $monthEnd->toDateString());

        $latestRuleVersions = RuleVersion::query()
            ->with('rule')
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get();

        $latestTaxes = CompanyTax::query()
            ->orderByDesc('effective_date')
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get();

        $latestPayslips = Salary::query()
            ->with(['masterSalary.user'])
            ->orderByDesc('salary_date')
            ->limit(5)
            ->get();

        return [
            'stats' => [
                'rules_total' => Rule::query()->count(),
                'rule_versions_total' => (clone $ruleVersionQuery)->count(),
                'rule_versions_active' => (clone $ruleVersionQuery)
                    ->where('status', RuleVersion::STATUS_ACTIVE)
                    ->count(),
                'rule_versions_pending' => (clone $ruleVersionQuery)
                    ->where('approval_status', RuleVersion::APPROVAL_PENDING)
                    ->count(),
                'components_total' => SalaryComponent::query()->count(),
                'components_active' => SalaryComponent::query()->where('is_active', true)->count(),
                'tax_total' => (clone $taxQuery)->count(),
                'tax_active' => (clone $taxQuery)->where('is_active', true)->count(),
                'tax_pending' => (clone $taxQuery)
                    ->where('approval_status', CompanyTax::APPROVAL_PENDING)
                    ->count(),
                'rate_total' => (clone $rateQuery)->count(),
                'rate_active' => (clone $rateQuery)
                    ->where('status', PayrollRateSetting::STATUS_ACTIVE)
                    ->where('approval_status', PayrollRateSetting::APPROVAL_APPROVED)
                    ->count(),
                'rate_pending' => (clone $rateQuery)
                    ->where('approval_status', PayrollRateSetting::APPROVAL_PENDING)
                    ->count(),
                'employees_total' => User::query()
                    ->whereRaw('LOWER(role) = ?', ['karyawan'])
                    ->count(),
                'payslips_total' => Salary::query()->count(),
                'payslips_this_month' => (clone $payslipMonthQuery)->count(),
                'gross_this_month' => (float) ((clone $payslipMonthQuery)->sum('gross_salary') ?? 0),
                'net_this_month' => (float) ((clone $payslipMonthQuery)->sum('salary_amount') ?? 0),
                'deductions_this_month' => (float) ((clone $payslipMonthQuery)->sum('total_deductions') ?? 0),
            ],
            'latest' => [
                'rules' => $latestRuleVersions,
                'taxes' => $latestTaxes,
                'payslips' => $latestPayslips,
            ],
            'meta' => [
                'month_label' => $monthStart->translatedFormat('F Y'),
                'generated_at' => now()->format('d M Y H:i'),
            ],
        ];
    }

    private function buildEmployeeDashboardData(User $user): array
    {
        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();
        $employee = $user->employee;
        $projectIds = ProjectTeam::query()
            ->where('id_user', $user->id)
            ->pluck('id_project');

        $taskQuery = $employee
            ? Task::query()->where('id_employee', $employee->id_employee)
            : Task::query()->whereRaw('1 = 0');

        $tasksTotal = (clone $taskQuery)->count();
        $tasksTodo = (clone $taskQuery)->where('status', 'todo')->count();
        $tasksProgress = (clone $taskQuery)->where('status', 'progress')->count();
        $tasksReview = (clone $taskQuery)->where('status', 'review')->count();
        $tasksDone = (clone $taskQuery)->where('status', 'done')->count();
        $tasksOverdue = $this->countOverdueTasks($taskQuery);
        $tasksActive = $tasksTodo + $tasksProgress + $tasksReview;

        $presenceThisMonth = Presence::query()
            ->where('id_user', $user->id)
            ->whereDate('date', '>=', $monthStart->toDateString())
            ->whereDate('date', '<=', $monthEnd->toDateString())
            ->count();

        $leavePending = Leave::query()
            ->where('id_user', $user->id)
            ->where(function ($query) {
                $query->where('status_pm', 'pending')
                    ->orWhere('status_hrd', 'pending')
                    ->orWhere('status_director', 'pending');
            })
            ->count();

        $payslipQuery = Salary::query()
            ->whereHas('masterSalary', fn ($query) => $query->where('id_user', $user->id));

        $latestPayslip = (clone $payslipQuery)
            ->with('masterSalary.user:id,name')
            ->orderByDesc('salary_date')
            ->first();

        $contractNeedsAction = Contract::query()
            ->where('id_user', $user->id)
            ->where('status', 'approved')
            ->count();

        $latestTasks = (clone $taskQuery)
            ->with('project:id_project,name')
            ->orderByDesc('updated_at')
            ->limit(3)
            ->get();

        $latestLeaves = Leave::query()
            ->where('id_user', $user->id)
            ->orderByDesc('created_at')
            ->limit(2)
            ->get();

        $latestPresences = Presence::query()
            ->where('id_user', $user->id)
            ->orderByDesc('date')
            ->limit(2)
            ->get();

        $attentionCount = $tasksOverdue + $leavePending + $contractNeedsAction;

        return [
            'stats' => [
                'projects_total' => $projectIds->isEmpty()
                    ? 0
                    : Project::query()->whereIn('id_project', $projectIds)->count(),
                'tasks_total' => $tasksTotal,
                'tasks_active' => $tasksActive,
                'tasks_todo' => $tasksTodo,
                'tasks_progress' => $tasksProgress,
                'tasks_review' => $tasksReview,
                'tasks_done' => $tasksDone,
                'tasks_overdue' => $tasksOverdue,
                'presence_this_month' => $presenceThisMonth,
                'leave_pending' => $leavePending,
                'payslips_total' => (clone $payslipQuery)->count(),
                'latest_payslip_net' => (float) ($latestPayslip?->salary_amount ?? 0),
                'contract_needs_action' => $contractNeedsAction,
                'attention_count' => $attentionCount,
            ],
            'latest' => [
                'tasks' => $latestTasks,
                'leaves' => $latestLeaves,
                'presences' => $latestPresences,
                'payslip' => $latestPayslip,
            ],
            'meta' => [
                'month_label' => $monthStart->translatedFormat('F Y'),
                'generated_at' => now()->format('d M Y H:i'),
                'user_name' => $user->name,
            ],
        ];
    }

    private function buildPmDashboardData(User $user): array
    {
        $monthStart = now()->startOfMonth();
        $pmProjectIds = ProjectAccess::projectIdsWhereUserIsPm((string) $user->id);

        $taskQuery = $pmProjectIds->isEmpty()
            ? Task::query()->whereRaw('1 = 0')
            : Task::query()->whereIn('id_project', $pmProjectIds);

        $tasksTotal = (clone $taskQuery)->count();
        $tasksTodo = (clone $taskQuery)->where('status', 'todo')->count();
        $tasksProgress = (clone $taskQuery)->where('status', 'progress')->count();
        $tasksReview = (clone $taskQuery)->where('status', 'review')->count();
        $tasksDone = (clone $taskQuery)->where('status', 'done')->count();
        $tasksOverdue = $this->countOverdueTasks($taskQuery);

        $teamMembers = $pmProjectIds->isEmpty()
            ? 0
            : ProjectTeam::query()
                ->whereIn('id_project', $pmProjectIds)
                ->where('id_user', '!=', $user->id)
                ->distinct()
                ->count('id_user');

        $leavePendingApproval = Leave::query()
            ->where('status_pm', 'pending')
            ->whereHas('user', fn ($query) => $query->where('role', 'karyawan'))
            ->count();

        $overtimePendingApproval = Overtime::query()
            ->where('status_pm', 'pending')
            ->count();

        $pendingApprovals = $leavePendingApproval + $overtimePendingApproval;
        $attentionCount = $pendingApprovals + $tasksReview + $tasksOverdue;

        $latestReviewTasks = (clone $taskQuery)
            ->with(['employee.user:id,name', 'project:id_project,name'])
            ->where('status', 'review')
            ->orderByDesc('updated_at')
            ->limit(3)
            ->get();

        $latestPendingLeaves = Leave::query()
            ->with('user:id,name')
            ->where('status_pm', 'pending')
            ->whereHas('user', fn ($query) => $query->where('role', 'karyawan'))
            ->orderByDesc('created_at')
            ->limit(2)
            ->get();

        $latestPendingOvertimes = Overtime::query()
            ->with('user:id,name')
            ->where('status_pm', 'pending')
            ->orderByDesc('created_at')
            ->limit(2)
            ->get();

        $payslipQuery = Salary::query()
            ->whereHas('masterSalary', fn ($query) => $query->where('id_user', $user->id));

        $latestPayslip = (clone $payslipQuery)
            ->orderByDesc('salary_date')
            ->first();

        return [
            'stats' => [
                'projects_total' => $pmProjectIds->isEmpty()
                    ? 0
                    : Project::query()->whereIn('id_project', $pmProjectIds)->count(),
                'team_members' => $teamMembers,
                'tasks_total' => $tasksTotal,
                'tasks_todo' => $tasksTodo,
                'tasks_progress' => $tasksProgress,
                'tasks_review' => $tasksReview,
                'tasks_done' => $tasksDone,
                'tasks_overdue' => $tasksOverdue,
                'leave_pending_approval' => $leavePendingApproval,
                'overtime_pending_approval' => $overtimePendingApproval,
                'pending_approvals' => $pendingApprovals,
                'payslips_total' => (clone $payslipQuery)->count(),
                'latest_payslip_net' => (float) ($latestPayslip?->salary_amount ?? 0),
                'attention_count' => $attentionCount,
            ],
            'latest' => [
                'review_tasks' => $latestReviewTasks,
                'pending_leaves' => $latestPendingLeaves,
                'pending_overtimes' => $latestPendingOvertimes,
            ],
            'meta' => [
                'month_label' => $monthStart->translatedFormat('F Y'),
                'generated_at' => now()->format('d M Y H:i'),
                'user_name' => $user->name,
            ],
        ];
    }

    private function countOverdueTasks($taskQuery): int
    {
        return (clone $taskQuery)
            ->where('status', '!=', 'done')
            ->whereNotNull('deadline')
            ->whereDate('deadline', '<', now()->toDateString())
            ->count();
    }
}
