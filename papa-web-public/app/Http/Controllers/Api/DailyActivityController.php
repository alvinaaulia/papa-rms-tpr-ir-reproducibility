<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyActivity;
use App\Models\User;
use App\Support\RoleNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class DailyActivityController extends Controller
{
    /**
     * HRD/Direktur: daftar PM yang punya akun.
     */
    public function supervisorPmUsers(Request $request)
    {
        $users = User::query()
            ->whereIn('role', ['pm', 'project manager'])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar PM berhasil dimuat.',
            'data' => $users,
        ], 200);
    }

    /**
     * HRD/Direktur: riwayat kegiatan harian per PM.
     */
    public function supervisorPmHistory(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'id_user' => 'required|uuid|exists:users,id',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Parameter tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $pmUser = $this->resolvePmUser($request->query('id_user'));
        if (! $pmUser) {
            return response()->json([
                'status' => 'error',
                'message' => 'User bukan Project Manager.',
            ], 422);
        }

        $rows = $this->buildPmHistoryRows($pmUser->id, $request);

        return response()->json([
            'status' => 'success',
            'message' => 'Riwayat kegiatan harian berhasil dimuat.',
            'data' => $rows,
            'pm' => [
                'id' => $pmUser->id,
                'name' => $pmUser->name,
            ],
        ], 200);
    }

    /**
     * HRD/Direktur: detail kegiatan harian PM pada satu tanggal.
     */
    public function supervisorPmByDate(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'id_user' => 'required|uuid|exists:users,id',
            'date' => 'required|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Parameter tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $pmUser = $this->resolvePmUser($request->query('id_user'));
        if (! $pmUser) {
            return response()->json([
                'status' => 'error',
                'message' => 'User bukan Project Manager.',
            ], 422);
        }

        $date = $request->query('date');
        $activities = DailyActivity::query()
            ->where('id_user', $pmUser->id)
            ->whereDate('date', $date)
            ->orderBy('created_at')
            ->get()
            ->map(fn ($activity) => $this->formatActivityRow($activity));

        return response()->json([
            'status' => 'success',
            'message' => 'Detail kegiatan harian berhasil dimuat.',
            'data' => [
                'date' => $date,
                'date_label' => \Carbon\Carbon::parse($date)->format('d/m/Y'),
                'activities' => $activities,
                'pm' => [
                    'id' => $pmUser->id,
                    'name' => $pmUser->name,
                ],
            ],
        ], 200);
    }

    /**
     * PM: daftar tanggal yang punya kegiatan harian (user login), opsional filter rentang.
     */
    public function pmHistory(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated'], 401);
        }

        $rows = $this->buildPmHistoryRows($user->id, $request);

        return response()->json([
            'status' => 'success',
            'message' => 'Riwayat kegiatan harian berhasil dimuat.',
            'data' => $rows,
        ], 200);
    }

    protected function resolvePmUser(string $idUser): ?User
    {
        $user = User::query()->find($idUser);
        if (! $user || ! RoleNormalizer::matches($user->role, ['pm', 'project manager'])) {
            return null;
        }

        return $user;
    }

    protected function buildPmHistoryRows(string $idUser, Request $request): \Illuminate\Support\Collection
    {
        $query = DailyActivity::query()->where('id_user', $idUser);

        if ($request->filled('from_date')) {
            $query->whereDate('date', '>=', $request->input('from_date'));
        }
        if ($request->filled('to_date')) {
            $query->whereDate('date', '<=', $request->input('to_date'));
        }

        return $query
            ->selectRaw('date, COUNT(*) as total')
            ->groupBy('date')
            ->orderByDesc('date')
            ->get()
            ->map(function ($row) {
                $date = $row->date;
                $carbon = $date instanceof \Carbon\Carbon ? $date : \Carbon\Carbon::parse($date);

                return [
                    'date' => $carbon->format('Y-m-d'),
                    'date_label' => $carbon->format('d/m/Y'),
                    'total' => (int) $row->total,
                ];
            })
            ->values();
    }

    /**
     * PM: semua kegiatan pada satu tanggal (user login).
     */
    public function pmByDate(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated'], 401);
        }

        $validator = Validator::make($request->query(), [
            'date' => 'required|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tanggal wajib diisi.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $date = $request->query('date');
        $activities = DailyActivity::query()
            ->where('id_user', $user->id)
            ->whereDate('date', $date)
            ->orderBy('created_at')
            ->get()
            ->map(fn ($activity) => $this->formatActivityRow($activity));

        return response()->json([
            'status' => 'success',
            'message' => 'Detail kegiatan harian berhasil dimuat.',
            'data' => [
                'date' => $date,
                'date_label' => \Carbon\Carbon::parse($date)->format('d/m/Y'),
                'activities' => $activities,
            ],
        ], 200);
    }

    protected function formatActivityRow(DailyActivity $activity): array
    {
        $priority = '';
        $description = (string) $activity->description;
        if (preg_match('/^\[([^\]]+)\]\s*(.*)$/s', $description, $m)) {
            $priority = strtolower($m[1]);
            $description = $m[2];
        }

        return [
            'id' => $activity->id,
            'id_user' => $activity->id_user,
            'name' => $activity->name,
            'description' => $description,
            'priority' => $priority,
            'date' => $activity->date?->format('Y-m-d'),
            'date_label' => $activity->date?->format('d/m/Y'),
            'created_at' => $activity->created_at,
            'updated_at' => $activity->updated_at,
        ];
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = DailyActivity::with(['user']);
        if ($user) {
            $query->where('id_user', $user->id);
        }

        $data = $query->get()
            ->map(function ($activity) {
                return [
                    'id' => $activity->id,
                    'id_user' => $activity->id_user,
                    'name' => $activity->name,
                    'description' => $activity->description,
                    'created_at' => $activity->created_at,
                    'updated_at' => $activity->updated_at,
                    'user' => $activity->user ? [
                        'id' => $activity->user->id,
                        'name' => $activity->user->name,
                        'email' => $activity->user->email,
                    ] : null
                ];
            });

        return response()->json([
            'status' => 'success',
            'message' => 'Daily activities data retrieved successfully',
            'data' => $data,
        ], 200);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthenticated',
            ], 401);
        }

        $validator = Validator::make($request->all(), [
            'id_user' => 'sometimes|uuid|exists:users,id',
            'name' => 'required|string|max:150',
            'description' => 'required|string',
            'date' => 'required|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $idUser = $request->input('id_user', $user->id);
        if ((string) $idUser !== (string) $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tidak diizinkan menyimpan kegiatan untuk user lain.',
            ], 403);
        }

        $activity = DailyActivity::create([
            'id_user' => $idUser,
            'name' => $request->input('name'),
            'description' => $request->input('description'),
            'date' => $request->input('date'),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Daily activity created successfully',
            'data' => $activity,
        ], 201);
    }

    public function show(Request $request, $id)
    {
        $activity = DailyActivity::with(['user'])
            ->where('id', $id)
            ->first();

        if (!$activity) {
            return response()->json([
                'status' => 'error',
                'message' => 'Daily activity not found',
            ], 404);
        }

        $user = $request->user();
        if ($user && (string) $activity->id_user !== (string) $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Akses ditolak.',
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Daily activity data retrieved successfully',
            'data' => array_merge($this->formatActivityRow($activity), [
                'user' => $activity->user ? [
                    'id' => $activity->user->id,
                    'name' => $activity->user->name,
                    'email' => $activity->user->email,
                ] : null,
            ]),
        ], 200);
    }

    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'id_user' => 'sometimes|uuid|exists:users,id',
            'name' => 'sometimes|string|max:150',
            'description' => 'sometimes|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $activity = DailyActivity::find($id);

        if (!$activity) {
            return response()->json([
                'status' => 'error',
                'message' => 'Daily activity not found',
            ], 404);
        }

        $activity->update($request->only(['id_user', 'name', 'description']));

        return response()->json([
            'status' => 'success',
            'message' => 'Daily activity updated successfully',
            'data' => $activity,
        ], 200);
    }

    public function destroy($id)
    {
        $activity = DailyActivity::find($id);

        if (!$activity) {
            return response()->json([
                'status' => 'error',
                'message' => 'Daily activity not found',
            ], 404);
        }

        $activity->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Daily activity deleted successfully',
        ], 200);
    }

    //employee daily activities
    public function EmployeeListDaily(Request $request)
    {
        $data = DailyActivity::with(['user'])
            ->get()
            ->map(function ($activity) {
                return [
                    'id' => $activity->id,
                    'id_user' => $activity->id_user,
                    'name' => $activity->name,
                    'description' => $activity->description,
                    'created_at' => $activity->created_at,
                    'updated_at' => $activity->updated_at,
                    'user' => $activity->user ? [
                        'id' => $activity->user->id,
                        'name' => $activity->user->name,
                        'email' => $activity->user->email,
                    ] : null
                ];
            });

        return response()->json([
            'status' => 'success',
            'message' => 'Daily activities data retrieved successfully',
            'data' => $data,
        ], 200);
    }

    public function EmployeeDailyDetail($id)
    {
        $activity = DailyActivity::with(['user'])
            ->where('id', $id)
            ->first();

        if (!$activity) {
            return response()->json([
                'status' => 'error',
                'message' => 'Daily activity not found',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Daily activity data retrieved successfully',
            'data' => [
                'id' => $activity->id,
                'id_user' => $activity->id_user,
                'name' => $activity->name,
                'description' => $activity->description,
                'created_at' => $activity->created_at,
                'updated_at' => $activity->updated_at,
                'user' => $activity->user ? [
                    'id' => $activity->user->id,
                    'name' => $activity->user->name,
                    'email' => $activity->user->email,
                ] : null
            ],
        ], 200);
    }
}
