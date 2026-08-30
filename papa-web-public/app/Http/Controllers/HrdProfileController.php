<?php

namespace App\Http\Controllers;

use App\Models\Profile as ProfileModel;
use App\Models\Rules\CompanyTax;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class HrdProfileController extends Controller
{
    public function showEmployee(Request $request)
    {
        return $this->renderView($request, 'karyawan.profile', 'profile');
    }

    public function editEmployee(Request $request)
    {
        return $this->renderView($request, 'karyawan.edit-profile', 'edit-profile');
    }

    public function updateEmployee(Request $request)
    {
        return $this->updateProfile($request, 'profile');
    }

    public function showPm(Request $request)
    {
        return $this->renderView($request, 'pm.profile', 'profile-pm');
    }

    public function editPm(Request $request)
    {
        return $this->renderView($request, 'pm.edit-profile', 'edit-profile-pm');
    }

    public function updatePm(Request $request)
    {
        return $this->updateProfile($request, 'profile-pm');
    }

    public function showDirector(Request $request)
    {
        return $this->renderView($request, 'direktur.profile', 'profile-director');
    }

    public function editDirector(Request $request)
    {
        return $this->renderView($request, 'direktur.edit-profile', 'edit-profile-director');
    }

    public function updateDirector(Request $request)
    {
        return $this->updateProfile($request, 'profile-director');
    }

    public function show(Request $request)
    {
        return $this->renderView($request, 'hrd.profile', 'profile-hrd');
    }

    public function edit(Request $request)
    {
        return $this->renderView($request, 'hrd.edit-profile', 'edit-profile-hrd');
    }

    public function update(Request $request)
    {
        return $this->updateProfile($request, 'profile-hrd');
    }

    private function renderView(Request $request, string $view, string $typeMenu)
    {
        return view($view, $this->buildViewData($request, $typeMenu));
    }

    private function updateProfile(Request $request, string $redirectRoute)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user?->id),
            ],
            'nip' => ['nullable', 'string', 'max:255'],
            'type_of_employment' => ['nullable', Rule::in(['tetap', 'freelance'])],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'birth_place' => ['nullable', 'string', 'max:255'],
            'date_of_birth' => ['nullable', 'date'],
            'nik' => ['nullable', 'string', 'max:255'],
            'npwp_number' => ['nullable', 'string', 'max:32'],
            'ptkp_status' => ['nullable', Rule::in(CompanyTax::ptkpScopeValues())],
            'phone_number' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:500'],
            'sub_district' => ['nullable', 'string', 'max:255'],
            'regency' => ['nullable', 'string', 'max:255'],
            'province' => ['nullable', 'string', 'max:255'],
            'photo' => ['nullable', 'image', 'max:4096'],
            'major' => ['nullable', 'string', 'max:255'],
            'instance' => ['nullable', 'string', 'max:255'],
            'graduation_year' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'certificate' => ['nullable', 'file', 'max:10240'],
            'field' => ['nullable', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'initial_work_year' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'final_work_year' => ['nullable', 'integer', 'min:1900', 'max:2100'],
        ]);

        $profile = ProfileModel::query()->firstOrNew(['id_user' => $user->id]);
        $existingEducation = $profile->id_last_education
            ? $this->findById('last_educations', 'ID_last_education', 'id_last_education', $profile->id_last_education)
            : null;
        $existingExperience = $profile->id_experience
            ? $this->findById('experiences', 'ID_experience', 'id_experience', $profile->id_experience)
            : null;

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ])->save();

        $resolvedPtkpStatus = CompanyTax::normalizePtkpScope((string) ($validated['ptkp_status'] ?? ''));
        if ($resolvedPtkpStatus === CompanyTax::PTKP_SCOPE_ALL) {
            $resolvedPtkpStatus = CompanyTax::PTKP_SCOPE_TK0;
        }

        $profileData = [
            'id_user' => $user->id,
            'name' => $validated['name'],
            // NIP is readonly on profile edit page.
            'nip' => $profile->nip,
            // Employment type is managed by HR workflow/seeder, not user profile edit form.
            'type_of_employment' => $profile->type_of_employment,
            'gender' => $validated['gender'] ?? null,
            'address' => $validated['address'] ?? null,
            'sub_district' => $validated['sub_district'] ?? null,
            'regency' => $validated['regency'] ?? null,
            'province' => $validated['province'] ?? null,
            'birth_place' => $validated['birth_place'] ?? null,
            'date_of_birth' => $validated['date_of_birth'] ?? null,
            'nik' => $validated['nik'] ?? null,
            // NPWP is readonly on profile edit page.
            'npwp_number' => $profile->npwp_number,
            'ptkp_status' => $request->has('ptkp_status')
                ? $resolvedPtkpStatus
                : ($profile->ptkp_status ?? CompanyTax::PTKP_SCOPE_TK0),
            'phone_number' => $validated['phone_number'] ?? null,
            'photo' => $profile->photo,
        ];

        if ($request->hasFile('photo')) {
            $this->deleteStoredFile($profile->photo);
            $profileData['photo'] = $request->file('photo')->store('profile-photos', 'public');
        }

        $profile->fill($profileData);
        $profile->save();

        $educationId = $profile->id_last_education;
        $educationHasInput = $request->filled('major')
            || $request->filled('instance')
            || $request->filled('graduation_year')
            || $request->hasFile('certificate');

        if ($educationId || $educationHasInput) {
            $educationPayload = [
                'major' => $validated['major'] ?? null,
                'instance' => $validated['instance'] ?? null,
                'graduation_year' => isset($validated['graduation_year']) ? (string) $validated['graduation_year'] : null,
                'updated_at' => now(),
            ];

            if ($request->hasFile('certificate')) {
                $this->deleteStoredFile($existingEducation?->sertificate);
                $educationPayload['sertificate'] = $request->file('certificate')->store('education-certificates', 'public');
            } elseif ($existingEducation) {
                $educationPayload['sertificate'] = $existingEducation->sertificate;
            }

            if ($existingEducation) {
                $this->updateLookupRow('last_educations', 'ID_last_education', 'id_last_education', $educationId, $educationPayload);
            } else {
                $educationId = $educationId ?: (string) Str::uuid();
                DB::table('last_educations')->insert(array_merge([
                    'ID_last_education' => $educationId,
                    'created_at' => now(),
                ], $educationPayload));
            }
        }

        $experienceId = $profile->id_experience;
        $experienceHasInput = $request->filled('field')
            || $request->filled('company')
            || $request->filled('initial_work_year')
            || $request->filled('final_work_year');

        if ($experienceId || $experienceHasInput) {
            $experiencePayload = [
                'field' => $validated['field'] ?? null,
                'company' => $validated['company'] ?? null,
                'initial_work_year' => isset($validated['initial_work_year']) ? (string) $validated['initial_work_year'] : null,
                'final_work_year' => isset($validated['final_work_year']) ? (string) $validated['final_work_year'] : null,
                'updated_at' => now(),
            ];

            if ($existingExperience) {
                $this->updateLookupRow('experiences', 'ID_experience', 'id_experience', $experienceId, $experiencePayload);
            } else {
                $experienceId = $experienceId ?: (string) Str::uuid();
                DB::table('experiences')->insert(array_merge([
                    'ID_experience' => $experienceId,
                    'created_at' => now(),
                ], $experiencePayload));
            }
        }

        $profile->id_last_education = $educationId;
        $profile->id_experience = $experienceId;
        $profile->save();

        return redirect()->route($redirectRoute)->with('success', 'Profil berhasil diperbarui.');
    }

    private function buildViewData(Request $request, string $typeMenu): array
    {
        $user = $request->user();
        $user?->loadMissing('profiles');

        $profile = $user?->profiles;
        $lastEducation = $this->findById(
            table: 'last_educations',
            preferredColumn: 'id_last_education',
            fallbackColumn: 'ID_last_education',
            id: $profile?->id_last_education
        );
        $experience = $this->findById(
            table: 'experiences',
            preferredColumn: 'id_experience',
            fallbackColumn: 'ID_experience',
            id: $profile?->id_experience
        );

        return [
            'type_menu' => $typeMenu,
            'profileUser' => $user,
            'profileData' => $profile,
            'lastEducation' => $lastEducation,
            'experienceData' => $experience,
        ];
    }

    private function updateLookupRow(string $table, string $preferredColumn, string $fallbackColumn, ?string $id, array $payload): void
    {
        if (! $id) {
            return;
        }

        DB::table($table)
            ->where($preferredColumn, $id)
            ->orWhere($fallbackColumn, $id)
            ->update($payload);
    }

    private function findById(
        string $table,
        string $preferredColumn,
        string $fallbackColumn,
        ?string $id
    ): ?object {
        if (! $id) {
            return null;
        }

        return DB::table($table)
            ->where($preferredColumn, $id)
            ->orWhere($fallbackColumn, $id)
            ->first();
    }

    private function deleteStoredFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        if (Str::startsWith($path, ['http://', 'https://', 'images/'])) {
            return;
        }

        $relativePath = Str::startsWith($path, 'storage/') ? Str::after($path, 'storage/') : ltrim($path, '/');

        if ($relativePath !== '') {
            Storage::disk('public')->delete($relativePath);
        }
    }
}
