<?php

use App\Http\Controllers\Api\DailyActivityController;
use App\Http\Controllers\Api\DailyActivityProjectController;
use App\Http\Controllers\Api\DataMaster\ContractController;
use App\Http\Controllers\Api\DataMaster\UserController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DataMaster\MasterPositionController;
use App\Http\Controllers\Api\DataMaster\SalaryController;
use App\Http\Controllers\Api\DataMaster\TemporalPayrollReplayController;
use App\Http\Controllers\Api\DataMaster\MasterSalaryController;
use App\Http\Controllers\Api\DataMaster\PositionController;
use App\Http\Controllers\Api\DataMaster\MasterLeaveTypeController;
use App\Http\Controllers\Api\DataMaster\MasterDocumentController;
use App\Http\Controllers\Api\DataMaster\SalaryGradeController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('web');

Route::middleware('auth:sanctum')->group(function () {
    Route::middleware('role:karyawan,pm,project manager,hrd,direktur,director')->group(function () {
        Route::get('/user', function (Request $request) {
            return $request->user();
        });

        Route::get('/auth/me', [AuthController::class, 'me']);
    });
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    require __DIR__ . '/api/overtime.php';

    require __DIR__ . '/api/leave.php';

    Route::middleware('role:direktur,director')->group(function () {
        Route::get('daily-activities-director', [\App\Http\Controllers\Api\DataMaster\ProjectController::class, 'dailyActivitiesDirector']);
        Route::get('contracts/approval-list', [ContractController::class, 'approvalList']);
        Route::get('director/contracts', [ContractController::class, 'index']);
        Route::post('/employee/contracts/{contractId}/approve-director', [ContractController::class, 'approvalContractDirector']);
        Route::post('/pm/contracts/{contractId}/approve-director', [ContractController::class, 'approvalContractDirector']);

        //direktur daily activity PDF
        Route::get('/generate-pdf', [DailyActivityProjectController::class, 'generatePDF']);
        Route::get('/report/data', [DailyActivityProjectController::class, 'getReportData']);
    });

    Route::middleware('role:hrd')->group(function () {
        // HRD daily activities
        Route::get('list-projects-hrd', [\App\Http\Controllers\Api\DataMaster\ProjectController::class, 'getDailyActivities']);
        Route::get('detail-projects-hrd/{projectId}', [\App\Http\Controllers\Api\DataMaster\ProjectController::class, 'DetailDailyActivities']);

        Route::get('contracts', [ContractController::class, 'index']);
        Route::post('contracts', [ContractController::class, 'store']);
    });

    // HRD & Direktur: lihat riwayat kegiatan harian per PM
    Route::prefix('supervisor')->middleware('role:hrd,direktur,director')->group(function () {
        Route::get('/pm-users', [DailyActivityController::class, 'supervisorPmUsers']);
        Route::get('/pm-daily-activities/history', [DailyActivityController::class, 'supervisorPmHistory']);
        Route::get('/pm-daily-activities/by-date', [DailyActivityController::class, 'supervisorPmByDate']);
    });

    // employee/hrd/direktur
    Route::middleware('role:karyawan,hrd,direktur,director')->get('contracts/{contractId}', [ContractController::class, 'show']);

    // contract employee
    Route::prefix('employee')->middleware('role:karyawan')->group(function () {
        Route::get('/contracts', [ContractController::class, 'employeeContractList']);
        Route::get('/contracts/{contractId}', [ContractController::class, 'employeeContractDetail']);
        Route::post('/contracts/{contractId}/approve-employee', [ContractController::class, 'approvalContract']);

        //employee daily activities
        Route::get('/daily-activities', [\App\Http\Controllers\Api\DailyActivityController::class, 'EmployeeListDaily']);
        Route::get('/daily-activities/{id}', [\App\Http\Controllers\Api\DailyActivityController::class, 'EmployeeDailyDetail']);
    });

    // contract pm + pm daily activity
    Route::prefix('pm')->middleware('role:pm,project manager')->group(function () {
        Route::get('/contracts', [ContractController::class, 'ContractListPM']);
        Route::post('/contracts/{contractId}/approve-pm', [ContractController::class, 'approvalContractPM']);
        Route::get('/contracts/{contractId}', [ContractController::class, 'ContractDetailPM']);

        Route::get('/daily-activities/history', [\App\Http\Controllers\Api\DailyActivityController::class, 'pmHistory']);
        Route::get('/daily-activities/by-date', [\App\Http\Controllers\Api\DailyActivityController::class, 'pmByDate']);
        Route::get('/daily-activities', [\App\Http\Controllers\Api\DailyActivityController::class, 'index']);
        Route::post('/daily-activities', [\App\Http\Controllers\Api\DailyActivityController::class, 'store']);
        Route::get('/daily-activities/{id}', [\App\Http\Controllers\Api\DailyActivityController::class, 'show']);
    });

    // hrd
    Route::prefix('hrd')->middleware('role:hrd')->group(function () {
        Route::get('/contracts', [ContractController::class, 'index']);
        Route::get('/contracts/filter', [ContractController::class, 'filterByStatus']);
        Route::get('/contracts/{contractId}', [ContractController::class, 'show']);
        Route::post('/contracts', [ContractController::class, 'store']);
        Route::put('/contracts/{contractId}', [ContractController::class, 'update']);
        Route::delete('/contracts/{contractId}', [ContractController::class, 'destroy']);
    });

    // PM
    Route::middleware('role:pm,project manager')->group(function () {
        Route::get('daily-activities-pm', [\App\Http\Controllers\Api\DailyActivityController::class, 'index']);
        Route::post('daily-activities-pm', [\App\Http\Controllers\Api\DailyActivityController::class, 'store']);
        Route::get('daily-activities-pm/{id}', [\App\Http\Controllers\Api\DailyActivityController::class, 'show']);

        Route::get('tasks', [\App\Http\Controllers\Api\TaskController::class, 'index']);
        Route::post('tasks', [\App\Http\Controllers\Api\TaskController::class, 'store']);
    });
    
    // mengambil route api presence di folder api
    require __DIR__ . '/api/presence.php';

    // mengambil route api project di folder api
    require __DIR__ . '/api/project.php';

    // mengambil route api activity-type di folder api
    require __DIR__ . '/api/data-master/activity-type.php';

    // mengambil route api user di folder api/DataMaster
    require __DIR__ . '/api/data-master/user.php';

    /* api rules*/
    require __DIR__ . '/rms/rules.php';

    require __DIR__ . '/api/task.php';

    require __DIR__ . '/api/performance-summary.php';

    require __DIR__ . '/api/notification.php';
});

