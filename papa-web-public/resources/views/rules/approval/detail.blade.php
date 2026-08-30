@extends('layouts.app-director')

@section('title', 'Detail Persetujuan Aturan')

@php
    use App\Models\Rules\RuleVersion;

    $definition = is_array($ruleVersion->definition) ? $ruleVersion->definition : [];
    $meta = is_array($definition['meta'] ?? null) ? $definition['meta'] : [];
    $action = $definition['action'] ?? [];
    $conditions = $definition['conditions'] ?? [];

    $operatorText = [
        '==' => 'sama dengan',
        '!=' => 'tidak sama dengan',
        '>' => 'lebih besar dari',
        '<' => 'lebih kecil dari',
        '>=' => 'lebih besar atau sama dengan',
        '<=' => 'lebih kecil atau sama dengan',
        'IN' => 'termasuk',
        'NOT_IN' => 'tidak termasuk',
        'CONTAINS' => 'mengandung',
    ];

    $actionTypeText = [
        'SET_COMPONENT' => 'Set komponen',
        'ADD_COMPONENT' => 'Tambah komponen',
        'MULTIPLY_COMPONENT' => 'Kalikan komponen',
        'SUBTRACT_COMPONENT' => 'Kurangi komponen',
    ];

    $formatValue = function ($value) {
        if (is_array($value)) {
            return implode(', ', array_map(fn($item) => is_scalar($item) ? (string) $item : json_encode($item), $value));
        }

        if ($value === true) {
            return 'true';
        }

        if ($value === false) {
            return 'false';
        }

        if ($value === null || $value === '') {
            return '-';
        }

        return (string) $value;
    };

    $humanizeWords = function (string $rawText): string {
        $normalized = strtolower(trim($rawText));
        $normalized = str_replace(['.', '_'], ' ', $normalized);
        $normalized = preg_replace('/\s+/', ' ', $normalized) ?: '';

        $dictionary = [
            'pph21' => 'pajak pph 21',
            'pph 21' => 'pajak pph 21',
            'overtime' => 'lembur',
            'unpaid leave' => 'cuti tanpa dibayar',
            'leave without pay' => 'cuti tanpa dibayar',
            'late deduction' => 'potongan keterlambatan',
            'deduction' => 'potongan',
            'allowance' => 'tunjangan',
            'attendance' => 'kehadiran',
        ];

        return trim(strtr($normalized, $dictionary));
    };

    $humanizeToken = function (string $token) use ($humanizeWords): string {
        $normalized = strtolower(trim($token));
        if ($normalized === '') {
            return '-';
        }

        $exactMap = [
            'employee.status' => 'status karyawan',
            'employee.employment_status' => 'status kepegawaian',
            'employee.grade' => 'grade karyawan',
            'employee.performance_score' => 'nilai kinerja',
            'employee.position' => 'jabatan karyawan',
            'attendance.present_days' => 'jumlah hari hadir',
            'attendance.absent_days' => 'jumlah hari tidak hadir',
            'attendance.work_days' => 'jumlah hari kerja',
            'attendance.late_minutes' => 'jumlah menit keterlambatan',
            'attendance.overtime_hours' => 'jumlah jam lembur',
            'attendance.overtime_minutes' => 'jumlah menit lembur',
            'attendance.unpaid_leave_days' => 'jumlah hari cuti tanpa dibayar',
            'salary.basic' => 'gaji pokok',
            'salary.gross' => 'gaji kotor',
            'salary.net' => 'take home pay',
        ];

        if (isset($exactMap[$normalized])) {
            return $exactMap[$normalized];
        }

        if (str_starts_with($normalized, 'rates.')) {
            return 'tarif ' . $humanizeWords(substr($normalized, 6));
        }

        if (str_starts_with($normalized, 'components.')) {
            return 'komponen ' . $humanizeWords(substr($normalized, 11));
        }

        if (str_starts_with($normalized, 'attendance.')) {
            return 'data kehadiran ' . $humanizeWords(substr($normalized, 11));
        }

        if (str_starts_with($normalized, 'employee.')) {
            return 'data karyawan ' . $humanizeWords(substr($normalized, 9));
        }

        if (str_starts_with($normalized, 'salary.')) {
            return 'data gaji ' . $humanizeWords(substr($normalized, 7));
        }

        return $humanizeWords($normalized);
    };

    $humanizeFormula = function ($formula) use ($humanizeToken): string {
        $formulaText = trim((string) $formula);
        if ($formulaText === '' || $formulaText === '-') {
            return '-';
        }

        $formulaText = preg_replace_callback('/\b[a-zA-Z_][a-zA-Z0-9_\.]*\b/', function ($matches) use ($humanizeToken) {
            return $humanizeToken((string) $matches[0]);
        }, $formulaText) ?? $formulaText;

        $formulaText = strtr($formulaText, [
            '>=' => ' lebih besar atau sama dengan ',
            '<=' => ' lebih kecil atau sama dengan ',
            '==' => ' sama dengan ',
            '!=' => ' tidak sama dengan ',
            '*' => ' dikali ',
            '/' => ' dibagi ',
            '+' => ' ditambah ',
            '-' => ' dikurangi ',
        ]);

        $formulaText = preg_replace('/\s+/', ' ', $formulaText) ?: '';

        return trim($formulaText);
    };

    $conditionToText = function ($node) use (&$conditionToText, $formatValue, $operatorText, $humanizeToken) {
        if (!is_array($node) || empty($node)) {
            return '-';
        }

        if (isset($node['rules']) && is_array($node['rules'])) {
            $connector = strtoupper($node['type'] ?? 'AND');
            $glue = $connector === 'OR' ? ' ATAU ' : ' DAN ';

            $parts = collect($node['rules'])
                ->map(fn($child) => $conditionToText($child))
                ->filter(fn($text) => filled($text) && $text !== '-')
                ->values();

            if ($parts->isEmpty()) {
                return '-';
            }

            if ($parts->count() === 1) {
                return $parts->first();
            }

            return '(' . $parts->implode($glue) . ')';
        }

        $field = $humanizeToken((string) ($node['field'] ?? '-'));
        $operator = $operatorText[$node['operator'] ?? ''] ?? ($node['operator'] ?? '-');
        $value = $formatValue($node['value'] ?? null);

        return "{$field} {$operator} {$value}";
    };

    if (is_array($conditions) && array_is_list($conditions)) {
        $conditions = ['type' => 'AND', 'rules' => $conditions];
    }

    $versionStatusMap = [
        RuleVersion::STATUS_DRAFT => ['Draft', 'status-draft'],
        RuleVersion::STATUS_ACTIVE => ['Aktif', 'status-approved'],
        RuleVersion::STATUS_INACTIVE => ['Nonaktif', 'status-inactive'],
        RuleVersion::STATUS_ARCHIVED => ['Arsip', 'status-inactive'],
        RuleVersion::STATUS_EXPIRED => ['Expired', 'status-inactive'],
    ];

    $approvalMap = [
        '' => ['Belum diajukan', 'status-draft'],
        'DRAFT' => ['Belum diajukan', 'status-draft'],
        RuleVersion::APPROVAL_PENDING => ['Menunggu Approval', 'status-pending'],
        RuleVersion::APPROVAL_APPROVED => ['Approved', 'status-approved'],
        RuleVersion::APPROVAL_REJECTED => ['Rejected', 'status-rejected'],
    ];

    $versionStatusKey = strtoupper((string) $ruleVersion->status);
    $approvalStatusKey = strtoupper((string) $ruleVersion->approval_status);

    [$versionStatusLabel, $versionStatusClass] = $versionStatusMap[$versionStatusKey] ?? ['Unknown', 'status-inactive'];
    [$approvalLabel, $approvalClass] = $approvalMap[$approvalStatusKey] ?? ['Unknown', 'status-inactive'];

    $isPendingApproval = $approvalStatusKey === RuleVersion::APPROVAL_PENDING;
    $actionTypeLabel = $actionTypeText[$action['type'] ?? ''] ?? ($action['type'] ?? '-');
    $actionCode = $action['code'] ?? '-';
    $formula = $action['formula'] ?? '-';
    $formulaHuman = $humanizeFormula($formula);
    $targetComponent = collect($ruleVersion->salaryComponents ?? [])->first(
        fn($component) => strtoupper((string) ($component->component_code ?? '')) === strtoupper((string) $actionCode),
    );
    $actionTarget = $targetComponent?->component_name ?: $humanizeToken('components.' . strtolower((string) $actionCode));
    $conditionHuman = $conditionToText($conditions);
    $actionSentenceText = [
        'SET_COMPONENT' => 'tetapkan nilai',
        'ADD_COMPONENT' => 'tambahkan nilai ke',
        'MULTIPLY_COMPONENT' => 'kalikan nilai',
        'SUBTRACT_COMPONENT' => 'kurangi nilai dari',
    ][strtoupper((string) ($action['type'] ?? ''))] ?? strtolower($actionTypeLabel);
    $actionDescription = trim($actionTypeLabel . ' ' . $actionTarget);
    if ($formulaHuman !== '-' && $formulaHuman !== '') {
        $actionDescription .= ' menggunakan rumus ' . $formulaHuman;
    }
    $actionDescription = trim($actionDescription, " \t\n\r\0\x0B.") . '.';
    $definitionPreviewSentence = ($conditionHuman !== '-' ? 'Jika ' . $conditionHuman . ', maka ' : 'Maka ')
        . $actionSentenceText . ' ' . $actionTarget;
    if ($formulaHuman !== '-' && $formulaHuman !== '') {
        $definitionPreviewSentence .= ' dengan rumus ' . $formulaHuman;
    }
    $definitionPreviewSentence = trim($definitionPreviewSentence, " \t\n\r\0\x0B.") . '.';
    $formatDate = function ($value, string $fallback = '-') {
        if (blank($value)) {
            return $fallback;
        }

        try {
            return \Carbon\Carbon::parse($value)->format('d M Y');
        } catch (\Throwable $exception) {
            return (string) $value;
        }
    };
    $effectiveDateLabel = $formatDate($meta['effective_date'] ?? null);
    $endDateLabel = $formatDate($meta['end_date'] ?? null, 'Tidak ada batas');
    $decisionAt = $ruleVersion->approved_at?->format('d M Y H:i') ?? $ruleVersion->rejected_at?->format('d M Y H:i') ?? '-';
    $createdByName = $ruleVersion->creator?->profiles?->name ?: ($ruleVersion->creator?->name ?: '-');
    $decisionBy = $ruleVersion->approved_by
        ? ($ruleVersion->approver?->profiles?->name ?: ($ruleVersion->approver?->name ?: '-'))
        : ($ruleVersion->rejected_by
            ? ($ruleVersion->rejector?->profiles?->name ?: ($ruleVersion->rejector?->name ?: '-'))
            : '-');
    $currentStage = $isPendingApproval ? 'Menunggu Keputusan Direktur' : 'Selesai';
    $versions = collect($versions ?? []);
    $versionStats = [
        'total' => $versions->count(),
        'active' => $versions->where('status', RuleVersion::STATUS_ACTIVE)->count(),
        'pending' => $versions->where('approval_status', RuleVersion::APPROVAL_PENDING)->count(),
    ];
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/approval/detail.css') }}?v={{ filemtime(public_path('css/payroll/rules/approval/detail.css')) }}">
@endpush

