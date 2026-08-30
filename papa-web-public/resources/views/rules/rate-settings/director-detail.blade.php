@extends('layouts.app-director')

@section('title', 'Detail Approval Master Tarif')

@php
    use App\Models\Rules\PayrollRateSetting;

    $option = $rateOptions[$rateSetting->rate_key] ?? null;
    $versionHistory = $versionHistory ?? collect();
    $currentActiveVersion = $currentActiveVersion ?? null;

    $displayName = $rateSetting->rate_name
        ?: ($option['label'] ?? PayrollRateSetting::humanizeRateKey((string) $rateSetting->rate_key));
    $displayRateValue = $rateSetting->rate_value !== null
        ? rtrim(rtrim(number_format((float) $rateSetting->rate_value, 4, '.', ''), '0'), '.')
        : '-';

    $resolvedRateType = PayrollRateSetting::normalizeRateType((string) ($rateSetting->rate_type ?? ($option['rate_type'] ?? '')));
    if ($resolvedRateType === '') {
        $resolvedRateType = PayrollRateSetting::expectedRateTypeForRateKey((string) $rateSetting->rate_key)
            ?? PayrollRateSetting::RATE_TYPE_EARNING;
    }

    $approvalMap = [
        PayrollRateSetting::APPROVAL_DRAFT => ['Belum diajukan', 'status-draft'],
        PayrollRateSetting::APPROVAL_PENDING => ['Menunggu Approval', 'status-pending'],
        PayrollRateSetting::APPROVAL_APPROVED => ['Approved', 'status-approved'],
        PayrollRateSetting::APPROVAL_REJECTED => ['Rejected', 'status-rejected'],
    ];
    $rateTypeMap = [
        PayrollRateSetting::RATE_TYPE_EARNING => ['Earning', 'status-approved'],
        PayrollRateSetting::RATE_TYPE_DEDUCTION => ['Deduction', 'status-rejected'],
    ];
    $versionStatusMap = [
        PayrollRateSetting::STATUS_ACTIVE => ['Active', 'status-approved'],
        PayrollRateSetting::STATUS_DRAFT => ['Draft', 'status-draft'],
        PayrollRateSetting::STATUS_SCHEDULED => ['Scheduled', 'status-pending'],
        PayrollRateSetting::STATUS_SUPERSEDED => ['Superseded', 'status-pending'],
        PayrollRateSetting::STATUS_EXPIRED => ['Expired', 'status-inactive'],
        PayrollRateSetting::STATUS_INACTIVE => ['Inactive', 'status-inactive'],
        PayrollRateSetting::STATUS_ARCHIVED => ['Archived', 'status-inactive'],
    ];

    $approvalKey = strtoupper((string) ($rateSetting->approval_status ?? PayrollRateSetting::APPROVAL_DRAFT));
    $versionKey = strtoupper((string) ($rateSetting->status ?? ($rateSetting->is_active ? PayrollRateSetting::STATUS_ACTIVE : PayrollRateSetting::STATUS_INACTIVE)));
    [$approvalLabel, $approvalClass] = $approvalMap[$approvalKey] ?? ['Belum Diatur', 'status-inactive'];
    [$rateTypeLabel, $rateTypeClass] = $rateTypeMap[$resolvedRateType] ?? ['Earning', 'status-approved'];
    [$versionStatusLabel, $versionStatusClass] = $versionStatusMap[$versionKey] ?? [$versionKey, 'status-inactive'];
    $activeLabel = $rateSetting->is_active ? 'Aktif' : 'Nonaktif';
    $activeClass = $rateSetting->is_active ? 'status-approved' : 'status-inactive';
    $versionNumber = (int) ($rateSetting->version ?? 1);

    $versionStats = [
        'total' => $versionHistory->count(),
        'active' => $versionHistory->filter(fn ($item) => strtoupper((string) ($item->status ?? '')) === PayrollRateSetting::STATUS_ACTIVE)->count(),
        'pending' => $versionHistory->filter(fn ($item) => strtoupper((string) ($item->approval_status ?? '')) === PayrollRateSetting::APPROVAL_PENDING)->count(),
        'rejected' => $versionHistory->filter(fn ($item) => strtoupper((string) ($item->approval_status ?? '')) === PayrollRateSetting::APPROVAL_REJECTED)->count(),
    ];

    $decisionDate = $rateSetting->approved_at?->format('d M Y H:i')
        ?? $rateSetting->rejected_at?->format('d M Y H:i')
        ?? '-';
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
                    <h1 class="mb-0">Rincian Persetujuan Tarif</h1>
                    <div class="text-muted">Tinjau versi tarif yang diajukan HRD sebelum approve atau reject.</div>
                </div>
                <a href="{{ route('director-rate-settings') }}" class="btn btn-light">
                    <i class="fas fa-arrow-left mr-1"></i> Kembali
                </a>
            </div>

            <div class="section-body">
                @if (session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif

                @if ($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @endif

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <div class="detail-head-clean">
                            <div>
                                <h4 class="mb-1">{{ $displayName }}</h4>
                                <p class="text-muted mb-0">Key {{ $rateSetting->rate_key }} | Versi saat ini v{{ $versionNumber }}</p>
                            </div>
                            <div class="detail-head-actions-wrap">
                                <div class="detail-head-actions-row">
                                    <span class="status-pill {{ $approvalClass }}">{{ $approvalLabel }}</span>
                                    <span class="status-pill {{ $rateTypeClass }}">{{ $rateTypeLabel }}</span>
                                    <span class="status-pill {{ $versionStatusClass }}">{{ $versionStatusLabel }}</span>
                                    <span class="status-pill {{ $activeClass }}">{{ $activeLabel }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="detail-grid-clean">
                            <div class="detail-item-clean">
                                <span class="label">Rate ID</span>
                                <span class="value">RATE-{{ $rateSetting->rate_setting_id }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Versi</span>
                                <span class="value">v{{ $versionNumber }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Status Versi</span>
                                <span class="value">{{ $versionStatusLabel }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Jenis Tarif</span>
                                <span class="value"><span class="status-pill {{ $rateTypeClass }}">{{ $rateTypeLabel }}</span></span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Nilai Tarif</span>
                                <span class="value">{{ $displayRateValue }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Satuan</span>
                                <span class="value">{{ $rateSetting->unit ?: ($option['unit'] ?? '-') }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Tanggal Berlaku</span>
                                <span class="value">{{ $rateSetting->effective_date?->format('d M Y') ?? '-' }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Tanggal Berakhir</span>
                                <span class="value">{{ $rateSetting->end_date?->format('d M Y') ?? 'Tanpa Batas' }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Diajukan</span>
                                <span class="value">{{ $rateSetting->submitted_at?->format('d M Y H:i') ?? '-' }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Diputuskan</span>
                                <span class="value">{{ $decisionDate }}</span>
                            </div>
                            <div class="detail-item-clean detail-item-span-2">
                                <span class="label">Versi Aktif Saat Ini</span>
                                <span class="value">
                                    @if ($currentActiveVersion)
                                        v{{ (int) ($currentActiveVersion->version ?? 1) }} |
                                        {{ $currentActiveVersion->rate_value !== null ? rtrim(rtrim(number_format((float) $currentActiveVersion->rate_value, 4, '.', ''), '0'), '.') : '-' }}
                                        {{ $currentActiveVersion->unit ?: ($option['unit'] ?? '-') }}
                                    @else
                                        Tidak ada versi ACTIVE untuk key ini.
                                    @endif
                                </span>
                            </div>
                        </div>

                        <h5 class="detail-section-title mt-4">Riwayat Versi</h5>
                        <div class="approval-track-clean rule-version-track">
                            @forelse ($versionHistory as $versionItem)
                                @php
                                    $itemVersionStatusKey = strtoupper((string) ($versionItem->status ?? ($versionItem->is_active ? PayrollRateSetting::STATUS_ACTIVE : PayrollRateSetting::STATUS_INACTIVE)));
                                    $itemApprovalKey = strtoupper((string) ($versionItem->approval_status ?? PayrollRateSetting::APPROVAL_DRAFT));
                                    [$itemVersionStatusLabel, $itemVersionStatusClass] = $versionStatusMap[$itemVersionStatusKey] ?? [$itemVersionStatusKey, 'status-inactive'];
                                    [$itemApprovalLabel, $itemApprovalClass] = $approvalMap[$itemApprovalKey] ?? ['Belum Diatur', 'status-inactive'];
                                    $isCurrentVersion = (int) $versionItem->rate_setting_id === (int) $rateSetting->rate_setting_id;
                                    $itemValue = $versionItem->rate_value !== null
                                        ? rtrim(rtrim(number_format((float) $versionItem->rate_value, 4, '.', ''), '0'), '.')
                                        : '-';
                                @endphp
                                <div class="approval-row-clean rule-version-row">
                                    <div class="rule-version-main">
                                        <div class="rule-version-title">Versi {{ (int) ($versionItem->version ?? 1) }} - {{ $versionItem->rate_name ?: $displayName }}</div>
                                        <div class="rule-version-formula">{{ $itemValue }} {{ $versionItem->unit ?: ($option['unit'] ?? '-') }}</div>
                                        <div class="rule-version-meta">
                                            Berlaku {{ $versionItem->effective_date?->format('d M Y') ?? '-' }}
                                            sampai {{ $versionItem->end_date?->format('d M Y') ?? 'Tanpa Batas' }}
                                            | Update {{ $versionItem->updated_at?->format('d M Y H:i') ?? '-' }}
                                        </div>
                                    </div>
                                    <div class="rule-version-actions">
                                        <span class="status-pill {{ $itemVersionStatusClass }}">{{ $itemVersionStatusLabel }}</span>
                                        <span class="status-pill {{ $itemApprovalClass }}">{{ $itemApprovalLabel }}</span>
                                        @if ($isCurrentVersion)
                                            <span class="text-muted">Sedang Dibuka</span>
                                        @else
                                            <a href="{{ route('director-rate-settings.detail', $versionItem) }}"
                                                class="btn btn-light btn-sm">Lihat Detail</a>
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <div class="approval-row-clean">
                                    <span class="text-muted">Belum ada riwayat versi untuk tarif ini.</span>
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
                                <span class="role">Status Approval</span>
                                <span class="status-pill {{ $approvalClass }}">{{ $approvalLabel }}</span>
                            </div>
                            <div class="approval-row-clean">
                                <span class="role">Status Versi</span>
                                <span class="status-pill {{ $versionStatusClass }}">{{ $versionStatusLabel }}</span>
                            </div>
                            <div class="approval-row-clean">
                                <span class="role">Total Versi</span>
                                <span>{{ $versionStats['total'] }} versi</span>
                            </div>
                            <div class="approval-row-clean">
                                <span class="role">Versi Active</span>
                                <span>{{ $versionStats['active'] }} versi</span>
                            </div>
                            <div class="approval-row-clean">
                                <span class="role">Menunggu Approval</span>
                                <span>{{ $versionStats['pending'] }} versi</span>
                            </div>
                            <div class="approval-row-clean">
                                <span class="role">Ditolak</span>
                                <span>{{ $versionStats['rejected'] }} versi</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <h5 class="detail-section-title">Keputusan Direktur</h5>
                        @if ($rateSetting->approval_status === PayrollRateSetting::APPROVAL_PENDING)
                            <div class="decision-grid-clean">
                                <div class="decision-box-clean decision-approve-clean">
                                    <form method="POST" action="{{ route('director-rate-settings.approve', $rateSetting) }}">
                                        @csrf
                                        <div class="form-group mb-2">
                                            <label class="decision-label-clean">Catatan Approval</label>
                                            <textarea name="notes" class="form-control decision-textarea-clean" rows="4"
                                                placeholder="Opsional, misalnya catatan implementasi tarif."></textarea>
                                        </div>
                                        <button type="submit" class="btn btn-success btn-sm btn-block">Approve Tarif</button>
                                    </form>
                                </div>

                                <div class="decision-box-clean decision-reject-clean">
                                    <form method="POST" action="{{ route('director-rate-settings.reject', $rateSetting) }}">
                                        @csrf
                                        <div class="form-group mb-2">
                                            <label class="decision-label-clean">Catatan Revisi / Penolakan</label>
                                            <textarea name="notes" class="form-control decision-textarea-clean" rows="4"
                                                placeholder="Wajib diisi untuk menjelaskan alasan reject." required></textarea>
                                        </div>
                                        <button type="submit" class="btn btn-danger btn-sm btn-block">Reject Tarif</button>
                                    </form>
                                </div>
                            </div>
                        @else
                            <div class="approval-static-note">
                                Tidak ada aksi approval yang tersedia untuk status saat ini.
                            </div>
                        @endif

                        <div class="detail-note-grid-clean mt-3">
                            <div class="note-item note-item-full">
                                <span class="label">Deskripsi</span>
                                <p>{{ $rateSetting->description ?: '-' }}</p>
                            </div>
                            <div class="note-item note-item-full">
                                <span class="label">Catatan Keputusan</span>
                                <p>{{ $rateSetting->decision_notes ?: '-' }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
