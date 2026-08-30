<?php

namespace App\Http\Controllers\Rules;

use App\Http\Controllers\Controller;
use App\Models\Rules\SalaryComponent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Rules\RuleVersion;
use App\Services\AuditLogger;


class SalaryComponentController extends Controller
{
    public function index(Request $request)
    {
        $status = strtolower((string) $request->query('status', 'all'));
        $search = trim((string) $request->query('search', ''));

        $query = SalaryComponent::withCount('ruleVersions');

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('component_code', 'like', '%' . $search . '%')
                    ->orWhere('component_name', 'like', '%' . $search . '%')
                    ->orWhere('description', 'like', '%' . $search . '%');
            });
        }

        $components = $query
            ->orderBy('component_code')
            ->paginate(10)
            ->withQueryString();

        return view('rules.components.salary-components', [
            'components' => $components,
            'filters' => [
                'status' => $status,
                'search' => $search,
            ],
        ]);
    }
    public function showView(SalaryComponent $component)
    {
        $component->loadCount('ruleVersions');

        $ruleVersions = $component->ruleVersions()
            ->with(['rule:id,name'])
            ->select('rule_versions.*')
            ->orderByDesc('updated_at')
            ->get()
            ->unique('id')
            ->values();

        $ruleStats = [
            'total' => $ruleVersions->count(),
            'active' => $ruleVersions->where('status', RuleVersion::STATUS_ACTIVE)->count(),
            'approved' => $ruleVersions->where('approval_status', RuleVersion::APPROVAL_APPROVED)->count(),
        ];

        return view('rules.components.detail-components', [
            'component' => $component,
            'ruleVersions' => $ruleVersions,
            'ruleStats' => $ruleStats,
        ]);
    }

    public function editView(SalaryComponent $component)
    {
        $component->loadCount('ruleVersions');
        $isUsed = (($component->rule_versions_count ?? 0) > 0);

        $components = SalaryComponent::query()
            ->where('component_id', '!=', $component->component_id)
            ->orderByDesc('created_at')
            ->orderBy('component_code')
            ->get([
                'component_id',
                'component_code',
                'component_name',
                'is_active',
            ]);

        return view('rules.components.edit-components', [
            'component' => $component,
            'components' => $components,
            'isUsed' => $isUsed,
            'type_menu' => 'salary-components',
        ]);
    }
    public function store(Request $request)
    {
        $request->merge([
            'component_code' => strtoupper(trim((string) $request->input('component_code', ''))),
        ]);

        $data = $request->validate([
            'component_code' => ['required', 'string', 'max:50', 'regex:/^[A-Z][A-Z0-9_]*$/', 'unique:salary_components,component_code'],
            'component_name' => ['required', 'string', 'max:150'],
            'component_type' => ['required', 'in:EARNING,DEDUCTION'],
            'description' => ['nullable', 'string', 'max:300'],
            'is_taxable' => ['nullable', 'boolean'],
        ], [
            'component_code.regex' => 'Kode komponen harus diawali huruf dan hanya boleh berisi huruf besar, angka, atau underscore (_).',
            'description.max' => 'Deskripsi maksimal 300 karakter.',
        ]);

        $data['component_code'] = strtoupper(trim($data['component_code']));

        $component = SalaryComponent::create([
            'component_code' => $data['component_code'],
            'component_name' => $data['component_name'],
            'component_type' => $data['component_type'],
            'description' => $data['description'] ?? null,
            'is_taxable' => $data['is_taxable'] ?? false,
            'is_active' => true,
        ]);

        AuditLogger::log(
            $request,
            'COMPONENT_CREATE',
            null,
            null,
            ['component' => $component->toArray()],
            "Created salary component {$component->component_code}"
        );

        return response()->json([
            'message' => 'Component created',
            'data' => $component
        ], 201);
    }

    public function show(SalaryComponent $component)
    {
        $component->loadCount('ruleVersions');
        $isUsed = $component->rule_versions_count > 0;
        $component->setAttribute('is_used', $isUsed);
        $component->setAttribute('can_edit', !$isUsed);

        return $component;
    }

    public function update(Request $request, SalaryComponent $component)
    {
        if ($request->has('component_code')) {
            $request->merge([
                'component_code' => strtoupper(trim((string) $request->input('component_code'))),
            ]);
        }

        $data = $request->validate([
            'component_code' => ['sometimes', 'string', 'max:50', 'regex:/^[A-Z][A-Z0-9_]*$/', 'unique:salary_components,component_code,' . $component->component_id . ',component_id'],
            'component_name' => ['sometimes', 'string', 'max:150'],
            'component_type' => ['sometimes', 'in:EARNING,DEDUCTION'],
            'description' => ['nullable', 'string', 'max:300'],
            'is_taxable' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'component_code.regex' => 'Kode komponen harus diawali huruf dan hanya boleh berisi huruf besar, angka, atau underscore (_).',
            'description.max' => 'Deskripsi maksimal 300 karakter.',
        ]);

        if (isset($data['component_code'])) {
            $data['component_code'] = strtoupper(trim($data['component_code']));
        }

        $isUsed = $this->isComponentUsed($component);
        $editableFields = ['component_code', 'component_name', 'component_type', 'description', 'is_taxable'];
        $editableChangeRequested = false;

        foreach ($editableFields as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }

            $incomingValue = $data[$field];
            $currentValue = $component->{$field};

            if (is_bool($currentValue) || is_bool($incomingValue)) {
                if ((bool) $incomingValue !== (bool) $currentValue) {
                    $editableChangeRequested = true;
                    break;
                }

                continue;
            }

            if ((string) $incomingValue !== (string) $currentValue) {
                $editableChangeRequested = true;
                break;
            }
        }

        if ($isUsed && $editableChangeRequested) {
            return response()->json([
                'message' => 'Komponen sudah digunakan, data komponen tidak bisa diedit. Hanya status aktif/non-aktif yang dapat diubah.',
                'component' => $component,
                'is_used' => true,
            ], 422);
        }

        $wasActive = (bool) $component->is_active;

        return DB::transaction(function () use ($request, $component, $data, $wasActive, $isUsed) {

            $beforeComponent = $component->toArray();

            $component->update($data);
            $component->refresh();

            $afterComponent = $component->toArray();

            AuditLogger::log(
                $request,
                'COMPONENT_UPDATE',
                null, // rule_version_id tidak relevan untuk component
                ['component' => $beforeComponent],
                ['component' => $afterComponent],
                "Updated salary component {$component->component_code}"
            );

            // ===== logic auto-inactivate rules kalau komponen jadi nonaktif =====
            $incomingIsActive = array_key_exists('is_active', $data)
                ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                : null;

            $nowInactive = $wasActive === true
                && array_key_exists('is_active', $data)
                && $incomingIsActive === false;

            $affectedRuleVersions = [];

            if ($nowInactive) {

                $ruleVersionIds = DB::table('rule_version_components')
                    ->where('component_id', $component->component_id)
                    ->pluck('rule_version_id')
                    ->unique()
                    ->values()
                    ->all();

                if (!empty($ruleVersionIds)) {

                    $activeBefore = RuleVersion::whereIn('id', $ruleVersionIds)
                        ->where('status', RuleVersion::STATUS_ACTIVE)
                        ->pluck('id')
                        ->all();

                    if (!empty($activeBefore)) {
                        RuleVersion::whereIn('id', $activeBefore)->update([
                            'status' => RuleVersion::STATUS_INACTIVE,
                            'updated_at' => now(),
                        ]);

                        $affectedRuleVersions = RuleVersion::whereIn('id', $activeBefore)
                            ->get(['id', 'rule_id', 'version', 'status'])
                            ->toArray();

                        AuditLogger::log(
                            $request,
                            'AUTO_RULE_INACTIVATE_BY_COMPONENT',
                            null,
                            [
                                'component_id' => $component->component_id,
                                'component_code' => $component->component_code,
                                'reason' => 'component disabled',
                            ],
                            [
                                'inactivated_rule_version_ids' => $activeBefore
                            ],
                            "Auto-inactivated ACTIVE rule versions due to component disabled"
                        );
                    }
                }
            }

            return response()->json([
                'message' => 'Component updated',
                'component' => $component,
                'is_used' => $isUsed,
                'can_edit' => !$isUsed,
                'auto_inactivated_rule_versions' => $affectedRuleVersions,
            ]);
        });
    }
    public function disable(Request $request, SalaryComponent $component)
    {
        return DB::transaction(function () use ($request, $component) {
            $before = $component->toArray();

            $component->update(['is_active' => false]);
            $component->refresh();

            $ruleVersionIds = DB::table('rule_version_components')
                ->where('component_id', $component->component_id)
                ->pluck('rule_version_id')
                ->unique()
                ->values()
                ->all();

            $activeBefore = [];
            $affectedRuleVersions = [];

            if (!empty($ruleVersionIds)) {
                $activeBefore = RuleVersion::whereIn('id', $ruleVersionIds)
                    ->where('status', RuleVersion::STATUS_ACTIVE)
                    ->pluck('id')
                    ->all();

                if (!empty($activeBefore)) {
                    RuleVersion::whereIn('id', $activeBefore)->update([
                        'status' => RuleVersion::STATUS_INACTIVE,
                        'updated_at' => now(),
                    ]);

                    $affectedRuleVersions = RuleVersion::whereIn('id', $activeBefore)
                        ->get(['id', 'rule_id', 'version', 'status'])
                        ->toArray();
                }
            }

            AuditLogger::log(
                $request,
                'COMPONENT_DISABLE',
                null,
                ['component' => $before],
                [
                    'component' => $component->toArray(),
                    'auto_inactivated_rule_version_ids' => $activeBefore,
                ],
                "Disabled salary component {$component->component_code}"
            );

            if (!empty($activeBefore)) {
                AuditLogger::log(
                    $request,
                    'AUTO_RULE_INACTIVATE_BY_COMPONENT',
                    null,
                    [
                        'component_id' => $component->component_id,
                        'component_code' => $component->component_code,
                        'reason' => 'component disabled via disable endpoint',
                    ],
                    [
                        'inactivated_rule_version_ids' => $activeBefore,
                    ],
                    "Auto-inactivated ACTIVE rule versions due to component disabled"
                );
            }

            return response()->json([
                'message' => 'Component disabled',
                'component' => $component,
                'auto_inactivated_rule_versions' => $affectedRuleVersions,
            ]);
        });
    }
    public function activate(Request $request, SalaryComponent $component)
    {
        if ((bool) $component->is_active === true) {
            return response()->json([
                'message' => 'Component already active',
                'component' => $component
            ], 200);
        }

        $before = $component->toArray();

        $component->update(['is_active' => true]);
        $component->refresh();

        AuditLogger::log(
            $request,
            'COMPONENT_ACTIVATE',
            null,
            ['component' => $before],
            ['component' => $component->toArray()],
            "Activated salary component {$component->component_code}"
        );

        return response()->json([
            'message' => 'Component activated',
            'component' => $component
        ], 200);
    }

    private function isComponentUsed(SalaryComponent $component): bool
    {
        return DB::table('rule_version_components')
            ->where('component_id', $component->component_id)
            ->exists();
    }
}