@section('main')
    <div class="main-content rule-approval-page">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap:12px;">
                <div>
                    <h1 class="mb-0">Rincian Persetujuan Aturan</h1>
                    <div class="text-muted">Tinjau detail aturan dan progres persetujuan sebelum mengambil keputusan.</div>
                </div>
                <a href="{{ route('rule-approval-director') }}" class="btn btn-light">
                    <i class="fas fa-arrow-left mr-1"></i> Kembali
                </a>
            </div>

            <div class="section-body">
                @if (session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif

                @if (session('error'))
                    <div class="alert alert-danger">{{ session('error') }}</div>
                @endif

                @if ($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @endif

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <div class="detail-head-clean">
                            <div>
                                <h4 class="mb-1">Rincian Pengajuan Aturan</h4>
                                <p class="text-muted mb-0">Informasi lengkap aturan yang sedang ditinjau direktur.</p>
                            </div>
                            <div class="text-md-right">
                                <span class="detail-small-label">Status Akhir</span>
                                <div class="mt-1">
                                    <span class="status-pill {{ $approvalClass }}">{{ $approvalLabel }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="detail-grid-clean">
                            <div class="detail-item-clean">
                                <span class="label">Rule Version ID</span>
                                <span class="value">RULE-{{ $ruleVersion->id }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Versi</span>
                                <span class="value">v{{ $ruleVersion->version }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Diajukan Pada</span>
                                <span class="value">{{ $ruleVersion->created_at?->format('d M Y H:i') ?? '-' }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Diajukan Oleh</span>
                                <span class="value">{{ $createdByName }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Jenis Aksi</span>
                                <span class="value">{{ $actionTypeLabel }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Komponen Target</span>
                                <span class="value">{{ $action['code'] ?? '-' }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Tanggal Berlaku</span>
                                <span class="value">{{ $effectiveDateLabel }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Tanggal Berakhir</span>
                                <span class="value">{{ $endDateLabel }}</span>
                            </div>
                            <div class="detail-item-clean detail-item-span-2">
                                <span class="label">Formula</span>
                                <span class="value value-code"><code>{{ $action['formula'] ?? '-' }}</code></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <div class="detail-head-clean">
                            <div>
                                <h5 class="detail-section-title mb-1">Riwayat Versi</h5>
                                <p class="text-muted mb-0">Seluruh versi aturan ini dapat dibuka dari daftar berikut.</p>
                            </div>
                            <div class="version-summary-clean">
                                <span>{{ $versionStats['total'] }} versi</span>
                                <span>{{ $versionStats['active'] }} aktif</span>
                                <span>{{ $versionStats['pending'] }} pending</span>
                            </div>
                        </div>

                        <div class="approval-track-clean rule-version-track">
                            @forelse ($versions as $versionItem)
                                @php
                                    $itemStatusKey = strtoupper((string) $versionItem->status);
                                    $itemApprovalKey = strtoupper((string) $versionItem->approval_status);
                                    [$itemStatusLabel, $itemStatusClass] = $versionStatusMap[$itemStatusKey] ?? ['Unknown', 'status-inactive'];
                                    [$itemApprovalLabel, $itemApprovalClass] = $approvalMap[$itemApprovalKey] ?? ['Unknown', 'status-inactive'];
                                    $isCurrentVersion = $versionItem->is($ruleVersion);
                                    $itemFormula = data_get($versionItem->definition, 'action.formula', '-');
                                    $itemEffectiveDate = $formatDate(data_get($versionItem->definition, 'meta.effective_date'));
                                    $itemEndDate = $formatDate(data_get($versionItem->definition, 'meta.end_date'), 'Tidak ada batas');
                                @endphp
                                <div class="approval-row-clean rule-version-row">
                                    <div class="rule-version-main">
                                        <div class="rule-version-title">Versi {{ $versionItem->version }} - {{ $versionItem->rule?->name ?? ('Rule #' . $versionItem->rule_id) }}</div>
                                        <div class="rule-version-formula">{{ $itemFormula }}</div>
                                        <div class="rule-version-meta">
                                            Diperbarui: {{ $versionItem->updated_at?->format('d F Y') ?? '-' }}
                                            &bull; Berlaku: {{ $itemEffectiveDate }}
                                            &bull; Berakhir: {{ $itemEndDate }}
                                        </div>
                                    </div>
                                    <div class="rule-version-actions">
                                        <span class="status-pill {{ $itemStatusClass }}">{{ $itemStatusLabel }}</span>
                                        <span class="status-pill {{ $itemApprovalClass }}">{{ $itemApprovalLabel }}</span>
                                        @if ($isCurrentVersion)
                                            <span class="text-muted small">Sedang Dibuka</span>
                                        @else
                                            <a href="{{ route('rule-approval-detail-director', $versionItem) }}" class="btn btn-light btn-sm">Detail</a>
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <div class="approval-row-clean">
                                    <span class="text-muted">Belum ada riwayat versi untuk rule ini.</span>
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <h5 class="detail-section-title">Keterangan Aturan</h5>
                        <div class="json-section-clean rule-human-preview">
                            <span class="label">Preview Aturan</span>
                            <div class="rule-preview-stack">
                                <div class="rule-preview-row rule-preview-row-main">
                                    <span class="preview-label">Makna Aturan</span>
                                    <p>{{ $definitionPreviewSentence }}</p>
                                </div>
                                <div class="rule-preview-row">
                                    <span class="preview-label">Kondisi</span>
                                    <p>{{ $conditionHuman }}</p>
                                </div>
                                <div class="rule-preview-row">
                                    <span class="preview-label">Aksi</span>
                                    <p>{{ ucfirst($actionDescription) }}</p>
                                </div>
                                <div class="rule-preview-row rule-preview-row-split">
                                    <div>
                                        <span class="preview-label">Target Komponen</span>
                                        <p>{{ $actionTarget }}</p>
                                    </div>
                                    <div>
                                        <span class="preview-label">Periode Berlaku</span>
                                        <p>{{ $effectiveDateLabel }} sampai {{ $endDateLabel }}</p>
                                    </div>
                                    <div>
                                        <span class="preview-label">Prioritas</span>
                                        <p>{{ $meta['priority'] ?? 'NORMAL' }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <h5 class="detail-section-title">Progres Persetujuan</h5>
                        <div class="approval-track-clean">
                            <div class="approval-row-clean">
                                <span class="role">Direktur</span>
                                <span class="status-pill {{ $approvalClass }}">{{ $approvalLabel }}</span>
                            </div>
                            <div class="approval-row-clean">
                                <span class="role">Status Versi</span>
                                <span class="status-pill {{ $versionStatusClass }}">{{ $versionStatusLabel }}</span>
                            </div>
                            <div class="approval-row-clean">
                                <span class="role">Diputuskan Oleh</span>
                                <span>{{ $decisionBy }}</span>
                            </div>
                            <div class="approval-row-clean">
                                <span class="role">Diputuskan Pada</span>
                                <span>{{ $decisionAt }}</span>
                            </div>
                            <div class="approval-row-clean current-stage">
                                <span class="role">Tahap Saat Ini</span>
                                <span class="stage-text">{{ $currentStage }}</span>
                            </div>
                            <div class="approval-row-clean current-stage">
                                <span class="role">Catatan Keputusan</span>
                                <span class="stage-text">{{ $ruleVersion->decision_notes ?: '-' }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <h5 class="detail-section-title">Keputusan Direktur</h5>
                        @if ($isPendingApproval)
                            <div class="decision-grid-clean">
                                <form method="POST" action="{{ route('rule-approval-approve-director', $ruleVersion) }}"
                                    class="decision-box-clean decision-approve-clean">
                                    @csrf
                                    <div class="form-group mb-3">
                                        <label class="decision-label-clean">Catatan Approval</label>
                                        <textarea name="notes" class="form-control decision-textarea-clean" rows="4"
                                            placeholder="Opsional, misalnya arahan implementasi aturan."></textarea>
                                    </div>
                                    <button type="submit" class="btn btn-success btn-block">
                                        <i class="fas fa-check mr-1"></i>Approve Rule
                                    </button>
                                </form>

                                <form method="POST" action="{{ route('rule-approval-reject-director', $ruleVersion) }}"
                                    class="decision-box-clean decision-reject-clean">
                                    @csrf
                                    <div class="form-group mb-3">
                                        <label class="decision-label-clean">Catatan Revisi / Penolakan</label>
                                        <textarea name="notes" class="form-control decision-textarea-clean" rows="4"
                                            placeholder="Wajib diisi untuk menjelaskan alasan reject." required></textarea>
                                    </div>
                                    <button type="submit" class="btn btn-danger btn-block">
                                        <i class="fas fa-times mr-1"></i>Reject Rule
                                    </button>
                                </form>
                            </div>
                        @else
                            <div class="approval-static-note">
                                Tidak ada aksi approval yang tersedia untuk status saat ini.
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
