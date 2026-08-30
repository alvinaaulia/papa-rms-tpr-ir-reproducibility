@extends('layouts.app-director')

@section('title', 'Detail Approval Pajak')

@php
    use App\Models\Rules\CompanyTax;

    $approvalEnabled = $approvalEnabled ?? false;
    $versions = collect($versions ?? []);

    $approvalMap = [
        CompanyTax::APPROVAL_DRAFT => ['Belum diajukan', 'status-draft'],
        CompanyTax::APPROVAL_PENDING => ['Menunggu Approval', 'status-pending'],
        CompanyTax::APPROVAL_APPROVED => ['Approved', 'status-approved'],
        CompanyTax::APPROVAL_REJECTED => ['Rejected', 'status-rejected'],
    ];
    $versionStatusMap = [
        CompanyTax::VERSION_DRAFT => ['Draft', 'status-draft'],
        CompanyTax::VERSION_ACTIVE => ['Active', 'status-approved'],
        CompanyTax::VERSION_INACTIVE => ['Inactive', 'status-inactive'],
        CompanyTax::VERSION_ARCHIVED => ['Archived', 'status-inactive'],
        CompanyTax::VERSION_SUPERSEDED => ['Superseded', 'status-inactive'],
        CompanyTax::VERSION_EXPIRED => ['Expired', 'status-inactive'],
    ];
    $taxTypeMap = [
        'PPH21' => ['PPh 21', 'status-approved'],
        'BPJS' => ['BPJS', 'status-pending'],
        'OTHER' => ['Other', 'status-inactive'],
    ];
    $methodMap = [
        'FIXED' => 'Fixed',
        'PERCENTAGE' => 'Percentage',
        'PROGRESSIVE' => 'Progressive',
        'GROSS_UP' => 'Gross Up',
    ];

    $approvalKey = strtoupper((string) ($tax->approval_status ?? CompanyTax::APPROVAL_DRAFT));
    $taxTypeKey = strtoupper((string) ($tax->tax_type ?? 'OTHER'));
    [$approvalLabel, $approvalClass] = $approvalMap[$approvalKey] ?? ['Belum Diatur', 'status-inactive'];
    [$taxTypeLabel] = $taxTypeMap[$taxTypeKey] ?? [$taxTypeKey ?: 'Other', 'status-inactive'];

    $isPendingApproval = $approvalEnabled && $approvalKey === CompanyTax::APPROVAL_PENDING;
    $activeLabel = $tax->operationalStatusLabel();
    $activeClass = $tax->operationalStatusClass();
    $methodLabel = $methodMap[strtoupper((string) ($tax->calculation_method ?? ''))] ?? ($tax->calculation_method ?: '-');
    $displayRate = $tax->tax_rate !== null
        ? rtrim(rtrim(number_format((float) $tax->tax_rate, 4, '.', ''), '0'), '.')
        : '-';
    $displayIncomeMin = $tax->income_min !== null
        ? rtrim(rtrim(number_format((float) $tax->income_min, 2, '.', ''), '0'), '.')
        : '-';
    $displayIncomeMax = $tax->income_max !== null
        ? rtrim(rtrim(number_format((float) $tax->income_max, 2, '.', ''), '0'), '.')
        : '-';
    $decisionAt = $tax->approved_at?->format('d M Y H:i') ?? $tax->rejected_at?->format('d M Y H:i') ?? '-';
    $decisionBy = $tax->approved_by ?: ($tax->rejected_by ?: '-');
    $currentStage = $isPendingApproval ? 'Menunggu Keputusan Direktur' : 'Selesai';
    $taxVersion = (int) ($tax->version ?? 1);
    $versionStatus = strtoupper((string) ($tax->version_status ?? ''));
    $versionStats = [
        'total' => $versions->count(),
        'active' => $versions->filter(fn ($item) => strtoupper((string) ($item->version_status ?? '')) === CompanyTax::VERSION_ACTIVE || (bool) ($item->is_active ?? false))->count(),
        'pending' => $versions->filter(fn ($item) => strtoupper((string) ($item->approval_status ?? '')) === CompanyTax::APPROVAL_PENDING)->count(),
        'rejected' => $versions->filter(fn ($item) => strtoupper((string) ($item->approval_status ?? '')) === CompanyTax::APPROVAL_REJECTED)->count(),
    ];
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/approval/detail.css') }}?v={{ filemtime(public_path('css/payroll/rules/approval/detail.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/tax/detail-tax.css') }}?v={{ filemtime(public_path('css/payroll/rules/tax/detail-tax.css')) }}">
@endpush

