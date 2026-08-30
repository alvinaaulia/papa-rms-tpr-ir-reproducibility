@extends('layouts.app-hrd')

@section('title', 'Aturan Gaji')

@php
    $rules = $rules ?? new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10);
    $summary = $summary ?? [];
    $totalRuleCount = (int) ($summary['total_versions'] ?? 0);
    $activeRuleCount = (int) ($summary['active_versions'] ?? 0);
    $draftRuleCount = (int) ($summary['draft_versions'] ?? 0);
    $inactiveRuleCount = (int) ($summary['inactive_versions'] ?? 0);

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
        'SET_COMPONENT' => 'menetapkan nilai komponen',
        'ADD_COMPONENT' => 'menambahkan nilai komponen',
        'MULTIPLY_COMPONENT' => 'mengalikan nilai komponen',
        'SUBTRACT_COMPONENT' => 'mengurangi nilai komponen',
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

    $statusBadgeClass = function ($status) {
        return match (strtoupper((string) $status)) {
            'ACTIVE' => 'badge-aktif',
            'DRAFT' => 'badge-draft',
            'EXPIRED' => 'badge-nonaktif',
            default => 'badge-nonaktif',
        };
    };

    $approvalBadgeClass = function ($status) {
        return match (strtoupper((string) $status)) {
            '', 'DRAFT' => 'badge-nonaktif',
            'APPROVED' => 'badge-approved',
            'REJECTED' => 'badge-rejected',
            default => 'badge-pending',
        };
    };

    $approvalLabel = function ($status) {
        return match (strtoupper((string) $status)) {
            '', 'DRAFT' => 'Belum diajukan',
            'APPROVED' => 'Approved',
            'REJECTED' => 'Rejected',
            default => 'Pending',
        };
    };
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/repository/rules-repository.css') }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="mb-0">Daftar Aturan</h1>
                    <div class="page-subtitle" style="margin-top: 1px;">
                        Kelola aturan untuk penggajian karyawan
                    </div>
                </div>
            </div>

            <div class="card rule-card mb-4">
                <div class="card-body pb-1">
                    <div class="row rule-stats mb-0">
                        <div class="col-lg-3 col-md-6 mb-3">
                            <div class="rule-stat-card">
                                <div class="rule-stat-label">Total Versi Aturan</div>
                                <div class="rule-stat-value">{{ $totalRuleCount }}</div>
                            </div>
                        </div>
                        <div class="col-lg-3 col-md-6 mb-3">
                            <div class="rule-stat-card">
                                <div class="rule-stat-label">Total Versi Aktif</div>
                                <div class="rule-stat-value is-active">{{ $activeRuleCount }}</div>
                            </div>
                        </div>
                        <div class="col-lg-3 col-md-6 mb-3">
                            <div class="rule-stat-card">
                                <div class="rule-stat-label">Total Versi Draft</div>
                                <div class="rule-stat-value">{{ $draftRuleCount }}</div>
                            </div>
                        </div>
                        <div class="col-lg-3 col-md-6 mb-3">
                            <div class="rule-stat-card">
                                <div class="rule-stat-label">Total Versi Tidak Aktif</div>
                                <div class="rule-stat-value is-inactive">{{ $inactiveRuleCount }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card rule-card">
                <div class="card-body">
                    <div class="rule-tools">
                        <div class="rule-filter-bar">
                            <label for="statusFilter" class="mb-1 font-weight-600">Filter Status</label>
                            <select id="statusFilter" class="form-control select2">
                                <option value="ALL">Semua Status</option>
                                <option value="ACTIVE">Aktif</option>
                                <option value="NON_ACTIVE">Non Aktif</option>
                                <option value="APPROVED">Disetujui</option>
                                <option value="PENDING">Pending</option>
                                <option value="DRAFT">Draft</option>
                                <option value="REJECTED">Ditolak</option>
                            </select>
                        </div>

                        <div class="rule-search-bar">
                            <label for="ruleSearch" class="mb-1 font-weight-600">Cari Aturan</label>
                            <input type="text" id="ruleSearch" class="form-control"
                                placeholder="Cari nama aturan atau ringkasan..." />
                        </div>

                        <div class="rule-action">
                            <a href="{{ url('/hrd/rules/create') }}" class="btn btn-primary">
                                <i class="fas fa-plus"></i> Buat Aturan Baru
                            </a>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover rule-table">
                            <thead>
                                <tr>
                                    <th>Nama Aturan</th>
                                    <th>Deskripsi Aturan</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($rules as $rule)
                                    @php
                                        $ruleModel = $rule;
                                        $version = $ruleModel->latestVersion;

                                        $definition = is_array($version?->definition) ? $version->definition : [];
                                        $conditions = $definition['conditions'] ?? [];
                                        $action = $definition['action'] ?? [];

                                        if (is_array($conditions) && array_is_list($conditions)) {
                                            $conditions = [
                                                'type' => 'AND',
                                                'rules' => $conditions,
                                            ];
                                        }

                                        $conditionText = $conditionToText($conditions);

                                        $actionType =
                                            $actionTypeText[$action['type'] ?? ''] ?? 'memproses komponen';
                                        $actionCode = $action['code'] ?? '-';
                                        $formula = $action['formula'] ?? '-';
                                        $formulaHuman = $humanizeFormula($formula);
                                        $actionTarget = $humanizeToken('components.' . strtolower((string) $actionCode));

                                        $actionDescription = trim($actionType . ' ' . $actionTarget);
                                        if ($formulaHuman !== '-' && $formulaHuman !== '') {
                                            $actionDescription .= ' menggunakan rumus ' . $formulaHuman;
                                        }
                                        $actionDescription = trim($actionDescription, " \t\n\r\0\x0B.") . '.';

                                        $ruleDescription = trim((string) ($ruleModel?->description ?? ''));
                                        if ($ruleDescription === '') {
                                            $ruleDescription = 'Jika ' . $conditionText . ', maka ' . $actionDescription;
                                        }

                                        $status = strtoupper((string) ($version?->status ?? 'DRAFT'));
                                        $approvalStatus = strtoupper((string) ($version?->approval_status ?? ''));
                                        $activationFilterStatus = match ($status) {
                                            'ACTIVE' => 'ACTIVE',
                                            'DRAFT' => 'DRAFT',
                                            default => 'NON_ACTIVE',
                                        };
                                        $approvalFilterStatus = match ($approvalStatus) {
                                            '', 'DRAFT' => 'DRAFT',
                                            'APPROVED' => 'APPROVED',
                                            'REJECTED' => 'REJECTED',
                                            default => 'PENDING',
                                        };
                                    @endphp

                                    <tr class="rule-row" data-activation-status="{{ $activationFilterStatus }}"
                                        data-approval-status="{{ $approvalFilterStatus }}">
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div class="rule-icon mr-3">
                                                    <i class="fas fa-bolt"></i>
                                                </div>

                                                <div>
                                                    <div class="rule-name">{{ $ruleModel?->name ?? '-' }}</div>
                                                    <div class="rule-sub">
                                                        Diperbarui {{ $version->created_at?->diffForHumans() ?? '-' }}
                                                        @if ($version?->version)
                                                            • Versi {{ $version->version }}
                                                        @endif
                                                        @if (isset($ruleModel->versions_count))
                                                            • {{ $ruleModel->versions_count }} versi
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </td>

                                        <td class="rule-summary">
                                            {{ ucfirst($ruleDescription) }}
                                        </td>

                                        <td class="status-cell">
                                            <div class="status-inline">
                                                <span class="badge-status {{ $statusBadgeClass($status) }}">
                                                    <i class="fas fa-circle" style="font-size:8px;"></i>
                                                    Aktivasi: {{ ucfirst(strtolower($status)) }}
                                                </span>

                                                <span class="badge-status {{ $approvalBadgeClass($approvalStatus) }}">
                                                    <i class="fas fa-check-circle" style="font-size:10px;"></i>
                                                    Approval: {{ $approvalLabel($approvalStatus) }}
                                                </span>
                                            </div>
                                        </td>

                                        <td>
                                            <a href="{{ route('hrd.rules.show', $version) }}"
                                                class="btn btn-primary btn-sm btn-detail">
                                                Detail
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4">
                                            <div class="empty-state">
                                                <div><i class="fas fa-inbox"></i></div>
                                                <div class="font-weight-600 mb-1">Belum ada aturan</div>
                                                <div>Silakan buat aturan pertama untuk penggajian.</div>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                                <tr id="filtered-empty-row" style="display: none;">
                                    <td colspan="4">
                                        <div class="empty-state py-4">
                                            <div class="font-weight-600 mb-1">Tidak ada aturan yang cocok</div>
                                            <div>Coba ganti pilihan filter status.</div>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap">
                        <div class="footer-meta">
                            @if (method_exists($rules, 'total'))
                                Menampilkan {{ $rules->firstItem() ?? 0 }} sampai
                                {{ $rules->lastItem() ?? 0 }}
                                dari {{ $rules->total() }} aturan
                            @else
                                Menampilkan {{ $rules->count() }} aturan
                            @endif
                        </div>

                        <div>
                            @if (method_exists($rules, 'links'))
                                {{ $rules->links() }}
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/payroll/rules/repository/rules-repository.js') }}"></script>
@endpush
