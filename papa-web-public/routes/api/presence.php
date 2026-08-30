<?php

namespace App\Http\Controllers\Api;

use Illuminate\Support\Facades\Route;

// Shared routes for Presence Recap
Route::middleware('role:hrd,direktur,director')->group(function () {
    Route::get('presence-recap/employees', [\App\Http\Controllers\Api\PresenceRecapController::class, 'getEmployeeOptions']);
});

Route::middleware('role:karyawan,pm,project manager')->group(function () {
    Route::get('presence-recap/employee', [\App\Http\Controllers\Api\PresenceRecapController::class, 'getRecapEmployee']);
});

// direktur
Route::middleware('role:direktur,director')->group(function () {
    Route::get('presence', [\App\Http\Controllers\Api\PresenceController::class, 'index']);
    Route::get('presence-recap/director', [\App\Http\Controllers\Api\PresenceRecapController::class, 'getRecapDirector']);
});

// hrd
Route::middleware('role:hrd')->group(function () {
    Route::get('presence-hrd', [\App\Http\Controllers\Api\PresenceController::class, 'getPresenceHRD']);
    Route::get('presence-recap/hrd', [\App\Http\Controllers\Api\PresenceRecapController::class, 'getRecapHRD']);
    Route::get('presence/import-template', [\App\Http\Controllers\Api\PresenceController::class, 'downloadImportTemplate']);
    Route::post('presence/import', [\App\Http\Controllers\Api\PresenceController::class, 'importFromExcel']);
});

// pm — data presensi & rekap user yang login
Route::middleware('role:pm')->group(function () {
    Route::get('presence-pm', [\App\Http\Controllers\Api\PresenceController::class, 'getPresencePM']);
});

// karyawan — data presensi & rekap user yang login
Route::middleware('role:karyawan')->group(function () {
    Route::get('presence-karyawan', [\App\Http\Controllers\Api\PresenceController::class, 'getPresenceEmployee']);
});