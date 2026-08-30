<?php

use App\Http\Controllers\Api\PerformanceSummaryController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Performance summary (ringkasan kinerja)
|--------------------------------------------------------------------------
*/

Route::prefix('director')->middleware('role:direktur,director')->group(function () {
    Route::get('performance-summary', [PerformanceSummaryController::class, 'index']);
    Route::get('performance-summary/employee-options', [PerformanceSummaryController::class, 'employeeOptions']);
    Route::get('performance-summary/print', [PerformanceSummaryController::class, 'printDirector']);
});

Route::prefix('hrd')->middleware('role:hrd')->group(function () {
    Route::get('performance-summary', [PerformanceSummaryController::class, 'index']);
    Route::get('performance-summary/employee-options', [PerformanceSummaryController::class, 'employeeOptions']);
    Route::get('performance-summary/print', [PerformanceSummaryController::class, 'printDirector']);
});

Route::prefix('karyawan')->middleware('role:karyawan')->group(function () {
    Route::get('performance-summary', [PerformanceSummaryController::class, 'indexSelf']);
});
