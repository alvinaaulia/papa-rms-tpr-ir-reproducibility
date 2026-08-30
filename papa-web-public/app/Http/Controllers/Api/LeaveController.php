<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Leave;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class LeaveController extends Controller
{
    /**
     * Karyawan: riwayat cuti user yang login.
     */
    public function employeeIndex(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated'], 401);
        }
        if (! $user->hasRole('karyawan')) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $leaves = Leave::with('user:id,name')
            ->where('id_user', $user->id)
            ->orderBy('start_of_leave', 'desc')
            ->get()
            ->map(fn ($leave, $i) => $this->formatLeaveItem($leave, $i + 1));

        return response()->json([
            'status' => 'success',
            'message' => 'Riwayat cuti berhasil diambil',
            'data' => $leaves,
        ], 200);
    }

    /**
     * Karyawan: ajukan cuti.
     */
    public function employeeStore(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->hasRole('karyawan')) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }
        // Approval cuti dimulai dari HRD. Tahap PM ditandai selesai otomatis.
        return $this->storeLeave($request, $user->id, true, false);
    }

    /**
     * PM: riwayat cuti user yang login.
     */
    public function pmIndex(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated'], 401);
        }
        $role = strtolower((string) $user->role);
        if (! in_array($role, ['pm', 'project manager'], true)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $leaves = Leave::with('user:id,name')
            ->where('id_user', $user->id)
            ->orderBy('start_of_leave', 'desc')
            ->get()
            ->map(fn ($leave, $i) => $this->formatLeaveItem($leave, $i + 1));

        return response()->json([
            'status' => 'success',
            'message' => 'Riwayat cuti berhasil diambil',
            'data' => $leaves,
        ], 200);
    }

    /**
     * PM: ajukan cuti.
     */
    public function pmStore(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = $user ? strtolower((string) $user->role) : '';
        if (! $this->isPmRole($role)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        // Pengajuan cuti PM tidak perlu approval PM lagi, langsung lanjut ke HRD.
        return $this->storeLeave($request, $user->id, true, false);
    }

    /**
     * HRD: riwayat cuti user yang login.
     */
    public function hrdIndex(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || strtolower((string) $user->role) !== 'hrd') {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $leaves = Leave::with('user:id,name')
            ->where('id_user', $user->id)
            ->orderBy('start_of_leave', 'desc')
            ->get()
            ->map(fn ($leave, $i) => $this->formatLeaveItem($leave, $i + 1));

        return response()->json([
            'status' => 'success',
            'message' => 'Riwayat cuti berhasil diambil',
            'data' => $leaves,
        ], 200);
    }

    /**
     * HRD: ajukan cuti.
     */
    public function hrdStore(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || strtolower((string) $user->role) !== 'hrd') {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        // Pengajuan cuti HRD tidak perlu approval PM dan HRD, langsung lanjut ke Direktur.
        return $this->storeLeave($request, $user->id, true, true);
    }

    /**
     * PM: list pengajuan cuti karyawan (untuk disetujui/ditolak).
     */
    public function pmApprovalList(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => 'Persetujuan cuti oleh Project Manager sudah dinonaktifkan.',
        ], 403);
    }

    /**
     * PM: riwayat pengajuan cuti yang sudah diproses.
     */
    public function pmApprovalHistory(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => 'Persetujuan cuti oleh Project Manager sudah dinonaktifkan.',
        ], 403);
    }

    /**
     * PM: setujui pengajuan cuti karyawan.
     */
    public function pmApprove(Request $request, int $id): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => 'Persetujuan cuti oleh Project Manager sudah dinonaktifkan.',
        ], 403);
    }

    /**
     * PM: tolak pengajuan cuti karyawan.
     */
    public function pmReject(Request $request, int $id): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => 'Persetujuan cuti oleh Project Manager sudah dinonaktifkan.',
        ], 403);
    }

    /**
     * HRD: list semua pengajuan cuti (untuk disetujui/ditolak).
     */
    public function hrdList(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || strtolower((string) $user->role) !== 'hrd') {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $query = Leave::with('user:id,name,email')
            ->whereHas('user', fn ($q) => $q->whereIn('role', ['karyawan', 'pm', 'project manager']))
            ->whereIn('status_pm', ['pending', 'approved']);

        if ($request->filled('status_hrd')) {
            $query->where('status_hrd', $request->status_hrd);
        } else {
            // Default: antrian yang memang menunggu approval HRD.
            $query->where('status_hrd', 'pending');
        }

        $leaves = $query->orderBy('created_at', 'desc')->get()
            ->map(fn ($leave, $i) => $this->formatLeaveItemForApproval($leave, $i + 1, 'hrd'));

        return response()->json([
            'status' => 'success',
            'message' => 'List pengajuan cuti pegawai berhasil diambil',
            'data' => $leaves,
        ], 200);
    }

    /**
     * HRD: riwayat pengajuan cuti yang sudah diproses.
     */
    public function hrdApprovalHistory(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || strtolower((string) $user->role) !== 'hrd') {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $leaves = Leave::with('user:id,name,email')
            ->whereHas('user', fn ($q) => $q->whereIn('role', ['karyawan', 'pm', 'project manager']))
            ->whereIn('status_pm', ['approved', 'rejected'])
            ->whereIn('status_hrd', ['approved', 'rejected'])
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($leave, $i) => $this->formatLeaveItemForApproval($leave, $i + 1, 'hrd'));

        return response()->json([
            'status' => 'success',
            'message' => 'Riwayat persetujuan cuti berhasil diambil',
            'data' => $leaves,
        ], 200);
    }

    /**
     * HRD: setujui pengajuan cuti.
     */
    public function hrdApprove(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || strtolower((string) $user->role) !== 'hrd') {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $leave = Leave::with('user:id,name,email,role')->where('id_leave', $id)->first();
        if (! $leave) {
            return response()->json(['status' => 'error', 'message' => 'Pengajuan cuti tidak ditemukan'], 404);
        }

        if (! $this->isHrdWorkflowLeave($leave)) {
            return response()->json(['status' => 'error', 'message' => 'HRD hanya dapat memproses pengajuan cuti karyawan/PM'], 403);
        }

        if (! in_array(($leave->status_pm ?? 'pending'), ['pending', 'approved'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Status tahap sebelumnya tidak valid.',
            ], 422);
        }

        if (($leave->status_hrd ?? 'pending') !== 'pending') {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengajuan cuti ini sudah diproses oleh HRD.',
            ], 422);
        }

        if (($leave->status_director ?? 'pending') !== 'pending') {
            return response()->json([
                'status' => 'error',
                'message' => 'Status approval tidak valid. Hubungi administrator untuk sinkronisasi data.',
            ], 422);
        }

        $reasonValidationError = $this->validateDecisionReason($request);
        if ($reasonValidationError) {
            return $reasonValidationError;
        }
        $decisionReason = trim((string) $request->input('reason'));

        $leave->update([
            'status_pm' => 'approved',
            'status_hrd' => 'approved',
        ]);
        $updatedLeave = $leave->fresh('user');
        $this->logLeaveDecision($request, $updatedLeave, 'hrd', 'approved', $decisionReason);

        return response()->json([
            'status' => 'success',
            'message' => 'Pengajuan cuti berhasil disetujui (HRD)',
            'data' => $this->formatLeaveItemForApproval($updatedLeave, 0, 'hrd'),
        ], 200);
    }

    /**
     * HRD: tolak pengajuan cuti.
     */
    public function hrdReject(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || strtolower((string) $user->role) !== 'hrd') {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $leave = Leave::with('user:id,name,email,role')->where('id_leave', $id)->first();
        if (! $leave) {
            return response()->json(['status' => 'error', 'message' => 'Pengajuan cuti tidak ditemukan'], 404);
        }

        if (! $this->isHrdWorkflowLeave($leave)) {
            return response()->json(['status' => 'error', 'message' => 'HRD hanya dapat memproses pengajuan cuti karyawan/PM'], 403);
        }

        if (! in_array(($leave->status_pm ?? 'pending'), ['pending', 'approved'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Status tahap sebelumnya tidak valid.',
            ], 422);
        }

        if (($leave->status_hrd ?? 'pending') !== 'pending') {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengajuan cuti ini sudah diproses oleh HRD.',
            ], 422);
        }

        if (($leave->status_director ?? 'pending') !== 'pending') {
            return response()->json([
                'status' => 'error',
                'message' => 'Status approval tidak valid. Hubungi administrator untuk sinkronisasi data.',
            ], 422);
        }

        $reasonValidationError = $this->validateDecisionReason($request);
        if ($reasonValidationError) {
            return $reasonValidationError;
        }
        $decisionReason = trim((string) $request->input('reason'));

        $leave->update([
            'status_pm' => 'approved',
            'status_hrd' => 'rejected',
            'status_director' => 'rejected',
        ]);
        $updatedLeave = $leave->fresh('user');
        $this->logLeaveDecision($request, $updatedLeave, 'hrd', 'rejected', $decisionReason);

        return response()->json([
            'status' => 'success',
            'message' => 'Pengajuan cuti ditolak (HRD)',
            'data' => $this->formatLeaveItemForApproval($updatedLeave, 0, 'hrd'),
        ], 200);
    }

    /**
     * Direktur: list semua pengajuan cuti (untuk disetujui/ditolak).
     */
    public function directorList(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = $user ? strtolower((string) $user->role) : '';
        if (! in_array($role, ['direktur', 'director'], true)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $query = Leave::with('user:id,name,email,role')
            ->whereHas('user', fn ($q) => $q->whereIn('role', ['karyawan', 'pm', 'project manager', 'hrd']))
            ->where('status_hrd', 'approved');

        if ($request->filled('status_director')) {
            $query->where('status_director', $request->status_director);
        } else {
            // Default: antrian yang memang menunggu approval Direktur.
            $query->where('status_director', 'pending');
        }

        $leaves = $query->orderBy('created_at', 'desc')->get()
            ->map(fn ($leave, $i) => $this->formatLeaveItemForApproval($leave, $i + 1, 'director'));

        return response()->json([
            'status' => 'success',
            'message' => 'List pengajuan cuti pegawai berhasil diambil',
            'data' => $leaves,
        ], 200);
    }

    /**
     * Direktur: riwayat pengajuan cuti yang sudah diproses.
     */
    public function directorApprovalHistory(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = $user ? strtolower((string) $user->role) : '';
        if (! in_array($role, ['direktur', 'director'], true)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $leaves = Leave::with('user:id,name,email,role')
            ->whereHas('user', fn ($q) => $q->whereIn('role', ['karyawan', 'pm', 'project manager', 'hrd']))
            ->whereIn('status_hrd', ['approved', 'rejected'])
            ->whereIn('status_director', ['approved', 'rejected'])
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($leave, $i) => $this->formatLeaveItemForApproval($leave, $i + 1, 'director'));

        return response()->json([
            'status' => 'success',
            'message' => 'Riwayat persetujuan cuti berhasil diambil',
            'data' => $leaves,
        ], 200);
    }

    /**
     * Direktur: setujui pengajuan cuti.
     */
    public function directorApprove(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $role = $user ? strtolower((string) $user->role) : '';
        if (! in_array($role, ['direktur', 'director'], true)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $leave = Leave::with('user:id,name,email,role')->where('id_leave', $id)->first();
        if (! $leave) {
            return response()->json(['status' => 'error', 'message' => 'Pengajuan cuti tidak ditemukan'], 404);
        }

        if (! $this->isDirectorWorkflowLeave($leave)) {
            return response()->json(['status' => 'error', 'message' => 'Direktur hanya dapat memproses pengajuan cuti karyawan/PM/HRD'], 403);
        }

        if (($leave->status_hrd ?? 'pending') !== 'approved') {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengajuan cuti belum disetujui HRD.',
            ], 422);
        }

        if (($leave->status_director ?? 'pending') !== 'pending') {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengajuan cuti ini sudah diproses oleh Direktur.',
            ], 422);
        }

        $reasonValidationError = $this->validateDecisionReason($request);
        if ($reasonValidationError) {
            return $reasonValidationError;
        }
        $decisionReason = trim((string) $request->input('reason'));

        $leave->update([
            'status_director' => 'approved',
        ]);
        $updatedLeave = $leave->fresh('user');
        $this->logLeaveDecision($request, $updatedLeave, 'director', 'approved', $decisionReason);

        return response()->json([
            'status' => 'success',
            'message' => 'Pengajuan cuti berhasil disetujui (Direktur)',
            'data' => $this->formatLeaveItemForApproval($updatedLeave, 0, 'director'),
        ], 200);
    }

    /**
     * Direktur: tolak pengajuan cuti.
     */
    public function directorReject(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $role = $user ? strtolower((string) $user->role) : '';
        if (! in_array($role, ['direktur', 'director'], true)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $leave = Leave::with('user:id,name,email,role')->where('id_leave', $id)->first();
        if (! $leave) {
            return response()->json(['status' => 'error', 'message' => 'Pengajuan cuti tidak ditemukan'], 404);
        }

        if (! $this->isDirectorWorkflowLeave($leave)) {
            return response()->json(['status' => 'error', 'message' => 'Direktur hanya dapat memproses pengajuan cuti karyawan/PM/HRD'], 403);
        }

        if (($leave->status_hrd ?? 'pending') !== 'approved') {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengajuan cuti belum disetujui HRD.',
            ], 422);
        }

        if (($leave->status_director ?? 'pending') !== 'pending') {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengajuan cuti ini sudah diproses oleh Direktur.',
            ], 422);
        }

        $reasonValidationError = $this->validateDecisionReason($request);
        if ($reasonValidationError) {
            return $reasonValidationError;
        }
        $decisionReason = trim((string) $request->input('reason'));

        $leave->update([
            'status_director' => 'rejected',
        ]);
        $updatedLeave = $leave->fresh('user');
        $this->logLeaveDecision($request, $updatedLeave, 'director', 'rejected', $decisionReason);

        return response()->json([
            'status' => 'success',
            'message' => 'Pengajuan cuti ditolak (Direktur)',
            'data' => $this->formatLeaveItemForApproval($updatedLeave, 0, 'director'),
        ], 200);
    }

    /**
     * Detail satu pengajuan cuti (bisa dipakai semua role yang punya akses).
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated'], 401);
        }

        $leave = Leave::with('user:id,name,email,role')->where('id_leave', $id)->first();
        if (! $leave) {
            return response()->json(['status' => 'error', 'message' => 'Pengajuan cuti tidak ditemukan'], 404);
        }

        $role = strtolower((string) $user->role);
        $canSee = false;
        if ($role === 'karyawan') {
            $canSee = $leave->id_user === $user->id;
        } elseif ($this->isPmRole($role)) {
            // PM bisa lihat pengajuan miliknya sendiri, dan pengajuan cuti karyawan untuk proses approval.
            $canSee = $leave->id_user === $user->id || $this->isKaryawanLeave($leave);
        } elseif (in_array($role, ['hrd', 'direktur', 'director'], true)) {
            $canSee = true;
        }

        if (! $canSee) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $item = $this->formatLeaveItem($leave, 1);
        $item['status_pm'] = $this->resolveEffectivePmStatus($leave);
        $item['status_hrd'] = $leave->status_hrd;
        $item['status_director'] = $leave->status_director;

        return response()->json([
            'status' => 'success',
            'message' => 'Detail cuti berhasil diambil',
            'data' => $item,
        ], 200);
    }

    private function storeLeave(Request $request, string $userId, bool $autoApprovePm = false, bool $autoApproveHrd = false): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'leave_type' => 'required|string|max:255',
            'reason' => ['required', 'string', 'max:500', 'regex:/\S/u'],
            'start_of_leave' => 'required|date',
            'end_of_leave' => 'required|date|after_or_equal:start_of_leave',
            'notes' => 'nullable|string|max:1000',
            'leave_address' => ['required', 'string', 'max:500', 'regex:/\S/u'],
            'phone_number' => ['required', 'string', 'max:20', 'regex:/\S/u'],
        ], [
            'reason.required' => 'Alasan cuti wajib diisi.',
            'reason.regex' => 'Alasan cuti wajib diisi.',
            'leave_address.required' => 'Alamat selama cuti wajib diisi.',
            'leave_address.regex' => 'Alamat selama cuti wajib diisi.',
            'phone_number.required' => 'Nomor telepon wajib diisi.',
            'phone_number.regex' => 'Nomor telepon wajib diisi.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        $start = Carbon::parse($request->start_of_leave);
        $end = Carbon::parse($request->end_of_leave);
        $amountOfLeave = (int) $start->diffInDays($end) + 1;

        $leave = Leave::create([
            'id_user' => $userId,
            'leave_type' => $request->leave_type,
            'reason' => $request->reason,
            'start_of_leave' => $request->start_of_leave,
            'end_of_leave' => $request->end_of_leave,
            'amount_of_leave' => $amountOfLeave,
            'notes' => $request->notes,
            'leave_address' => $request->leave_address,
            'phone_number' => $request->phone_number,
            'status_pm' => $autoApprovePm ? 'approved' : 'pending',
            'status_hrd' => $autoApproveHrd ? 'approved' : 'pending',
            'status_director' => 'pending',
        ]);
        $loadedLeave = $leave->load('user');
        $this->logLeaveSubmission($request, $loadedLeave);

        return response()->json([
            'status' => 'success',
            'message' => 'Pengajuan cuti berhasil dikirim',
            'data' => $this->formatLeaveItem($loadedLeave, 1),
        ], 201);
    }

    private function formatLeaveItem(Leave $leave, int $no): array
    {
        return [
            'no' => $no,
            'id' => $leave->id_leave,
            'employee_name' => $leave->user->name ?? null,
            'employee_role' => strtolower((string) ($leave->user->role ?? '')),
            'leave_type' => $leave->leave_type,
            'reason' => $leave->reason,
            'start_of_leave' => $leave->start_of_leave->format('Y-m-d'),
            'end_of_leave' => $leave->end_of_leave->format('Y-m-d'),
            'amount_of_leave' => $leave->amount_of_leave,
            'notes' => $leave->notes,
            'leave_address' => $leave->leave_address,
            'phone_number' => $leave->phone_number,
            'display_status' => $leave->display_status,
            'status_pm' => $this->resolveEffectivePmStatus($leave),
            'status_hrd' => $leave->status_hrd,
            'status_director' => $leave->status_director,
            'current_approval_stage' => $this->resolveCurrentApprovalStage($leave),
            'next_approver' => $this->resolveNextApprover($leave),
            'created_at' => $leave->created_at?->toIso8601String(),
        ];
    }

    private function formatLeaveItemForApproval(Leave $leave, int $no, string $approver): array
    {
        $item = $this->formatLeaveItem($leave, $no);
        $item['approver_status'] = match ($approver) {
            'pm' => $this->resolveEffectivePmStatus($leave),
            'hrd' => $leave->status_hrd,
            'director' => $leave->status_director,
            default => null,
        };
        $item['can_take_action'] = $this->canTakeActionByApprover($leave, $approver);
        $item['current_approval_stage'] = $this->resolveCurrentApprovalStage($leave);
        $item['next_approver'] = $this->resolveNextApprover($leave);

        return $item;
    }

    private function isKaryawanLeave(Leave $leave): bool
    {
        return strtolower((string) ($leave->user->role ?? '')) === 'karyawan';
    }

    private function isPmRole(?string $role): bool
    {
        return in_array(strtolower((string) $role), ['pm', 'project manager'], true);
    }

    private function isHrdWorkflowLeave(Leave $leave): bool
    {
        $role = strtolower((string) ($leave->user->role ?? ''));
        return in_array($role, ['karyawan', 'pm', 'project manager'], true);
    }

    private function isDirectorWorkflowLeave(Leave $leave): bool
    {
        $role = strtolower((string) ($leave->user->role ?? ''));
        return in_array($role, ['karyawan', 'pm', 'project manager', 'hrd'], true);
    }

    private function canTakeActionByApprover(Leave $leave, string $approver): bool
    {
        if (($leave->display_status ?? 'pending') === 'rejected') {
            return false;
        }

        return match ($approver) {
            'pm' => false,
            'hrd' => in_array(($leave->status_pm ?? 'pending'), ['pending', 'approved'], true)
                && ($leave->status_hrd ?? 'pending') === 'pending'
                && ($leave->status_director ?? 'pending') === 'pending',
            'director' => ($leave->status_hrd ?? 'pending') === 'approved'
                && ($leave->status_director ?? 'pending') === 'pending',
            default => false,
        };
    }

    private function resolveCurrentApprovalStage(Leave $leave): string
    {
        if (($leave->display_status ?? 'pending') === 'rejected') {
            return 'rejected';
        }

        if (($leave->status_hrd ?? 'pending') === 'pending') {
            return 'hrd';
        }

        if (($leave->status_director ?? 'pending') === 'pending') {
            return 'director';
        }

        return 'completed';
    }

    private function resolveEffectivePmStatus(Leave $leave): string
    {
        return ($leave->status_pm ?? 'pending') === 'rejected' ? 'rejected' : 'approved';
    }

    private function resolveNextApprover(Leave $leave): ?string
    {
        return match ($this->resolveCurrentApprovalStage($leave)) {
            'pm' => 'Project Manager',
            'hrd' => 'HRD',
            'director' => 'Direktur',
            default => null,
        };
    }

    private function logLeaveSubmission(Request $request, Leave $leave): void
    {
        $nextApproverRole = $this->resolveCurrentApprovalStage($leave);
        $recipientIds = $this->resolveNotificationRecipients($leave, $nextApproverRole, false);

        AuditLogger::log(
            $request,
            'LEAVE_SUBMIT',
            null,
            null,
            [
                'leave' => $this->buildLeaveNotificationPayload(
                    $leave,
                    null,
                    null,
                    null,
                    $nextApproverRole,
                    $recipientIds
                ),
            ],
            sprintf(
                'Leave submission #%d from %s',
                (int) $leave->id_leave,
                (string) ($leave->user->name ?? 'pegawai')
            )
        );
    }

    private function logLeaveDecision(
        Request $request,
        Leave $leave,
        string $stage,
        string $decision,
        ?string $decisionReason = null
    ): void
    {
        $actionType = match ([$stage, $decision]) {
            ['pm', 'approved'] => 'LEAVE_PM_APPROVE',
            ['pm', 'rejected'] => 'LEAVE_PM_REJECT',
            ['hrd', 'approved'] => 'LEAVE_HRD_APPROVE',
            ['hrd', 'rejected'] => 'LEAVE_HRD_REJECT',
            ['director', 'approved'] => 'LEAVE_DIRECTOR_APPROVE',
            ['director', 'rejected'] => 'LEAVE_DIRECTOR_REJECT',
            default => null,
        };

        if (! $actionType) {
            return;
        }

        $nextApproverRole = $decision === 'approved'
            ? $this->resolveCurrentApprovalStage($leave)
            : null;

        $recipientIds = $this->resolveNotificationRecipients($leave, $nextApproverRole, true);

        AuditLogger::log(
            $request,
            $actionType,
            null,
            null,
            [
                'leave' => $this->buildLeaveNotificationPayload(
                    $leave,
                    $stage,
                    $decision,
                    $decisionReason,
                    $nextApproverRole,
                    $recipientIds
                ),
            ],
            sprintf(
                'Leave #%d %s by %s',
                (int) $leave->id_leave,
                $decision,
                strtoupper($stage)
            )
        );
    }

    /**
     * @return array<int,string>
     */
    private function resolveNotificationRecipients(Leave $leave, ?string $nextApproverRole, bool $includeRequester): array
    {
        $recipientIds = [];

        if ($includeRequester && $leave->id_user) {
            $recipientIds[] = (string) $leave->id_user;
        }

        if (in_array($nextApproverRole, ['pm', 'hrd', 'director'], true)) {
            $recipientIds = array_merge($recipientIds, $this->getUserIdsByApproverRole($nextApproverRole));
        }

        return array_values(array_unique(array_filter($recipientIds)));
    }

    /**
     * @return array<int,string>
     */
    private function getUserIdsByApproverRole(string $role): array
    {
        $query = User::query()->select('id');

        if ($role === 'pm') {
            $query->whereIn('role', ['pm', 'project manager']);
        } elseif ($role === 'hrd') {
            $query->where('role', 'hrd');
        } elseif ($role === 'director') {
            $query->whereIn('role', ['direktur', 'director']);
        } else {
            return [];
        }

        return $query
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
    }

    /**
     * @param array<int,string> $recipientIds
     * @return array<string,mixed>
     */
    private function buildLeaveNotificationPayload(
        Leave $leave,
        ?string $decisionStage,
        ?string $decision,
        ?string $decisionReason,
        ?string $nextApproverRole,
        array $recipientIds
    ): array {
        $leave->loadMissing('user:id,name,role');

        return [
            'id_leave' => (int) $leave->id_leave,
            'employee_user_id' => (string) $leave->id_user,
            'employee_name' => (string) ($leave->user->name ?? ''),
            'employee_role' => strtolower((string) ($leave->user->role ?? '')),
            'leave_type' => (string) $leave->leave_type,
            'start_of_leave' => $leave->start_of_leave?->format('Y-m-d'),
            'end_of_leave' => $leave->end_of_leave?->format('Y-m-d'),
            'status_pm' => (string) ($leave->status_pm ?? 'pending'),
            'status_hrd' => (string) ($leave->status_hrd ?? 'pending'),
            'status_director' => (string) ($leave->status_director ?? 'pending'),
            'display_status' => (string) ($leave->display_status ?? 'pending'),
            'decision_stage' => $decisionStage,
            'decision' => $decision,
            'decision_reason' => $decisionReason !== null ? trim($decisionReason) : null,
            'next_approver_role' => in_array($nextApproverRole, ['pm', 'hrd', 'director'], true) ? $nextApproverRole : null,
            'recipient_user_ids' => $recipientIds,
        ];
    }

    private function validateDecisionReason(Request $request): ?JsonResponse
    {
        $validator = Validator::make(
            $request->all(),
            ['reason' => ['required', 'string', 'max:500', 'regex:/\S/u']],
            [
                'reason.required' => 'Alasan persetujuan wajib diisi.',
                'reason.string' => 'Alasan persetujuan tidak valid.',
                'reason.max' => 'Alasan persetujuan maksimal 500 karakter.',
                'reason.regex' => 'Alasan persetujuan wajib diisi.',
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        return null;
    }
}
