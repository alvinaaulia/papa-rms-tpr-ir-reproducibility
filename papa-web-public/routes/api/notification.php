<?php

use App\Http\Controllers\Api\NotificationController;
use Illuminate\Support\Facades\Route;

Route::get('/notifications/task-toasts', [NotificationController::class, 'taskToasts']);
