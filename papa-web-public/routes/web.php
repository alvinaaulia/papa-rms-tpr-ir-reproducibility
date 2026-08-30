<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Validation\Rules\Password as PasswordRule;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HrdProfileController;
use App\Http\Controllers\Rules\AuditTrailController;
use App\Http\Controllers\Rules\RuleController;
use App\Http\Controllers\Rules\SalaryComponentController;
use App\Http\Controllers\Rules\TaxController;
use App\Http\Controllers\Rules\RateSettingController;
use App\Http\Controllers\Payroll\WorkScheduleSettingController;
use App\Http\Controllers\Api\PerformanceSummaryController;
use App\Http\Controllers\Api\PresenceRecapController;
use App\Http\Controllers\ContractPdfController;
use App\Http\Controllers\PresencePdfController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// Route::get('/', function () {
//     return view('login-page', ['type_menu' => 'login']);
// })->name('login-page');

Route::get('/', function () {
    return view('landingpage');
});

Route::get('/login', action: function () {
    return view('login-page', ['type_menu' => 'login']);
})->name('login');

Route::get('/forgot-password', function () {
    return view('forgot-password', ['type_menu' => 'forgot-password']);
})->name('password.request');

Route::post('/forgot-password', PasswordResetLinkController::class)->name('password.email');

Route::get('/reset-password/{token}', function (string $token, Request $request) {
    return view('reset-password', [
        'token' => $token,
        'email' => (string) $request->query('email', ''),
        'type_menu' => 'reset-password',
    ]);
})->name('password.reset');

Route::post('/reset-password', function (Request $request) {
    $request->validate([
        'token' => ['required'],
        'email' => ['required', 'email'],
        'password' => [
            'required',
            'string',
            'confirmed',
            PasswordRule::min(8)
                ->mixedCase()
                ->numbers()
                ->symbols(),
        ],
    ], [
        'email.required' => 'Email wajib diisi.',
        'email.email' => 'Format email tidak valid.',
        'password.required' => 'Password baru wajib diisi.',
        'password.confirmed' => 'Konfirmasi password tidak sama.',
        'password.min' => 'Password minimal 8 karakter.',
        'password.mixed' => 'Password harus mengandung huruf besar dan huruf kecil.',
        'password.numbers' => 'Password harus mengandung minimal 1 angka.',
        'password.symbols' => 'Password harus mengandung minimal 1 simbol.',
    ]);

    $status = Password::reset(
        $request->only('email', 'password', 'password_confirmation', 'token'),
        function ($user, string $password) {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();

            if (method_exists($user, 'tokens')) {
                $user->tokens()->delete();
            }

            event(new PasswordReset($user));
        }
    );

    return $status === Password::PASSWORD_RESET
        ? redirect()->route('login')->with('status', __($status))
        : back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
})->name('password.update');

Route::post('/logout', function (Request $request) {
    Auth::guard('web')->logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('login');
})->name('logout');

