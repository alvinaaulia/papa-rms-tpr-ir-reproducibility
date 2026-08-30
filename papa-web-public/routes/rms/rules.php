<?php

// use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Rules\RuleController;
use App\Http\Controllers\Rules\SalaryComponentController;
use App\Http\Controllers\Rules\TaxController;
use App\Http\Controllers\Rules\RateSettingController;
use App\Models\Rules\RuleAuditLog;

Route::middleware(['auth:sanctum', 'role:karyawan,pm,project manager,hrd,direktur,director'])->get('/me', function (\Illuminate\Http\Request $request) {
    return $request->user();
});

Route::prefix('hrd')->middleware(['auth:sanctum', 'role:hrd'])->group(function () {
    Route::post('/rules', [RuleController::class, 'store']);
    Route::get('/rules', [RuleController::class, 'index'])->name('index');
    Route::get('/rules/create', [RuleController::class, 'create']);
    Route::put('/rules/versions/{ruleVersion}', [RuleController::class, 'updateVersion']);
    Route::post('/rules/simulate', [RuleController::class, 'simulateDraft']);
    Route::post('/rules/{rule}/activate/{version}', [RuleController::class, 'activate']);
    Route::post('/payroll/run', [RuleController::class, 'execute']);

    Route::get('/components', [SalaryComponentController::class, 'index']);
    Route::post('/components', [SalaryComponentController::class, 'store']);
    Route::get('/components/{component}', [SalaryComponentController::class, 'show']);
    Route::put('/components/{component}', [SalaryComponentController::class, 'update']);
    Route::post('/components/{component}/activate', [SalaryComponentController::class, 'activate']);
    Route::post('/components/{component}/disable', [SalaryComponentController::class, 'disable']);

    Route::get('/taxes', [TaxController::class, 'index']);
    Route::post('/taxes', [TaxController::class, 'store']);
    Route::get('/taxes/{tax}', [TaxController::class, 'show']);
    Route::put('/taxes/{tax}', [TaxController::class, 'update']);
    Route::post('/taxes/{tax}/activate', [TaxController::class, 'activate']);
    Route::post('/taxes/{tax}/disable', [TaxController::class, 'disable']);

    Route::get('/rate-settings', [RateSettingController::class, 'index']);
    Route::post('/rate-settings', [RateSettingController::class, 'store']);
    Route::get('/rate-settings/{rateSetting}', [RateSettingController::class, 'show']);
    Route::put('/rate-settings/{rateSetting}', [RateSettingController::class, 'update']);

    Route::post('/rules/versions/{ruleVersion}/submit', [RuleController::class, 'submitVersion']);

    Route::get('/audit-logs', function () {
        return RuleAuditLog::orderByDesc('audit_log_id')->limit(200)->get();
    });
});

Route::prefix('director')->middleware(['auth:sanctum', 'role:direktur,director'])->group(function () {
    Route::post('/rules/versions/{ruleVersion}/approve', [RuleController::class, 'approveVersion']);
    Route::post('/rules/versions/{ruleVersion}/reject', [RuleController::class, 'rejectVersion']);
});
