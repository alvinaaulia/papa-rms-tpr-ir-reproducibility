@extends('layouts.app-hrd')

@section('title', 'Detail Komponen Gaji')

@php
    use App\Models\Rules\RuleVersion;

    $ruleVersions = $ruleVersions ?? collect();
    $ruleStats = $ruleStats ?? [
        'total' => 0,
        'active' => 0,
        'approved' => 0,
    ];

    $isUsed = (($component->rule_versions_count ?? 0) > 0);

    [$componentTypeLabel, $componentTypeClass] =
        $component->component_type === 'EARNING'
            ? ['Earning', 'status-approved']
            : ['Deduction', 'status-rejected'];

    [$componentStatusLabel, $componentStatusClass] =
        $component->is_active
            ? ['Aktif', 'status-approved']
            : ['Nonaktif', 'status-inactive'];

    $taxableLabel = $component->is_taxable ? 'Yes' : 'No';
    $taxableClass = $component->is_taxable ? 'status-approved' : 'status-inactive';

    $ruleStatusMap = [
        RuleVersion::STATUS_DRAFT => ['Draft', 'status-draft'],
        RuleVersion::STATUS_ACTIVE => ['Active', 'status-approved'],
        RuleVersion::STATUS_INACTIVE => ['Inactive', 'status-inactive'],
        RuleVersion::STATUS_ARCHIVED => ['Archived', 'status-inactive'],
        RuleVersion::STATUS_EXPIRED => ['Expired', 'status-inactive'],
    ];

    $approvalStatusMap = [
        RuleVersion::APPROVAL_PENDING => ['Pending', 'status-pending'],
        RuleVersion::APPROVAL_APPROVED => ['Approved', 'status-approved'],
        RuleVersion::APPROVAL_REJECTED => ['Rejected', 'status-rejected'],
    ];
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/approval/detail.css') }}?v={{ filemtime(public_path('css/payroll/rules/approval/detail.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/repository/rule-detail.css') }}?v={{ filemtime(public_path('css/payroll/rules/repository/rule-detail.css')) }}">
    <link rel="stylesheet"
        href="{{ asset('css/payroll/rules/components/detail-components.css') }}?v={{ filemtime(public_path('css/payroll/rules/components/detail-components.css')) }}">
@endpush