Route::middleware(['auth:sanctum', 'role:hrd,direktur,director'])->group(function () {
    Route::get('employees', [UserController::class, 'index']);
    Route::post('employees/add-employees', [UserController::class, 'store']);
    Route::get('employees/show-employees/{UserId}', [UserController::class, 'show']);
});

Route::middleware(['auth:sanctum', 'role:direktur,director'])->group(function () {
    Route::get('activity-types', [\App\Http\Controllers\Api\DataMaster\ActivityTypeContoller::class, 'index']);
    Route::post('activity-types', [\App\Http\Controllers\Api\DataMaster\ActivityTypeContoller::class, 'store']);
    Route::post('activity-types/{activityTypesId}', [\App\Http\Controllers\Api\DataMaster\ActivityTypeContoller::class, 'update']);
    Route::delete('activity-types/{activityTypesId}', [\App\Http\Controllers\Api\DataMaster\ActivityTypeContoller::class, 'destroy']);
});

// api.php
Route::middleware(['auth:sanctum', 'role:karyawan,pm,project manager,hrd,direktur,director'])->prefix('salary')->group(function () {
    Route::get('/', [SalaryController::class, 'index']);
    Route::get('/pending', [SalaryController::class, 'getPendingPayments']);
    Route::get('/user/{id}', [SalaryController::class, 'getByUser']);
    Route::get('/history', [SalaryController::class, 'getSalaryHistory']);
    Route::get('/detail/{id}', [SalaryController::class, 'getSalaryDetail']);

    Route::middleware('role:hrd')->group(function () {
        Route::post('/', [SalaryController::class, 'store']);
        Route::post('/{id}/update-proof', [SalaryController::class, 'updateTransferProof']);
        Route::delete('/{id}', [SalaryController::class, 'destroy']);
    });
});

