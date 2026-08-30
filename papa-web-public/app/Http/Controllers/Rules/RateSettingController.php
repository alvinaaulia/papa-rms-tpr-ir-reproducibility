<?php

namespace App\Http\Controllers\Rules;

use App\Http\Controllers\Controller;
use App\Models\Rules\PayrollRateKeyCatalog;
use App\Models\Rules\PayrollRateSetting;
use App\Models\Rules\RuleVersion;
use App\Services\AuditLogger;
use App\Services\PayrollConfigurationExpiryService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RateSettingController extends Controller
{
    public function __construct(private readonly PayrollConfigurationExpiryService $expiryService)
    {
    }

    public function index()
    {
        $this->expiryService->expireExpiredConfigurations();

        $usedRateKeys = $this->collectUsedRateKeysInRules();
        $ratesQuery = $this->latestRateVersionsByKeyQuery();
        $this->applyRateOrdering($ratesQuery, false, 'prs');
        $rates = $ratesQuery->paginate(10, ['*'], 'rates_page');
        $rates->getCollection()->transform(function (PayrollRateSetting $rateSetting) use ($usedRateKeys) {
            $rateSetting->setAttribute(
                'is_used_in_rules',
                $this->isRateKeyUsedInRules((string) $rateSetting->rate_key, $usedRateKeys)
            );

            return $rateSetting;
        });
        $versionSnapshots = $this->buildVersionSnapshotsForPaginator($rates);

        return view('rules.rate-settings.index', [
            'rates' => $rates,
            'versionSnapshots' => $versionSnapshots,
            'summary' => $this->summaryCounts(),
            'rateOptions' => PayrollRateSetting::availableKeyOptions(),
            'type_menu' => 'rate-settings',
        ]);
    }

    public function directorIndex()
    {
        $this->expiryService->expireExpiredConfigurations();

        $ratesQuery = $this->latestRateVersionsByKeyQuery()
            ->whereIn('approval_status', [
                PayrollRateSetting::APPROVAL_APPROVED,
                PayrollRateSetting::APPROVAL_REJECTED,
            ]);
        $this->applyRateOrdering($ratesQuery, false, 'prs');
        $rates = $ratesQuery->paginate(10, ['*'], 'rates_page');

        $pendingRatesQuery = $this->latestRateVersionsByKeyQuery()
            ->where('approval_status', PayrollRateSetting::APPROVAL_PENDING);
        $this->applyRateOrdering($pendingRatesQuery, true, 'prs');
        $pendingRates = $pendingRatesQuery->paginate(10, ['*'], 'pending_page');

        $versionSnapshots = $this->buildVersionSnapshotsForPaginators([$rates, $pendingRates]);

        return view('rules.rate-settings.director-index', [
            'rates' => $rates,
            'pendingRates' => $pendingRates,
            'versionSnapshots' => $versionSnapshots,
            'summary' => $this->summaryCounts(),
            'rateOptions' => PayrollRateSetting::availableKeyOptions(),
            'type_menu' => 'director-rate-settings',
        ]);
    }

    public function create(Request $request)
    {
        $this->expiryService->expireExpiredConfigurations();

        $prefill = [];
        $sourceRateSettingId = (int) $request->query('source_rate_setting_id', 0);

        if ($sourceRateSettingId > 0) {
            $sourceRateSetting = PayrollRateSetting::query()->find($sourceRateSettingId);

            if (!$sourceRateSetting) {
                return redirect()
                    ->route('hrd.rate-settings')
                    ->with('error', 'Master tarif sumber tidak ditemukan.');
            }

            if ($sourceRateSetting->approval_status !== PayrollRateSetting::APPROVAL_APPROVED) {
                return redirect()
                    ->route('hrd.rate-settings.detail', $sourceRateSetting)
                    ->with('error', 'Versi baru hanya dapat dibuat dari master tarif yang sudah approved.');
            }

            // data untuk prefill form agar user tidak perlu mengisi ulang semua field
            $prefill = [
                'source_rate_setting_id' => $sourceRateSetting->rate_setting_id,
                'source_version' => $sourceRateSetting->version,
                'rate_key' => $sourceRateSetting->rate_key,
                'rate_name' => $sourceRateSetting->rate_name,
                'rate_value' => $sourceRateSetting->rate_value,
                'rate_type' => $sourceRateSetting->rate_type,
                'unit' => $sourceRateSetting->unit,
                'effective_date' => $sourceRateSetting->effective_date?->format('Y-m-d'),
                'end_date' => $sourceRateSetting->end_date?->format('Y-m-d'),
                'description' => $sourceRateSetting->description,
            ];
        }

        return view('rules.rate-settings.add-rate-setting', [
            'rateOptions' => PayrollRateSetting::availableKeyOptions(),
            'unitOptions' => PayrollRateSetting::unitOptions(),
            'rateTypeOptions' => PayrollRateSetting::rateTypeOptions(),
            'prefill' => $prefill,
            'type_menu' => 'rate-settings',
        ]);
    }

    public function showView(PayrollRateSetting $rateSetting)
    {
        $this->expiryService->expireExpiredConfigurations();
        $rateSetting->refresh();

        $versionHistory = $this->buildRateVersionHistory((string) $rateSetting->rate_key);

        return view('rules.rate-settings.detail-rate-setting', [
            'rateSetting' => $rateSetting,
            'versionHistory' => $versionHistory,
            'currentActiveVersion' => PayrollRateSetting::currentForKey((string) $rateSetting->rate_key),
            'isUsedInRules' => $this->isRateSettingUsedInRules($rateSetting),
            'rateOptions' => PayrollRateSetting::availableKeyOptions(),
            'type_menu' => 'rate-settings',
        ]);
    }

    public function editView(PayrollRateSetting $rateSetting)
    {
        if ($rateSetting->approval_status === PayrollRateSetting::APPROVAL_PENDING) {
            return redirect()
                ->route('hrd.rate-settings.detail', $rateSetting)
                ->with('error', 'Tarif sedang menunggu approval direktur dan tidak dapat diedit.');
        }

        if ($rateSetting->approval_status === PayrollRateSetting::APPROVAL_APPROVED) {
            return redirect()
                ->route('hrd.rate-settings.detail', $rateSetting)
                ->with('error', 'Tarif yang sudah approved tidak dapat diedit. Gunakan Buat Versi Baru.');
        }

        return view('rules.rate-settings.repair-rate-setting', [
            'rateSetting' => $rateSetting,
            'rateOptions' => PayrollRateSetting::availableKeyOptions(),
            'unitOptions' => PayrollRateSetting::unitOptions(),
            'rateTypeOptions' => PayrollRateSetting::rateTypeOptions(),
            'isEditMode' => true,
            'type_menu' => 'rate-settings',
        ]);
    }

    public function repairView(PayrollRateSetting $rateSetting)
    {
        if ($rateSetting->approval_status !== PayrollRateSetting::APPROVAL_REJECTED) {
            return redirect()
                ->route('hrd.rate-settings.detail', $rateSetting)
                ->with('error', 'Halaman perbaikan hanya untuk tarif yang ditolak direktur.');
        }

        return view('rules.rate-settings.repair-rate-setting', [
            'rateSetting' => $rateSetting,
            'rateOptions' => PayrollRateSetting::availableKeyOptions(),
            'unitOptions' => PayrollRateSetting::unitOptions(),
            'rateTypeOptions' => PayrollRateSetting::rateTypeOptions(),
            'type_menu' => 'rate-settings',
        ]);
    }

    public function directorShow(PayrollRateSetting $rateSetting)
    {
        $this->expiryService->expireExpiredConfigurations();
        $rateSetting->refresh();

        $versionHistory = $this->buildRateVersionHistory((string) $rateSetting->rate_key);

        return view('rules.rate-settings.director-detail', [
            'rateSetting' => $rateSetting,
            'versionHistory' => $versionHistory,
            'currentActiveVersion' => PayrollRateSetting::currentForKey((string) $rateSetting->rate_key),
            'rateOptions' => PayrollRateSetting::availableKeyOptions(),
            'type_menu' => 'director-rate-settings',
        ]);
    }

    // menyimpan master tarif baru sebagai draft, dengan validasi bahwa jika versi baru -
    // - dibuat dari versi master yang sudah ada, maka versi sumber harus memiliki status -
    // - approved dan kode kunci yang sama
    public function store(Request $request)
    {
        $data = $this->validatePayload($request);
        $sourceRateSetting = null;

        // jika versi baru dibuat dari versi master yang sudah ada, maka versi sumber -
        // - harus memiliki status approved
        if (!empty($data['source_rate_setting_id'])) {
            $sourceRateSetting = PayrollRateSetting::query()->find((int) $data['source_rate_setting_id']);

            if (
                !$sourceRateSetting
                || $sourceRateSetting->approval_status !== PayrollRateSetting::APPROVAL_APPROVED
                || $sourceRateSetting->rate_key !== $data['rate_key']
            ) {
                throw ValidationException::withMessages([
                    'rate_key' => ['Versi baru harus berasal dari master tarif approved dengan kode kunci yang sama.'],
                ]);
            }
        }

        // membuat versi baru master tarif sebagai draft
        $rateSetting = PayrollRateSetting::createNewVersion(
            (string) $data['rate_key'],
            $data['rate_value'] ?? null,
            [
                'rate_name' => $data['rate_name'] ?? null,
                'rate_type' => $data['rate_type'] ?? null,
                'unit' => $data['unit'] ?? null,
                'effective_date' => $data['effective_date'] ?? null,
                'end_date' => $data['end_date'] ?? null,
                'effective_from' => $data['effective_date'] ?? null,
                'effective_until' => $data['end_date'] ?? null,
                'description' => $data['description'] ?? null,
                'status' => PayrollRateSetting::STATUS_DRAFT,
                'approval_status' => PayrollRateSetting::APPROVAL_DRAFT,
                'created_by' => $request->user()->id,
                'submitted_by' => null,
                'submitted_at' => null,
                'approved_by' => null,
                'approved_at' => null,
                'rejected_by' => null,
                'rejected_at' => null,
                'decision_notes' => null,
                'metadata' => [
                    'created_from' => 'hrd_rate_form',
                    'source_rate_setting_id' => $sourceRateSetting?->rate_setting_id,
                    'source_version' => $sourceRateSetting?->version,
                ],
            ]
        );

        AuditLogger::log(
            $request,
            'RATE_VERSION_CREATE',
            null,
            null,
            ['rate_setting' => $rateSetting->toArray()],
            "Created payroll rate version {$rateSetting->rate_key} v{$rateSetting->version}",
            [
                'rate_key' => $rateSetting->rate_key,
                'rate_version_id' => $rateSetting->rate_setting_id,
                'new_value' => $rateSetting->rate_value,
                'reason' => 'Rate version saved as draft by HRD.',
            ]
        );

        return response()->json([
            'message' => 'Master tarif berhasil disimpan sebagai draft.',
            'data' => $rateSetting,
            'redirect_url' => route('hrd.rate-settings.detail', $rateSetting),
        ], 201);
    }

    public function show(PayrollRateSetting $rateSetting)
    {
        return response()->json($rateSetting);
    }

    // memperbarui master tarif yang sudah ada, dengan validasi bahwa jika tarif sedang menunggu approval -
    // - direktur atau sudah approved maka tidak dapat diedit
    public function update(Request $request, PayrollRateSetting $rateSetting)
    {
        if ($rateSetting->approval_status === PayrollRateSetting::APPROVAL_PENDING) {
            return response()->json([
                'message' => 'Tarif sedang menunggu approval direktur dan tidak dapat diedit.',
            ], 409);
        }

        if ($rateSetting->approval_status === PayrollRateSetting::APPROVAL_APPROVED) {
            return response()->json([
                'message' => 'Tarif yang sudah approved tidak dapat diedit. Gunakan Buat Versi Baru.',
            ], 409);
        }

        $data = $this->validatePayload($request);
        $before = $rateSetting->toArray();
        $wasRejected = $rateSetting->approval_status === PayrollRateSetting::APPROVAL_REJECTED;

        $data['approved_by'] = null;
        $data['approved_at'] = null;
        $data['is_active'] = false;
        $data['active_rate_key'] = null;
        $data['effective_from'] = $data['effective_date'] ?? null;
        $data['effective_until'] = $data['end_date'] ?? null;
        $data['status'] = PayrollRateSetting::STATUS_DRAFT;
        $data['created_by'] = $rateSetting->created_by ?? $request->user()?->id;

        // jika tarif sebelumnya ditolak, maka status tetap REJECTED sampai user mengajukan ulang
        if ($wasRejected) {
            $data['approval_status'] = PayrollRateSetting::APPROVAL_REJECTED;
            $data['submitted_by'] = $rateSetting->submitted_by;
            $data['submitted_at'] = $rateSetting->submitted_at;
            $data['rejected_by'] = $rateSetting->rejected_by;
            $data['rejected_at'] = $rateSetting->rejected_at;
            $data['decision_notes'] = $rateSetting->decision_notes;
            $data['status'] = PayrollRateSetting::STATUS_ARCHIVED;
        } else {
            $data['approval_status'] = PayrollRateSetting::APPROVAL_DRAFT;
            $data['submitted_by'] = null;
            $data['submitted_at'] = null;
            $data['rejected_by'] = null;
            $data['rejected_at'] = null;
            $data['decision_notes'] = null;
            $data['status'] = PayrollRateSetting::STATUS_DRAFT;
        }

        // menyimpan perubahan master tarif
        $this->safeRateSettingUpdate($rateSetting, $data);
        $updatedRate = $rateSetting->fresh();

        AuditLogger::log(
            $request,
            'PAYROLL_RATE_UPDATE',
            null,
            ['rate_setting' => $before],
            ['rate_setting' => $updatedRate->toArray()],
            "Updated payroll rate {$updatedRate->rate_key}"
        );

        return response()->json([
            'message' => $wasRejected
                ? 'Perbaikan tarif berhasil disimpan. Status tetap REJECTED sampai Anda mengajukan ulang.'
                : 'Master tarif berhasil diperbarui dan dikembalikan ke draft.',
            'data' => $updatedRate,
        ]);
    }

    // mengajukan master tarif ke direktur untuk approval dengan validasi bahwa hanya tarif -
    // - draft atau rejected yang dapat diajukan
    public function submit(Request $request, PayrollRateSetting $rateSetting)
    {
        if ($rateSetting->approval_status === PayrollRateSetting::APPROVAL_PENDING) {
            return redirect()
                ->route('hrd.rate-settings.detail', $rateSetting)
                ->with('error', 'Tarif ini sudah menunggu approval direktur.');
        }

        if (!in_array($rateSetting->approval_status, [
            PayrollRateSetting::APPROVAL_DRAFT,
            PayrollRateSetting::APPROVAL_REJECTED,
        ], true)) {
            return redirect()
                ->route('hrd.rate-settings.detail', $rateSetting)
                ->with('error', 'Hanya tarif draft atau rejected yang dapat diajukan ke direktur.');
        }

        $this->assertRateHasOperationalValue($rateSetting);

        $before = $rateSetting->toArray();

        $this->safeRateSettingUpdate($rateSetting, [
            'approval_status' => PayrollRateSetting::APPROVAL_PENDING,
            'status' => PayrollRateSetting::STATUS_DRAFT,
            'submitted_by' => $request->user()->id,
            'submitted_at' => now(),
            'approved_by' => null,
            'approved_at' => null,
            'rejected_by' => null,
            'rejected_at' => null,
            'decision_notes' => null,
            'is_active' => false,
            'active_rate_key' => null,
        ]);

        AuditLogger::log(
            $request,
            'PAYROLL_RATE_SUBMIT',
            null,
            ['rate_setting' => $before],
            ['rate_setting' => $rateSetting->fresh()->toArray()],
            "Submitted payroll rate {$rateSetting->rate_key} for director approval"
        );

        return redirect()
            ->route('hrd.rate-settings.detail', $rateSetting)
            ->with('success', 'Tarif berhasil diajukan ke direktur untuk approval.');
    }

    // meng-approve master tarif oleh direktur dengan validasi bahwa hanya tarif dengan-
    // - status PENDING yang dapat di-approve, dan jika tarif dijadwalkan untuk tanggal-
    // - efektif di masa depan maka status menjadi SCHEDULED
    public function approve(Request $request, PayrollRateSetting $rateSetting)
    {
        $this->requireDirector($request);

        if ($rateSetting->approval_status !== PayrollRateSetting::APPROVAL_PENDING) {
            abort(422, 'Hanya tarif dengan status PENDING yang dapat di-approve.');
        }

        $this->assertRateHasOperationalValue($rateSetting);

        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $before = $rateSetting->toArray();
        $supersededVersions = [];
        $activatedRate = null;

        // melakukan transaksi untuk menghindari kondisi balapan (race condition) saat -
        // - mengaktifkan versi master tarif baru dan menonaktifkan versi sebelumnya
        DB::transaction(function () use ($request, $rateSetting, $data, &$supersededVersions, &$activatedRate) {
            $normalizedKey = PayrollRateSetting::normalizeRateKey((string) $rateSetting->rate_key);
            $now = PayrollRateSetting::businessNow();

            $effectiveFrom = $rateSetting->effective_from
                ?? $rateSetting->effective_date
                ?? $now->toDateString();
            $effectiveUntil = $rateSetting->effective_until
                ?? $rateSetting->end_date;
            $effectiveFromDate = Carbon::parse($effectiveFrom, PayrollRateSetting::businessTimezone())->startOfDay();
            $isScheduledForFuture = $effectiveFromDate->gt($now->copy()->startOfDay());

            $activeVersions = PayrollRateSetting::query()
                ->forKey($normalizedKey)
                ->where('rate_setting_id', '!=', $rateSetting->rate_setting_id)
                ->where('status', PayrollRateSetting::STATUS_ACTIVE)
                ->lockForUpdate()
                ->get();

            // menonaktifkan versi master tarif sebelumnya yang masih aktif, dan jika tarif-
            // dijadwalkan untuk tanggal efektif di masa depan maka versi sebelumnya akan -
            // - dijadwalkan cutoff
            foreach ($activeVersions as $activeVersion) {
                $beforeActiveVersion = $activeVersion->toArray();

                if ($isScheduledForFuture) {
                    $scheduledCutoff = $effectiveFromDate->copy()->subDay()->toDateString();
                    $currentUntil = $activeVersion->effective_until
                        ? Carbon::parse($activeVersion->effective_until)->toDateString()
                        : null;
                    $nextUntil = $currentUntil === null || $currentUntil > $scheduledCutoff
                        ? $scheduledCutoff
                        : $currentUntil;

                    $this->safeRateSettingUpdate($activeVersion, [
                        'effective_until' => $nextUntil,
                        'end_date' => $activeVersion->end_date ?? $nextUntil,
                    ]);
                } else {
                    $this->safeRateSettingUpdate($activeVersion, [
                        'status' => PayrollRateSetting::STATUS_SUPERSEDED,
                        'is_active' => false,
                        'active_rate_key' => null,
                        'effective_until' => $activeVersion->effective_until ?? $now->toDateString(),
                        'end_date' => $activeVersion->end_date ?? $now->toDateString(),
                        'superseded_by_rate_setting_id' => $rateSetting->rate_setting_id,
                    ]);
                }

                // mencatat versi master tarif yang disupersede atau dijadwalkan cutoff untuk log audit
                $supersededVersions[] = [
                    'before' => $beforeActiveVersion,
                    'after' => $activeVersion->fresh()->toArray(),
                ];
            }

            $approvedStatus = $isScheduledForFuture
                ? PayrollRateSetting::STATUS_SCHEDULED
                : PayrollRateSetting::STATUS_ACTIVE;

            // memperbarui master tarif yang di-approve oleh direktur
            $this->safeRateSettingUpdate($rateSetting, [
                'approval_status' => PayrollRateSetting::APPROVAL_APPROVED,
                'status' => $approvedStatus,
                'approved_by' => $request->user()->id,
                'approved_at' => $now,
                'rejected_by' => null,
                'rejected_at' => null,
                'decision_notes' => $data['notes'] ?? null,
                'is_active' => !$isScheduledForFuture,
                'active_rate_key' => $isScheduledForFuture ? null : $normalizedKey,
                'effective_from' => $effectiveFrom,
                'effective_date' => $rateSetting->effective_date ?? $effectiveFrom,
                'effective_until' => $effectiveUntil,
                'end_date' => $rateSetting->end_date ?? $effectiveUntil,
                'superseded_by_rate_setting_id' => null,
            ]);

            $activatedRate = $rateSetting->fresh();
        });

        // mencatat log audit untuk setiap versi master tarif yang disupersede atau dijadwalkan cutoff
        foreach ($supersededVersions as $supersededVersion) {
            $afterStatus = (string) data_get($supersededVersion, 'after.status', '');
            $isScheduledCutoff = $afterStatus === PayrollRateSetting::STATUS_ACTIVE;

            AuditLogger::log(
                $request,
                $isScheduledCutoff ? 'RATE_VERSION_SCHEDULE_CUTOFF' : 'RATE_VERSION_SUPERSEDE',
                null,
                $supersededVersion['before'],
                $supersededVersion['after'],
                $isScheduledCutoff
                    ? "Scheduled cutoff for previous active rate version for key {$rateSetting->rate_key}"
                    : "Superseded previous active rate version for key {$rateSetting->rate_key}",
                [
                    'rate_key' => $rateSetting->rate_key,
                    'rate_version_id' => data_get($supersededVersion, 'after.rate_setting_id'),
                    'old_value' => data_get($supersededVersion, 'before.rate_value'),
                    'new_value' => data_get($activatedRate, 'rate_value'),
                    'reason' => $isScheduledCutoff
                        ? 'A newer approved rate version is scheduled for a future effective date.'
                        : 'A newer approved rate version became active.',
                ]
            );
        }

        AuditLogger::log(
            $request,
            ($activatedRate?->status === PayrollRateSetting::STATUS_SCHEDULED)
                ? 'RATE_VERSION_SCHEDULE'
                : 'RATE_VERSION_ACTIVATE',
            null,
            ['rate_setting' => $before],
            ['rate_setting' => $activatedRate?->toArray()],
            ($activatedRate?->status === PayrollRateSetting::STATUS_SCHEDULED)
                ? "Director scheduled payroll rate {$rateSetting->rate_key} v{$rateSetting->version}"
                : "Director approved payroll rate {$rateSetting->rate_key} v{$rateSetting->version}",
            [
                'rate_key' => $rateSetting->rate_key,
                'rate_version_id' => $rateSetting->rate_setting_id,
                'old_value' => $before['rate_value'] ?? null,
                'new_value' => $activatedRate?->rate_value,
                'reason' => $data['notes'] ?? 'Rate version approved by director.',
            ]
        );

        return response()->json([
            'message' => $activatedRate?->status === PayrollRateSetting::STATUS_SCHEDULED
                ? 'Tarif berhasil di-approve dan dijadwalkan sesuai tanggal efektif.'
                : 'Tarif berhasil di-approve.',
            'data' => $activatedRate,
        ]);
    }

    public function approveWeb(Request $request, PayrollRateSetting $rateSetting)
    {
        $this->approve($request, $rateSetting);

        return redirect()
            ->route('director-rate-settings.detail', $rateSetting)
            ->with('success', 'Tarif berhasil di-approve.');
    }

    // menolak master tarif oleh direktur dengan validasi bahwa hanya tarif dengan-
    // - status PENDING yang dapat di-reject, dan mencatat catatan keputusan direktur
    public function reject(Request $request, PayrollRateSetting $rateSetting)
    {
        $this->requireDirector($request);

        if ($rateSetting->approval_status !== PayrollRateSetting::APPROVAL_PENDING) {
            abort(422, 'Hanya tarif dengan status PENDING yang dapat di-reject.');
        }

        $data = $request->validate([
            'notes' => ['required', 'string', 'max:1000'],
        ]);

        $before = $rateSetting->toArray();

        $this->safeRateSettingUpdate($rateSetting, [
            'approval_status' => PayrollRateSetting::APPROVAL_REJECTED,
            'status' => PayrollRateSetting::STATUS_ARCHIVED,
            'rejected_by' => $request->user()->id,
            'rejected_at' => now(),
            'approved_by' => null,
            'approved_at' => null,
            'decision_notes' => $data['notes'],
            'is_active' => false,
            'active_rate_key' => null,
        ]);

        AuditLogger::log(
            $request,
            'PAYROLL_RATE_REJECT',
            null,
            ['rate_setting' => $before],
            ['rate_setting' => $rateSetting->fresh()->toArray()],
            "Director rejected payroll rate {$rateSetting->rate_key}"
        );

        return response()->json([
            'message' => 'Tarif berhasil di-reject.',
            'data' => $rateSetting->fresh(),
        ]);
    }

    public function rejectWeb(Request $request, PayrollRateSetting $rateSetting)
    {
        $this->reject($request, $rateSetting);

        return redirect()
            ->route('director-rate-settings.detail', $rateSetting)
            ->with('success', 'Tarif berhasil di-reject.');
    }

    public function deactivateWeb(Request $request, PayrollRateSetting $rateSetting)
    {
        if ($rateSetting->approval_status !== PayrollRateSetting::APPROVAL_APPROVED) {
            return redirect()
                ->route('hrd.rate-settings.detail', $rateSetting)
                ->with('error', 'Hanya master tarif yang sudah approved yang dapat dinonaktifkan.');
        }

        if (!(bool) $rateSetting->is_active) {
            return redirect()
                ->route('hrd.rate-settings.detail', $rateSetting)
                ->with('error', 'Tarif sudah berstatus nonaktif.');
        }

        // menonaktifkan master tarif yang sudah approved, dengan validasi bahwa hanya -
        // - master tarif yang aktif yang dapat dinonaktifkan
        $before = $rateSetting->toArray();
        $this->safeRateSettingUpdate($rateSetting, [
            'is_active' => false,
            'status' => PayrollRateSetting::STATUS_INACTIVE,
            'active_rate_key' => null,
            'effective_until' => $rateSetting->effective_until ?? PayrollRateSetting::businessNow()->toDateString(),
            'end_date' => $rateSetting->end_date ?? PayrollRateSetting::businessNow()->toDateString(),
        ]);

        AuditLogger::log(
            $request,
            'RATE_VERSION_DEACTIVATE',
            null,
            ['rate_setting' => $before],
            ['rate_setting' => $rateSetting->fresh()->toArray()],
            "Deactivated payroll rate {$rateSetting->rate_key}",
            [
                'rate_key' => $rateSetting->rate_key,
                'rate_version_id' => $rateSetting->rate_setting_id,
                'old_value' => $before['rate_value'] ?? null,
                'new_value' => $rateSetting->fresh()->rate_value,
                'reason' => 'Manual deactivation from HRD.',
            ]
        );

        return redirect()
            ->route('hrd.rate-settings.detail', $rateSetting)
            ->with('success', 'Tarif berhasil dinonaktifkan.');
    }

    // mengarsipkan master tarif yang sudah approved, dengan validasi bahwa hanya master tarif -
    // - yang aktif yang dapat diarsipkan
    public function destroyWeb(Request $request, PayrollRateSetting $rateSetting)
    {
        $before = $rateSetting->toArray();
        $this->safeRateSettingUpdate($rateSetting, [
            'status' => PayrollRateSetting::STATUS_ARCHIVED,
            'is_active' => false,
            'active_rate_key' => null,
            'effective_until' => $rateSetting->effective_until ?? PayrollRateSetting::businessNow()->toDateString(),
            'end_date' => $rateSetting->end_date ?? PayrollRateSetting::businessNow()->toDateString(),
        ]);

        AuditLogger::log(
            $request,
            'RATE_VERSION_DEACTIVATE',
            null,
            ['rate_setting' => $before],
            ['rate_setting' => $rateSetting->fresh()->toArray()],
            "Archived payroll rate {$rateSetting->rate_key}",
            [
                'rate_key' => $rateSetting->rate_key,
                'rate_version_id' => $rateSetting->rate_setting_id,
                'old_value' => $before['rate_value'] ?? null,
                'new_value' => $rateSetting->fresh()->rate_value,
                'reason' => 'Archived by HRD.',
            ]
        );

        return redirect()
            ->route('hrd.rate-settings')
            ->with('success', 'Tarif berhasil diarsipkan.');
    }

    // menampilkan halaman katalog kunci tarif, dengan validasi bahwa tabel -
    // - katalog kunci tarif sudah tersedia
    public function rateKeyCatalogIndex(Request $request)
    {
        if (!$this->hasRateKeyCatalogTable()) {
            return redirect()
                ->route('hrd.rate-settings')
                ->with('error', 'Tabel katalog kunci tarif belum tersedia. Jalankan migration terbaru terlebih dahulu.');
        }

        $catalogs = PayrollRateKeyCatalog::query()
            ->orderByDesc('is_system')
            ->orderByDesc('is_active')
            ->orderBy('rate_key')
            ->paginate(20);

        $editingCatalog = null;
        $editId = (int) $request->query('edit', 0);
        if ($editId > 0) {
            $editingCatalog = PayrollRateKeyCatalog::query()->find($editId);
        }

        $existingRateKeys = PayrollRateKeyCatalog::query()
            ->pluck('rate_key')
            ->map(static fn ($key) => PayrollRateSetting::normalizeRateKey((string) $key))
            ->filter()
            ->values()
            ->all();

        return view('rules.rate-settings.rate-key-catalog', [
            'catalogs' => $catalogs,
            'editingCatalog' => $editingCatalog,
            'existingRateKeys' => $existingRateKeys,
            'rateTypeOptions' => PayrollRateSetting::rateTypeOptions(),
            'unitOptions' => PayrollRateSetting::unitOptions(),
            'type_menu' => 'rate-key-catalog',
        ]);
    }

    // menyimpan kunci tarif baru ke katalog, dengan validasi bahwa tabel katalog kunci tarif sudah tersedia
    public function storeRateKeyCatalog(Request $request)
    {
        if (!$this->hasRateKeyCatalogTable()) {
            return redirect()
                ->route('hrd.rate-settings')
                ->with('error', 'Tabel katalog kunci tarif belum tersedia. Jalankan migration terbaru terlebih dahulu.');
        }

        $data = $this->validateRateKeyCatalogPayload($request, true);
        $data['is_system'] = false;
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        $created = PayrollRateKeyCatalog::query()->create($data);

        AuditLogger::log(
            $request,
            'PAYROLL_RATE_KEY_CATALOG_CREATE',
            null,
            null,
            ['catalog' => $created->toArray()],
            "Created payroll rate key catalog {$created->rate_key}"
        );

        return redirect()
            ->route('hrd.rate-key-catalog')
            ->with('success', 'Kunci tarif berhasil ditambahkan ke katalog.');
    }

    // memperbarui kunci tarif di katalog, dengan validasi bahwa tabel katalog kunci tarif sudah tersedia
    public function updateRateKeyCatalog(Request $request, int $catalogId)
    {
        $rateKeyCatalog = $this->resolveRateKeyCatalogOrFail($catalogId);
        $before = $rateKeyCatalog->toArray();
        $data = $this->validateRateKeyCatalogPayload($request, false);

        if ((bool) $rateKeyCatalog->is_system) {
            $data['unit'] = $rateKeyCatalog->unit;
            $data['rate_type'] = $rateKeyCatalog->rate_type;
            $data['is_active'] = true;
        } else {
            $data['is_active'] = $request->boolean('is_active');
        }

        $rateKeyCatalog->update($data);

        AuditLogger::log(
            $request,
            'PAYROLL_RATE_KEY_CATALOG_UPDATE',
            null,
            ['catalog' => $before],
            ['catalog' => $rateKeyCatalog->fresh()->toArray()],
            "Updated payroll rate key catalog {$rateKeyCatalog->rate_key}"
        );

        return redirect()
            ->route('hrd.rate-key-catalog')
            ->with('success', 'Kunci tarif berhasil diperbarui.');
    }

    // menonaktifkan atau mengaktifkan kunci tarif di katalog, dengan validasi bahwa-
    // -kunci tarif bawaan sistem tidak dapat dinonaktifkan
    public function toggleRateKeyCatalog(Request $request, int $catalogId)
    {
        $rateKeyCatalog = $this->resolveRateKeyCatalogOrFail($catalogId);
        if ((bool) $rateKeyCatalog->is_system) {
            return redirect()
                ->route('hrd.rate-key-catalog')
                ->with('error', 'Kunci tarif bawaan sistem tidak dapat dinonaktifkan.');
        }

        $before = $rateKeyCatalog->toArray();
        $rateKeyCatalog->update([
            'is_active' => !(bool) $rateKeyCatalog->is_active,
        ]);

        AuditLogger::log(
            $request,
            'PAYROLL_RATE_KEY_CATALOG_TOGGLE',
            null,
            ['catalog' => $before],
            ['catalog' => $rateKeyCatalog->fresh()->toArray()],
            "Toggled payroll rate key catalog {$rateKeyCatalog->rate_key}"
        );

        return redirect()
            ->route('hrd.rate-key-catalog')
            ->with(
                'success',
                (bool) $rateKeyCatalog->fresh()->is_active
                    ? 'Kunci tarif berhasil diaktifkan.'
                    : 'Kunci tarif berhasil dinonaktifkan.'
            );
    }

    /**
     * @return array<string, mixed>
     */

    // memvalidasi payload request untuk membuat atau memperbarui master tarif, dengan-
    // - normalisasi kunci tarif, satuan, dan status earning/deduction
    private function validatePayload(Request $request): array
    {
        $allowedRateKeys = array_keys(PayrollRateSetting::availableKeyOptions());
        $rawRateKey = (string) $request->input('rate_key', '');
        $normalizedRateKey = PayrollRateSetting::normalizeRateKey($rawRateKey);

        $normalizedUnit = PayrollRateSetting::normalizeUnit((string) $request->input('unit', ''));
        $normalizedRateType = PayrollRateSetting::normalizeRateType((string) $request->input('rate_type', ''));
        if ($normalizedRateType === '') {
            $normalizedRateType = PayrollRateSetting::expectedRateTypeForRateKey($normalizedRateKey) ?? PayrollRateSetting::RATE_TYPE_EARNING;
        }

        $request->merge([
            'rate_key' => $normalizedRateKey,
            'unit' => $normalizedUnit,
            'rate_type' => $normalizedRateType,
        ]);

        $validated = $request->validate([
            'rate_key' => ['required', 'string', 'max:80', 'regex:/^[a-z][a-z0-9_]*$/'],
            'rate_name' => ['required', 'string', 'max:150'],
            'rate_value' => ['required', 'numeric', 'min:0'],
            'rate_type' => ['required', 'string', Rule::in(PayrollRateSetting::supportedRateTypes())],
            'unit' => ['required', 'string', Rule::in(PayrollRateSetting::supportedUnits())],
            'effective_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:effective_date'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'source_rate_setting_id' => ['nullable', 'integer', 'exists:payroll_rate_settings,rate_setting_id'],
        ], [
            'rate_key.regex' => 'Kunci tarif hanya boleh huruf kecil, angka, dan underscore (_), serta harus diawali huruf.',
            'rate_value.required' => 'Nilai tarif wajib diisi.',
            'rate_type.required' => 'Status earning/deduction wajib dipilih.',
            'rate_type.in' => 'Status tarif tidak didukung sistem.',
            'unit.required' => 'Satuan tarif wajib dipilih.',
            'unit.in' => 'Satuan tarif tidak didukung sistem.',
        ]);

        // memvalidasi bahwa kunci tarif yang dipilih ada di daftar kunci tarif yang tersedia,-
        // - dan satuan serta status tarif sesuai dengan kunci tarif yang dipilih
        if (!empty($allowedRateKeys) && !in_array((string) $validated['rate_key'], $allowedRateKeys, true)) {
            throw ValidationException::withMessages([
                'rate_key' => ['Kunci tarif tidak terdaftar di katalog. Pilih kunci tarif dari daftar yang tersedia.'],
            ]);
        }

        // memvalidasi bahwa satuan dan status tarif sesuai dengan kunci tarif yang dipilih
        $expectedUnit = PayrollRateSetting::expectedUnitForRateKey((string) $validated['rate_key']);
        if ($expectedUnit !== null && (string) $validated['unit'] !== $expectedUnit) {
            throw ValidationException::withMessages([
                'unit' => ["Satuan untuk kunci tarif {$validated['rate_key']} harus {$expectedUnit}."],
            ]);
        }

        // memvalidasi bahwa status tarif sesuai dengan kunci tarif yang dipilih
        $expectedRateType = PayrollRateSetting::expectedRateTypeForRateKey((string) $validated['rate_key']);
        if ($expectedRateType !== null && (string) $validated['rate_type'] !== $expectedRateType) {
            throw ValidationException::withMessages([
                'rate_type' => ["Status tarif untuk kunci {$validated['rate_key']} harus {$expectedRateType}."],
            ]);
        }

        return $validated;
    }

    private function assertRateHasOperationalValue(PayrollRateSetting $rateSetting): void
    {
        if ($rateSetting->rate_value === null || !is_numeric($rateSetting->rate_value) || (float) $rateSetting->rate_value < 0) {
            throw ValidationException::withMessages([
                'rate_value' => ['Nilai tarif wajib berupa angka nol atau lebih sebelum diajukan atau disetujui.'],
            ]);
        }
    }

    /**
     * @param array<string,mixed> $attributes
     * @return array<string,mixed>
     */

    // memfilter atribut yang diterima untuk memastikan hanya kolom yang ada di tabel -
    // - payroll_rate_settings yang akan diperbarui, untuk menghindari error saat update
    private function filterRateSettingColumns(array $attributes): array
    {
        $tableName = 'payroll_rate_settings';
        $resolved = [];

        foreach ($attributes as $column => $value) {
            if (Schema::hasColumn($tableName, (string) $column)) {
                $resolved[$column] = $value;
            }
        }

        return $resolved;
    }

    /**
     * @param array<string,mixed> $attributes
     */

    // memperbarui master tarif dengan aman, hanya memperbarui kolom yang ada di tabel -
    // - payroll_rate_settings, dan mengabaikan atribut yang tidak valid untuk menghindari error
    private function safeRateSettingUpdate(PayrollRateSetting $rateSetting, array $attributes): void
    {
        $filtered = $this->filterRateSettingColumns($attributes);
        if ($filtered === []) {
            return;
        }

        $rateSetting->update($filtered);
    }

    private function hasRateKeyCatalogTable(): bool
    {
        return Schema::hasTable('payroll_rate_key_catalog');
    }

    private function resolveRateKeyCatalogOrFail(int $catalogId): PayrollRateKeyCatalog
    {
        if (!$this->hasRateKeyCatalogTable()) {
            abort(500, 'Tabel katalog kunci tarif belum tersedia. Jalankan migration terbaru terlebih dahulu.');
        }

        return PayrollRateKeyCatalog::query()->findOrFail($catalogId);
    }

    /**
     * @return array<string, mixed>
     */

    // memvalidasi payload request untuk membuat atau memperbarui kunci tarif di katalog, dengan-
    // - normalisasi satuan dan status earning/deduction, serta validasi kunci tarif hanya boleh-
    // - huruf kecil, angka, dan underscore (_), serta harus diawali huruf, dan tidak boleh duplikat di katalog
    private function validateRateKeyCatalogPayload(Request $request, bool $isCreate): array
    {
        $normalizedUnit = PayrollRateSetting::normalizeUnit((string) $request->input('unit', ''));
        $normalizedRateType = PayrollRateSetting::normalizeRateType((string) $request->input('rate_type', ''));
        if ($normalizedRateType === '') {
            $normalizedRateType = PayrollRateSetting::RATE_TYPE_EARNING;
        }

        $request->merge([
            'unit' => $normalizedUnit,
            'rate_type' => $normalizedRateType,
        ]);

        $rules = [
            'label' => ['required', 'string', 'max:150'],
            'rate_type' => ['required', 'string', Rule::in(PayrollRateSetting::supportedRateTypes())],
            'unit' => ['required', 'string', Rule::in(PayrollRateSetting::supportedUnits())],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ];

        if ($isCreate) {
            $rules['rate_key'] = [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z][a-z0-9_]*$/',
                'unique:payroll_rate_key_catalog,rate_key',
            ];
        }

        $validated = $request->validate($rules, [
            'rate_key.regex' => 'Kunci tarif hanya boleh huruf kecil, angka, dan underscore (_), serta harus diawali huruf.',
            'rate_key.unique' => 'Kunci tarif sudah ada di katalog.',
            'rate_type.required' => 'Status earning/deduction wajib dipilih.',
            'rate_type.in' => 'Status tarif tidak didukung sistem.',
            'unit.required' => 'Satuan tarif wajib dipilih.',
            'unit.in' => 'Satuan tarif tidak didukung sistem.',
        ]);

        if ($isCreate) {
            $validated['rate_key'] = PayrollRateSetting::normalizeRateKey((string) ($validated['rate_key'] ?? ''));
        }

        return $validated;
    }

    private function requireDirector(Request $request): void
    {
        $user = $request->user();
        $role = strtolower((string) ($user->role ?? ''));

        if (!$user || !in_array($role, ['director', 'direktur'], true)) {
            abort(403, 'Only DIRECTOR can approve/reject payroll rates.');
        }
    }

    /**
     * @return array{total:int,pending:int,approved:int,rejected:int}
     */

    // menghitung jumlah master tarif berdasarkan status approval, untuk ditampilkan di dashboard
    private function summaryCounts(): array
    {
        return [
            'total' => PayrollRateSetting::query()->count(),
            'pending' => PayrollRateSetting::query()
                ->where('approval_status', PayrollRateSetting::APPROVAL_PENDING)
                ->count(),
            'approved' => PayrollRateSetting::query()
                ->where('approval_status', PayrollRateSetting::APPROVAL_APPROVED)
                ->count(),
            'rejected' => PayrollRateSetting::query()
                ->where('approval_status', PayrollRateSetting::APPROVAL_REJECTED)
                ->count(),
        ];
    }

    /**
     * @return array<string, bool>
     */

    // mengumpulkan semua kunci tarif yang digunakan di semua versi rule, untuk memvalidasi-
    // - apakah master tarif dapat dihapus atau tidak
    private function collectUsedRateKeysInRules(): array
    {
        $used = [];

        RuleVersion::query()
            ->select('id', 'definition')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use (&$used): void {
                foreach ($rows as $row) {
                    $definition = is_array($row->definition) ? $row->definition : [];
                    $this->collectRateKeysFromMixed($definition, $used);
                }
            });

        return $used;
    }

    /**
     * @param array<string, bool> $used
     */

    // mengumpulkan semua kunci tarif yang digunakan di dalam struktur data campuran-
    // - (array, string, dll), untuk memvalidasi apakah master tarif dapat dihapus atau tidak
    private function collectRateKeysFromMixed(mixed $value, array &$used): void
    {
        if (is_array($value)) {
            foreach ($value as $nestedValue) {
                $this->collectRateKeysFromMixed($nestedValue, $used);
            }

            return;
        }

        if (!is_string($value) || trim($value) === '') {
            return;
        }

        if (!preg_match_all('/\brates\.([a-z0-9_]+)\b/i', $value, $matches)) {
            return;
        }

        foreach ($matches[1] as $rawRateKey) {
            $normalizedKey = PayrollRateSetting::normalizeRateKey((string) $rawRateKey);
            if ($normalizedKey !== '') {
                $used[$normalizedKey] = true;
            }
        }
    }

    /**
     * @param array<string, bool>|null $usedRateKeys
     */

    // memeriksa apakah master tarif digunakan di dalam semua versi rule, untuk memvalidasi-
    // - apakah master tarif dapat dihapus atau tidak
    private function isRateSettingUsedInRules(PayrollRateSetting $rateSetting, ?array $usedRateKeys = null): bool
    {
        return $this->isRateKeyUsedInRules(
            (string) $rateSetting->rate_key,
            $usedRateKeys ?? $this->collectUsedRateKeysInRules()
        );
    }

    /**
     * @param array<string, bool> $usedRateKeys
     */

    // memeriksa apakah kunci tarif digunakan di dalam semua versi rule, untuk memvalidasi-
    // - apakah master tarif dapat dihapus atau tidak
    private function isRateKeyUsedInRules(string $rateKey, array $usedRateKeys): bool
    {
        $normalizedKey = PayrollRateSetting::normalizeRateKey($rateKey);

        return $normalizedKey !== '' && isset($usedRateKeys[$normalizedKey]);
    }

    // mengurutkan query master tarif berdasarkan tanggal submit, tanggal efektif, versi,-
    // - dan nama tarif, dengan opsi untuk menempatkan tarif yang pending di atas
    private function applyRateOrdering(Builder $query, bool $pendingFirst = false, ?string $tableAlias = null): void
    {
        $qualified = static fn (string $column) => $tableAlias ? "{$tableAlias}.{$column}" : $column;

        if ($pendingFirst && PayrollRateSetting::tableHasColumn('submitted_at')) {
            $query->orderByDesc($qualified('submitted_at'));
        }
        if (PayrollRateSetting::tableHasColumn('effective_from')) {
            $query->orderByDesc($qualified('effective_from'));
        }
        if (PayrollRateSetting::tableHasColumn('effective_date')) {
            $query->orderByDesc($qualified('effective_date'));
        }
        if (PayrollRateSetting::tableHasColumn('version')) {
            $query->orderByDesc($qualified('version'));
        }
        $query->orderBy($qualified('rate_name'))
            ->orderByDesc($qualified('rate_setting_id'));
    }

    // mendapatkan query builder untuk mengambil versi master tarif terbaru berdasarkan-
    // - kunci tarif, dengan menghitung total versi untuk setiap kunci tarif
    private function latestRateVersionsByKeyQuery(): Builder
    {
        $table = (new PayrollRateSetting())->getTable();
        $latestVersionsSubquery = PayrollRateSetting::query()
            ->selectRaw('MAX(rate_setting_id) as latest_rate_setting_id')
            ->groupBy('rate_key');

        return PayrollRateSetting::query()
            ->from("{$table} as prs")
            ->joinSub($latestVersionsSubquery, 'latest_versions', function ($join): void {
                $join->on('prs.rate_setting_id', '=', 'latest_versions.latest_rate_setting_id');
            })
            ->select('prs.*')
            ->selectSub(
                PayrollRateSetting::query()
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('rate_key', 'prs.rate_key'),
                'version_total'
            );
    }

    /**
     * @param array<int, LengthAwarePaginator> $paginators
     * @return array<string, Collection<int, PayrollRateSetting>>
     */

    // membangun snapshot versi master tarif untuk setiap kunci tarif yang ada di semua paginator, dengan-
    // - membatasi jumlah versi yang diambil untuk setiap kunci tarif, default 5
    private function buildVersionSnapshotsForPaginators(array $paginators): array
    {
        $keys = collect($paginators)
            ->flatMap(static fn (LengthAwarePaginator $paginator) => $paginator->getCollection()->pluck('rate_key'))
            ->filter(static fn ($key) => is_string($key) && trim($key) !== '')
            ->values()
            ->all();

        return $this->buildVersionSnapshotsForKeys($keys);
    }

    /**
     * @return array<string, Collection<int, PayrollRateSetting>>
     */

    // membangun snapshot versi master tarif untuk setiap kunci tarif yang ada di paginator, dengan-
    // - membatasi jumlah versi yang diambil untuk setiap kunci tarif, default 5
    private function buildVersionSnapshotsForPaginator(LengthAwarePaginator $paginator): array
    {
        $keys = $paginator->getCollection()->pluck('rate_key')->all();

        return $this->buildVersionSnapshotsForKeys($keys);
    }

    /**
     * @param array<int, mixed> $rateKeys
     * @return array<string, Collection<int, PayrollRateSetting>>
     */

    // membangun snapshot versi master tarif untuk setiap kunci tarif yang diberikan, dengan-
    // - membatasi jumlah versi yang diambil untuk setiap kunci tarif, default 5
    private function buildVersionSnapshotsForKeys(array $rateKeys, int $limitPerKey = 5): array
    {
        $normalizedKeys = collect($rateKeys)
            ->map(static fn ($key) => PayrollRateSetting::normalizeRateKey((string) $key))
            ->filter(static fn (string $key) => $key !== '')
            ->unique()
            ->values();

        if ($normalizedKeys->isEmpty()) {
            return [];
        }

        $query = PayrollRateSetting::query()
            ->whereIn('rate_key', $normalizedKeys->all());
        $this->applyRateOrdering($query);

        return $query->get()
            ->groupBy('rate_key')
            ->map(static fn (Collection $items) => $items->take($limitPerKey))
            ->all();
    }

    /**
     * @return Collection<int, PayrollRateSetting>
     */

    // membangun riwayat versi master tarif untuk kunci tarif tertentu, dengan membatasi jumlah versi yang diambil,-
    // - default 12, dan mengurutkan versi dari yang terbaru ke yang terlama
    private function buildRateVersionHistory(string $rateKey): Collection
    {
        $normalizedKey = PayrollRateSetting::normalizeRateKey($rateKey);
        if ($normalizedKey === '') {
            return collect();
        }

        $query = PayrollRateSetting::query()->forKey($normalizedKey);
        $this->applyRateOrdering($query);

        return $query->limit(12)->get();
    }
}
