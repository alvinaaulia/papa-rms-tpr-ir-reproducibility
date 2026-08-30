@extends('layouts.app-hrd')

@section('title', 'Detail Aturan Gaji')

@php
    use App\Models\Rules\RuleVersion;

    $definition = is_array($ruleVersion->definition) ? $ruleVersion->definition : [];
    $meta = is_array($definition['meta'] ?? null) ? $definition['meta'] : [];
    $conditions = $definition['conditions'] ?? [];
    $action = $definition['action'] ?? [];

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
            return implode(
                ', ',
                array_map(fn($item) => is_scalar($item) ? (string) $item : json_encode($item), $value),
            );
        }

        if ($value === true) {
            return 'ya';
        }

        if ($value === false) {
            return 'tidak';
        }

        if ($value === null || $value === '') {
            return '-';
        }

        if (is_numeric($value)) {
            return (string) $value;
        }

        return '"' . (string) $value . '"';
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

    $conditionToText = function ($node) use (&$conditionToText, $operatorText, $formatValue, $humanizeToken) {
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
        $conditions = [
            'type' => 'AND',
            'rules' => $conditions,
        ];
    }

    $statusMap = [
        'ACTIVE' => ['Aktif', 'status-approved'],
        'DRAFT' => ['Draft', 'status-draft'],
        'INACTIVE' => ['Nonaktif', 'status-inactive'],
        'ARCHIVED' => ['Arsip', 'status-inactive'],
        'EXPIRED' => ['Expired', 'status-inactive'],
    ];

    $approvalMap = [
        '' => ['Belum diajukan', 'status-draft'],
        'DRAFT' => ['Belum diajukan', 'status-draft'],
        'PENDING' => ['Menunggu Approval', 'status-pending'],
        'APPROVED' => ['Approved', 'status-approved'],
        'REJECTED' => ['Rejected', 'status-rejected'],
    ];

    $statusKey = strtoupper((string) $ruleVersion->status);
    $approvalKey = strtoupper((string) $ruleVersion->approval_status);

    [$statusLabel, $statusClass] = $statusMap[$statusKey] ?? ['Unknown', 'status-inactive'];
    [$approvalLabel, $approvalClass] = $approvalMap[$approvalKey] ?? ['Unknown', 'status-inactive'];

    $actionType = $actionTypeText[$action['type'] ?? ''] ?? 'Proses komponen';
    $actionCode = $action['code'] ?? '-';
    $formula = $action['formula'] ?? '-';
    $formulaHuman = $humanizeFormula($formula);
    $targetComponent = collect($ruleVersion->salaryComponents ?? [])->first(
        fn($component) => strtoupper((string) ($component->component_code ?? '')) === strtoupper((string) $actionCode),
    );
    $actionTarget = $targetComponent?->component_name ?: $humanizeToken('components.' . strtolower((string) $actionCode));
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
    $activeDateLabel = $formatDate($meta['effective_date'] ?? null);
    $endDateLabel = $formatDate($meta['end_date'] ?? null, 'Tidak ada batas');
    $actionDescription = trim($actionType . ' ' . $actionTarget);
    if ($formulaHuman !== '-' && $formulaHuman !== '') {
        $actionDescription .= ' menggunakan rumus ' . $formulaHuman;
    }
    $actionDescription = trim($actionDescription, " \t\n\r\0\x0B.") . '.';
    $conditionHuman = $conditionToText($conditions);
    $actionSentenceText = [
        'SET_COMPONENT' => 'tetapkan nilai',
        'ADD_COMPONENT' => 'tambahkan nilai ke',
        'MULTIPLY_COMPONENT' => 'kalikan nilai',
        'SUBTRACT_COMPONENT' => 'kurangi nilai dari',
    ][strtoupper((string) ($action['type'] ?? ''))] ?? strtolower($actionType);
    $definitionPreviewSentence = ($conditionHuman !== '-' ? 'Jika ' . $conditionHuman . ', maka ' : 'Maka ')
        . $actionSentenceText . ' ' . $actionTarget;
    if ($formulaHuman !== '-' && $formulaHuman !== '') {
        $definitionPreviewSentence .= ' dengan rumus ' . $formulaHuman;
    }
    $definitionPreviewSentence = trim($definitionPreviewSentence, " \t\n\r\0\x0B.") . '.';

    $existingDraftVersion = $versions->first(
        fn($versionItem) => strtoupper((string) $versionItem->status) === RuleVersion::STATUS_DRAFT
            && (int) $versionItem->id !== (int) $ruleVersion->id,
    );

    $versionStats = [
        'total' => $versions->count(),
        'active' => $versions->where('status', 'ACTIVE')->count(),
        'pending' => $versions->where('approval_status', 'PENDING')->count(),
    ];

    $currentStatus = strtoupper((string) $ruleVersion->status);
    $currentApprovalStatus = strtoupper((string) $ruleVersion->approval_status);
    $isCurrentActive = $currentStatus === RuleVersion::STATUS_ACTIVE;
    $isApproved = $currentApprovalStatus === RuleVersion::APPROVAL_APPROVED;
    $isPendingApproval = $currentApprovalStatus === RuleVersion::APPROVAL_PENDING;
    $isRejected = $currentApprovalStatus === RuleVersion::APPROVAL_REJECTED;
    $canActivateRule = $isApproved && !$isCurrentActive;
    $canEditCurrent = $currentStatus === RuleVersion::STATUS_DRAFT && !$isApproved;
    $canRepairCurrent = $canEditCurrent && $isRejected;
    $canCreateNewVersion = in_array($currentStatus, [RuleVersion::STATUS_ACTIVE, RuleVersion::STATUS_EXPIRED], true) && $existingDraftVersion === null;

    $noteText = 'Untuk mengaktifkan rule, versi harus disetujui oleh direktur terlebih dahulu.';
    if ($canActivateRule) {
        $noteText = 'Rule sudah disetujui. Klik tombol Aktivasi untuk menjalankannya.';
    } elseif ($isCurrentActive) {
        $noteText = 'Rule ini sudah aktif. Gunakan versi ini untuk perhitungan gaji.';
    } elseif ($isRejected) {
        $noteText = 'Rule ditolak. Revisi versinya atau buat versi baru untuk diajukan kembali.';
    } elseif ($ruleVersion->status === 'DRAFT') {
        $noteText = 'Rule dalam status DRAFT. Selesaikan dan ajukan untuk approval sebelum dapat diaktifkan.';
    }