/* karyawan */
Route::prefix('karyawan')->middleware(['auth', 'role:karyawan'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'employee'])->name('dashboard-employee');

    Route::get('/presence', function () {
        return view('karyawan/presence', ['type_menu' => 'presence']);
    })->name('presence');

    Route::get('/pdf-presence', [PresencePdfController::class, 'employee'])
        ->name('pdf-presence-karyawan');

    Route::get('/leave-application', function () {
        return view('karyawan/leave-application', ['type_menu' => 'leave']);
    })->name('leave-application');

    Route::get('/leave-histories', function () {
        return view('karyawan/leave-histories', ['type_menu' => 'leave']);
    })->name('leave-histories');

    Route::get('/edit-leave', function () {
        return view('karyawan/edit-leave', ['type_menu' => 'leave']);
    })->name('edit-leave');

    Route::get('/leave-details', function () {
        return view('karyawan/leave-details', ['type_menu' => 'leave']);
    })->name('leave-details');

    Route::get('/overtime-application', function () {
        return view('karyawan/overtime-application', ['type_menu' => 'overtime']);
    })->name('overtime-application');

    Route::get('/edit-overtime', function () {
        return view('karyawan/edit-overtime', ['type_menu' => 'overtime']);
    })->name('edit-overtime');

    Route::get('/overtime-histories', function () {
        return view('karyawan/overtime-histories', ['type_menu' => 'overtime']);
    })->name('overtime-histories');

    Route::get('/overtime-details', function () {
        return view('karyawan/overtime-details', ['type_menu' => 'overtime']);
    })->name('overtime-details');

    Route::get('/payslip', function () {
        return view('karyawan/payslip', ['type_menu' => 'payslip']);
    })->name('payslip');

    Route::get('/payslip-details', function () {
        return view('karyawan/payslip-details', ['type_menu' => 'payslip']);
    })->name('payslip-details');

    Route::get('/daily-activities', function () {
        return view('karyawan/daily-activities', ['type_menu' => 'daily-activities']);
    })->name('daily-activities');

    Route::get('/daily-activity-details', function () {
        return view('karyawan/daily-activity-details', ['type_menu' => 'daily-activity-details']);
    })->name('daily-activity-details-karyawan');

    Route::get('/pdf-daily-activity-karyawan', function () {
        $from_date = request('from_date');
        $end_date = request('end_date');

        return view('karyawan.pdf-daily-activity', [
            'type_menu' => 'pdf-daily-activity-karyawan',
            'from_date' => $from_date,
            'end_date' => $end_date,

        ]);
    })->name('pdf-daily-activity-karyawan');

    Route::get('/employment-contract', function () {
        return view('karyawan/employment-contract', ['type_menu' => 'employment-contract']);
    })->name('employment-contract-karyawan');

    Route::get('/pdf-employment-contract', [ContractPdfController::class, 'employee'])
        ->name('pdf-employment-contract-employee');

    Route::get('/daily-activity-report', function () {
        return view('karyawan/daily-activity-report', ['type_menu' => 'daily-activity-report']);
    })->name('daily-activity-report');

    Route::get('/presence-recap', function () {
        return view('karyawan/presence-recap', ['type_menu' => 'presence-recap']);
    })->name('presence-recap');

    Route::get('/presence-recap-pdf', [PresenceRecapController::class, 'pdfReportEmployee'])
        ->name('presence-recap-pdf-karyawan');

    Route::get('/performance-report', function () {
        return view('karyawan/performance-report', ['type_menu' => 'performance-report']);
    })->name('performance-report');

    Route::get('/performance-report-pdf', [PerformanceSummaryController::class, 'employeePdfReport'])
        ->name('performance-report-pdf-employee');

    Route::get('/profile', [HrdProfileController::class, 'showEmployee'])->name('profile');

    Route::get('/edit-profile', [HrdProfileController::class, 'editEmployee'])->name('edit-profile');

    Route::post('/profile', [HrdProfileController::class, 'updateEmployee'])->name('profile.update');

    Route::get('/projects', function () {
        return view('karyawan.project-management', ['type_menu' => 'projects']);
    })->name('projects-employee');

    Route::get('/projects/{projectId}/tasks', function ($projectId) {
        $isProjectManager = \App\Support\ProjectAccess::isPmOfProject((string) auth()->id(), (string) $projectId);

        return view('karyawan.task-management', [
            'type_menu' => 'tasks',
            'projectId' => $projectId,
            'isProjectManager' => $isProjectManager,
        ]);
    })->name('tasks-employee');
});


