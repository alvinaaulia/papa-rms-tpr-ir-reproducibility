<?php

namespace App\Http\Controllers\Api\DataMaster;

use App\Exceptions\TemporalReplayException;
use App\Http\Controllers\Controller;
use App\Models\Payroll\PayrollExecutionManifest;
use App\Models\Payroll\PayrollReplayRun;
use App\Models\Salary;
use App\Services\TemporalReplay\ManifestIntegrityValidator;
use App\Services\TemporalReplay\TemporalPayrollReplayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TemporalPayrollReplayController extends Controller
{
    public function __construct(
        private readonly TemporalPayrollReplayService $replayService,
        private readonly ManifestIntegrityValidator $integrity
    ) {
    }

    public function showManifest(Request $request, Salary $salary): JsonResponse
    {
        $manifest = $salary->temporalManifest()->with('output')->firstOrFail();
        $this->authorize('view', $manifest);
        try {
            return response()->json([
                'success' => true,
                'integrity' => 'VERIFIED',
                'data' => $this->integrity->validate($manifest),
            ]);
        } catch (TemporalReplayException $exception) {
            return $this->failure($exception);
        }
    }

    public function replay(Request $request, PayrollExecutionManifest $manifest): JsonResponse
    {
        $this->authorize('replay', $manifest);
        $validator = Validator::make($request->all(), [
            'mode' => 'nullable|in:VERIFICATION_SEMANTIC,VERIFICATION_STRICT,DRY_RUN',
            'reason' => 'nullable|string|max:1000',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validasi gagal', 'errors' => $validator->errors()], 422);
        }

        try {
            $report = $this->replayService->replay(
                $manifest,
                (string) $request->input('mode', TemporalPayrollReplayService::MODE_STRICT),
                $request->user()?->getAuthIdentifier(),
                $request->input('reason')
            );
            return response()->json(['success' => true, 'data' => $report]);
        } catch (TemporalReplayException $exception) {
            return $this->failure($exception);
        }
    }

    public function showRun(Request $request, PayrollReplayRun $run): JsonResponse
    {
        $this->authorize('view', $run->manifest);
        return response()->json(['success' => true, 'data' => $this->replayService->report($run)]);
    }

    private function failure(TemporalReplayException $exception): JsonResponse
    {
        $status = $exception->failureCode === 'REPLAY_SCHEMA_UNSUPPORTED' ? 409 : 422;
        return response()->json(['success' => false] + $exception->toArray(), $status);
    }
}
