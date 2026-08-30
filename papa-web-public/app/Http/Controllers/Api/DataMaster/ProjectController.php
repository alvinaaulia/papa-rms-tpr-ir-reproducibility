<?php

namespace App\Http\Controllers\Api\DataMaster;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectTeam;
use App\Support\ProjectAccess;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class ProjectController extends Controller
{
    /**
     * Progres proyek dari task status `done` (butuh withCount total_tasks + tasks_done).
     *
     * @return array{total_tasks: int, tasks_done: int, progress_percent: int}
     */
    protected function projectProgressPayload(Project $project): array
    {
        $total = (int) ($project->total_tasks ?? 0);
        $done = (int) ($project->tasks_done ?? 0);

        return [
            'total_tasks' => $total,
            'tasks_done' => $done,
            'progress_percent' => $total > 0 ? min(100, (int) round(100 * $done / $total)) : 0,
        ];
    }

    /**
     * PM: daftar proyek yang ditugaskan ke user sebagai PM.
     */
    public function indexPm(Request $request)
    {
        $userId = $request->user()->id;
        $projectIds = ProjectAccess::projectIdsWhereUserIsPm($userId);

        $data = Project::whereIn('id_project', $projectIds)
            ->withCount([
                'tasks as total_tasks',
                'tasks as tasks_done' => function ($q) {
                    $q->where('status', 'done');
                },
            ])
            ->with([
                'projectManager:id,name,email',
                'projectTeams' => function ($q) {
                    $q->with('user:id,name,email');
                },
            ])
            ->get()
            ->map(function ($project) {
                $pm = $project->projectManager ?? $project->projectTeams->firstWhere('is_project_manager', true)?->user;

                return array_merge([
                    'id_project' => $project->id_project,
                    'name' => $project->name,
                    'description' => $project->description,
                    'start_date' => $project->start_date,
                    'end_date' => $project->end_date,
                    'deadline' => $project->deadline ?? $project->end_date,
                    'status' => $project->status ?? 'active',
                    'project_manager' => $project->project_manager ?? $pm?->name,
                    'team' => $project->projectTeams->map(fn ($pt) => [
                        'id_user' => $pt->id_user,
                        'name' => $pt->user?->name,
                        'email' => $pt->user?->email,
                        'role_in_project' => $pt->role_in_project,
                        'is_project_manager' => $pt->is_project_manager,
                    ]),
                ], $this->projectProgressPayload($project));
            });

        return response()->json([
            'status' => 'success',
            'message' => 'Project data retrieved successfully',
            'data' => $data,
        ], 200);
    }

    /**
     * Karyawan: daftar proyek sebagai anggota (bukan hanya PM).
     * Proyek yang user hanya pegang sebagai PM tampil di portal PM.
     */
    public function indexKaryawan(Request $request)
    {
        $userId = $request->user()->id;
        $pmProjectIds = ProjectAccess::projectIdsWhereUserIsPm($userId);

        $projectIds = ProjectTeam::where('id_user', $userId)
            ->where('is_project_manager', false)
            ->whereNotIn('id_project', $pmProjectIds)
            ->pluck('id_project');

        $data = Project::whereIn('id_project', $projectIds)
            ->withCount([
                'tasks as total_tasks',
                'tasks as tasks_done' => function ($q) {
                    $q->where('status', 'done');
                },
            ])
            ->with([
                'projectManager:id,name,email',
                'projectTeams' => function ($q) {
                    $q->with('user:id,name,email')->select('id_project_team', 'id_project', 'id_user', 'role_in_project', 'is_project_manager');
                },
            ])
            ->get()
            ->map(function ($project) {
                $pm = $project->projectManager ?? $project->projectTeams->firstWhere('is_project_manager', true)?->user;

                return array_merge([
                    'id_project' => $project->id_project,
                    'name' => $project->name,
                    'description' => $project->description,
                    'start_date' => $project->start_date,
                    'end_date' => $project->end_date,
                    'deadline' => $project->deadline ?? $project->end_date,
                    'status' => $project->status ?? 'active',
                    'project_manager' => $project->project_manager ?? $pm?->name ?? null,
                    'team' => $project->projectTeams->map(fn ($pt) => [
                        'id_user' => $pt->id_user,
                        'name' => $pt->user?->name,
                        'email' => $pt->user?->email,
                        'role_in_project' => $pt->role_in_project,
                        'is_project_manager' => $pt->is_project_manager,
                    ]),
                ], $this->projectProgressPayload($project));
            });

        return response()->json([
            'status' => 'success',
            'message' => 'Project data retrieved successfully',
            'data' => $data,
        ], 200);
    }

    /**
     * Semua proyek (untuk direktur & HRD).
     */
    public function indexAll(Request $request)
    {
        $data = Project::withCount([
            'tasks as total_tasks',
            'tasks as tasks_done' => function ($q) {
                $q->where('status', 'done');
            },
        ])
            ->with([
                'projectManager:id,name,email',
                'projectTeams' => function ($q) {
                    $q->with('user:id,name,email')->select('id_project_team', 'id_project', 'id_user', 'role_in_project', 'is_project_manager');
                },
                'tasks' => function ($query) {
                    $query->select('id_task', 'id_project', 'name', 'description', 'deadline', 'status');
                },
            ])
            ->get()
            ->map(function ($project) {
                $pm = $project->projectManager ?? $project->projectTeams->firstWhere('is_project_manager', true)?->user;

                return array_merge([
                    'id_project' => $project->id_project,
                    'name' => $project->name,
                    'description' => $project->description,
                    'start_date' => $project->start_date,
                    'end_date' => $project->end_date,
                    'status' => $project->status ?? 'active',
                    'project_manager' => $project->project_manager ?? $pm?->name,
                    'id_project_manager' => $project->id_project_manager ?? $pm?->id,
                    'team' => $project->projectTeams->map(fn ($pt) => [
                        'id_user' => $pt->id_user,
                        'name' => $pt->user?->name,
                        'email' => $pt->user?->email,
                        'role_in_project' => $pt->role_in_project,
                        'is_project_manager' => $pt->is_project_manager,
                    ]),
                    'tasks' => $project->tasks->map(fn ($t) => [
                        'id_task' => $t->id_task,
                        'name' => $t->name,
                        'description' => $t->description,
                        'status' => $t->status,
                        'deadline' => $t->deadline,
                    ]),
                ], $this->projectProgressPayload($project));
            });

        return response()->json([
            'status' => 'success',
            'message' => 'Project data retrieved successfully',
            'data' => $data,
        ], 200);
    }

    /**
     * Direktur: detail proyek (semua proyek).
     */
    public function showDirector(Request $request, $projectId)
    {
        return $this->showProjectDetail($projectId);
    }

    /**
     * HRD: detail proyek (semua proyek).
     */
    public function showHrd(Request $request, $projectId)
    {
        return $this->showProjectDetail($projectId);
    }

    /**
     * PM: detail proyek (hanya proyek yang ditugaskan ke user).
     */
    public function showPm(Request $request, $projectId)
    {
        $userId = $request->user()->id;
        if (! ProjectAccess::isPmOfProject($userId, $projectId) && ! ProjectAccess::isMemberOfProject($userId, $projectId)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki akses ke proyek ini.',
            ], 403);
        }
        return $this->showProjectDetail($projectId);
    }

    /**
     * Karyawan: detail proyek (hanya jika anggota non-PM; portal PM untuk tugas PM saja).
     */
    public function showKaryawan(Request $request, $projectId)
    {
        $userId = $request->user()->id;
        $isMember = ProjectTeam::where('id_project', $projectId)
            ->where('id_user', $userId)
            ->where('is_project_manager', false)
            ->exists();
        if (!$isMember) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki akses ke proyek ini sebagai anggota. Gunakan portal Project Manager jika Anda PM proyek ini.',
            ], 403);
        }
        return $this->showProjectDetail($projectId);
    }

    /**
     * Response detail proyek (tanpa cek akses).
     */
    protected function showProjectDetail($projectId)
    {
        $project = Project::with([
            'projectManager:id,name,email',
            'projectTeams.user:id,name,email',
            'tasks' => function ($query) {
                $query->select('id_task', 'id_project', 'id_employee', 'name', 'description', 'deadline', 'status');
            },
        ])->find($projectId);

        if (!$project) {
            return response()->json([
                'status' => 'error',
                'message' => 'Project not found',
            ], 404);
        }

        $pm = $project->projectManager ?? $project->projectTeams->firstWhere('is_project_manager', true)?->user;
        $data = [
            'id_project' => $project->id_project,
            'name' => $project->name,
            'description' => $project->description,
            'start_date' => $project->start_date,
            'end_date' => $project->end_date,
            'deadline' => $project->deadline ?? $project->end_date,
            'status' => $project->status ?? 'active',
            'project_manager' => $project->project_manager ?? $pm?->name ?? null,
            'id_project_manager' => $project->id_project_manager,
            'team' => $project->projectTeams->map(fn ($pt) => [
                'id_project_team' => $pt->id_project_team,
                'id_user' => $pt->id_user,
                'name' => $pt->user?->name,
                'email' => $pt->user?->email,
                'role_in_project' => $pt->role_in_project,
                'is_project_manager' => $pt->is_project_manager,
            ]),
            'tasks' => $project->tasks,
        ];

        return response()->json([
            'status' => 'success',
            'message' => 'Project detail retrieved successfully',
            'data' => $data,
        ], 200);
    }

    /**
     * Buat proyek (direktur) dan assign PM dari karyawan; role karyawan diubah jadi PM.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'id_project_manager' => 'required|uuid|exists:users,id',
        ], [
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $pmUser = User::find($request->input('id_project_manager'));
        if (!$pmUser) {
            return response()->json([
                'status' => 'error',
                'message' => 'User tidak ditemukan.',
            ], 404);
        }

        $role = $this->normalizeRole($pmUser->role ?? '');
        if ($role !== 'karyawan') {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya karyawan yang dapat ditugaskan menjadi Project Manager.',
            ], 422);
        }

        try {
            DB::beginTransaction();

            $projectData = [
                'name' => $request->input('name'),
                'start_date' => $request->input('start_date'),
                'end_date' => $request->input('end_date'),
            ];

            $project = Project::create($projectData);

            ProjectTeam::create([
                'id_project' => $project->id_project,
                'id_user' => $pmUser->id,
                'role_in_project' => 'pm',
                'is_project_manager' => true,
            ]);

            DB::commit();

            $project->load(['projectManager:id,name,email', 'projectTeams.user:id,name,email']);
            return response()->json([
                'status' => 'success',
                'message' => 'Project created successfully. Karyawan telah ditugaskan sebagai PM (role bersifat per proyek).',
                'data' => $project,
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal membuat proyek.',
                'errors' => config('app.debug') ? ['exception' => $e->getMessage()] : [],
            ], 500);
        }
    }

    /**
     * Direktur: ganti Project Manager pada proyek yang sudah ada.
     */
    public function updateProjectManager(Request $request, $projectId)
    {
        $validator = Validator::make($request->all(), [
            'id_project_manager' => 'required|uuid|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $project = Project::find($projectId);
        if (!$project) {
            return response()->json([
                'status' => 'error',
                'message' => 'Project not found',
            ], 404);
        }

        $newPmUser = User::find($request->input('id_project_manager'));
        if (!$newPmUser) {
            return response()->json([
                'status' => 'error',
                'message' => 'User tidak ditemukan.',
            ], 404);
        }

        $role = $this->normalizeRole($newPmUser->role ?? '');
        if ($role !== 'karyawan') {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya karyawan yang dapat ditugaskan menjadi Project Manager.',
            ], 422);
        }

        $currentPm = ProjectTeam::where('id_project', $projectId)
            ->where('is_project_manager', true)
            ->first();

        if ($currentPm && $currentPm->id_user === $newPmUser->id) {
            return response()->json([
                'status' => 'success',
                'message' => 'Project Manager tidak berubah.',
                'data' => [
                    'id_project' => $project->id_project,
                    'id_project_manager' => $newPmUser->id,
                    'project_manager' => $newPmUser->name,
                ],
            ], 200);
        }

        try {
            DB::beginTransaction();

            // Hapus PM lama dari proyek (bukan demote jadi member)
            ProjectTeam::where('id_project', $projectId)
                ->where('is_project_manager', true)
                ->delete();

            $existingMember = ProjectTeam::where('id_project', $projectId)
                ->where('id_user', $newPmUser->id)
                ->first();

            if ($existingMember) {
                $existingMember->update([
                    'is_project_manager' => true,
                    'role_in_project' => 'pm',
                ]);
            } else {
                ProjectTeam::create([
                    'id_project' => $projectId,
                    'id_user' => $newPmUser->id,
                    'role_in_project' => 'pm',
                    'is_project_manager' => true,
                ]);
            }

            $projectUpdate = [];
            if (Schema::hasColumn('projects', 'id_project_manager')) {
                $projectUpdate['id_project_manager'] = $newPmUser->id;
            }
            if (Schema::hasColumn('projects', 'project_manager')) {
                $projectUpdate['project_manager'] = $newPmUser->name;
            }
            if ($projectUpdate !== []) {
                $project->update($projectUpdate);
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Project Manager berhasil diperbarui.',
                'data' => [
                    'id_project' => $project->id_project,
                    'id_project_manager' => $newPmUser->id,
                    'project_manager' => $newPmUser->name,
                ],
            ], 200);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memperbarui Project Manager.',
                'errors' => config('app.debug') ? ['exception' => $e->getMessage()] : [],
            ], 500);
        }
    }

    /**
     * Daftar karyawan untuk dipilih direktur sebagai PM.
     */
    public function getEmployeesForPm(Request $request)
    {
        // PM bersifat per proyek, jadi karyawan boleh jadi PM di banyak proyek.
        $users = User::where('role', 'karyawan')
            ->select('id', 'name', 'email')
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar karyawan untuk dipilih sebagai PM',
            'data' => $users,
        ], 200);
    }

    /**
     * PM menugaskan karyawan ke proyek.
     */
    public function assignMembers(Request $request, $projectId)
    {
        $validator = Validator::make($request->all(), [
            'members' => 'required|array',
            'members.*' => 'uuid|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $project = Project::find($projectId);
        if (!$project) {
            return response()->json([
                'status' => 'error',
                'message' => 'Project not found',
            ], 404);
        }

        $userId = $request->user()->id;
        if (! ProjectAccess::isPmOfProject($userId, $projectId)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya PM proyek yang dapat menugaskan anggota.',
            ], 403);
        }

        $memberIds = array_unique($request->input('members'));
        $existing = ProjectTeam::where('id_project', $projectId)->pluck('id_user')->toArray();
        $toAdd = array_diff($memberIds, $existing);

        foreach ($toAdd as $idUser) {
            $user = User::find($idUser);
            if (!$user || !$this->userCanJoinProjectAsMember($user)) {
                continue;
            }
            ProjectTeam::create([
                'id_project' => $projectId,
                'id_user' => $idUser,
                'role_in_project' => 'member',
                'is_project_manager' => false,
            ]);
        }

        $project->load(['projectTeams.user:id,name,email']);
        return response()->json([
            'status' => 'success',
            'message' => 'Anggota proyek berhasil diperbarui.',
            'data' => $project->projectTeams->map(fn ($pt) => [
                'id_project_team' => $pt->id_project_team,
                'id_user' => $pt->id_user,
                'name' => $pt->user?->name,
                'email' => $pt->user?->email,
                'role_in_project' => $pt->role_in_project,
                'is_project_manager' => $pt->is_project_manager,
            ]),
        ], 200);
    }

    /**
     * Daftar karyawan/PM untuk PM pilih ditugaskan ke proyek (yang belum ada di project_team proyek ini).
     * Boleh sudah tergabung atau menjadi PM di proyek lain; yang dikecualikan hanya yang sudah ada di proyek ini.
     */
    public function getEmployeesToAssign(Request $request, $projectId)
    {
        $project = Project::find($projectId);
        if (!$project) {
            return response()->json([
                'status' => 'error',
                'message' => 'Project not found',
            ], 404);
        }

        $userId = $request->user()->id;
        if (! ProjectAccess::isPmOfProject($userId, $projectId)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Hanya PM proyek yang dapat melihat daftar karyawan untuk ditugaskan.',
            ], 403);
        }

        $alreadyInProject = ProjectTeam::where('id_project', $projectId)->pluck('id_user')->toArray();

        // Siapa pun yang belum ada di project_team proyek ini boleh ditambahkan,
        // termasuk yang sudah jadi anggota/PM di proyek lain (boleh multi-proyek).
        // Role: karyawan atau PM (varian penamaan di DB).
        $users = User::query()
            ->whereNotIn('id', $alreadyInProject)
            ->whereRaw('LOWER(TRIM(role)) IN (?, ?, ?)', ['karyawan', 'pm', 'project manager'])
            ->select('id', 'name', 'email', 'role')
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar karyawan yang dapat ditugaskan',
            'data' => $users,
        ], 200);
    }

    /**
     * User boleh ditambahkan sebagai anggota (bukan PM) proyek: karyawan atau project manager global.
     */
    protected function userCanJoinProjectAsMember(User $user): bool
    {
        $r = $this->normalizeRole($user->role ?? '');

        return in_array($r, ['karyawan', 'pm'], true);
    }

    // --- Metode lama (daily activities, HRD) ---

    public function getDailyActivities(Request $request)
    {
        $data = Project::withCount(['tasks as total_tasks'])
            ->with([
                'tasks' => function ($query) {
                    $query->select('id_task', 'id_project', 'name', 'description', 'deadline', 'status');
                }
            ])
            ->get()
            ->map(function ($project) {
                return [
                    'id_project' => $project->id_project,
                    'date' => $project->created_at->toDateString(),
                    'tasks' => $project->tasks->map(function ($task) {
                        return [
                            'id_task' => $task->id_task,
                            'name' => $task->name,
                            'description' => $task->description,
                            'status' => $task->status,
                            'deadline' => $task->deadline,
                        ];
                    })
                ];
            });

        return response()->json([
            'status' => 'success',
            'message' => 'Project data retrieved successfully',
            'data' => $data,
        ], 200);
    }

    public function dailyActivitiesDirector(Request $request)
    {
        return $this->getDailyActivities($request);
    }

    public function DetailDailyActivities($projectId)
    {
        $project = Project::with([
            'tasks' => function ($query) {
                $query->select('id_task', 'id_project', 'id_employee', 'name', 'description', 'deadline', 'status');
            }
        ])
            ->where('id_project', $projectId)
            ->first();

        if (!$project) {
            return response()->json([
                'status' => 'error',
                'message' => 'Project not found',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Project data retrieved successfully',
            'data' => $project,
        ], 200);
    }

    public function dailyActivities(Request $request)
    {
        $data = Project::with([
            'tasks' => function ($query) {
                $query->select('id_task', 'id_project', 'id_employee', 'name', 'description', 'deadline', 'status')
                    ->whereDate('deadline', today());
            }
        ])
            ->whereHas('tasks', function ($query) {
                $query->whereDate('deadline', today());
            })
            ->get()
            ->map(function ($project) {
                return [
                    'id_project' => $project->id_project,
                    'name' => $project->name,
                    'project_manager' => $project->project_manager,
                    'status' => $project->status,
                    'daily_tasks' => $project->tasks->map(function ($task) {
                        return [
                            'id_task' => $task->id_task,
                            'name' => $task->name,
                            'description' => $task->description,
                            'status' => $task->status,
                            'deadline' => $task->deadline,
                        ];
                    })
                ];
            });

        return response()->json([
            'status' => 'success',
            'message' => 'Daily project activities retrieved successfully',
            'data' => $data,
        ], 200);
    }

    private function normalizeRole(string $role): string
    {
        $role = strtolower(trim($role));
        $map = [
            'director' => 'direktur',
            'project manager' => 'pm',
            'direktur' => 'direktur',
            'pm' => 'pm',
            'hrd' => 'hrd',
            'karyawan' => 'karyawan',
        ];
        return $map[$role] ?? $role;
    }
}
