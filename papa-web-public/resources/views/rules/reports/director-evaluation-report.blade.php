@extends('layouts.app-director')

@section('title', 'Laporan Evaluasi Aturan Penggajian Direktur')

@php
    $statusBadgeClass = function ($status) {
        return match (strtoupper((string) $status)) {
            'ACTIVE' => 'status-active',
            'DRAFT' => 'status-draft',
            default => 'status-inactive',
        };
    };

    $approvalBadgeClass = function ($status) {
        return match (strtoupper((string) $status)) {
            'APPROVED' => 'status-approved',
            'REJECTED' => 'status-rejected',
            default => 'status-pending',
        };
    };

    $componentBadgeClass = function ($status) {
        return match (strtoupper((string) $status)) {
            'ACTIVE' => 'status-approved',
            'INACTIVE' => 'status-rejected',
            'NOT_REGISTERED' => 'status-rejected',
            default => 'status-pending',
        };
    };

    $riskBadgeClass = function ($risk) {
        return match (strtoupper((string) $risk)) {
            'HIGH' => 'status-rejected',
            'MEDIUM' => 'status-pending',
            default => 'status-approved',
        };
    };
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/repository/rules-repository.css') }}">
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/reports/director-evaluation-report.css') }}?v={{ filemtime(public_path('css/payroll/rules/reports/director-evaluation-report.css')) }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="print-report-header">
                <div class="print-report-title">Laporan Evaluasi Aturan Penggajian</div>
                <div class="print-report-subtitle">Monitoring kualitas aturan payroll berdasarkan status, approval, komponen, dan penggunaan.</div>
                <table class="print-meta">
                    <tr>
                        <td style="width: 220px;"><strong>Periode Evaluasi</strong></td>
                        <td>{{ $summary['window_days'] }} hari terakhir (mulai {{ \Carbon\Carbon::parse($summary['window_start'])->format('d M Y') }})</td>
                    </tr>
                    <tr>
                        <td><strong>Tanggal Cetak</strong></td>
                        <td>{{ now()->format('d M Y H:i') }}</td>
                    </tr>
                </table>
            </div>

            <div class="section-header d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="mb-0">Laporan Evaluasi Aturan Penggajian</h1>
                    <div class="page-subtitle" style="margin-top: 1px;">
                    Pantau kesehatan repository aturan penggajian berdasarkan jumlah rule, distribusi versi, approval,
                    dan status versi terbaru yang sedang dipakai atau masih perlu tindak lanjut.
                    </div>
                </div>
            </div>

            <div class="print-summary-table mb-3">
                <table>
                    <thead>
                        <tr>
                            <th>Indikator</th>
                            <th>Nilai</th>
                            <th>Indikator</th>
                            <th>Nilai</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Total Aturan</td>
                            <td>{{ $summary['total_rules'] }}</td>
                            <td>Versi Aktif</td>
                            <td>{{ $summary['active_versions'] }}</td>
                        </tr>
                        <tr>
                            <td>Rule Executable</td>
                            <td>{{ $summary['executable_active_rules'] }}</td>
                            <td>Pending Approval</td>
                            <td>{{ $summary['pending_approvals'] }}</td>
                        </tr>
                        <tr>
                            <td>Blocked Rules</td>
                            <td>{{ $summary['blocked_active_rules'] }}</td>
                            <td>Rule Dipakai Slip</td>
                            <td>{{ $summary['active_rules_used_in_payslip'] }}</td>
                        </tr>
                        <tr>
                            <td>Draft > 7 Hari</td>
                            <td>{{ $summary['stale_drafts'] }}</td>
                            <td>Rate Dependency Hilang</td>
                            <td>{{ $summary['active_rules_with_missing_rate_dependency'] }}</td>
                        </tr>
                        <tr>
                            <td>Slip Tanpa Engine</td>
                            <td>
                                {{ $summary['payslips_without_rule_engine_result'] }}<br>
                                <small>{{ $summary['rule_engine_server_label'] }}</small>
                            </td>
                            <td>Slip Pakai Rule</td>
                            <td>{{ $summary['payslips_with_rule_components'] }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="card rule-card rule-evaluation-stats mb-4">
                <div class="card-body pb-1">
                    <div class="rule-engine-status-row">
                        <span class="rule-engine-status-badge {{ $summary['rule_engine_server_connected'] ? 'is-active' : 'is-inactive' }}" title="{{ $summary['rule_engine_server_url'] }}">
                            {{ $summary['rule_engine_server_label'] }}
                        </span>
                        <div class="rule-report-actions" style="display:flex;align-items:center;justify-content:flex-end;gap:8px;flex-wrap:wrap;margin-left:auto;">
                            <form method="GET" class="rule-period-form" style="display:inline-flex;flex-direction:row;align-items:center;gap:8px;height:38px;margin:0;box-shadow:none;">
                                <label for="daysFilter" class="rule-period-label" style="margin:0;color:#64748b;font-size:10px;font-weight:700;letter-spacing:.04em;line-height:38px;text-transform:uppercase;white-space:nowrap;">Periode</label>
                                <select id="daysFilter" name="days" class="form-control rule-period-select" aria-label="Periode evaluasi" style="width:124px;height:38px;min-height:38px;margin:0;padding:0 28px 0 10px;border:1px solid #d7dde5;border-radius:7px;background:#fff;color:#111827;font-size:12px;font-weight:600;line-height:38px;box-shadow:none;">
                                    <option value="30" {{ (int) $selectedDays === 30 ? 'selected' : '' }}>30 hari</option>
                                    <option value="90" {{ (int) $selectedDays === 90 ? 'selected' : '' }}>90 hari</option>
                                    <option value="180" {{ (int) $selectedDays === 180 ? 'selected' : '' }}>180 hari</option>
                                    <option value="365" {{ (int) $selectedDays === 365 ? 'selected' : '' }}>365 hari</option>
                                </select>
                                <button type="submit" class="btn btn-light" style="display:inline-flex;align-items:center;justify-content:center;height:38px;min-height:38px;margin:0;padding:0 12px;border:1px solid #d7dde5;border-radius:7px;background:#f8fafc;color:#334155;font-size:11px;font-weight:700;line-height:1;box-shadow:none;">Terapkan</button>
                            </form>
                            <button type="button" class="btn btn-primary" onclick="window.print()">
                                <i class="fas fa-print"></i> Print Evaluasi
                            </button>
                            <a href="{{ route('rules-evaluation-report-director.export.excel', ['days' => $selectedDays]) }}" class="btn btn-success">
                                <i class="fas fa-file-excel"></i> Export Excel
                            </a>
                        </div>
                    </div>
                    <div class="row rule-stats mb-0" style="padding-top: 16px;">
                        <div class="col-lg-2-4 col-md-6 mb-3">
                            <div class="rule-stat-card">
                                <div class="rule-stat-label">Total Aturan</div>
                                <div class="rule-stat-value">{{ $summary['total_rules'] }}</div>
                            </div>
                        </div>
                        <div class="col-lg-2-4 col-md-6 mb-3">
                            <div class="rule-stat-card">
                                <div class="rule-stat-label">Versi Aktif</div>
                                <div class="rule-stat-value is-active">{{ $summary['active_versions'] }}</div>
                            </div>
                        </div>
                        <div class="col-lg-2-4 col-md-6 mb-3">
                            <div class="rule-stat-card">
                                <div class="rule-stat-label">Rule Executable</div>
                                <div class="rule-stat-value is-active">{{ $summary['executable_active_rules'] }}</div>
                            </div>
                        </div>
                        <div class="col-lg-2-4 col-md-6 mb-3">
                            <div class="rule-stat-card">
                                <div class="rule-stat-label">Pending Approval</div>
                                <div class="rule-stat-value">{{ $summary['pending_approvals'] }}</div>
                            </div>
                        </div>
                        <div class="col-lg-2-4 col-md-6 mb-3">
                            <div class="rule-stat-card">
                                <div class="rule-stat-label">Blocked Rules</div>
                                <div class="rule-stat-value {{ (int) $summary['blocked_active_rules'] > 0 ? 'is-inactive' : '' }}">{{ $summary['blocked_active_rules'] }}</div>
                            </div>
                        </div>
                        <div class="col-lg-2-4 col-md-6 mb-3">
                            <div class="rule-stat-card">
                                <div class="rule-stat-label">Rule Dipakai Slip</div>
                                <div class="rule-stat-value">{{ $summary['active_rules_used_in_payslip'] }}</div>
                            </div>
                        </div>
                        <div class="col-lg-2-4 col-md-6 mb-3">
                            <div class="rule-stat-card">
                                <div class="rule-stat-label">Draft &gt; 7 Hari</div>
                                <div class="rule-stat-value {{ (int) $summary['stale_drafts'] > 0 ? 'is-inactive' : '' }}">{{ $summary['stale_drafts'] }}</div>
                            </div>
                        </div>
                        <div class="col-lg-2-4 col-md-6 mb-3">
                            <div class="rule-stat-card">
                                <div class="rule-stat-label">Rate Dependency Hilang</div>
                                <div class="rule-stat-value {{ (int) $summary['active_rules_with_missing_rate_dependency'] > 0 ? 'is-inactive' : '' }}">{{ $summary['active_rules_with_missing_rate_dependency'] }}</div>
                            </div>
                        </div>
                        <div class="col-lg-2-4 col-md-6 mb-3">
                            <div class="rule-stat-card">
                                <div class="rule-stat-label">Slip Tanpa Engine</div>
                                <div class="rule-stat-value {{ (int) $summary['payslips_without_rule_engine_result'] > 0 ? 'is-inactive' : '' }}">{{ $summary['payslips_without_rule_engine_result'] }}</div>
                            </div>
                        </div>
                        <div class="col-lg-2-4 col-md-6 mb-3">
                            <div class="rule-stat-card">
                                <div class="rule-stat-label">Slip Pakai Rule</div>
                                <div class="rule-stat-value">{{ $summary['payslips_with_rule_components'] }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="report-card">
                <div class="report-card-header">
                    <h3 class="report-card-title">Evaluasi Per Aturan</h3>
                    <div class="report-card-subtitle">
                        Menampilkan kesehatan versi terbaru setiap aturan berdasarkan status, komponen, jejak pemakaian slip,
                        dan tingkat risiko.
                    </div>
                </div>

                <div class="report-card-body">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Nama Aturan</th>
                                    <th>Versi Evaluasi</th>
                                    <th>Status</th>
                                    <th>Approval</th>
                                    <th>Action Code</th>
                                    <th>Prioritas</th>
                                    <th>Urutan Eksekusi</th>
                                    <th>Komponen</th>
                                    <th>Dipakai di Slip</th>
                                    <th>Total Versi</th>
                                    <th>Risk</th>
                                    <th>Tindak Lanjut</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($rules as $rule)
                                    @php
                                        $version = $rule->evaluatedVersion ?? $rule->latestVersion;
                                        $versionSource = $rule->evaluation_version_source === 'runtime' ? 'Runtime' : 'Terbaru';
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="font-weight-700 text-dark">{{ $rule->name }}</div>
                                            <div class="text-muted small">
                                                Update terakhir {{ $version?->updated_at?->diffForHumans() ?? '-' }}
                                            </div>
                                        </td>
                                        <td>
                                            Versi {{ $version?->version ?? '-' }}
                                            <div class="text-muted small">{{ $versionSource }}</div>
                                        </td>
                                        <td>
                                            <span class="status-pill {{ $statusBadgeClass($version?->status) }}">
                                                {{ $version?->status ?? '-' }}
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-pill {{ $approvalBadgeClass($version?->approval_status) }}">
                                                {{ $version?->approval_status ?: 'BELUM DIAJUKAN' }}
                                            </span>
                                        </td>
                                        <td><code>{{ $rule->evaluated_action_code }}</code></td>
                                        <td>{{ $rule->evaluated_priority }}</td>
                                        <td>{{ $rule->evaluated_execution_order ? '#' . $rule->evaluated_execution_order : '-' }}</td>
                                        <td>
                                            <span class="status-pill {{ $componentBadgeClass($rule->evaluated_component_status) }}">
                                                {{ $rule->evaluated_component_status }}
                                            </span>
                                        </td>
                                        <td>{{ $rule->evaluated_usage_count }}x</td>
                                        <td>{{ $rule->versions_count }}</td>
                                        <td>
                                            <span class="status-pill {{ $riskBadgeClass($rule->risk_level) }}">
                                                {{ $rule->risk_level }}
                                            </span>
                                        </td>
                                        <td>
                                            <span class="font-weight-600">{{ $rule->follow_up }}</span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="12" class="text-center text-muted py-5">
                                            Belum ada data aturan penggajian untuk dievaluasi.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('pageScripts')
    <style>
        .rule-evaluation-stats .rule-period-form {
            display: inline-flex !important;
            align-items: center !important;
            gap: 8px !important;
            height: 36px !important;
            margin: 0 !important;
            box-shadow: none !important;
        }

        .rule-evaluation-stats .rule-period-label {
            margin: 0 !important;
            color: #64748b !important;
            font-size: 10px !important;
            font-weight: 700 !important;
            letter-spacing: .04em !important;
            line-height: 36px !important;
            text-transform: uppercase !important;
            white-space: nowrap !important;
        }

        .rule-evaluation-stats .rule-period-select,
        .rule-evaluation-stats .rule-period-form .btn {
            height: 36px !important;
            min-height: 36px !important;
            max-height: 36px !important;
            border: 1px solid #d7dde5 !important;
            border-radius: 7px !important;
            box-shadow: none !important;
            margin: 0 !important;
        }

        .rule-evaluation-stats .rule-period-select {
            width: 126px !important;
            padding: 0 28px 0 10px !important;
            background-color: #fff !important;
            color: #111827 !important;
            font-size: 12px !important;
            font-weight: 600 !important;
            line-height: 36px !important;
        }

        .rule-evaluation-stats .rule-period-form .btn {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            padding: 0 12px !important;
            background: #f8fafc !important;
            color: #334155 !important;
            font-size: 11px !important;
            font-weight: 700 !important;
            line-height: 1 !important;
        }
    </style>
@endpush