/* pm */
Route::prefix('pm')->middleware(['auth', 'role:pm,project manager'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'pm'])->name('dashboard-PM');

    Route::get('/pdf-presence', [PresencePdfController::class, 'pm'])
        ->name('pdf-presence-pm');

    Route::get('/leave-histories', function () {
        return view('pm.leave-histories', ['type_menu' => 'leave-pm']);
    })->name('leave-histories-pm');

    Route::get('/leave-application', function () {
        return view('pm.leave-application', ['type_menu' => 'leave-pm']);
    })->name('leave-application-pm');

    Route::get('/edit-leave', function () {
        return view('pm.edit-leave', ['type_menu' => 'edit-leave-pm']);
    })->name('edit-leave-pm');

    // Route::get('/leave-details', function () {
    //     return view('pm/edit-leave', ['type_menu' => 'leave-pm']);
    // })->name('leave-details-pm');

    Route::get('/leave-approval', function () {
        return redirect()->route('leave-histories-pm');
    })->name('leave-approval-pm');

    Route::get('/approval-details', function () {
        return redirect()->route('leave-details-pm', request()->query());
    })->name('approval-details-pm');

    Route::get('/leave-details', function () {
        return view('pm.leave-details', ['type_menu' => 'leave-pm']);
    })->name('leave-details-pm');

    Route::get('/daily-activity-history', function () {
        return view('pm.daily-activity-history-pm', ['type_menu' => 'daily-activity']);
    })->name('daily-activity-history-pm');

    Route::get('/daily-activity-details', function () {
        return view('pm.daily-activity-details-pm', ['type_menu' => 'daily-activity']);
    })->name('daily-activity-details-pm');

    Route::get('/add-daily-activities', function () {
        return view('pm.add-daily-activities-pm', ['type_menu' => 'daily-activity']);
    })->name('add-daily-activities-pm');

    Route::get('/daily-project-list', function () {
        return view('pm.daily-project-list-pm', ['type_menu' => 'daily-project-list']);
    })->name('daily-project-list-pm');

    Route::get('/project-daily-activity-details', function () {
        return view('pm.project-daily-activity-details', ['type_menu' => 'project-daily-activity-details']);
    })->name('project-daily-activity-details');

    Route::get('/pdf-daily-activity-pm', function () {
        $from_date = request('from_date');
        $end_date = request('end_date');

        return view('pm.pdf-daily-activity', [
            'type_menu' => 'pdf-daily-activity-pm',
            'from_date' => $from_date,
            'end_date' => $end_date,

        ]);
    })->name('pdf-daily-activity-pm');

    Route::get('/overtime-application', function () {
        return view('pm/overtime-application', ['type_menu' => 'overtime']);
    })->name('overtime-application-pm');

    Route::get('/edit-overtime', function () {
        return view('pm/edit-overtime', ['type_menu' => 'overtime']);
    })->name('edit-overtime-pm');

    Route::get('/overtime-histories', function () {
        return view('pm/overtime-histories', ['type_menu' => 'overtime']);
    })->name('overtime-histories-pm');

    Route::get('/overtime-details', function () {
        return view('pm/overtime-details', ['type_menu' => 'overtime']);
    })->name('overtime-details-pm');

    Route::get('/overtime-approval-details', function () {
        return redirect()->route('overtime-details-pm', request()->query());
    })->name('overtime-approval-details-pm');

    Route::get('/overtime-approval', function () {
        return redirect()->route('overtime-histories-pm');
    })->name('overtime-approval');

    Route::get('/payslip', function () {
        return view('pm/payslip', ['type_menu' => 'payslip-pm']);
    })->name('payslip-pm');

    Route::get('/employment-contract', function () {
        return view('pm/employment-contract-pm', ['type_menu' => 'employment-contract-pm']);
    })->name('employment-contract-pm');

    Route::get('/pdf-employment-contract', [ContractPdfController::class, 'pm'])
        ->name('pdf-employment-contract-pm');

    Route::get('/daily-activity-report', function () {
        return view('pm.daily-activity-report', ['type_menu' => 'daily-activity-report-pm']);
    })->name('daily-activity-report-pm');

    Route::get('/presence-recap', function () {
        return view('pm.presence-recap-pm', ['type_menu' => 'presence-recap-pm']);
    })->name('presence-recap-pm');

    Route::get('/performance-report', function () {
        return view('pm.performance-report-pm', ['type_menu' => 'performance-report-pm']);
    })->name('performance-report-pm');

    Route::get('/performance-report-pdf', function () {
        return view('pm/performance-report-pdf', ['type_menu' => 'performance-report-pdf-pm']);
    })->name('performance-report-pdf-pm');

    Route::get('/profile', [HrdProfileController::class, 'showPm'])->name('profile-pm');

    Route::get('/edit-profile', [HrdProfileController::class, 'editPm'])->name('edit-profile-pm');

    Route::post('/profile', [HrdProfileController::class, 'updatePm'])->name('profile-pm.update');

    Route::get('/projects', function () {
        return view('pm.project-management-pm', ['type_menu' => 'projects']);
    })->name('projects-pm');

    Route::get('/projects/{projectId}/tasks', function ($projectId) {
        return view('pm.task-management', ['type_menu' => 'tasks', 'projectId' => $projectId]);
    })->name('tasks-pm');
});


