<?php

namespace App\Http\Controllers\Rules;

use App\Http\Controllers\Controller;
use App\Models\Rules\CompanyTax;
use App\Models\Rules\PayrollRateSetting;
use App\Services\AuditLogger;
use App\Services\PayrollConfigurationExpiryService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class TaxController extends Controller
{
    public function __construct(private readonly PayrollConfigurationExpiryService $expiryService)
    {
    }

    public function index()
    {
        $this->expiryService->expireExpiredConfigurations();

        $taxes = $this->latestTaxVersionsQuery()
            ->orderByDesc('effective_date')
            ->orderBy('tax_name')
            ->paginate(10, ['*'], 'taxes_page');

        return view('rules.tax.index', [
            'taxes' => $taxes,
            'approvalEnabled' => $this->hasApprovalColumns(),
            'versionStats' => $this->taxVersionStats(),
            'type_menu' => 'tax',
        ]);
    }

    public function directorIndex()
    {
        $this->expiryService->expireExpiredConfigurations();

        $approvalEnabled = $this->hasApprovalColumns();

        $taxes = $approvalEnabled
            ? $this->latestTaxVersionsQuery()
                ->whereIn('approval_status', [CompanyTax::APPROVAL_APPROVED, CompanyTax::APPROVAL_REJECTED])
                ->orderByDesc('effective_date')
                ->orderBy('tax_name')
                ->paginate(10, ['*'], 'taxes_page')
            : $this->latestTaxVersionsQuery()
                ->orderByDesc('effective_date')
                ->orderBy('tax_name')
                ->paginate(10, ['*'], 'taxes_page');

        $pendingTaxes = $approvalEnabled
            ? CompanyTax::where('approval_status', CompanyTax::APPROVAL_PENDING)
                ->latest('submitted_at')
                ->latest('updated_at')
                ->paginate(10, ['*'], 'pending_page')
            : new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10, 1, [
                'path' => request()->url(),
                'pageName' => 'pending_page',
            ]);

        return view('rules.tax.director-index', [
            'taxes' => $taxes,
            'pendingTaxes' => $pendingTaxes,
            'approvalEnabled' => $approvalEnabled,
            'versionStats' => $this->taxVersionStats(),
            'type_menu' => 'director-tax',
        ]);
    }

    public function create()
    {
        $existingTaxCodes = CompanyTax::query()
            ->pluck('tax_code')
            ->map(static fn ($code) => strtoupper(trim((string) $code)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return view('rules.tax.add-tax', [
            'approvalEnabled' => $this->hasApprovalColumns(),
            'taxApplicability' => $this->taxApplicabilityOptions(),
            'existingTaxCodes' => $existingTaxCodes,
            'type_menu' => 'tax',
        ]);
    }

    public function showView(CompanyTax $tax)
    {
        $this->expiryService->expireExpiredConfigurations();
        $tax->refresh();

        return view('rules.tax.detail-tax', [
            'tax' => $tax,
            'versions' => $this->buildTaxVersionHistory((string) $tax->tax_code),
            'approvalEnabled' => $this->hasApprovalColumns(),
            'taxApplicability' => $this->taxApplicabilityOptions(),
            'type_menu' => 'tax',
        ]);
    }

    public function editView(CompanyTax $tax)
    {
        if ($this->hasApprovalColumns() && $tax->approval_status !== CompanyTax::APPROVAL_DRAFT) {
            return redirect()
                ->route('hrd.tax.detail', $tax)
                ->with('error', 'Pajak hanya dapat diedit sebelum diajukan untuk approval.');
        }

        return view('rules.tax.repair-tax', [
            'tax' => $tax,
            'approvalEnabled' => $this->hasApprovalColumns(),
            'taxApplicability' => $this->taxApplicabilityOptions(),
            'isEditMode' => true,
            'type_menu' => 'tax',
        ]);
    }

    public function repairView(CompanyTax $tax)
    {
        if ($this->hasApprovalColumns() && $tax->approval_status !== CompanyTax::APPROVAL_REJECTED) {
            return redirect()
                ->route('hrd.tax.detail', $tax)
                ->with('error', 'Halaman perbaikan hanya tersedia untuk pajak yang ditolak direktur.');
        }

        return view('rules.tax.repair-tax', [
            'tax' => $tax,
            'approvalEnabled' => $this->hasApprovalColumns(),
            'taxApplicability' => $this->taxApplicabilityOptions(),
            'isEditMode' => false,
            'type_menu' => 'tax',
        ]);
    }

    public function directorShow(CompanyTax $tax)
    {
        $this->expiryService->expireExpiredConfigurations();
        $tax->refresh();

        return view('rules.tax.director-detail', [
            'tax' => $tax,
            'versions' => $this->buildTaxVersionHistory((string) $tax->tax_code),
            'approvalEnabled' => $this->hasApprovalColumns(),
            'taxApplicability' => $this->taxApplicabilityOptions(),
            'type_menu' => 'director-tax',
        ]);
    }

    // untuk membuat data pajak baru, akan disimpan sebagai draft dan dapat-
    // - diajukan ke direktur untuk approval
    public function store(Request $request)
    {
        // validasi input, normalisasi tax_code, dan cek overlap dengan pajak aktif
        $data = $this->validatePayload($request);
        $data['tax_code'] = strtoupper(trim($data['tax_code']));
        $this->validateNoActiveOverlapForDraft($data);

        // data baru dianggap versi pertama
        if ($this->hasVersionColumns()) {
            $data['version'] = 1;
            $data['version_status'] = CompanyTax::VERSION_DRAFT;
            $data['superseded_by_tax_id'] = null;
        }

        // pajak baru tidak langsung aktif tapi pajak dibuat sebagai draft
        if ($this->hasApprovalColumns()) {
            $data['approval_status'] = CompanyTax::APPROVAL_DRAFT;
            $data['submitted_by'] = null;
            $data['submitted_at'] = null;
            $data['approved_by'] = null;
            $data['approved_at'] = null;
            $data['rejected_by'] = null;
            $data['rejected_at'] = null;
            $data['decision_notes'] = null;
            $data['is_active'] = false;
            if ($this->hasVersionColumns()) {
                $data['version_status'] = CompanyTax::VERSION_DRAFT;
            }
        }

        // data disimpan ke database kemudin di catat di audit log
        $tax = CompanyTax::create($data);
        AuditLogger::log(
            $request,
            'TAX_CREATE',
            null,
            null,
            ['tax' => $tax->toArray()],
            "Created tax {$tax->tax_code}"
        );

        // controller mengembalikn response JSON dengan status 201
        return response()->json([
            'message' => $this->hasApprovalColumns()
                ? 'Data pajak berhasil dibuat sebagai draft dan siap diajukan ke direktur'
                : 'Data pajak berhasil dibuat',
            'data' => $tax,
            'redirect_url' => route('hrd.tax.detail', $tax),
        ], 201);
    }

    public function show(CompanyTax $tax)
    {
        return response()->json($tax);
    }

    // fungsi untuk memperbarui pajak
    public function update(Request $request, CompanyTax $tax)
    {
        if ($this->hasApprovalColumns()) {
            // tidak boleh update jika PENDING atau APPROVED
            if ($tax->approval_status === CompanyTax::APPROVAL_PENDING) {
                return response()->json([
                    'message' => 'Pajak sedang menunggu approval direktur dan tidak dapat diedit.',
                ], 409);
            }

            if ($tax->approval_status === CompanyTax::APPROVAL_APPROVED) {
                return response()->json([
                    'message' => 'Pajak yang sudah approved tidak dapat diedit.',
                ], 409);
            }
        }

        $data = $this->validatePayload($request, $tax->tax_id);
        // kalau pajak locked maka tax_code, tax_name, tax_type tidak boleh berubah
        if ($this->isTaxVersionIdentityLocked($tax)) {
            $data['tax_code'] = strtoupper((string) $tax->tax_code);
            $data['tax_name'] = (string) $tax->tax_name;
            $data['tax_type'] = strtoupper((string) $tax->tax_type);
        } else {
            $data['tax_code'] = strtoupper(trim($data['tax_code']));
        }

        $this->validateNoActiveOverlapForDraft(array_merge($tax->toArray(), $data), $tax);
        $before = $tax->toArray();
        $wasRejected = $this->hasApprovalColumns() && $tax->approval_status === CompanyTax::APPROVAL_REJECTED;

        // jika kolom approval tersedia, hapus informasi approval dan nonaktifkan
        if ($this->hasApprovalColumns()) {
            $data['approved_by'] = null;
            $data['approved_at'] = null;
            $data['is_active'] = false;

            // jika sebelumnya ditolak pertahankan status dari riwayat penolakan
            // dan arsipkan versinya
            if ($wasRejected) {
                $data['approval_status'] = CompanyTax::APPROVAL_REJECTED;
                if ($this->hasVersionColumns()) {
                    $data['version_status'] = CompanyTax::VERSION_ARCHIVED;
                }
                $data['submitted_by'] = $tax->submitted_by;
                $data['submitted_at'] = $tax->submitted_at;
                $data['rejected_by'] = $tax->rejected_by;
                $data['rejected_at'] = $tax->rejected_at;
                $data['decision_notes'] = $tax->decision_notes;
            } else {
                // selain itu ubah menjadi draft dan hapus seluruh riwayat
                $data['approval_status'] = CompanyTax::APPROVAL_DRAFT;
                if ($this->hasVersionColumns()) {
                    $data['version_status'] = CompanyTax::VERSION_DRAFT;
                }
                $data['submitted_by'] = null;
                $data['submitted_at'] = null;
                $data['rejected_by'] = null;
                $data['rejected_at'] = null;
                $data['decision_notes'] = null;
            }
        }

        // data disimpan dan diambil ulang dari database
        $tax->update($data);
        $updatedTax = $tax->fresh();
        AuditLogger::log(
            $request,
            'TAX_UPDATE',
            null,
            ['tax' => $before],
            ['tax' => $updatedTax->toArray()],
            "Updated tax {$updatedTax->tax_code}"
        );

        // dikembalikan dalam bentuk JSON
        return response()->json([
            'message' => $wasRejected
                ? 'Perbaikan pajak berhasil disimpan. Status tetap REJECTED sampai Anda mengajukan ulang ke direktur.'
                : ($this->hasApprovalColumns()
                    ? 'Data pajak berhasil diperbarui dan dikembalikan ke draft untuk diajukan ulang'
                    : 'Data pajak berhasil diperbarui'),
            'data' => $updatedTax,
        ]);
    }

    // membuat versi baru dari pajak yang sudah APPROVED
    public function createVersion(Request $request, CompanyTax $tax)
    {
        // memastikan tidak ada versi lain dengan status DRAFT, PENDING, atau REJECTED
        // untuk taxt_code yang sama
        if (!$this->hasVersionColumns()) {
            return redirect()
                ->route('hrd.tax.detail', $tax)
                ->with('error', 'Versioning pajak belum aktif. Jalankan migration terbaru terlebih dahulu.');
        }

        if ($this->hasApprovalColumns() && $tax->approval_status !== CompanyTax::APPROVAL_APPROVED) {
            return redirect()
                ->route('hrd.tax.detail', $tax)
                ->with('error', 'Versi baru hanya dapat dibuat dari pajak yang sudah approved.');
        }

        if (
            $this->hasVersionColumns()
            && !in_array($tax->version_status, [CompanyTax::VERSION_ACTIVE, CompanyTax::VERSION_INACTIVE, CompanyTax::VERSION_EXPIRED], true)
        ) {
            return redirect()
                ->route('hrd.tax.detail', $tax)
                ->with('error', 'Versi baru hanya dapat dibuat dari versi pajak approved yang aktif, nonaktif, atau expired.');
        }

        // sistem mencari apakah untuk tax_code yang sama masih ada versi yang belum selesai
        $openVersion = CompanyTax::query()
            ->where('tax_code', strtoupper((string) $tax->tax_code))
            ->where('tax_id', '!=', $tax->tax_id)
            ->whereIn('approval_status', [
                CompanyTax::APPROVAL_DRAFT,
                CompanyTax::APPROVAL_PENDING,
                CompanyTax::APPROVAL_REJECTED,
            ])
            ->orderByDesc('version')
            ->first();

        if ($openVersion) {
            return redirect()
                ->route('hrd.tax.detail', $openVersion)
                ->with('error', 'Masih ada versi pajak yang belum approved. Selesaikan versi tersebut sebelum membuat versi baru.');
        }

        $before = $tax->toArray();
        // kalau tidak ada versi terbuka maka controller membuat versi baru
        $newVersion = $tax->createDraftVersion();

        AuditLogger::log(
            $request,
            'TAX_VERSION_CREATE',
            null,
            ['tax' => $before],
            ['tax' => $newVersion->toArray()],
            "Created tax version {$newVersion->tax_code} v{$newVersion->version}"
        );

        // user diarahkan ke halaman edit versi baru
        return redirect()
            ->route('hrd.tax.edit', $newVersion)
            ->with('success', 'Versi baru pajak berhasil dibuat sebagai draft.');
    }

    // fungsinya untuk mengubah pajak dari draft/rejected menjadi pending approvl
    public function submit(Request $request, CompanyTax $tax)
    {
        // kalau sudah pending tidak boleh submit lagi
        $this->ensureApprovalEnabled();

        if ($tax->approval_status === CompanyTax::APPROVAL_PENDING) {
            return redirect()
                ->route('hrd.tax.detail', $tax)
                ->with('error', 'Pajak ini sudah menunggu approval direktur.');
        }

        // approved tidak boleh submit ulang
        // yang boleh submit hanya draft dan rejected
        if (!in_array($tax->approval_status, [CompanyTax::APPROVAL_DRAFT, CompanyTax::APPROVAL_REJECTED], true)) {
            return redirect()
                ->route('hrd.tax.detail', $tax)
                ->with('error', 'Pajak yang sudah approved tidak dapat diajukan ulang. Buat versi baru untuk perubahan.');
        }

        // tidak boleh overlap dengan pajak aktif lain
        if ($conflictingTax = $this->findActiveOverlappingTax($tax, true)) {
            return redirect()
                ->route('hrd.tax.detail', $tax)
                ->with('error', $this->overlappingTaxMessage($tax, $conflictingTax));
        }

        $before = $tax->toArray();

        // kalau lolos statusnya diubah/pajak masuk antrean direktur
        $tax->update([
            'approval_status' => CompanyTax::APPROVAL_PENDING,
            'submitted_by' => $request->user()->id,
            'submitted_at' => now(),
            'approved_by' => null,
            'approved_at' => null,
            'rejected_by' => null,
            'rejected_at' => null,
            'decision_notes' => null,
            'is_active' => false,
        ]);

        AuditLogger::log(
            $request,
            'TAX_SUBMIT',
            null,
            ['tax' => $before],
            ['tax' => $tax->fresh()->toArray()],
            "Submitted tax {$tax->tax_code} for director approval"
        );

        return redirect()
            ->route('hrd.tax.detail', $tax)
            ->with('success', 'Pajak berhasil diajukan ke direktur untuk approval.');
    }

    // fungsi yang hanya boleh dilakukan direktur
    public function approve(Request $request, CompanyTax $tax)
    {
        $this->ensureApprovalEnabled();
        $this->requireDirector($request);

        // cuma pajak dengan status pending yang boleh di approve
        if ($tax->approval_status !== CompanyTax::APPROVAL_PENDING) {
            abort(422, 'Hanya pajak dengan status PENDING yang dapat di-approve.');
        }

        // validasi
        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $before = $tax->toArray();
        $supersededVersions = [];
        $approvedTax = null;

        // approve bukan cuma mengubah satu record, tapi sistem harus menutup versi lama
        // kalau salah satu proses gagal maka semuanya harus batal supaya database tidak
        // setengah berubah
        DB::transaction(function () use ($request, $tax, $data, &$supersededVersions, &$approvedTax): void {
            $supersededVersions = $this->supersedePriorTaxVersions($tax);

            // cek overlapping
            if ($conflictingTax = $this->findActiveOverlappingTax($tax)) {
                abort(422, $this->overlappingTaxMessage($tax, $conflictingTax));
            }

            // status menjadi approved
            $payload = [
                'approval_status' => CompanyTax::APPROVAL_APPROVED,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'rejected_by' => null,
                'rejected_at' => null,
                'decision_notes' => $data['notes'] ?? null,
                'is_active' => true,
            ];

            // status versi jadi aktif
            if ($this->hasVersionColumns()) {
                $payload['version_status'] = CompanyTax::VERSION_ACTIVE;
                $payload['superseded_by_tax_id'] = null;
            }

            $tax->update($payload);
            $approvedTax = $tax->fresh();
        });

        foreach ($supersededVersions as $supersededVersion) {
            AuditLogger::log(
                $request,
                'TAX_VERSION_SUPERSEDE',
                null,
                ['tax' => $supersededVersion['before']],
                ['tax' => $supersededVersion['after']],
                "Superseded previous tax version for {$tax->tax_code}"
            );
        }

        AuditLogger::log(
            $request,
            'TAX_APPROVE',
            null,
            ['tax' => $before],
            ['tax' => $approvedTax?->toArray() ?? $tax->fresh()->toArray()],
            "Director approved tax {$tax->tax_code}"
        );

        return response()->json([
            'message' => 'Pajak berhasil di-approve',
            'data' => $approvedTax ?? $tax->fresh(),
        ]);
    }

    public function approveWeb(Request $request, CompanyTax $tax)
    {
        $this->approve($request, $tax);

        return redirect()
            ->route('director-tax-detail', $tax)
            ->with('success', 'Pajak berhasil di-approve.');
    }

    // reject hanya boleh dilakukan direktur
    public function reject(Request $request, CompanyTax $tax)
    {
        $this->ensureApprovalEnabled();
        $this->requireDirector($request);

        // hanya pajak dengan status pending saja yang bisa di reject
        if ($tax->approval_status !== CompanyTax::APPROVAL_PENDING) {
            abort(422, 'Hanya pajak dengan status PENDING yang dapat di-reject.');
        }

        // validasi data
        $data = $request->validate([
            'notes' => ['required', 'string', 'max:1000'],
        ]);

        $before = $tax->toArray();

        // pajak ditandai reject
        $payload = [
            'approval_status' => CompanyTax::APPROVAL_REJECTED,
            'rejected_by' => $request->user()->id,
            'rejected_at' => now(),
            'approved_by' => null,
            'approved_at' => null,
            'decision_notes' => $data['notes'],
            'is_active' => false,
        ];

        // versi diganti menjadi archieved
        if ($this->hasVersionColumns()) {
            $payload['version_status'] = CompanyTax::VERSION_ARCHIVED;
        }

        // update payload
        $tax->update($payload);

        AuditLogger::log(
            $request,
            'TAX_REJECT',
            null,
            ['tax' => $before],
            ['tax' => $tax->fresh()->toArray()],
            "Director rejected tax {$tax->tax_code}"
        );

        return response()->json([
            'message' => 'Pajak berhasil di-reject',
            'data' => $tax->fresh(),
        ]);
    }

    public function rejectWeb(Request $request, CompanyTax $tax)
    {
        $this->reject($request, $tax);

        return redirect()
            ->route('director-tax-detail', $tax)
            ->with('success', 'Pajak berhasil di-reject.');
    }

    // untuk menonaktifkan pajak
    public function disableWeb(Request $request, CompanyTax $tax)
    {
        // hanya pajak yang sudah approved saja yang bisa di nonaktifkan
        if ($this->hasApprovalColumns() && $tax->approval_status !== CompanyTax::APPROVAL_APPROVED) {
            return redirect()
                ->route('hrd.tax.detail', $tax)
                ->with('error', 'Hanya pajak yang sudah approved yang dapat dinonaktifkan.');
        }

        // pajak sudah berstatus nonaktif
        if (!(bool) $tax->is_active) {
            return redirect()
                ->route('hrd.tax.detail', $tax)
                ->with('error', 'Pajak sudah berstatus nonaktif.');
        }

        // kalau valid fungsi memanggil logic disable
        $this->disable($request, $tax);

        return redirect()
            ->route('hrd.tax.detail', $tax)
            ->with('success', 'Pajak berhasil dinonaktifkan.');
    }

    // fungsi untuk mengaktifkan pajak lewat API
    public function activate(Request $request, CompanyTax $tax)
    {
        // pajak harus sudah berstatus approved
        if ($this->hasApprovalColumns() && $tax->approval_status !== CompanyTax::APPROVAL_APPROVED) {
            abort(422, 'Pajak harus berstatus APPROVED sebelum dapat diaktifkan.');
        }

        $before = $tax->toArray();
        DB::transaction(function () use ($tax): void {
            // versi lama diproses agar tidak bentrok
            $this->supersedePriorTaxVersions($tax);

            // cek overlapping
            if ($conflictingTax = $this->findActiveOverlappingTax($tax)) {
                abort(422, $this->overlappingTaxMessage($tax, $conflictingTax));
            }

            // pajak dibuat aktif
            $payload = ['is_active' => true];
            if ($this->hasVersionColumns()) {
                $payload['version_status'] = CompanyTax::VERSION_ACTIVE;
            }

            $tax->update($payload);
        });
        $updatedTax = $tax->fresh();
        AuditLogger::log(
            $request,
            'TAX_ACTIVATE',
            null,
            ['tax' => $before],
            ['tax' => $updatedTax->toArray()],
            "Activated tax {$updatedTax->tax_code}"
        );

        return response()->json([
            'message' => 'Data pajak diaktifkan',
            'data' => $updatedTax,
        ]);
    }

    public function disable(Request $request, CompanyTax $tax)
    {
        $before = $tax->toArray();
        // pajak dibuat false
        $payload = ['is_active' => false];

        // kalau versioning aktif maka status pajak dibuat inactive
        if ($this->hasVersionColumns() && $tax->version_status !== CompanyTax::VERSION_SUPERSEDED) {
            $payload['version_status'] = CompanyTax::VERSION_INACTIVE;
        }

        // makna SUPERSEDED: versi ini bukan sekedar nonaktif tapi sudah digantikan oleh versi lain

        $tax->update($payload);
        $updatedTax = $tax->fresh();
        AuditLogger::log(
            $request,
            'TAX_DISABLE',
            null,
            ['tax' => $before],
            ['tax' => $updatedTax->toArray()],
            "Disabled tax {$updatedTax->tax_code}"
        );

        return response()->json([
            'message' => 'Data pajak dinonaktifkan',
            'data' => $updatedTax,
        ]);
    }

    // helper store() dan update()
    // fungsinya untuk memastikan data pajak bersih sebelum dipakai
    private function validatePayload(Request $request, ?int $taxId = null): array
    {
        // menentukan versi pajak. versi pajak harus unique/hanya ada 1, tidak boleh ada versi sama yang double
        $version = 1;
        if ($this->hasVersionColumns() && $taxId) {
            $version = (int) CompanyTax::query()
                ->whereKey($taxId)
                ->value('version');
            $version = $version > 0 ? $version : 1;
        }

        $uniqueRule = Rule::unique('company_taxes', 'tax_code')
            ->where(fn ($query) => $query->where('version', $version));
        if ($taxId) {
            $uniqueRule->ignore($taxId, 'tax_id');
        }

        // input scope dinormalisasi
        $request->merge($this->normalizeScopeInputsForRequest($request));

        // validasi
        return $request->validate([
            'tax_code' => ['required', 'string', 'max:50', $uniqueRule],
            'tax_name' => ['required', 'string', 'max:150'],
            'tax_type' => ['required', 'in:PPH21,BPJS,OTHER'],
            'employment_scope' => ['required', Rule::in(CompanyTax::employmentScopeValues())],
            'npwp_scope' => ['required', Rule::in(CompanyTax::npwpScopeValues())],
            'ptkp_scope' => ['required', Rule::in(CompanyTax::ptkpScopeValues())],
            'calculation_method' => ['required', 'in:FIXED,PERCENTAGE,PROGRESSIVE,GROSS_UP'],
            'tax_rate' => ['nullable', 'numeric', 'min:0'],
            'income_min' => ['nullable', 'numeric', 'min:0'],
            'income_max' => ['nullable', 'numeric', 'min:0', 'gte:income_min'],
            'effective_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:effective_date'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @return array{employment_scope:string,npwp_scope:string,ptkp_scope:string}
     */

    // fungsi untuk membuat scope menjadi lebih fleksible
    private function normalizeScopeInputsForRequest(Request $request): array
    {
        $rawEmploymentScope = (string) $request->input('employment_scope', CompanyTax::EMPLOYMENT_SCOPE_ALL);
        $rawNpwpScope = (string) $request->input('npwp_scope', CompanyTax::NPWP_SCOPE_ALL);
        $rawPtkpScope = (string) $request->input('ptkp_scope', CompanyTax::PTKP_SCOPE_ALL);

        $employmentScope = CompanyTax::normalizeEmploymentScope($rawEmploymentScope);
        $npwpScope = CompanyTax::normalizeNpwpScope($rawNpwpScope);
        $ptkpScope = CompanyTax::normalizePtkpScope($rawPtkpScope);

        // kalau input tidak dikenal lalu fungsi model menjatuhkan ke ALL
        // maka controller tidak langsung percaya
        $errors = [];
        // jika hasil yang terbaca oleh sistem adalah ALL tetapi input asli pengguna sebenarnya bukan
        // nilai ALL yang valid maka sistem akan menganggap input tersebut salah dan menampilkan pesan
        // status pegawai pajak tidak valid
        if ($employmentScope === CompanyTax::EMPLOYMENT_SCOPE_ALL && !$this->isExplicitAllScopeInput($rawEmploymentScope)) {
            $errors['employment_scope'] = ['Status pegawai pajak tidak valid.'];
        }
        // jika hasilnya terbaca sebagai ALL tetapi pengguna sebenarnya tidak memasukkan nilai ALL yang benar
        // maka sistem akan menampilkan pesan status npwp pajak tidak valid
        if ($npwpScope === CompanyTax::NPWP_SCOPE_ALL && !$this->isExplicitAllScopeInput($rawNpwpScope)) {
            $errors['npwp_scope'] = ['Status NPWP pajak tidak valid.'];
        }
        // jika hasilnya menjadi ALL tetapi input asli bukan nilai ALL yang sah
        // maka sistem akan menampilkan pesan status ptkp pajak tidak valid
        if ($ptkpScope === CompanyTax::PTKP_SCOPE_ALL && !$this->isExplicitAllScopeInput($rawPtkpScope)) {
            $errors['ptkp_scope'] = ['Status PTKP pajak tidak valid.'];
        }

        // melempar error
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'employment_scope' => $employmentScope,
            'npwp_scope' => $npwpScope,
            'ptkp_scope' => $ptkpScope,
        ];
    }

    // untuk mengecek apakah input ALL memang benar maksudnya semua
    private function isExplicitAllScopeInput(string $scope): bool
    {
        $normalized = strtoupper(trim($scope));

        return in_array($normalized, [
            '',
            '*',
            'ALL',
            'SEMUA',
            'SEMUA STATUS',
            'SEMUA STATUS PEGAWAI',
            'SEMUA STATUS NPWP',
            'SEMUA STATUS PTKP',
        ], true);
    }

    /**
     * @return array<string,array<string,string>>
     */

    // fungsinya untuk mengumpulkan opsi dropdown dari model
    // dipakai di tambah pajak, edit pajak, detail pajak
    private function taxApplicabilityOptions(): array
    {
        return [
            'employment_scope' => CompanyTax::employmentScopeOptions(),
            'npwp_scope' => CompanyTax::npwpScopeOptions(),
            'ptkp_scope' => CompanyTax::ptkpScopeOptions(),
        ];
    }

    /**
     * @param array<string,mixed> $data
     */

    // untuk memastikan data pajak yang masih berstatus draft tidak memiliki
    // cakupan atau periode yang bertabrakan dengan pajak aktif yang sudah ada
    private function validateNoActiveOverlapForDraft(array $data, ?CompanyTax $existingTax = null): void
    {
        // buat objek pajak sementara lalu masukkan seluruh data baru ke object tersebut
        $candidate = new CompanyTax();
        $candidate->forceFill($data);

        // jika $existingTax tersedia berarti pengguna sedang mengedit data pajak
        // yang sudah ada, maka ID pajak lama dipasang pada objek kandidat
        if ($existingTax) {
            $candidate->setAttribute($candidate->getKeyName(), $existingTax->getKey());
        }

        // mencari pajak aktif yang periode, cakupan, atau ketentuannya bertabrakan dengan data kandidat
        if ($conflictingTax = $this->findActiveOverlappingTax($candidate, true)) {
            // jika ditemukan pajak aktif yang bertabrakan maka proses dihentikan dan
            // tampilkan pesan validasi pada field tax_code
            throw ValidationException::withMessages([
                'tax_code' => [$this->overlappingTaxMessage($candidate, $conflictingTax)],
            ]);
        }
    }

    // mencari pajak overlapping aktif
    private function findActiveOverlappingTax(CompanyTax $tax, bool $ignoreSameTaxCode = false): ?CompanyTax
    {
        $effectiveStart = $tax->effective_date?->toDateString();
        $effectiveEnd = $tax->end_date?->toDateString();
        $incomeMin = $this->decimalMaxZeroString($tax->income_min ?? 0);
        $incomeMax = $tax->income_max !== null ? $this->decimalMaxZeroString($tax->income_max) : null;

        // sistem mencari pajak aktif yang punya kombinasi sama
        $query = CompanyTax::query()
            ->where('is_active', true)
            ->where('tax_type', strtoupper((string) $tax->tax_type))
            ->where('calculation_method', strtoupper((string) $tax->calculation_method))
            ->where('employment_scope', CompanyTax::normalizeEmploymentScope((string) ($tax->employment_scope ?? '')))
            ->where('npwp_scope', CompanyTax::normalizeNpwpScope((string) ($tax->npwp_scope ?? '')))
            ->where('ptkp_scope', CompanyTax::normalizePtkpScope((string) ($tax->ptkp_scope ?? '')));

        // jika data pajak sudah memiliki ID maka jangan diikutkan data dengan
        // ID yang sama dalam pencarian. agar data tidak dianggap bentrok dengan
        // dirinya sendiri
        if ($tax->getKey() !== null) {
            $query->whereKeyNot($tax->getKey());
        }

        // mengabaikan pajak dengan kode sama
        if ($ignoreSameTaxCode) {
            $query->where('tax_code', '!=', strtoupper((string) $tax->tax_code));
        }

        // hanya mencari pajak yang sudah disetujui
        if ($this->hasApprovalColumns()) {
            $query->where('approval_status', CompanyTax::APPROVAL_APPROVED);
        }

        // jika calon pajak memiliki tanggal akhir, cari pajak lain yang tanggal mulainya
        // kosong atau tanggal mulainya tidak melewati tanggal akhir calon pajak
        if ($effectiveEnd !== null) {
            $query->where(function ($query) use ($effectiveEnd) {
                $query->whereNull('effective_date')
                    ->orWhereDate('effective_date', '<=', $effectiveEnd);
            });
        }

        // memeriksa batas akhir periode pajak lain
        if ($effectiveStart !== null) {
            $query->where(function ($query) use ($effectiveStart) {
                $query->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $effectiveStart);
            });
        }

        // memeriksa batas minimum penghasilan pajak
        if ($incomeMax !== null) {
            $query->where(function ($query) use ($incomeMax) {
                $query->whereNull('income_min')
                    ->orWhere('income_min', '<=', $incomeMax);
            });
        }

        $query
            ->where(function ($query) use ($incomeMin) {
                $query->whereNull('income_max')
                    ->orWhere('income_max', '>=', $incomeMin);
            })
            ->orderBy('effective_date')
            ->orderBy('tax_code');

        return $query->first();
    }

    // pesan overlap
    private function overlappingTaxMessage(CompanyTax $tax, CompanyTax $conflictingTax): string
    {
        return sprintf(
            'Pajak %s tidak dapat diaktifkan karena overlap dengan pajak aktif %s pada tipe, metode, scope, periode, dan range penghasilan yang sama.',
            $tax->tax_code,
            $conflictingTax->tax_code
        );
    }

    private function decimalMaxZeroString(mixed $value): string
    {
        if ($value instanceof BigDecimal) {
            $decimal = $value;
        } elseif ($value === null || $value === '') {
            $decimal = BigDecimal::zero();
        } else {
            $decimal = BigDecimal::of((string) $value);
        }

        $safeDecimal = $decimal->isLessThan(BigDecimal::zero()) ? BigDecimal::zero() : $decimal;

        return (string) $safeDecimal->toScale(2, RoundingMode::HALF_UP);
    }

    /**
     * @return array<int,array{before:array<string,mixed>,after:array<string,mixed>}>
     */

    // mengatur kondisi versi lama ketika versi baru aktif
    private function supersedePriorTaxVersions(CompanyTax $tax): array
    {
        if (!$this->hasVersionColumns()) {
            return [];
        }

        // menentukan tanggal mulai versi baru
        $businessNow = PayrollRateSetting::businessNow();
        $effectiveStart = $tax->effective_date
            ? Carbon::parse($tax->effective_date, PayrollRateSetting::businessTimezone())->startOfDay()
            : $businessNow->copy()->startOfDay();

        // menentukan tanggal akhir versi lama. tanggal berakhir versi lama
        // ditetapkan satu hari sebelum versi baru mulai berlaku
        $cutoffDate = $effectiveStart->copy()->subDay()->toDateString();
        // mengecek apakah versi baru berlaku di masa depan
        $isFutureVersion = $effectiveStart->gt($businessNow->copy()->startOfDay());

        // mencari versi pajak lama yang masih aktif
        $activeVersions = CompanyTax::query()
            ->where('tax_code', strtoupper((string) $tax->tax_code))
            ->where('tax_id', '!=', $tax->tax_id)
            ->where('approval_status', CompanyTax::APPROVAL_APPROVED)
            ->where('is_active', true)
            ->lockForUpdate()
            ->get();

        $changes = [];

        // memproses setiap versi yang ditemukan
        foreach ($activeVersions as $activeVersion) {
            $before = $activeVersion->toArray();
            // memotong tanggal akhir versi lama
            $payload = [
                'end_date' => $this->earliestEndDate($activeVersion->end_date?->toDateString(), $cutoffDate),
            ];

            // jika versi baru berlaku sekarang berarti versi baru sudah harus berlaku sekarang
            if (!$isFutureVersion) {
                $payload['is_active'] = false;
                $payload['version_status'] = CompanyTax::VERSION_SUPERSEDED;
                $payload['superseded_by_tax_id'] = $tax->tax_id;
            }

            $activeVersion->update($payload);
            $changes[] = [
                'before' => $before,
                'after' => $activeVersion->fresh()->toArray(),
            ];
        }

        return $changes;
    }

    // digunakan untuk memilih tanggal akhir paling awal dari dua tanggal
    private function earliestEndDate(?string $currentEndDate, string $candidateEndDate): string
    {
        // jika tanggal akhir lama belum ada atau kosong maka gunakan tanggal akhir baru
        if ($currentEndDate === null || $currentEndDate === '') {
            return $candidateEndDate;
        }

        // jika tanggal akhir lama lebih awal atau sama dengan tanggal akhir baru maka
        // pertahankan tanggal lama. jika tanggal akhir baru lebih awal, gunakan tanggal baru.
        return Carbon::parse($currentEndDate)->lte(Carbon::parse($candidateEndDate))
            ? Carbon::parse($currentEndDate)->toDateString()
            : $candidateEndDate;

        // fungsi ini gunanya untuk memastikan tanggal akhir versi pajak lama tidak melewati versi baru
        // tapi juga tidak memperpanjang tanggal akhir lama kalau sebelumnya sudah lebih pendek
    }

    private function hasVersionColumns(): bool
    {
        return Schema::hasColumn('company_taxes', 'version')
            && Schema::hasColumn('company_taxes', 'version_status')
            && Schema::hasColumn('company_taxes', 'superseded_by_tax_id');
    }

    private function isTaxVersionIdentityLocked(CompanyTax $tax): bool
    {
        return $this->hasVersionColumns() && (int) ($tax->version ?? 1) > 1;
    }

    private function buildTaxVersionHistory(string $taxCode)
    {
        $normalizedTaxCode = strtoupper(trim($taxCode));
        if ($normalizedTaxCode === '') {
            return collect();
        }

        $query = CompanyTax::query()
            ->where('tax_code', $normalizedTaxCode);

        if ($this->hasVersionColumns()) {
            $query->orderByDesc('version');
        }

        return $query
            ->orderByDesc('updated_at')
            ->orderByDesc('tax_id')
            ->limit(12)
            ->get();
    }

    private function latestTaxVersionsQuery()
    {
        if (!$this->hasVersionColumns()) {
            return CompanyTax::query();
        }

        $table = (new CompanyTax())->getTable();
        $latestVersions = CompanyTax::query()
            ->select('tax_code')
            ->selectRaw('MAX(version) as latest_version')
            ->groupBy('tax_code');

        return CompanyTax::query()
            ->from("{$table} as ct")
            ->joinSub($latestVersions, 'latest_tax_versions', function ($join): void {
                $join->on('ct.tax_code', '=', 'latest_tax_versions.tax_code')
                    ->on('ct.version', '=', 'latest_tax_versions.latest_version');
            })
            ->select('ct.*')
            ->selectSub(
                CompanyTax::query()
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('company_taxes.tax_code', 'ct.tax_code'),
                'version_total'
            )
            ->selectSub(
                CompanyTax::query()
                    ->selectRaw('MAX(version)')
                    ->whereColumn('company_taxes.tax_code', 'ct.tax_code'),
                'latest_version'
            );
    }

    /**
     * @return array{total:int,pending:int,approved:int,rejected:int}
     */
    private function taxVersionStats(): array
    {
        $approvalEnabled = $this->hasApprovalColumns();

        return [
            'total' => CompanyTax::count(),
            'pending' => $approvalEnabled
                ? CompanyTax::where('approval_status', CompanyTax::APPROVAL_PENDING)->count()
                : 0,
            'approved' => $approvalEnabled
                ? CompanyTax::where('approval_status', CompanyTax::APPROVAL_APPROVED)->count()
                : 0,
            'rejected' => $approvalEnabled
                ? CompanyTax::where('approval_status', CompanyTax::APPROVAL_REJECTED)->count()
                : 0,
        ];
    }

    private function hasApprovalColumns(): bool
    {
        return Schema::hasColumn('company_taxes', 'approval_status');
    }

    private function ensureApprovalEnabled(): void
    {
        if (!$this->hasApprovalColumns()) {
            abort(500, 'Fitur approval pajak belum aktif. Jalankan migration terbaru terlebih dahulu.');
        }
    }

    private function requireDirector(Request $request): void
    {
        $user = $request->user();
        $role = strtolower((string) ($user->role ?? ''));

        if (!$user || !in_array($role, ['director', 'direktur'], true)) {
            abort(403, 'Only DIRECTOR can approve/reject taxes.');
        }
    }
}