@section('main')
    <div class="main-content rule-approval-page">
        <section class="section component-detail-page">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap:12px;">
                <div>
                    <h1 class="mb-0">Detail Komponen Gaji</h1>
                    <div class="text-muted">Tinjau detail komponen payroll dan keterkaitannya dengan aturan gaji.</div>
                </div>
                <a href="{{ route('hrd.components') }}" class="btn btn-light">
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

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <div class="detail-head-clean">
                            <div>
                                <h5 class="mb-1">{{ strtoupper((string) $component->component_name) }}</h5>
                                <p class="text-muted mb-0">
                                    {{ $component->description ?: ('Komponen untuk perhitungan ' . $component->component_name) }}
                                </p>
                            </div>

                            <div class="detail-head-actions-wrap">
                                <div class="detail-head-actions-row">
                                    <div class="hrd-head-actions">
                                        <span class="status-pill component-head-status {{ $componentStatusClass }}">
                                            {{ strtoupper((string) $componentStatusLabel) }}
                                        </span>

                                        <a href="{{ route('hrd.components.edit', $component) }}"
                                            class="btn btn-primary btn-sm component-head-action">
                                            <i class="fas {{ $isUsed ? 'fa-lock' : 'fa-pen' }} mr-1"></i> Edit
                                        </a>

                                        @if ($component->is_active)
                                            <button type="button" onclick="toggleStatus('disable')"
                                                class="btn btn-danger btn-sm component-head-action">
                                                <i class="fas fa-ban mr-1"></i> Disable
                                            </button>
                                        @else
                                            <button type="button" onclick="toggleStatus('activate')"
                                                class="btn btn-success btn-sm component-head-action">
                                                <i class="fas fa-check mr-1"></i> Activate
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                        <h5 class="detail-section-title">Component Details</h5>
                        <div class="detail-grid-clean component-detail-grid-clean">
                            <div class="detail-item-clean">
                                <span class="label">Component Code</span>
                                <span class="value">{{ strtoupper((string) $component->component_code) }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Component Name</span>
                                <span class="value">{{ $component->component_name }}</span>
                            </div>

                            <div class="detail-item-clean">
                                <span class="label">Component Type</span>
                                <span class="value">
                                    <span class="status-pill {{ $componentTypeClass }}">{{ strtoupper((string) $componentTypeLabel) }}</span>
                                </span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Is Taxable</span>
                                <span class="value">
                                    <span class="status-pill {{ $taxableClass }}">{{ strtoupper((string) $taxableLabel) }}</span>
                                </span>
                            </div>

                            <div class="detail-item-clean">
                                <span class="label">Status</span>
                                <span class="value">
                                    <span class="status-pill {{ $componentStatusClass }}">{{ strtoupper((string) $componentStatusLabel) }}</span>
                                </span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Created At</span>
                                <span class="value">{{ $component->created_at?->format('Y-m-d H:i:s') ?? '-' }}</span>
                            </div>

                            <div class="detail-item-clean component-detail-item-full">
                                <span class="label">Description</span>
                                <span class="value">{{ $component->description ?? '-' }}</span>
                            </div>

                            <div class="detail-item-clean component-detail-item-full">
                                <span class="label">Last Updated</span>
                                <span class="value">{{ $component->updated_at?->format('Y-m-d H:i:s') ?? '-' }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <div class="component-rules-head">
                            <h5 class="detail-section-title mb-0">Rules Using This Component</h5>
                            <span class="component-rules-count">{{ (int) ($ruleStats['total'] ?? 0) }} Rules</span>
                        </div>

                        @if ($ruleVersions->isEmpty())
                            <div class="approval-static-note mt-3">
                                Belum ada rule version yang terhubung ke komponen ini.
                            </div>
                        @else
                            <div class="table-responsive mt-3">
                                <table class="table component-rules-table mb-0">
                                    <thead>
                                        <tr>
                                            <th>Rule Name</th>
                                            <th>Version</th>
                                            <th>Status</th>
                                            <th>Approval Status</th>
                                            <th>Last Updated</th>
                                            <th class="text-right">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($ruleVersions as $ruleVersion)
                                            @php
                                                [$ruleStatusLabel, $ruleStatusClass] = $ruleStatusMap[$ruleVersion->status] ?? [strtoupper((string) $ruleVersion->status), 'status-inactive'];
                                                [$approvalLabel, $approvalClass] = $approvalStatusMap[$ruleVersion->approval_status] ?? [strtoupper((string) $ruleVersion->approval_status), 'status-inactive'];
                                            @endphp
                                            <tr>
                                                <td>
                                                    <div class="component-rules-title">{{ strtoupper((string) ($ruleVersion->rule?->name ?? ('Rule #' . ($ruleVersion->rule_id ?? '-')))) }}</div>
                                                </td>
                                                <td>v{{ $ruleVersion->version }}</td>
                                                <td><span class="status-pill {{ $ruleStatusClass }}">{{ strtoupper((string) $ruleStatusLabel) }}</span></td>
                                                <td><span class="status-pill {{ $approvalClass }}">{{ strtoupper((string) $approvalLabel) }}</span></td>
                                                <td>{{ $ruleVersion->updated_at?->format('Y-m-d H:i:s') ?? '-' }}</td>
                                                <td class="text-right">
                                                    <a href="{{ route('hrd.rules.show', $ruleVersion) }}" class="component-rules-link">Open Rule</a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script type="application/json" id="payroll-detail-component-config">
        @json([
            'baseUrl' => url('/api/hrd/components/' . $component->component_id),
        ])
    </script>
    <script src="{{ asset('js/payroll/rules/components/detail-components.js') }}"></script>
@endpush