/* Routing hrd */
Route::prefix('hrd')->middleware(['auth', 'role:hrd'])->group(function () {
    Route::get('/leave-application', function () {
        return view('hrd/leave-application', ['type_menu' => 'leave']);
    })->name('leave-application-hrd');

    Route::get('/leave-histories', function () {
        return view('hrd/leave-histories', ['type_menu' => 'leave']);
    })->name('leave-histories-hrd');

    Route::get('/leave-details', function () {
        return view('hrd/leave-details', ['type_menu' => 'leave']);
    })->name('leave-details-hrd');

    Route::get('/edit-leave', function () {
        return view('hrd/edit-leave', ['type_menu' => 'leave']);
    })->name('edit-leave-hrd');

    Route::get('/leave-approval', function () {
        return view('hrd/leave-approval', ['type_menu' => 'leave']);
    })->name('leave-approval-hrd');

    Route::get('/approval-details', function () {
        return view('hrd/approval-details', ['type_menu' => 'approval-details-hrd']);
    })->name('approval-details-hrd');

    Route::get('/overtime-approval', function () {
        return view('hrd/overtime-approval', ['type_menu' => 'overtime-approval-hrd']);
    })->name('overtime-approval-hrd');

    Route::get('/overtime-approval-details', function () {
        return view('hrd/overtime-approval-details', ['type_menu' => 'overtime-approval-hrd']);
    })->name('overtime-approval-details-hrd');

    Route::get('/overtime-list', function () {
        return view('hrd/overtime-list', ['type_menu' => 'overtime-list-hrd']);
    })->name('overtime-list-hrd');

    Route::get('/data-employees', function () {
        return view('hrd/data-employees', ['type_menu' => 'data-employees']);
    })->name('data-employees-hrd');

    Route::get('/add-employees', function () {
        return view('hrd/add-employees', ['type_menu' => 'data-employees']);
    })->name('add-employees-hrd');

    Route::get('/employee-details/{id}', function () {
        return view('hrd/employee-details', ['type_menu' => 'employee-details']);
    })->name('employee-details');

    Route::get('/edit-employee-details/{id?}', function ($id = null) {
        return view('hrd/edit-employee-details', [
            'type_menu' => 'edit-employee-details',
            'employeeId' => $id,
        ]);
    })->name('edit-employee-details-hrd');


    Route::get('/presence', function () {
        return view('hrd.presence', ['type_menu' => 'presence', 'role' => 'hrd']);
    })->name('presence-hrd');

    Route::get('/pdf-presence', [PresencePdfController::class, 'hrd'])
        ->name('pdf-presence-hrd');

    Route::get('/presence-recap', function () {
        return view('hrd.presence-recap', ['type_menu' => 'presence-recap-hrd']);
    })->name('presence-recap-hrd');

    Route::get('/presence-recap-pdf', [PresenceRecapController::class, 'pdfReportHRD'])
        ->name('presence-recap-pdf-hrd');

    Route::get('/project-daily-activity', function () {
        return view('hrd.project-daily-activity-hrd', ['type_menu' => 'project-daily-activity-hrd']);
    })->name('project-daily-activity-hrd');

    Route::get('/project-daily-activity-details', function () {
        return view('hrd.project-daily-activity-details-hrd', ['type_menu' => 'project-daily-activity-details-hrd']);
    })->name('project-daily-activity-details-hrd');

    Route::get('/daily-activity-list', function () {
        return view('hrd.daily-activity-list-hrd', ['type_menu' => 'daily-activity']);
    })->name('daily-activity-list-hrd');

    Route::get('/daily-activity-details', function () {
        return view('hrd.daily-activity-details-hrd', ['type_menu' => 'daily-activity']);
    })->name('daily-activity-details-hrd');

    Route::get('/daily-activity-history', function () {
        return view('hrd.daily-activity-history-hrd', ['type_menu' => 'daily-activity']);
    })->name('daily-activity-history-hrd');

    Route::get('/daily-activity-history-details', function () {
        return view('hrd.daily-activity-history-details-hrd', ['type_menu' => 'daily-activity']);
    })->name('daily-activity-history-details-hrd');

    Route::get('/pdf-daily-activity-hrd', function () {
        $from_date = request('from_date');
        $end_date = request('end_date');

        return view('hrd.pdf-daily-activity', [
            'type_menu' => 'pdf-daily-activity-hrd',
            'from_date' => $from_date,
            'end_date' => $end_date,

        ]);
    })->name('pdf-daily-activity-hrd');

    Route::get('/employment-contract-hrd', function () {
        return view('hrd.employment-contract-hrd', ['type_menu' => 'employment-contract-hrd']);
    })->name('employment-contract-hrd');

    Route::get('/edit-employment-contract-hrd', function () {
        return view('hrd.edit-employment-contract', ['type_menu' => 'employment-contract-hrd']);
    })->name('edit-employment-contract-hrd');

    Route::get('/add-employment-contract-hrd', function () {
        return view('hrd.add-employment-contract-hrd', ['type_menu' => 'employment-contract-hrd']);
    })->name('add-employment-contract-hrd');

    Route::get('/profile', [HrdProfileController::class, 'show'])->name('profile-hrd');
    Route::get('/edit-profile', [HrdProfileController::class, 'edit'])->name('edit-profile-hrd');
    Route::post('/profile', [HrdProfileController::class, 'update'])->name('profile-hrd.update');

    Route::get('/daily-activity-report', function () {
        return view('hrd.daily-activity-report', ['type_menu' => 'daily-activity-report']);
    })->name('daily-activity-report-hrd');

    Route::get('/performance-report', function () {
        return view('hrd.performance-report', ['type_menu' => 'performance-report-hrd']);
    })->name('performance-report-hrd');

    Route::get('/performance-report-pdf', [PerformanceSummaryController::class, 'directorPdfReport'])
        ->name('performance-report-pdf-hrd');

    Route::get('/pdf-employment-contract', [ContractPdfController::class, 'hrd'])
        ->name('pdf-employment-contract-hrd');

    Route::get('/projects', function () {
        return view('hrd.project-management', ['type_menu' => 'projects']);
    })->name('projects-hrd');

    Route::get('/projects/{projectId}/tasks', function ($projectId) {
        return view('hrd.task-management', ['type_menu' => 'tasks', 'projectId' => $projectId]);
    })->name('tasks-hrd');
});


