<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\NavbarNotificationService;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function taskToasts(Request $request, NavbarNotificationService $notifications)
    {
        $user = $request->user();
        if (! $user || ! $notifications->userCanReceiveTaskToasts($user)) {
            return response()->json([
                'status' => 'success',
                'message' => 'Task notifications retrieved.',
                'data' => [],
            ]);
        }

        $limit = min(15, max(1, (int) $request->query('limit', 10)));

        return response()->json([
            'status' => 'success',
            'message' => 'Task notifications retrieved.',
            'data' => $notifications->getTaskToastsForUser($user, $limit),
        ]);
    }
}
