@extends('layouts.app-director')

@section('title', 'Persetujuan Direktur')

@php
    $summary = $summary ?? [];
    $totalRuleCount = (int) ($summary['total_versions'] ?? 0);
    $activeRuleCount = (int) ($summary['active_versions'] ?? 0);
    $pendingRuleCount = (int) ($summary['pending_versions'] ?? (method_exists($pendingVersions, 'total') ? $pendingVersions->total() : $pendingVersions->count()));
    $inactiveRuleCount = (int) ($summary['inactive_versions'] ?? 0);
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/approval/index.css') }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="mb-0">Persetujuan Aturan</h1>
                    <div class="page-subtitle" style="margin-top: 1px;">
                        Tinjau versi aturan penggajian yang menunggu keputusan approval dari direktur.
                    </div>
                </div>
                <div class="summary-box mt-2 mt-md-0">
                    <i class="fas fa-clock"></i> {{ $pendingRuleCount }} pengajuan menunggu persetujuan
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
                                <div class="rule-stat-label">Total Versi Pending</div>
                                <div class="rule-stat-value">{{ $pendingRuleCount }}</div>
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

            <div class="approval-tabs" role="tablist" aria-label="Grup daftar approval aturan">
                <button type="button" class="approval-tab active" data-panel-target="rulesPanel" role="tab"
                    aria-selected="true">
                    Daftar Aturan ({{ $rules->total() }})
                </button>
                <button type="button" class="approval-tab" data-panel-target="pendingPanel" role="tab"
                    aria-selected="false">
                    Daftar Pengajuan ({{ $pendingVersions->total() }})
                </button>
            </div>

            <div id="rulesPanel" class="tab-panel active" role="tabpanel">
                <div class="approval-card mb-4">
                    <div class="content-card-header">
                        <div>
                            <h3 class="content-card-title">Daftar Aturan</h3>
                            <div class="content-card-subtitle">
                                Direktur dapat melihat seluruh aturan yang terdaftar, versi terbarunya, dan apakah ada pengajuan
                                versi yang sedang menunggu persetujuan.
                            </div>
                        </div>
                    </div>

                    <div class="content-card-body">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>Nama Aturan</th>
                                        <th>Versi Terbaru</th>
                                        <th>Status Versi</th>
                                        <th>Pending Approval</th>
                                        <th>Total Versi</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($rules as $rule)
                                        @php
                                            $latestVersion = $rule->latestVersion;
                                            $pendingVersion = $rule->versions->first(
                                                fn($versionItem) => strtoupper((string) $versionItem->approval_status) === 'PENDING',
                                            );
                                            $detailVersion = $pendingVersion ?? $latestVersion ?? $rule->versions->first();
                                            $versionStatusClass = match ($latestVersion?->status) {
                                                'ACTIVE' => 'status-approved',
                                                'DRAFT' => 'status-draft',
                                                'INACTIVE', 'ARCHIVED' => 'status-inactive',
                                                default => 'status-inactive',
                                            };
                                        @endphp
                                        <tr>
                                            <td>
                                                <div class="font-weight-700 text-dark">{{ $rule->name }}</div>
                                                <div class="muted-note">{{ data_get($detailVersion?->definition, 'meta.description') ?: 'Belum ada deskripsi aturan.' }}
                                                </div>
                                            </td>
                                            <td>{{ $latestVersion ? 'Versi ' . $latestVersion->version : '-' }}</td>
                                            <td>
                                                <span class="status-badge {{ $versionStatusClass }}">
                                                    {{ $latestVersion?->status ?? '-' }}
                                                </span>
                                            </td>
                                            <td>
                                                <span
                                                    class="status-badge {{ $rule->pending_versions_count > 0 ? 'status-pending' : 'status-inactive' }}">
                                                    {{ $rule->pending_versions_count }} versi
                                                </span>
                                            </td>
                                            <td>{{ $rule->versions_count ?? 0 }}</td>
                                            <td>
                                                @if ($detailVersion)
                                                    <a href="{{ route('rule-approval-detail-director', $detailVersion) }}"
                                                        class="btn btn-primary btn-sm">
                                                        Detail
                                                    </a>
                                                @else
                                                    <span class="text-muted small">Tidak ada versi</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="text-center text-muted py-5">
                                                Belum ada aturan yang tersedia untuk ditinjau.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-4">
                            {{ $rules->links() }}
                        </div>
                    </div>
                </div>
            </div>

            <div id="pendingPanel" class="tab-panel" role="tabpanel">
                <div class="approval-card">
                    <div class="content-card-header">
                        <div>
                            <h3 class="content-card-title">Daftar Pengajuan Versi</h3>
                            <div class="content-card-subtitle">
                                Bagian ini fokus pada versi aturan yang saat ini benar-benar menunggu keputusan approval dari
                                direktur.
                            </div>
                        </div>
                    </div>

                    <div class="content-card-body">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>Nama Aturan</th>
                                        <th>Versi</th>
                                        <th>Diajukan</th>
                                        <th>Komponen Target</th>
                                        <th>Status Approval</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($pendingVersions as $version)
                                        @php
                                            $action = is_array($version->definition) ? ($version->definition['action'] ?? []) : [];
                                        @endphp
                                        <tr>
                                            <td>
                                                <div class="font-weight-700 text-dark">{{ $version->rule?->name ?? '-' }}</div>
                                                <div class="text-muted small">Rule Version ID #{{ $version->id }}</div>
                                            </td>
                                            <td>Versi {{ $version->version }}</td>
                                            <td>{{ $version->created_at?->format('d M Y H:i') ?? '-' }}</td>
                                            <td>{{ $action['code'] ?? '-' }}</td>
                                            <td>
                                                <span class="status-badge status-pending">
                                                    {{ $version->approval_status }}
                                                </span>
                                            </td>
                                            <td>
                                                <a href="{{ route('rule-approval-detail-director', $version) }}"
                                                    class="btn btn-primary btn-sm">
                                                    Detail
                                                </a>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="text-center text-muted py-5">
                                                Tidak ada rule yang sedang menunggu persetujuan direktur.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-4">
                            {{ $pendingVersions->links() }}
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/payroll/rules/approval/index.js') }}"></script>
@endpush