Route::middleware(['auth:sanctum', 'role:hrd,direktur,director'])->prefix('temporal-payroll')->group(function () {
    Route::get('/salary/{salary}/manifest', [TemporalPayrollReplayController::class, 'showManifest']);
    Route::post('/manifests/{manifest}/replay', [TemporalPayrollReplayController::class, 'replay']);
    Route::get('/runs/{run}', [TemporalPayrollReplayController::class, 'showRun']);
});

Route::middleware(['auth:sanctum', 'role:hrd,direktur,director'])->prefix('master-salary')->group(function () {
    Route::get('/', [MasterSalaryController::class, 'index']);
    Route::get('/user/{id}', [MasterSalaryController::class, 'getByUser']);
    Route::get('/users', [MasterSalaryController::class, 'getAllUsers']);
    Route::get('/{id}', [MasterSalaryController::class, 'show']);

    Route::middleware('role:direktur,director')->group(function () {
        Route::post('/', [MasterSalaryController::class, 'store']);
        Route::post('/{id_master_salary}', [MasterSalaryController::class, 'update']);
        Route::delete('/{id}', [MasterSalaryController::class, 'destroy']);
    });
});

Route::middleware(['auth:sanctum', 'role:hrd,direktur,director'])->prefix('salary-grades')->group(function () {
    Route::get('/', [SalaryGradeController::class, 'index']);
    Route::post('/resolve', [SalaryGradeController::class, 'resolve']);

    Route::middleware('role:direktur,director')->group(function () {
        Route::post('/', [SalaryGradeController::class, 'store']);
        Route::post('/{id_salary_grade}/deactivate', [SalaryGradeController::class, 'deactivate']);
        Route::post('/{id_salary_grade}', [SalaryGradeController::class, 'update']);
        Route::delete('/{id_salary_grade}', [SalaryGradeController::class, 'destroy']);
    });
});

Route::middleware(['auth:sanctum', 'role:hrd,direktur,director'])->prefix('master-positions')->group(function () {
    Route::get('/', [MasterPositionController::class, 'index']);
    Route::post('/', [MasterPositionController::class, 'store']);
    Route::get('/{id}', [MasterPositionController::class, 'show']);
    Route::post('/{id}', [MasterPositionController::class, 'update']);
    Route::delete('/{id}', [MasterPositionController::class, 'destroy']);
});

Route::middleware(['auth:sanctum', 'role:hrd,direktur,director'])->prefix('positions')->group(function () {
    Route::get('/', [PositionController::class, 'index']);
    Route::post('/', [PositionController::class, 'store']);
    Route::get('/{id}', [PositionController::class, 'show']);
    Route::put('/{id}', [PositionController::class, 'update']);
    Route::delete('/{id}', [PositionController::class, 'destroy']);
});

Route::middleware(['auth:sanctum', 'role:karyawan,pm,project manager,hrd,direktur,director'])->prefix('leave-type')->group(function(){
    Route::get('/', [MasterLeaveTypeController::class, 'index']);
});

Route::middleware(['auth:sanctum', 'role:hrd,direktur,director'])->prefix('master-document')->group(function(){
    Route::get('/', [MasterDocumentController::class, 'index']);
    Route::post('/', [MasterDocumentController::class, 'store']);
    Route::post('/{id}', [MasterDocumentController::class, 'update']);
    Route::delete('/{id}', [MasterDocumentController::class, 'destroy']);
});