@section('main')
    <div class="main-content rule-approval-page">
        <section class="section tax-detail-page">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap:12px;">
                <div>
                    <h1 class="mb-0">Rincian Persetujuan Pajak</h1>
                    <div class="text-muted">Tinjau detail pajak dan progres persetujuan sebelum mengambil keputusan.</div>
                </div>
                <a href="{{ route('director-tax') }}" class="btn btn-light">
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

                @if (!$approvalEnabled)
                    <div class="alert alert-warning">
                        Approval pajak belum aktif karena migration terbaru belum dijalankan.
                    </div>
                @endif

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <div class="detail-head-clean">
                            <div>
                                <h5 class="mb-1">{{ strtoupper((string) $tax->tax_name) }}</h5>
                                <p class="text-muted mb-0">
                                    Kode {{ strtoupper((string) $tax->tax_code) }} | Snapshot master pajak yang sedang ditinjau direktur.
                                </p>
                            </div>
                            <div class="detail-head-actions-wrap">
                                <div class="detail-head-actions-row">
                                    <div class="tax-head-status">
                                        <span class="status-pill {{ $approvalClass }}">{{ $approvalLabel }}</span>
                                        <span class="status-pill {{ $activeClass }}">{{ strtoupper((string) $activeLabel) }}</span>
                                        @if ($taxVersion > 0)
                                            <span class="status-pill status-pending">V{{ $taxVersion }}</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                        <h5 class="detail-section-title">Tax Details</h5>
                        <div class="detail-grid-clean tax-detail-grid-clean">
                            <div class="detail-item-clean">
                                <span class="label">Tax ID</span>
                                <span class="value">TAX-{{ $tax->tax_id }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Tax Code</span>
                                <span class="value">{{ strtoupper((string) $tax->tax_code) }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Version</span>
                                <span class="value">V{{ $taxVersion }}{{ $versionStatus !== '' ? ' - ' . $versionStatus : '' }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Tipe Pajak</span>
                                <span class="value">{{ $taxTypeLabel }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Calculation Method</span>
                                <span class="value">{{ $methodLabel }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Status Pegawai</span>
                                <span class="value">{{ CompanyTax::employmentScopeLabel($tax->employment_scope ?? null) }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Filter NPWP</span>
                                <span class="value">{{ CompanyTax::npwpScopeLabel($tax->npwp_scope ?? null) }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Filter PTKP</span>
                                <span class="value">{{ CompanyTax::ptkpScopeLabel($tax->ptkp_scope ?? null) }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Tarif</span>
                                <span class="value">{{ $displayRate }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Income Minimum</span>
                                <span class="value">{{ $displayIncomeMin }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Income Maksimum</span>
                                <span class="value">{{ $displayIncomeMax }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Tanggal Berlaku</span>
                                <span class="value">{{ $tax->effective_date?->format('d M Y') ?? '-' }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Tanggal Berakhir</span>
                                <span class="value">{{ $tax->end_date?->format('d M Y') ?? '-' }}</span>
                            </div>
                            <div class="detail-item-clean tax-detail-item-full">
                                <span class="label">Deskripsi</span>
                                <span class="value">{{ $tax->description ?? '-' }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <div class="detail-head-clean">
                            <div>
                                <h5 class="detail-section-title mb-1">Riwayat Versi</h5>
                                <p class="text-muted mb-0">Daftar versi untuk kode pajak {{ strtoupper((string) $tax->tax_code) }}.</p>
                            </div>
                            <div class="version-summary-clean">
                                <span>{{ $versionStats['total'] }} versi</span>
                                <span>{{ $versionStats['active'] }} active</span>
                                <span>{{ $versionStats['pending'] }} pending</span>
                            </div>
                        </div>

                        <div class="approval-track-clean rule-version-track">
                            @forelse ($versions as $versionItem)
                                @php
                                    $itemApprovalKey = strtoupper((string) ($versionItem->approval_status ?? CompanyTax::APPROVAL_DRAFT));
                                    $itemVersionKey = strtoupper((string) ($versionItem->version_status ?? ($versionItem->is_active ? CompanyTax::VERSION_ACTIVE : CompanyTax::VERSION_INACTIVE)));
                                    [$itemApprovalLabel, $itemApprovalClass] = $approvalMap[$itemApprovalKey] ?? ['Belum Diatur', 'status-inactive'];
                                    [$itemVersionLabel, $itemVersionClass] = $versionStatusMap[$itemVersionKey] ?? [$itemVersionKey ?: 'Unknown', 'status-inactive'];
                                    if ($versionItem->isScheduledForFuture()) {
                                        $itemVersionLabel = 'Scheduled';
                                        $itemVersionClass = 'status-scheduled';
                                    }
                                    $isCurrentVersion = (int) $versionItem->tax_id === (int) $tax->tax_id;
                                    $itemRate = $versionItem->tax_rate !== null
                                        ? rtrim(rtrim(number_format((float) $versionItem->tax_rate, 4, '.', ''), '0'), '.')
                                        : '-';
                                @endphp
                                <div class="approval-row-clean rule-version-row">
                                    <div class="rule-version-main">
                                        <div class="rule-version-title">Versi {{ (int) ($versionItem->version ?? 1) }} - {{ strtoupper((string) $versionItem->tax_name) }}</div>
                                        <div class="rule-version-formula">{{ $itemRate }} | {{ $methodMap[strtoupper((string) ($versionItem->calculation_method ?? ''))] ?? ($versionItem->calculation_method ?: '-') }}</div>
                                        <div class="rule-version-meta">
                                            Berlaku {{ $versionItem->effective_date?->format('d M Y') ?? '-' }}
                                            sampai {{ $versionItem->end_date?->format('d M Y') ?? 'Tanpa Batas' }}
                                            | Update {{ $versionItem->updated_at?->format('d M Y H:i') ?? '-' }}
                                        </div>
                                    </div>
                                    <div class="rule-version-actions">
                                        <span class="status-pill {{ $itemVersionClass }}">{{ $itemVersionLabel }}</span>
                                        <span class="status-pill {{ $itemApprovalClass }}">{{ $itemApprovalLabel }}</span>
                                        @if ($isCurrentVersion)
                                            <span class="text-muted">Sedang Dibuka</span>
                                        @else
                                            <a href="{{ route('director-tax-detail', $versionItem) }}" class="btn btn-light btn-sm">Lihat Detail</a>
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <div class="approval-row-clean">
                                    <span class="text-muted">Belum ada riwayat versi untuk pajak ini.</span>
                                </div>
                            @endforelse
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
                                <span class="role">Status Aktif</span>
                                <span class="status-pill {{ $activeClass }}">{{ $activeLabel }}</span>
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
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <h5 class="detail-section-title">Keterangan Pajak</h5>
                        <div class="detail-note-grid-clean">
                            <div class="note-item note-item-full">
                                <span class="label">Deskripsi</span>
                                <p>{{ $tax->description ?: '-' }}</p>
                            </div>
                            <div class="note-item note-item-full">
                                <span class="label">Catatan Keputusan</span>
                                <p>{{ $tax->decision_notes ?: '-' }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <h5 class="detail-section-title">Keputusan Direktur</h5>
                        @if ($isPendingApproval)
                            <div class="decision-grid-clean">
                                <form method="POST" action="{{ route('director-tax-approve', $tax) }}"
                                    class="decision-box-clean decision-approve-clean">
                                    @csrf
                                    <div class="form-group mb-3">
                                        <label class="decision-label-clean">Catatan Approval</label>
                                        <textarea name="notes" class="form-control decision-textarea-clean" rows="4"
                                            placeholder="Opsional, misalnya arahan implementasi atau catatan approval."></textarea>
                                    </div>
                                    <button type="submit" class="btn btn-success btn-block">
                                        <i class="fas fa-check mr-1"></i>Approve Pajak
                                    </button>
                                </form>

                                <form method="POST" action="{{ route('director-tax-reject', $tax) }}"
                                    class="decision-box-clean decision-reject-clean">
                                    @csrf
                                    <div class="form-group mb-3">
                                        <label class="decision-label-clean">Catatan Revisi / Penolakan</label>
                                        <textarea name="notes" class="form-control decision-textarea-clean" rows="4"
                                            placeholder="Wajib diisi untuk menjelaskan alasan reject." required></textarea>
                                    </div>
                                    <button type="submit" class="btn btn-danger btn-block">
                                        <i class="fas fa-times mr-1"></i>Reject Pajak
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