/* Routing Direktur */
Route::prefix('director')->middleware(['auth', 'role:direktur,director'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'director'])->name('dashboard-director');

    Route::get('/presence', function () {
        return view('direktur/presence', ['type_menu' => 'presence']);
    })->name('presence-director');

    Route::get('/pdf-presence', [PresencePdfController::class, 'director'])
        ->name('pdf-presence-director');

    Route::get('/leave-list', function () {
        return view('direktur/leave-list', [
            'type_menu' => 'leave-director',
            'role' => 'director',
        ]);
    })->name('leave-list-director');

    Route::get('/leave-details', function () {
        return view('direktur/leave-details', ['type_menu' => 'leave-director']);
    })->name('leave-details-director');

    Route::get('/leave-approval', function () {
        return view('direktur/leave-approval', ['type_menu' => 'leave-approval-director']);
    })->name('leave-approval-director');

    Route::get('/audit-trail', [AuditTrailController::class, 'directorIndex'])
        ->name('audit-trail-director');
    Route::get('/audit-trail/{auditTrail}', [AuditTrailController::class, 'directorShow'])
        ->name('audit-trail-detail-director');
    Route::get('/rules/evaluation-report', [RuleController::class, 'directorEvaluationReport'])
        ->name('rules-evaluation-report-director');
    Route::get('/rules/evaluation-report/export/excel', [RuleController::class, 'exportEvaluationReportExcel'])
        ->name('rules-evaluation-report-director.export.excel');

    Route::get('/rule-approvals', [RuleController::class, 'directorApprovalIndex'])
        ->name('rule-approval-director');
    Route::get('/rule-approvals/{ruleVersion}', [RuleController::class, 'directorApprovalShow'])
        ->name('rule-approval-detail-director');
    Route::post('/rule-approvals/{ruleVersion}/approve', [RuleController::class, 'approveVersionWeb'])
        ->name('rule-approval-approve-director');
    Route::post('/rule-approvals/{ruleVersion}/reject', [RuleController::class, 'rejectVersionWeb'])
        ->name('rule-approval-reject-director');

    Route::get('/approval-details', function () {
        return view('direktur/approval-details', ['type_menu' => 'approval-details-director']);
    })->name('approval-details-director');

    Route::get('/leave-type', function () {
        return view('direktur/leave-type', ['type_menu' => 'leave-type']);
    })->name('leave-type');

    Route::get('/daily-activity-list', function () {
        return view('direktur/daily-activity-list', ['type_menu' => 'daily-activity']);
    })->name('daily-activity-list');

    Route::get('/daily-activity-details', function () {
        return view('direktur/daily-activity-details', ['type_menu' => 'daily-activity']);
    })->name('daily-activity-details');

    Route::get('/daily-activity-history', function () {
        return view('direktur.daily-activity-history', ['type_menu' => 'daily-activity']);
    })->name('daily-activity-history-director');

    Route::get('/daily-activity-history-details', function () {
        return view('direktur.daily-activity-history-details', ['type_menu' => 'daily-activity']);
    })->name('daily-activity-history-details-director');

    Route::get('/pdf-daily-activity-director', function () {
        return view('direktur.pdf-daily-activity');
    })->name('pdf-daily-activity-director');


    Route::get('/daily-activity-types', function () {
        return view('direktur/daily-activity-types', ['type_menu' => 'daily-activity']);
    })->name('daily-activity-types');

    Route::get('/projects', function () {
        return view('direktur.project-management', ['type_menu' => 'projects']);
    })->name('projects-direktur');

    Route::get('/projects/{projectId}/tasks', function ($projectId) {
        return view('direktur.task-management', ['type_menu' => 'tasks', 'projectId' => $projectId]);
    })->name('tasks-director');

    Route::get('/add-project', function () {
        return view('direktur/add-project', ['type_menu' => 'add-project-director']);
    })->name('add-project-director');

    Route::get('/project-daily-activity-details', function () {
        return view('direktur/project-daily-activity-details', ['type_menu' => 'project-daily-activity']);
    })->name('project-daily-activity-details-director');

    Route::get('/overtime-list', function () {
        return view('direktur/overtime-list', ['type_menu' => 'overtime-list-director']);
    })->name('overtime-list-director');

    Route::get('/overtime-approval', function () {
        return view('direktur/overtime-approval', ['type_menu' => 'overtime-approval-director']);
    })->name('overtime-approval-director');

    Route::get('/overtime-approval-details', function () {
        return view('direktur/overtime-approval-details', ['type_menu' => 'overtime-approval-director']);
    })->name('overtime-approval-details-director');

    Route::get('/employment-contract', function () {
        return view('direktur/employment-contract', ['type_menu' => 'employment-contract']);
    })->name('employment-contract');

    Route::get('/employment-contract-approval', function () {
        return view('direktur/employment-contract-approval', ['type_menu' => 'employment-contract']);
    })->name('employment-contract-approval');

    Route::get('/pdf-employment-contract', [ContractPdfController::class, 'director'])
        ->name('pdf-employment-contract-director');

    Route::get('/view-pdf-employment-contract', function () {
        return view('direktur.view-pdf-employment-contract', ['type_menu' => 'view-pdf-employment-contract-director']);
    })->name('view-pdf-employment-contract-director');

    Route::get('/presence-recap', function () {
        return view('direktur/presence-recap', ['type_menu' => 'presence-recap-director']);
    })->name('presence-recap-director');

    Route::get('/presence-recap-pdf', [PresenceRecapController::class, 'pdfReportDirector'])
        ->name('presence-recap-pdf-director');

    Route::get('/daily-activity-report', function () {
        return view('direktur/daily-activity-report', ['type_menu' => 'daily-activity-report-director']);
    })->name('daily-activity-report-director');

    Route::get('/performance-report', function () {
        return view('direktur/performance-report', ['type_menu' => 'performance-report-director']);
    })->name('performance-report-director');

    Route::get('/performance-report-pdf', [PerformanceSummaryController::class, 'directorPdfReport'])
        ->name('performance-report-pdf-director');

    Route::get('/profile', [HrdProfileController::class, 'showDirector'])->name('profile-director');

    Route::get('/edit-profile', [HrdProfileController::class, 'editDirector'])->name('edit-profile-director');

    Route::post('/profile', [HrdProfileController::class, 'updateDirector'])->name('profile-director.update');

    Route::get('/data-employees', function () {
        return view('direktur/data-employees', ['type_menu' => 'data-employees-director']);
    })->name('data-employees-director');

    Route::get('/employee-details/{id}', function ($id) {
        return view('direktur/employee-details', [
            'type_menu' => 'employee-details-director',
            'employeeId' => $id,
        ]);
    })->name('employee-details-director');

    Route::get('/edit-employee', function () {
        return view('direktur/edit-employee-details', ['type_menu' => 'edit-employee-director']);
    })->name('edit-employee-director');

    Route::get('/payslip', function () {
        return view('direktur/payroll/payslip', ['type_menu' => 'payslip-director']);
    })->name('payslip-director');

    Route::get('/data-master-payslip', function () {
        return view('direktur/payroll/master-payslip', ['type_menu' => 'data-master-payslip']);
    })->name('data-master-payslip');

    Route::get('/data-master-payslip/assessment', function () {
        return view('direktur/payroll/master-payslip-assessment', ['type_menu' => 'data-master-payslip']);
    })->name('data-master-payslip-assessment');

    Route::get('/data-master-payslip/assessment-kenaikan', function () {
        return view('direktur/payroll/master-payslip-assessment-raise', ['type_menu' => 'data-master-payslip']);
    })->name('data-master-payslip-assessment-raise');

    Route::get('/data-master-payslip/confirmation', function () {
        return view('direktur/payroll/master-payslip-confirmation', ['type_menu' => 'data-master-payslip']);
    })->name('data-master-payslip-confirmation');

    Route::get('/data-master-payslip/confirmation-kenaikan', function () {
        return view('direktur/payroll/master-payslip-confirmation-raise', ['type_menu' => 'data-master-payslip']);
    })->name('data-master-payslip-confirmation-raise');

    Route::get('/data-master-payslip/{id}', function ($id) {
        return view('direktur/payroll/master-payslip-detail', [
            'type_menu' => 'data-master-payslip',
            'salaryId' => $id,
        ]);
    })->whereNumber('id')->name('data-master-payslip-detail');

    Route::get('/salary-grade-settings', function () {
        return view('direktur/payroll/salary-grade-settings', ['type_menu' => 'salary-grade-settings']);
    })->name('salary-grade-settings-director');

    Route::get('/edit-data-payslip', function () {
        return view('direktur/payroll/edit-data-payslip', ['type_menu' => 'edit-data-payslip']);
    })->name('edit-data-payslip');

    Route::get('/data-master-position', function () {
        return view('direktur/master-position', ['type_menu' => 'data-master-position']);
    })->name('data-master-position');

    Route::get('/data-master-document', function () {
        return view('direktur/master-document', ['type_menu' => 'data-master-document']);
    })->name('data-master-document');

    Route::get('/tax', [TaxController::class, 'directorIndex'])->name('director-tax');
    Route::get('/tax/{tax}', [TaxController::class, 'directorShow'])->name('director-tax-detail');
    Route::post('/tax/{tax}/approve', [TaxController::class, 'approveWeb'])->name('director-tax-approve');
    Route::post('/tax/{tax}/reject', [TaxController::class, 'rejectWeb'])->name('director-tax-reject');

    Route::get('/rate-settings', [RateSettingController::class, 'directorIndex'])->name('director-rate-settings');
    Route::get('/rate-settings/{rateSetting}', [RateSettingController::class, 'directorShow'])->name('director-rate-settings.detail');
    Route::post('/rate-settings/{rateSetting}/approve', [RateSettingController::class, 'approveWeb'])->name('director-rate-settings.approve');
    Route::post('/rate-settings/{rateSetting}/reject', [RateSettingController::class, 'rejectWeb'])->name('director-rate-settings.reject');
});


