<?php

use App\Http\Controllers\Api\TaskController;
use Illuminate\Support\Facades\Route;

$c = TaskController::class;

Route::get('tasks/options', [$c, 'options']);

// PM: buat task, assign employee, update status (termasuk validasi review->done)
Route::prefix('pm')->middleware('role:pm,project manager')->group(function () use ($c) {
    Route::get('tasks', [$c, 'index']);
    Route::post('tasks', [$c, 'store']);
    Route::patch('tasks/{idTask}/status', [$c, 'updateStatus']);
    Route::put('tasks/{idTask}/assign', [$c, 'assign']);
    Route::delete('tasks/{idTask}/assign', [$c, 'unassign']);
    Route::put('tasks/{idTask}', [$c, 'update']);
    Route::delete('tasks/{idTask}', [$c, 'destroy']);
    Route::get('projects/{projectId}/employees-for-task', [$c, 'employeesForProject']);
});

// Karyawan: lihat task sendiri, update status (todo/progress/review, bukan done)
Route::prefix('karyawan')->middleware('role:karyawan')->group(function () use ($c) {
    Route::get('tasks', [$c, 'index']);
    Route::patch('tasks/{idTask}/status', [$c, 'updateStatus']);
});

// Direktur & HRD: lihat semua task
Route::prefix('director')->middleware('role:direktur,director')->group(function () use ($c) {
    Route::get('tasks', [$c, 'index']);
    Route::get('projects/{projectId}/employees-for-task', [$c, 'employeesForProject']);
});

Route::prefix('hrd')->middleware('role:hrd')->group(function () use ($c) {
    Route::get('tasks', [$c, 'index']);
    Route::get('projects/{projectId}/employees-for-task', [$c, 'employeesForProject']);
});
