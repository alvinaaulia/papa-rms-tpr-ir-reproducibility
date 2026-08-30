<?php

use App\Http\Controllers\Api\DataMaster\ProjectController;
use Illuminate\Support\Facades\Route;

$c = ProjectController::class;

// Direktur: buat proyek, daftar semua proyek, detail proyek, pilih karyawan jadi PM
Route::prefix('director')->middleware('role:direktur,director')->group(function () use ($c) {
    Route::get('projects', [$c, 'indexAll']);
    Route::post('projects', [$c, 'store']);
    Route::put('projects/{projectId}/project-manager', [$c, 'updateProjectManager']);
    Route::get('projects/{projectId}', [$c, 'showDirector']);
    Route::get('employees-for-pm', [$c, 'getEmployeesForPm']);
});

// HRD: daftar proyek, detail proyek
Route::prefix('hrd')->middleware('role:hrd')->group(function () use ($c) {
    Route::get('projects', [$c, 'indexAll']);
    Route::get('projects/{projectId}', [$c, 'showHrd']);
});

// PM: daftar proyek yang ditugaskan, detail proyek, tugaskan karyawan
Route::prefix('pm')->middleware('role:pm')->group(function () use ($c) {
    Route::get('projects', [$c, 'indexPm']);
    Route::get('projects/{projectId}', [$c, 'showPm']);
    Route::post('projects/{projectId}/members', [$c, 'assignMembers']);
    Route::get('projects/{projectId}/employees-to-assign', [$c, 'getEmployeesToAssign']);
});

// Karyawan: daftar proyek yang ditugaskan, detail proyek
Route::prefix('karyawan')->middleware('role:karyawan')->group(function () use ($c) {
    Route::get('projects', [$c, 'indexKaryawan']);
    Route::get('projects/{projectId}', [$c, 'showKaryawan']);
});