/* Routing hrd */
Route::prefix('hrd')->middleware(['auth', 'role:hrd'])->name('hrd.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'hrd'])->name('dashboard');
    Route::get('/rms', function () {
        return view('hrd.rms.index', ['type_menu' => 'rms']);
    })->name('rms.index');

    /* salary components*/
    Route::get('/components', [SalaryComponentController::class, 'index'])
        ->name('components');

    Route::get('/add-components', function () {
        $components = \App\Models\Rules\SalaryComponent::query()
            ->orderByDesc('created_at')
            ->orderBy('component_code')
            ->get([
                'component_id',
                'component_code',
                'component_name',
                'is_active',
            ]);

        return view('rules/components/add-components', [
            'type_menu' => 'salary-components',
            'components' => $components,
        ]);
    })->name('add-components');

    Route::get('/components/{component}', [SalaryComponentController::class, 'showView'])
        ->name('components.detail');
    Route::get('/components/{component}/edit', [SalaryComponentController::class, 'editView'])
        ->name('components.edit');
    /* end salary components*/

    /* rules */
    Route::get('/rules', [RuleController::class, 'index'])->name('rules');
    Route::get('/rules/evaluation-report', [RuleController::class, 'evaluationReport'])->name('rules.evaluation-report');
    Route::get('/rules/evaluation-report/export/excel', [RuleController::class, 'exportEvaluationReportExcel'])->name('rules.evaluation-report.export.excel');
    Route::get('/audit-trail', [AuditTrailController::class, 'index'])->name('audit-trail');
    Route::get('/audit-trail/{auditTrail}', [AuditTrailController::class, 'show'])->name('audit-trail.detail');
    Route::get('/rules/create', [RuleController::class, 'create'])->name('rules.create');
    Route::post('/rules/{ruleVersion}/versions', [RuleController::class, 'storeVersion'])->name('rules.versions.store');
    Route::post('/rules/{ruleVersion}/versions/cancel', [RuleController::class, 'cancelVersionCreation'])->name('rules.versions.cancel');
    Route::get('/rules/{ruleVersion}/edit', [RuleController::class, 'edit'])->name('rules.edit');
    Route::get('/rules/{ruleVersion}', [RuleController::class, 'show'])->name('rules.show');
    Route::post('/rules/{rule}/activate/{version}', [RuleController::class, 'activate'])->name('rules.activate');
    Route::post('/rules/{ruleVersion}/disable', [RuleController::class, 'disableVersion'])->name('rules.disable');
    // Route::get('/add-rules', [RuleController::class, 'create'])->name('add-rules');
    /* end rules*/

    /* tax */
    Route::get('/tax', [TaxController::class, 'index'])->name('tax');
    Route::get('/tax/create', [TaxController::class, 'create'])->name('tax.create');
    Route::post('/tax', [TaxController::class, 'store'])->name('tax.store');
    Route::post('/tax/{tax}/disable', [TaxController::class, 'disableWeb'])->name('tax.disable');
    Route::post('/tax/{tax}/versions', [TaxController::class, 'createVersion'])->name('tax.versions.store');
    Route::get('/tax/{tax}/edit', [TaxController::class, 'editView'])->name('tax.edit');
    Route::put('/tax/{tax}', [TaxController::class, 'update'])->name('tax.update');
    Route::get('/tax/{tax}', [TaxController::class, 'showView'])->name('tax.detail');
    Route::get('/tax/{tax}/repair', [TaxController::class, 'repairView'])->name('tax.repair');
    Route::post('/tax/{tax}/submit', [TaxController::class, 'submit'])->name('tax.submit');
    /* end tax */

    /* payroll rates */
    Route::get('/rate-key-catalog', [RateSettingController::class, 'rateKeyCatalogIndex'])->name('rate-key-catalog');
    Route::post('/rate-key-catalog', [RateSettingController::class, 'storeRateKeyCatalog'])->name('rate-key-catalog.store');
    Route::put('/rate-key-catalog/{catalogId}', [RateSettingController::class, 'updateRateKeyCatalog'])->name('rate-key-catalog.update');
    Route::post('/rate-key-catalog/{catalogId}/toggle', [RateSettingController::class, 'toggleRateKeyCatalog'])->name('rate-key-catalog.toggle');
    Route::get('/rate-settings', [RateSettingController::class, 'index'])->name('rate-settings');
    Route::get('/rate-settings/create', [RateSettingController::class, 'create'])->name('rate-settings.create');
    Route::post('/rate-settings', [RateSettingController::class, 'store'])->name('rate-settings.store');
    Route::get('/rate-settings/{rateSetting}', [RateSettingController::class, 'showView'])->name('rate-settings.detail');
    Route::get('/rate-settings/{rateSetting}/edit', [RateSettingController::class, 'editView'])->name('rate-settings.edit');
    Route::get('/rate-settings/{rateSetting}/repair', [RateSettingController::class, 'repairView'])->name('rate-settings.repair');
    Route::put('/rate-settings/{rateSetting}', [RateSettingController::class, 'update'])->name('rate-settings.update');
    Route::post('/rate-settings/{rateSetting}/deactivate', [RateSettingController::class, 'deactivateWeb'])->name('rate-settings.deactivate');
    Route::delete('/rate-settings/{rateSetting}', [RateSettingController::class, 'destroyWeb'])->name('rate-settings.destroy');
    Route::post('/rate-settings/{rateSetting}/submit', [RateSettingController::class, 'submit'])->name('rate-settings.submit');
    /* end payroll rates */

    Route::get('/work-schedule-settings', [WorkScheduleSettingController::class, 'edit'])->name('work-schedule-settings.edit');
    Route::put('/work-schedule-settings', [WorkScheduleSettingController::class, 'update'])->name('work-schedule-settings.update');

    /* payslip */
    Route::get('/payslip', function () {
        return view('hrd/payroll/payslip', ['type_menu' => 'payslip']);
    })->name('payslip');

    Route::get('/add-payslip', function () {
        return view('hrd/payroll/add-payslip', ['type_menu' => 'payslip']);
    })->name('add-payslip');

    Route::get('/payslip-details', function () {
        return view('hrd/payroll/payslip-details', ['type_menu' => 'payslip']);
    })->name('payslip-details');

    Route::get('/edit-payslip', function () {
        return view('hrd/payroll/edit-payslip', ['type_menu' => 'payslip']);
    })->name('edit-payslip');



    /* end payslip */
});