@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/approval/detail.css') }}?v={{ filemtime(public_path('css/payroll/rules/approval/detail.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/repository/rule-detail.css') }}?v={{ filemtime(public_path('css/payroll/rules/repository/rule-detail.css')) }}">
@endpush

@section('main')
    <div class="main-content rule-approval-page">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap:12px;">
                <div>
                    <h1 class="mb-0">Detail Aturan</h1>
                    <div class="text-muted">Tinjau detail aturan dan progres versi sebelum aktivasi oleh HRD.</div>
                </div>
                <a href="{{ route('hrd.rules') }}" class="btn btn-light">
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
                                <h4 class="mb-1">{{ $ruleVersion->rule?->name ?? '-' }}</h4>
                                <p class="text-muted mb-0">Informasi lengkap versi aturan yang sedang dibuka HRD.</p>
                            </div>
                            <div class="text-md-right detail-head-actions-wrap">
                                <div class="detail-head-actions-row">
                                    <div class="hrd-head-actions">
                                        @if ($canActivateRule)
                                            <form method="POST"
                                                action="{{ route('hrd.rules.activate', ['rule' => $ruleVersion->rule, 'version' => $ruleVersion->version]) }}"
                                                onsubmit="return confirm('Aktifkan aturan versi {{ $ruleVersion->version }}?');">
                                                @csrf
                                                <button type="submit" class="btn btn-success btn-sm">Aktifkan Aturan</button>
                                            </form>
                                            <button type="button" class="btn btn-secondary btn-sm" disabled
                                                title="Versi yang sudah approved tidak dapat diedit.">
                                                <i class="fas fa-lock mr-1"></i> Edit Terkunci
                                            </button>
                                        @elseif ($isCurrentActive)
                                            @if ($canCreateNewVersion)
                                                <form method="POST" action="{{ route('hrd.rules.versions.store', $ruleVersion) }}">
                                                    @csrf
                                                    <button type="submit" class="btn btn-primary btn-sm">Buat Versi Baru</button>
                                                </form>
                                            @elseif ($existingDraftVersion->approval_status === RuleVersion::APPROVAL_APPROVED)
                                                <a href="{{ route('hrd.rules.show', $existingDraftVersion) }}" class="btn btn-primary btn-sm">
                                                    Aktifkan Versi {{ $existingDraftVersion->version }}
                                                </a>
                                            @elseif ($existingDraftVersion->approval_status === RuleVersion::APPROVAL_PENDING)
                                                <button type="button" class="btn btn-light btn-sm" disabled>
                                                    Versi {{ $existingDraftVersion->version }} Menunggu Approval
                                                </button>
                                            @else
                                                <a href="{{ route('hrd.rules.edit', $existingDraftVersion) }}" class="btn btn-primary btn-sm">
                                                    Lanjutkan Draft Versi {{ $existingDraftVersion->version }}
                                                </a>
                                            @endif

                                            <form method="POST" action="{{ route('hrd.rules.disable', $ruleVersion) }}"
                                                onsubmit="return confirm('Nonaktifkan aturan versi {{ $ruleVersion->version }}?');">
                                                @csrf
                                                <button type="submit" class="btn btn-danger btn-sm">Nonaktifkan Aturan</button>
                                            </form>
                                        @elseif ($isPendingApproval)
                                            <button type="button" class="btn btn-light btn-sm" disabled>Menunggu Approval</button>
                                        @elseif ($canRepairCurrent)
                                            <a href="{{ route('hrd.rules.edit', $ruleVersion) }}" class="btn btn-secondary btn-sm btn-repair-rule">
                                                <i class="fas fa-pen mr-1"></i> Perbaiki Aturan
                                            </a>
                                        @elseif ($canEditCurrent)
                                            <a href="{{ route('hrd.rules.edit', $ruleVersion) }}" class="btn btn-secondary btn-sm">
                                                Edit Draft Ini
                                            </a>
                                        @endif
                                    </div>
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
                                <span class="label">Dibuat Pada</span>
                                <span class="value">{{ $ruleVersion->created_at?->format('d M Y H:i') ?? '-' }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Status Versi</span>
                                <span class="value"><span class="status-pill {{ $statusClass }}">{{ $statusLabel }}</span></span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Jenis Aksi</span>
                                <span class="value">{{ $actionType }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Komponen Target</span>
                                <span class="value">{{ $actionCode }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Aktivasi</span>
                                <span class="value">{{ $ruleVersion->activated_at?->format('d M Y H:i') ?? '-' }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Tanggal Berlaku</span>
                                <span class="value">{{ $activeDateLabel }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Tanggal Berakhir</span>
                                <span class="value">{{ $endDateLabel }}</span>
                            </div>
                            <div class="detail-item-clean detail-item-span-2">
                                <span class="label">Formula</span>
                                <span class="value value-code"><code>{{ $formula }}</code></span>
                            </div>
                        </div>

                        <h5 class="detail-section-title mt-4">Riwayat Versi</h5>
                        <div class="approval-track-clean rule-version-track">
                            @forelse ($versions as $versionItem)
                                @php
                                    $versionStatusKey = strtoupper((string) $versionItem->status);
                                    $versionApprovalKey = strtoupper((string) $versionItem->approval_status);
                                    [$versionStatusLabel, $versionStatusClass] = $statusMap[$versionStatusKey] ?? ['Unknown', 'status-inactive'];
                                    [$versionApprovalLabel, $versionApprovalClass] = $approvalMap[$versionApprovalKey] ?? ['Unknown', 'status-inactive'];
                                    $isCurrent = $versionItem->is($ruleVersion);
                                    $versionFormula = data_get($versionItem->definition, 'action.formula', '-');
                                    $versionActiveDate = $formatDate(data_get($versionItem->definition, 'meta.effective_date'));
                                    $versionEndDate = $formatDate(data_get($versionItem->definition, 'meta.end_date'), 'Tidak ada batas');
                                @endphp
                                <div class="approval-row-clean rule-version-row">
                                    <div class="rule-version-main">
                                        <div class="rule-version-title">Versi {{ $versionItem->version }} · {{ $versionItem->rule?->name ?? ('Rule #' . $versionItem->rule_id) }}</div>
                                        <div class="rule-version-formula">{{ $versionFormula }}</div>
                                        <div class="rule-version-meta">
                                            Diperbarui: {{ $versionItem->updated_at?->format('d F Y') ?? '-' }}
                                            &bull; Aktif: {{ $versionActiveDate }}
                                            &bull; Berakhir: {{ $versionEndDate }}
                                        </div>
                                    </div>
                                    <div class="rule-version-actions">
                                        <span class="status-pill {{ $versionStatusClass }}">{{ $versionStatusLabel }}</span>
                                        <span class="status-pill {{ $versionApprovalClass }}">{{ $versionApprovalLabel }}</span>
                                        @if ($isCurrent)
                                            <span class="text-muted">Sedang Dibuka</span>
                                        @elseif ($versionItem->status === 'DRAFT')
                                            <a href="{{ route('hrd.rules.edit', $versionItem) }}" class="btn btn-light btn-sm">Lanjut Edit</a>
                                        @else
                                            <a href="{{ route('hrd.rules.show', $versionItem) }}" class="btn btn-light btn-sm">Lihat Detail</a>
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
                                        <p>{{ $activeDateLabel }} sampai {{ $endDateLabel }}</p>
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
                                <span class="status-pill {{ $statusClass }}">{{ $statusLabel }}</span>
                            </div>
                            <div class="approval-row-clean">
                                <span class="role">Total Versi</span>
                                <span>{{ $versionStats['total'] }} versi</span>
                            </div>
                            <div class="approval-row-clean">
                                <span class="role">Menunggu Approval</span>
                                <span>{{ $versionStats['pending'] }} versi</span>
                            </div>
                            <div class="approval-row-clean current-stage">
                                <span class="role">Catatan Aktivasi</span>
                                <span class="stage-text">{{ $noteText }}</span>
                            </div>
                            <div class="approval-row-clean current-stage">
                                <span class="role">Catatan Keputusan</span>
                                <span class="stage-text">{{ $ruleVersion->decision_notes ?: '-' }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                @if ($ruleVersion->status !== 'DRAFT')
                    <div class="approval-static-note mt-3">
                        Versi ini tidak berstatus draft. Untuk perubahan, buat draft versi baru terlebih dahulu.
                    </div>
                @endif
            </div>
        </section>
    </div>
@endsection
