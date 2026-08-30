<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Overtime;
use App\Support\ProjectAccess;
use App\Support\RoleNormalizer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class OvertimeController extends Controller
{
    private static ?bool $hasStatusPmColumn = null;
    private static ?bool $hasStatusHrdColumn = null;
    private static ?bool $hasStatusDirectorColumn = null;

    private function canActAsProjectManager(mixed $user): bool
    {
        if (! $user) {
            return false;
        }

        if (RoleNormalizer::matches((string) ($user->role ?? ''), ['pm', 'project manager'])) {
            return true;
        }

        return ProjectAccess::isPmAnywhere((string) $user->id);
    }

    /**
     * List overtime history for logged-in employee (karyawan).
     */
    public function employeeIndex(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user || strtolower((string) $user->role) !== 'karyawan') {
            return response()->json(
                [
                    'status' => 'error',
                    'message' => 'Unauthorized',
                ],
                403,
            );
        }

        $overtimes = Overtime::with('user:id,name,role')
            ->where('id_user', $user->id)
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get()
            ->values()
            ->map(fn ($overtime, $index) => $this->formatOvertimeItem($overtime, $index + 1));

        return response()->json(
            [
                'status' => 'success',
                'message' => 'Riwayat lembur berhasil diambil',
                'data' => $overtimes,
            ],
            200,
        );
    }

    /**
     * Submit overtime for logged-in employee (karyawan).
     */
    public function employeeStore(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user || strtolower((string) $user->role) !== 'karyawan') {
            return response()->json(
                [
                    'status' => 'error',
                    'message' => 'Unauthorized',
                ],
                403,
            );
        }

        return $this->storeOvertimeForUser($request, $user->id);
    }

    /**
     * List overtime history for logged-in project manager (pm).
     */
    public function pmIndex(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $this->canActAsProjectManager($user)) {
            return response()->json(
                [
                    'status' => 'error',
                    'message' => 'Unauthorized',
                ],
                403,
            );
        }

        $overtimes = Overtime::with('user:id,name,role')
            ->where('id_user', $user->id)
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get()
            ->values()
            ->map(fn ($overtime, $index) => $this->formatOvertimeItem($overtime, $index + 1));

        return response()->json(
            [
                'status' => 'success',
                'message' => 'Riwayat lembur berhasil diambil',
                'data' => $overtimes,
            ],
            200,
        );
    }

    /**
     * Submit overtime for logged-in project manager (pm).
     */
    public function pmStore(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $this->canActAsProjectManager($user)) {
            return response()->json(
                [
                    'status' => 'error',
                    'message' => 'Unauthorized',
                ],
                403,
            );
        }

        return $this->storeOvertimeForUser($request, $user->id);
    }

    public function pmApprovalList(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => 'Persetujuan lembur oleh Project Manager tidak digunakan.',
        ], 403);
    }

    public function pmApprove(Request $request, string $id): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => 'Persetujuan lembur oleh Project Manager tidak digunakan.',
        ], 403);
    }

    public function pmReject(Request $request, string $id): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => 'Persetujuan lembur oleh Project Manager tidak digunakan.',
        ], 403);
    }

    public function hrdApprovalList(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = strtolower((string) ($user->role ?? ''));

        if (! $user || $role !== 'hrd') {
            return response()->json(
                [
                    'status' => 'error',
                    'message' => 'Unauthorized',
                ],
                403,
            );
        }

        $query = Overtime::with('user:id,name,email,role')
            ->whereHas('user', fn ($q) => $q->whereIn('role', ['karyawan', 'pm', 'project manager']));

        $requestedStatus = strtolower(trim((string) $request->query('status_hrd', 'pending')));
        $statusToQuery = in_array($requestedStatus, ['pending', 'approved', 'rejected'], true)
            ? $requestedStatus
            : null;

        if ($statusToQuery !== null) {
            if ($statusToQuery === 'pending') {
                if ($this->hasStatusHrdColumn()) {
                    $query->where('status_hrd', 'pending');
                } else {
                    $query->where('status', 'pending');
                }
            } elseif ($statusToQuery === 'rejected') {
                if ($this->hasStatusHrdColumn()) {
                    $query->where('status_hrd', 'rejected');
                } else {
                    $query->where('status', 'rejected');
                }
            } elseif ($this->hasStatusHrdColumn()) {
                $query->where('status_hrd', $statusToQuery);
            } else {
                $query->where('status', $statusToQuery);
            }
        }

        $overtimes = $query->orderBy('created_at', 'desc')->get()
            ->values()
            ->map(fn ($item, $index) => $this->formatOvertimeItemForApproval($item, $index + 1, 'hrd'));

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar pengajuan lembur untuk approval HRD berhasil diambil',
            'data' => $overtimes,
        ]);
    }

    public function directorApprovalList(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = strtolower((string) ($user->role ?? ''));

        if (! $user || ! in_array($role, ['direktur', 'director'], true)) {
            return response()->json(
                [
                    'status' => 'error',
                    'message' => 'Unauthorized',
                ],
                403,
            );
        }

        $query = Overtime::with('user:id,name,email,role')
            ->whereHas('user', fn ($q) => $q->whereIn('role', ['karyawan', 'pm', 'project manager']));

        if ($this->hasStatusHrdColumn()) {
            $query->where('status_hrd', 'approved');
        }

        $requestedStatus = strtolower(trim((string) $request->query('status_director', 'pending')));
        $statusToQuery = in_array($requestedStatus, ['pending', 'approved', 'rejected'], true)
            ? $requestedStatus
            : null;

        if ($statusToQuery !== null) {
            if ($this->hasStatusDirectorColumn()) {
                $query->where('status_director', $statusToQuery);
            } else {
                $query->where('status', $statusToQuery);
            }
        }

        $overtimes = $query->orderBy('created_at', 'desc')->get()
            ->values()
            ->map(fn ($item, $index) => $this->formatOvertimeItemForApproval($item, $index + 1, 'director'));

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar pengajuan lembur untuk approval direktur berhasil diambil',
            'data' => $overtimes,
        ]);
    }

    public function hrdApprove(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $role = strtolower((string) ($user->role ?? ''));

        if (! $user || $role !== 'hrd') {
            return response()->json(
                [
                    'status' => 'error',
                    'message' => 'Unauthorized',
                ],
                403,
            );
        }

        $overtime = $this->findPendingOvertime($id, 'hrd');

        if (! $overtime) {
            return response()->json(
                [
                    'status' => 'error',
                    'message' => 'Pengajuan lembur tidak ditemukan atau sudah diproses',
                ],
                422,
            );
        }

        if (! $this->isEmployeeOvertime($overtime)) {
            return response()->json(
                [
                    'status' => 'error',
                    'message' => 'HRD hanya dapat memproses pengajuan lembur karyawan/PM',
                ],
                403,
            );
        }

        $payload = ['status' => $this->hasStatusDirectorColumn() ? 'pending' : 'approved'];
        if ($this->hasStatusPmColumn()) {
            $payload['status_pm'] = 'approved';
        }
        if ($this->hasStatusHrdColumn()) {
            $payload['status_hrd'] = 'approved';
        }
        if ($this->hasStatusDirectorColumn()) {
            $payload['status_director'] = 'pending';
        }
        $overtime->update($payload);
        $updated = $overtime->fresh('user');

        return response()->json([
            'status' => 'success',
            'message' => 'Lembur berhasil disetujui HRD',
            'data' => $this->formatOvertimeItemForApproval($updated, 1, 'hrd'),
        ]);
    }

    public function hrdReject(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $role = strtolower((string) ($user->role ?? ''));

        if (! $user || $role !== 'hrd') {
            return response()->json(
                [
                    'status' => 'error',
                    'message' => 'Unauthorized',
                ],
                403,
            );
        }

        $overtime = $this->findPendingOvertime($id, 'hrd');

        if (! $overtime) {
            return response()->json(
                [
                    'status' => 'error',
                    'message' => 'Pengajuan lembur tidak ditemukan atau sudah diproses',
                ],
                422,
            );
        }

        if (! $this->isEmployeeOvertime($overtime)) {
            return response()->json(
                [
                    'status' => 'error',
                    'message' => 'HRD hanya dapat memproses pengajuan lembur karyawan/PM',
                ],
                403,
            );
        }

        $payload = ['status' => 'rejected'];
        if ($this->hasStatusPmColumn()) {
            $payload['status_pm'] = 'approved';
        }
        if ($this->hasStatusHrdColumn()) {
            $payload['status_hrd'] = 'rejected';
        }
        if ($this->hasStatusDirectorColumn()) {
            $payload['status_director'] = 'rejected';
        }
        $overtime->update($payload);
        $updated = $overtime->fresh('user');

        return response()->json([
            'status' => 'success',
            'message' => 'Lembur berhasil ditolak HRD',
            'data' => $this->formatOvertimeItemForApproval($updated, 1, 'hrd'),
        ]);
    }

    public function directorApprove(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $role = strtolower((string) ($user->role ?? ''));

        if (! $user || ! in_array($role, ['direktur', 'director'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized',
            ], 403);
        }

        $overtime = $this->findPendingOvertime($id, 'director');
        if (! $overtime) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengajuan lembur tidak ditemukan, belum disetujui HRD, atau sudah diproses.',
            ], 422);
        }

        $payload = ['status' => 'approved'];
        if ($this->hasStatusDirectorColumn()) {
            $payload['status_director'] = 'approved';
        }
        $overtime->update($payload);
        $updated = $overtime->fresh('user');

        return response()->json([
            'status' => 'success',
            'message' => 'Lembur berhasil disetujui direktur',
            'data' => $this->formatOvertimeItemForApproval($updated, 1, 'director'),
        ]);
    }

    public function directorReject(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $role = strtolower((string) ($user->role ?? ''));

        if (! $user || ! in_array($role, ['direktur', 'director'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized',
            ], 403);
        }

        $overtime = $this->findPendingOvertime($id, 'director');
        if (! $overtime) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengajuan lembur tidak ditemukan, belum disetujui HRD, atau sudah diproses.',
            ], 422);
        }

        $payload = ['status' => 'rejected'];
        if ($this->hasStatusDirectorColumn()) {
            $payload['status_director'] = 'rejected';
        }
        $overtime->update($payload);
        $updated = $overtime->fresh('user');

        return response()->json([
            'status' => 'success',
            'message' => 'Lembur berhasil ditolak direktur',
            'data' => $this->formatOvertimeItemForApproval($updated, 1, 'director'),
        ]);
    }

    /**
     * Detail satu pengajuan lembur.
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthenticated',
            ], 401);
        }

        $overtime = Overtime::with('user:id,name,email,role')
            ->where('id_overtime', $id)
            ->first();

        if (! $overtime) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengajuan lembur tidak ditemukan',
            ], 404);
        }

        $role = strtolower((string) ($user->role ?? ''));
        $canSee = false;
        if ($role === 'karyawan') {
            $canSee = (string) $overtime->id_user === (string) $user->id;
        } elseif (in_array($role, ['pm', 'project manager'], true)) {
            $canSee = (string) $overtime->id_user === (string) $user->id || $this->isEmployeeOvertime($overtime);
        } elseif (in_array($role, ['hrd', 'direktur', 'director'], true)) {
            $canSee = true;
        }

        if (! $canSee) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized',
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Detail lembur berhasil diambil',
            'data' => $this->formatOvertimeItem($overtime, 1),
        ]);
    }

    /**
     * Shared logic for creating overtime for a specific user.
     */
    protected function storeOvertimeForUser(Request $request, string $userId): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'start_overtime' => 'required|date_format:H:i',
            'end_overtime' => 'required|date_format:H:i|after:start_overtime',
            'description' => 'required|string|max:1000',
            'proof' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json(
                [
                    'status' => 'error',
                    'message' => 'Validasi gagal',
                    'errors' => $validator->errors(),
                ],
                422,
            );
        }

        $proofPath = null;
        if ($request->hasFile('proof')) {
            $proofPath = $request->file('proof')->store('overtime_proofs', 'public');
        }

        $start = Carbon::createFromFormat('H:i', $request->input('start_overtime'));
        $end = Carbon::createFromFormat('H:i', $request->input('end_overtime'));
        $totalMinutes = $start->diffInMinutes($end);

        $createPayload = [
            'id_user' => $userId,
            'date' => $request->input('date'),
            'start_overtime' => $start->format('H:i'),
            'end_overtime' => $end->format('H:i'),
            'total_overtime' => $totalMinutes,
            'description' => $request->input('description'),
            'proof' => $proofPath,
            'status' => 'pending',
        ];

        if ($this->hasStatusPmColumn()) {
            $createPayload['status_pm'] = 'approved';
        }
        if ($this->hasStatusHrdColumn()) {
            $createPayload['status_hrd'] = 'pending';
        }
        if ($this->hasStatusDirectorColumn()) {
            $createPayload['status_director'] = 'pending';
        }

        $overtime = Overtime::create($createPayload)->load('user');

        return response()->json(
            [
                'status' => 'success',
                'message' => 'Pengajuan lembur berhasil dikirim',
                'data' => $this->formatOvertimeItem($overtime, 1),
            ],
            201,
        );
    }

    private function formatOvertimeItem(Overtime $overtime, int $index): array
    {
        $status = $this->resolveOvertimeStatus($overtime);
        $statusPm = $this->resolveApprovalStatus($overtime, 'pm');
        $statusHrd = $this->resolveApprovalStatus($overtime, 'hrd');
        $statusDirector = $this->resolveApprovalStatus($overtime, 'director');
        $currentStage = $this->resolveCurrentApprovalStage($overtime);

        return [
            'no' => $index,
            'id' => $overtime->id_overtime,
            'employee_name' => $overtime->user->name ?? '-',
            'employee_role' => strtolower((string) ($overtime->user->role ?? '')),
            'date' => $overtime->date ? Carbon::parse($overtime->date)->format('Y-m-d') : null,
            'start_overtime' => $this->formatTimeValue($overtime->start_overtime),
            'end_overtime' => $this->formatTimeValue($overtime->end_overtime),
            'total_overtime' => (int) $overtime->total_overtime,
            'description' => $overtime->description,
            'status' => $status,
            'status_pm' => $statusPm,
            'status_hrd' => $statusHrd,
            'status_director' => $statusDirector,
            'display_status' => $status,
            'final_status' => $status,
            'current_approval_stage' => $currentStage,
            'next_approver' => match ($currentStage) {
                'hrd' => 'HRD',
                'director' => 'Direktur',
                default => null,
            },
            'proof_url' => $overtime->proof ? Storage::url($overtime->proof) : null,
            'created_at' => $overtime->created_at?->toIso8601String(),
        ];
    }

    private function formatOvertimeItemForApproval(Overtime $overtime, int $index, string $stage = 'pm'): array
    {
        $item = $this->formatOvertimeItem($overtime, $index);
        $item['approver_status'] = $this->resolveApprovalStatus($overtime, $stage);
        $item['approval_stage'] = $stage;
        $item['can_take_action'] = $this->canTakeAction($overtime, $stage);

        return $item;
    }

    private function canTakeAction(Overtime $overtime, string $stage): bool
    {
        if (! $this->isEmployeeOvertime($overtime)) {
            return false;
        }

        return $this->resolveCurrentApprovalStage($overtime) === $stage;
    }

    private function resolveCurrentApprovalStage(Overtime $overtime): string
    {
        $hrdStatus = $this->resolveApprovalStatus($overtime, 'hrd');
        $directorStatus = $this->resolveApprovalStatus($overtime, 'director');

        if (in_array('rejected', [$hrdStatus, $directorStatus], true)) {
            return 'rejected';
        }

        if ($hrdStatus === 'pending') {
            return 'hrd';
        }

        if ($directorStatus === 'pending') {
            return 'director';
        }

        return 'completed';
    }

    private function resolveOvertimeStatus(Overtime $overtime): string
    {
        $hrdStatus = $this->resolveApprovalStatus($overtime, 'hrd');
        $directorStatus = $this->resolveApprovalStatus($overtime, 'director');

        if (in_array('rejected', [$hrdStatus, $directorStatus], true)) {
            return 'rejected';
        }

        if (in_array('pending', [$hrdStatus, $directorStatus], true)) {
            return 'pending';
        }

        return 'approved';
    }

    private function resolveApprovalStatus(Overtime $overtime, string $stage): string
    {
        if ($stage === 'director') {
            $rawStatus = $this->hasStatusDirectorColumn()
                ? ($overtime->status_director ?? 'pending')
                : ($overtime->status ?? 'pending');

            return $this->normalizeStatus($rawStatus);
        }

        if ($stage === 'hrd') {
            $rawStatus = $this->hasStatusHrdColumn()
                ? ($overtime->status_hrd ?? $overtime->status_pm ?? $overtime->status ?? 'pending')
                : ($overtime->status_pm ?? $overtime->status ?? 'pending');

            return $this->normalizeStatus($rawStatus);
        }

        $rawStatus = $this->hasStatusPmColumn()
            ? ($overtime->status_pm ?? $overtime->status ?? 'pending')
            : ($overtime->status ?? 'pending');

        $normalizedStatus = $this->normalizeStatus($rawStatus);

        return $normalizedStatus === 'rejected' ? 'rejected' : 'approved';
    }

    private function normalizeStatus(?string $status): string
    {
        $normalized = strtolower((string) $status);
        if (! in_array($normalized, ['pending', 'approved', 'rejected'], true)) {
            return 'pending';
        }

        return $normalized;
    }

    private function formatTimeValue(mixed $value): ?string
    {
        if ($value instanceof Carbon) {
            return $value->format('H:i');
        }

        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->format('H:i');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function isEmployeeOvertime(Overtime $overtime): bool
    {
        return in_array(
            strtolower((string) ($overtime->user->role ?? '')),
            ['karyawan', 'pm', 'project manager'],
            true,
        );
    }

    private function findPendingOvertime(string $id, string $stage = 'pm'): ?Overtime
    {
        $query = Overtime::with('user:id,name,email,role')
            ->where('id_overtime', $id);

        if ($stage === 'hrd') {
            if ($this->hasStatusHrdColumn()) {
                $query->where('status_hrd', 'pending');
            } else {
                $query->where('status', 'pending');
            }

            return $query->first();
        }

        if ($stage === 'director') {
            if ($this->hasStatusHrdColumn()) {
                $query->where('status_hrd', 'approved');
            }
            if ($this->hasStatusDirectorColumn()) {
                $query->where('status_director', 'pending');
            } else {
                $query->where('status', 'pending');
            }

            return $query->first();
        }

        if ($this->hasStatusPmColumn()) {
            $query->where('status_pm', 'pending');
        } else {
            $query->where('status', 'pending');
        }

        return $query->first();
    }

    private function hasStatusPmColumn(): bool
    {
        if (self::$hasStatusPmColumn !== null) {
            return self::$hasStatusPmColumn;
        }

        $table = (new Overtime())->getTable();
        if (! Schema::hasTable($table)) {
            self::$hasStatusPmColumn = false;
            return false;
        }

        self::$hasStatusPmColumn = Schema::hasColumn($table, 'status_pm');
        return self::$hasStatusPmColumn;
    }

    private function hasStatusHrdColumn(): bool
    {
        if (self::$hasStatusHrdColumn !== null) {
            return self::$hasStatusHrdColumn;
        }

        $table = (new Overtime())->getTable();
        if (! Schema::hasTable($table)) {
            self::$hasStatusHrdColumn = false;
            return false;
        }

        self::$hasStatusHrdColumn = Schema::hasColumn($table, 'status_hrd');
        return self::$hasStatusHrdColumn;
    }

    private function hasStatusDirectorColumn(): bool
    {
        if (self::$hasStatusDirectorColumn !== null) {
            return self::$hasStatusDirectorColumn;
        }

        $table = (new Overtime())->getTable();
        if (! Schema::hasTable($table)) {
            self::$hasStatusDirectorColumn = false;
            return false;
        }

        self::$hasStatusDirectorColumn = Schema::hasColumn($table, 'status_director');
        return self::$hasStatusDirectorColumn;
    }

    /**
     * Format overtime start/end time to "H:i" (e.g. 18:00).
     */
    protected function formatOvertimeTime($value): string
    {
        if ($value === null) {
            return '-';
        }
        try {
            return Carbon::parse($value)->format('H:i');
        } catch (\Throwable $e) {
            return is_string($value) ? $value : '-';
        }
    }
}
