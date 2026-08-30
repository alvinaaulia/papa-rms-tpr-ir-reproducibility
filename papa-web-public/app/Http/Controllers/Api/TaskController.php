<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Support\ProjectAccess;
use App\Support\RoleNormalizer;
use App\Services\TaskNotificationService;
use App\Models\Project;
use App\Models\ProjectTeam;
use App\Models\Task;
use App\Models\User;
use App\Models\Weight;
use App\Models\Priority;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class TaskController extends Controller
{
    protected const STATUS_MAP = ['todo', 'progress', 'review', 'done'];

    protected function normalizeRole(?string $role): string
    {
        return RoleNormalizer::normalize($role);
    }

    /**
     * GET tasks for a project - filtered by role.
     * PM: tasks of projects they manage
     * Karyawan: only tasks assigned to them
     * Direktur/HRD: all tasks
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'id_project' => 'required|uuid|exists:projects,id_project',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Project ID wajib.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $projectId = $request->query('id_project');
        $user = $request->user();
        $role = $this->normalizeRole($user->role ?? '');

        // Cek akses proyek
        if (!$this->canAccessProject($user, $projectId, $role)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki akses ke proyek ini.',
            ], 403);
        }

        // Role untuk modul task bersifat per proyek:
        // user karyawan tetap bisa bertindak sebagai PM jika dia PM pada proyek ini.
        $effectiveRole = ProjectAccess::isPmOfProject($user->id, $projectId) ? 'pm' : $role;

        $query = Task::with(['employee.user:id,name,email', 'weight', 'priority'])
            ->where('id_project', $projectId);

        if ($effectiveRole === 'karyawan') {
            $employee = $user->employee;
            if (!$employee) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Tasks retrieved.',
                    'data' => [],
                ], 200);
            }
            $query->where('id_employee', $employee->id_employee);
        }

        $tasks = $query->orderBy('status')->orderBy('created_at')->get();

        $grouped = [
            'todo' => $tasks->where('status', 'todo')->values(),
            'progress' => $tasks->where('status', 'progress')->values(),
            'review' => $tasks->where('status', 'review')->values(),
            'done' => $tasks->where('status', 'done')->values(),
        ];

        $data = array_map(fn ($items) => $items->map(fn ($t) => $this->formatTask($t))->all(), $grouped);

        return response()->json([
            'status' => 'success',
            'message' => 'Tasks retrieved successfully',
            'data' => $data,
        ], 200);
    }

    /**
     * POST create task - PM only
     * Task bug: is_bug true + id_source_task (task utama, non-bug); bobot & prioritas diset skor 0 (sistem).
     */
    public function store(Request $request)
    {
        $user = $request->user();

        $isBug = $request->boolean('is_bug');
        $rules = [
            'id_project' => 'required|uuid|exists:projects,id_project',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'deadline' => 'nullable|date',
        ];
        if ($isBug) {
            $rules['id_source_task'] = 'required|uuid|exists:tasks,id_task';
        } else {
            $rules['id_weight'] = 'required|uuid|exists:weights,id_weight';
            $rules['id_priority'] = 'required|uuid|exists:priorities,id_priority';
        }

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $projectId = $request->input('id_project');
        if (! ProjectAccess::isPmOfProject($user->id, $projectId)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda bukan PM proyek ini.',
            ], 403);
        }

        $idSource = null;
        $idWeight = $request->input('id_weight');
        $idPriority = $request->input('id_priority');

        if ($isBug) {
            $idSource = $request->input('id_source_task');
            $source = Task::query()->where('id_task', $idSource)->first();
            if (!$source || $source->id_project !== $projectId) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Task sumber tidak valid atau bukan dari proyek ini.',
                ], 422);
            }
            if ($source->is_bug) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Task bug tidak dapat menjadi induk task bug lain.',
                ], 422);
            }
            [$idWeight, $idPriority] = $this->bugWeightAndPriorityIds();
        }

        $task = Task::create([
            'id_project' => $projectId,
            'id_source_task' => $idSource,
            'id_employee' => null,
            'id_weight' => $idWeight,
            'id_priority' => $idPriority,
            'name' => $request->input('name'),
            'description' => $request->input('description'),
            'deadline' => $request->input('deadline'),
            'is_bug' => $isBug,
            'status' => 'todo',
        ]);

        $task->load(['employee.user:id,name,email', 'weight', 'priority']);
        return response()->json([
            'status' => 'success',
            'message' => 'Task created successfully',
            'data' => $this->formatTask($task),
        ], 201);
    }

    /**
     * PATCH update task status (drag & drop)
     * - review: set finished_at
     * - done: hanya PM, set is_verified & completed_at
     */
    public function updateStatus(Request $request, $idTask)
    {
        $task = Task::with(['employee.user', 'project'])->find($idTask);
        if (!$task) {
            return response()->json([
                'status' => 'error',
                'message' => 'Task not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'status' => 'required|in:todo,progress,review,done',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Status tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $newStatus = $request->input('status');
        $user = $request->user();
        $role = $this->normalizeRole($user->role ?? '');

        if (!$this->canEditTask($user, $task, $role)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki akses untuk mengubah task ini.',
            ], 403);
        }

        if ($newStatus === 'done') {
            if (!ProjectAccess::isPmOfProject($user->id, $task->id_project)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Hanya Project Manager yang dapat memvalidasi task ke Done.',
                ], 403);
            }
            if ($task->status !== 'review') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Hanya task di status Review yang dapat divalidasi ke Done.',
                ], 422);
            }
        }

        $update = ['status' => $newStatus];
        if ($newStatus === 'review') {
            $update['finished_at'] = now();
        }
        if ($newStatus === 'done') {
            $update['is_verified'] = true;
            $update['completed_at'] = now();
        }

        // Clear finished_at when moving away from review/done (backward transition)
        if (in_array($newStatus, ['todo', 'progress'], true)) {
            $update['finished_at'] = null;
        }
        // Clear verification fields when moving away from done
        if ($newStatus !== 'done') {
            $update['is_verified'] = false;
            $update['completed_at'] = null;
        }

        $previousStatus = (string) $task->status;
        $task->update($update);

        if ($newStatus === 'review' && $previousStatus !== 'review' && ! ProjectAccess::isPmOfProject($user->id, $task->id_project)) {
            app(TaskNotificationService::class)->logMovedToReview($request, $task, $user, $previousStatus);
        }

        // Remove stale review notifications when task moves away from review
        if ($previousStatus === 'review' && $newStatus !== 'review') {
            app(TaskNotificationService::class)->clearReviewNotification((string) $task->id_task);
        }
        $task->load(['employee.user:id,name,email', 'weight', 'priority']);
        return response()->json([
            'status' => 'success',
            'message' => 'Status task berhasil diubah',
            'data' => $this->formatTask($task),
        ], 200);
    }

    /**
     * PUT assign employee to task - PM only
     */
    public function assign(Request $request, $idTask)
    {
        $task = Task::find($idTask);
        if (!$task) {
            return response()->json([
                'status' => 'error',
                'message' => 'Task not found',
            ], 404);
        }

        $user = $request->user();
        if (!ProjectAccess::isPmOfProject($user->id, $task->id_project)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda bukan PM proyek ini.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'id_user' => 'required|uuid|exists:users,id',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $assignUser = User::find($request->input('id_user'));
        if (!$assignUser || !ProjectAccess::isMemberOfProject($assignUser->id, $task->id_project)) {
            return response()->json([
                'status' => 'error',
                'message' => 'User bukan anggota proyek ini.',
            ], 422);
        }

        $employee = Employee::firstOrCreate(
            ['id_user' => $assignUser->id],
            ['name' => $assignUser->name, 'type' => 'karyawan']
        );

        $task->update([
            'id_employee' => $employee->id_employee,
            'assigned_at' => now(),
        ]);
        $task->load(['employee.user:id,name,email', 'weight', 'priority']);

        return response()->json([
            'status' => 'success',
            'message' => 'Task berhasil ditugaskan',
            'data' => $this->formatTask($task),
        ], 200);
    }

    /**
     * DELETE hapus penugasan dari task — ringan (tanpa body / validasi field edit).
     * PM only; sama otorisasi dengan assign.
     */
    public function unassign(Request $request, $idTask)
    {
        $task = Task::find($idTask);
        if (!$task) {
            return response()->json([
                'status' => 'error',
                'message' => 'Task not found',
            ], 404);
        }

        $user = $request->user();
        if (!ProjectAccess::isPmOfProject($user->id, $task->id_project)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda bukan PM proyek ini.',
            ], 403);
        }

        $task->update([
            'id_employee' => null,
            'assigned_at' => null,
        ]);
        $task->load(['employee.user:id,name,email', 'weight', 'priority']);

        return response()->json([
            'status' => 'success',
            'message' => 'Penugasan berhasil dihapus',
            'data' => $this->formatTask($task),
        ], 200);
    }

    /**
     * PUT update task - PM only
     */
    public function update(Request $request, $idTask)
    {
        $task = Task::with(['employee.user', 'weight', 'priority'])->find($idTask);
        if (!$task) {
            return response()->json([
                'status' => 'error',
                'message' => 'Task not found',
            ], 404);
        }

        $user = $request->user();
        if (!ProjectAccess::isPmOfProject($user->id, $task->id_project)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda bukan PM proyek ini.',
            ], 403);
        }

        $weightPriorityRules = $task->is_bug ? [] : [
            'id_weight' => 'sometimes|uuid|exists:weights,id_weight',
            'id_priority' => 'sometimes|uuid|exists:priorities,id_priority',
        ];
        $validator = Validator::make($request->all(), array_merge([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'deadline' => 'nullable|date',
        ], $weightPriorityRules));
        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $update = [];
        if ($request->has('name')) $update['name'] = $request->input('name');
        if ($request->has('description')) $update['description'] = $request->input('description');
        if ($request->has('deadline')) $update['deadline'] = $request->input('deadline');
        if (!$task->is_bug) {
            if ($request->has('id_weight')) {
                $update['id_weight'] = $request->input('id_weight');
            }
            if ($request->has('id_priority')) {
                $update['id_priority'] = $request->input('id_priority');
            }
        }

        if (!empty($update)) {
            $task->update($update);
        }
        $task->load(['employee.user:id,name,email', 'weight', 'priority']);
        return response()->json([
            'status' => 'success',
            'message' => 'Task berhasil diperbarui',
            'data' => $this->formatTask($task),
        ], 200);
    }

    /**
     * DELETE task - PM only
     */
    public function destroy($idTask)
    {
        $task = Task::find($idTask);
        if (!$task) {
            return response()->json([
                'status' => 'error',
                'message' => 'Task not found',
            ], 404);
        }

        $user = request()->user();
        if (!ProjectAccess::isPmOfProject($user->id, $task->id_project)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda bukan PM proyek ini.',
            ], 403);
        }

        $task->delete();
        return response()->json([
            'status' => 'success',
            'message' => 'Task berhasil dihapus',
        ], 200);
    }

    /**
     * GET employees for project (untuk dropdown assign) - PM / Direktur / HRD
     */
    public function employeesForProject(Request $request, $projectId)
    {
        $user = $request->user();
        $role = $this->normalizeRole($user->role ?? '');

        if (! in_array($role, [RoleNormalizer::DIRECTOR, RoleNormalizer::HRD], true) && ! ProjectAccess::isPmOfProject($user->id, $projectId)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Akses ditolak.',
            ], 403);
        }

        if (!$this->canAccessProject($user, $projectId, $role)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki akses ke proyek ini.',
            ], 403);
        }

        // Semua orang di project_team proyek ini (anggota biasa maupun PM) boleh di-assign ke task.
        $teamsByUser = ProjectTeam::where('id_project', $projectId)
            ->get()
            ->keyBy('id_user');

        $memberIds = $teamsByUser->keys()->values();

        $users = User::whereIn('id', $memberIds)
            ->select('id', 'name', 'email', 'role')
            ->orderBy('name')
            ->get()
            ->map(function (User $u) use ($teamsByUser) {
                $row = $teamsByUser->get($u->id);

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $u->role,
                    'is_project_manager' => (bool) ($row?->is_project_manager),
                ];
            })
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar anggota proyek (termasuk project manager)',
            'data' => $users,
        ], 200);
    }

    /**
     * GET options (weights, priorities) untuk form
     */
    public function options(Request $request)
    {
        $this->ensureDefaultWeightAndPriorityOptions();

        $weights = Weight::query()
            ->select('id_weight', 'name', 'score')
            ->where('score', '>', 0)
            ->orderBy('score')
            ->get();
        $priorities = Priority::query()
            ->select('id_priority', 'name', 'score')
            ->where('score', '>', 0)
            ->orderBy('score')
            ->get();

        return response()->json([
            'status' => 'success',
            'message' => 'Options retrieved',
            'data' => [
                'weights' => $weights,
                'priorities' => $priorities,
            ],
        ], 200);
    }

    /**
     * Pastikan bobot & prioritas default ada (untuk dropdown form task).
     */
    protected function ensureDefaultWeightAndPriorityOptions(): void
    {
        if (Weight::where('score', '>', 0)->doesntExist()) {
            $now = now();
            foreach ([['Low', 1], ['Medium', 2], ['High', 3]] as [$name, $score]) {
                Weight::firstOrCreate(
                    ['name' => $name, 'score' => $score],
                    ['id_weight' => (string) Str::uuid(), 'created_at' => $now, 'updated_at' => $now]
                );
            }
        }

        if (Priority::where('score', '>', 0)->doesntExist()) {
            $now = now();
            foreach ([['Low', 5], ['Medium', 10], ['High', 15]] as [$name, $score]) {
                Priority::firstOrCreate(
                    ['name' => $name, 'score' => $score],
                    ['id_priority' => (string) Str::uuid(), 'created_at' => $now, 'updated_at' => $now]
                );
            }
        }
    }

    protected function canAccessProject($user, string $projectId, string $role): bool
    {
        if (in_array($role, [RoleNormalizer::DIRECTOR, RoleNormalizer::HRD], true)) {
            return Project::where('id_project', $projectId)->exists();
        }

        // PM bersifat per proyek (project_team), tidak bergantung role global user.
        if (ProjectAccess::isPmOfProject($user->id, $projectId)) {
            return true;
        }

        if ($role === RoleNormalizer::EMPLOYEE) {
            return ProjectAccess::isNonPmMemberOfProject($user->id, $projectId);
        }

        return ProjectAccess::isMemberOfProject($user->id, $projectId);
    }

    protected function canEditTask($user, Task $task, string $role): bool
    {
        if (ProjectAccess::isPmOfProject($user->id, $task->id_project)) {
            return true;
        }

        if (in_array($role, [RoleNormalizer::PROJECT_MANAGER, RoleNormalizer::DIRECTOR, RoleNormalizer::HRD], true)) {
            return $this->canAccessProject($user, $task->id_project, $role);
        }

        if ($role === RoleNormalizer::EMPLOYEE) {
            $emp = $user->employee;

            return $emp && $task->id_employee === $emp->id_employee;
        }

        return false;
    }

    /**
     * Bobot & prioritas khusus task bug (skor 0, tidak memengaruhi perhitungan kinerja).
     */
    protected function bugWeightAndPriorityIds(): array
    {
        $weight = Weight::firstOrCreate(
            ['name' => '[Sistem] Task bug'],
            ['score' => 0]
        );
        $priority = Priority::firstOrCreate(
            ['name' => '[Sistem] Task bug'],
            ['score' => 0]
        );

        return [$weight->id_weight, $priority->id_priority];
    }

    protected function formatTask(Task $task): array
    {
        $emp = $task->employee;
        $empUser = $emp?->user;
        return [
            'id_task' => $task->id_task,
            'id_project' => $task->id_project,
            'id_source_task' => $task->id_source_task,
            'id_employee' => $task->id_employee,
            'name' => $task->name,
            'description' => $task->description,
            'deadline' => $task->deadline?->format('Y-m-d'),
            'is_verified' => $task->is_verified,
            'is_bug' => $task->is_bug,
            'status' => $task->status,
            'assigned_at' => $task->assigned_at?->toIso8601String(),
            'finished_at' => $task->finished_at?->toIso8601String(),
            'completed_at' => $task->completed_at?->toIso8601String(),
            'employee' => $emp ? [
                'id_employee' => $emp->id_employee,
                'id_user' => $emp->id_user,
                'name' => $emp->name ?? $empUser?->name,
            ] : null,
            'weight' => $task->weight ? [
                'id' => $task->weight->id_weight,
                'name' => $task->weight->name,
                'score' => (int) $task->weight->score,
            ] : null,
            'priority' => $task->priority ? [
                'id' => $task->priority->id_priority,
                'name' => $task->priority->name,
                'score' => (int) $task->priority->score,
            ] : null,
        ];
    }
}
