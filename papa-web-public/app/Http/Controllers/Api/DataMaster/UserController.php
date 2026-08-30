<?php

namespace App\Http\Controllers\Api\DataMaster;

use App\Models\Contract;
use App\Models\DailyActivity;
use App\Models\Leave;
use App\Models\MasterSalary;
use App\Models\Overtime;
use App\Models\Position;
use App\Models\Presence;
use App\Models\Profile;
use App\Models\ProjectTeam;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::query()
            ->whereIn('role', ['karyawan', 'pm', 'project manager'])
            ->with(['profiles', 'employee'])
            ->orderBy('name');

        $search = $request->input('search') ?: $request->input('search.value', '');

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')
                    ->orWhereHas('profiles', function ($pq) use ($search) {
                        $pq->where('phone_number', 'like', '%'.$search.'%')
                            ->orWhere('address', 'like', '%'.$search.'%')
                            ->orWhere('nip', 'like', '%'.$search.'%');
                    });
            });
        }

        // Filter by specific employee (user ID)
        if ($request->filled('employee')) {
            $query->where('id', $request->input('employee'));
        }

        // Filter by date range on created_at
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->input('start_date'));
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->input('end_date'));
        }

        $perPage = min(max((int) $request->input('per_page', 10), 5), 50);
        $paginator = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Employee data retrieved successfully',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ], 200);
    }

    public function show($UserId)
    {
        $data = User::where('id', $UserId)->with(['profiles', 'employee'])->first();

        if (!$data) {
            return response()->json([
                'status' => 'error',
                'message' => 'Employee not found',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Employee data retrieved successfully',
            'data' => $data,
        ], 200);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'role' => 'required|in:karyawan,project manager',
        ], [
            'name.required' => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar.',
            'role.required' => 'Role wajib dipilih.',
            'role.in' => 'Role tidak valid.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = User::create([
            'role' => $request->input('role'),
            'name' => $request->input('name'),
            'email' => $request->input('email'),
            'password' => Hash::make(12345678),
        ]);

        Profile::create([
            'id_user' => $user->id,
            'name' => $user->name,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Employee created successfully',
            'data' => $user
        ], 201);
    }

    public function update(Request $request, $userId)
    {
        $data = User::where('id', $userId)->with('profiles')->first();

        if (!$data) {
            return response()->json([
                'status' => 'error',
                'message' => 'Employee not found',
            ], 404);
        }

        $authUser = $request->user();
        $isSelf = $authUser && (string) $authUser->id === (string) $userId;

        if (! $isSelf && $authUser && ! $authUser->hasRole('hrd', 'direktur', 'director')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden',
            ], 403);
        }

        // Prevent role escalation: only direktur can assign direktur/director roles
        $allowedRoles = ['karyawan', 'project manager', 'hrd', 'pm'];
        if ($authUser && $authUser->hasRole('direktur', 'director')) {
            $allowedRoles = array_merge($allowedRoles, ['direktur', 'director']);
        }

        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,' . $userId,
            'role' => 'sometimes|required|in:' . implode(',', $allowedRoles),
            'phone_number' => 'sometimes|nullable|string|max:20',
            'address' => 'sometimes|nullable|string|max:500',
        ];

        if ($request->filled('password')) {
            $rules['password'] = [
                'required',
                'string',
                'confirmed',
                PasswordRule::min(8)->mixedCase()->numbers()->symbols(),
            ];

            if ($isSelf) {
                $rules['current_password'] = ['required', 'string'];
            }
        }

        $validator = Validator::make($request->all(), $rules, [
            'current_password.required' => 'Password saat ini wajib diisi.',
            'password.required' => 'Password baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi password tidak sama.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        if ($request->filled('password') && $isSelf) {
            if (! Hash::check($request->input('current_password'), $data->password)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Validation failed',
                    'errors' => [
                        'current_password' => ['Password saat ini tidak sesuai.'],
                    ],
                ], 422);
            }
        }

        $userPayload = [
            'name' => $validated['name'],
            'email' => $validated['email'],
        ];

        if (isset($validated['role'])) {
            $userPayload['role'] = $validated['role'];
        }

        if ($request->filled('password')) {
            $userPayload['password'] = $validated['password'];
        }

        $data->update($userPayload);

        if ($data->profiles) {
            $profilePayload = array_filter([
                'phone_number' => $request->input('phone_number'),
                'address' => $request->input('address'),
            ], fn ($value) => $value !== null);

            if ($profilePayload !== []) {
                $data->profiles->update($profilePayload);
            }
        }

        $data->refresh()->load('profiles');

        return response()->json([
            'status' => 'success',
            'message' => $request->filled('password')
                ? 'Data karyawan dan password berhasil diperbarui'
                : 'Employee updated successfully',
            'data' => $data,
        ], 200);
    }

    /**
     * Ubah password user (HRD reset tanpa current_password, atau user sendiri dengan current_password).
     */
    public function updatePassword(Request $request, $userId)
    {
        $data = User::where('id', $userId)->first();

        if (!$data) {
            return response()->json([
                'status' => 'error',
                'message' => 'Employee not found',
            ], 404);
        }

        $authUser = $request->user();
        $isSelf = $authUser && (string) $authUser->id === (string) $userId;

        $rules = [
            'password' => [
                'required',
                'string',
                'confirmed',
                PasswordRule::min(8)->mixedCase()->numbers()->symbols(),
            ],
        ];

        if ($isSelf) {
            $rules['current_password'] = ['required', 'string'];
        }

        $validator = Validator::make($request->all(), $rules, [
            'current_password.required' => 'Password saat ini wajib diisi.',
            'password.required' => 'Password baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi password tidak sama.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if (! $isSelf && $authUser && ! $authUser->hasRole('hrd', 'direktur', 'director')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden',
            ], 403);
        }

        $validated = $validator->validated();

        if ($isSelf && ! Hash::check($request->input('current_password'), $data->password)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => [
                    'current_password' => ['Password saat ini tidak sesuai.'],
                ],
            ], 422);
        }

        $data->forceFill([
            'password' => $validated['password'],
        ])->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Password berhasil diperbarui',
        ], 200);
    }

    public function destroy(Request $request, $id)
    {
        $authUser = $request->user();

        // Authorization: only HRD, direktur, or director can delete employees
        if (! $authUser || ! $authUser->hasRole('hrd', 'direktur', 'director')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden. Anda tidak memiliki izin untuk menghapus karyawan.',
            ], 403);
        }

        try {
            DB::beginTransaction();

            $user = User::find($id);

            if (!$user) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Employee not found',
                ], 404);
            }

            // Prevent deleting yourself
            if ($authUser && (string) $authUser->id === (string) $id) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Anda tidak dapat menghapus akun sendiri.',
                ], 422);
            }

            $userData = [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email
            ];

            // Cleanup related data that doesn't have ON DELETE CASCADE
            DailyActivity::where('id_user', $user->id)->delete();
            Leave::where('id_user', $user->id)->delete();
            Contract::where('id_user', $user->id)->delete();
            Position::where('id_user', $user->id)->delete();
            Presence::where('id_user', $user->id)->delete();
            MasterSalary::where('id_user', $user->id)->delete();
            Overtime::where('id_user', $user->id)->delete();
            ProjectTeam::where('id_user', $user->id)->delete();

            // Profile & Employee have ON DELETE CASCADE, but delete profile explicitly as safety
            if ($user->profiles) {
                $user->profiles()->delete();
            }

            $user->delete();

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Employee deleted successfully',
                'data' => $userData
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to delete employee',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
