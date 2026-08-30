@extends('layouts.app-hrd')

@section('title', 'Detail Tarif Payroll')

@php
    use App\Models\Rules\PayrollRateSetting;

    $option = ($rateOptions[$rateSetting->rate_key] ?? null);
    $versionHistory = $versionHistory ?? collect();
    $currentActiveVersion = $currentActiveVersion ?? null;
    $isUsedInRules = (bool) ($isUsedInRules ?? false);

    $isRejected = $rateSetting->approval_status === PayrollRateSetting::APPROVAL_REJECTED;
    $isDraft = $rateSetting->approval_status === PayrollRateSetting::APPROVAL_DRAFT;
    $isPending = $rateSetting->approval_status === PayrollRateSetting::APPROVAL_PENDING;
    $isApproved = $rateSetting->approval_status === PayrollRateSetting::APPROVAL_APPROVED;
    $hasRejectedChanges =
        $isRejected
        && $rateSetting->rejected_at
        && $rateSetting->updated_at
        && $rateSetting->updated_at->gt($rateSetting->rejected_at);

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

    $noteText = 'Tarif ini belum aktif karena belum memiliki versi APPROVED yang aktif.';
    if ($rateSetting->is_active) {
        $noteText = 'Tarif ini saat ini menjadi versi aktif dan dipakai oleh rule engine.';
    } elseif ($isPending) {
        $noteText = 'Tarif ini sedang menunggu keputusan direktur.';
    } elseif ($isRejected) {
        $noteText = 'Tarif ditolak, lakukan perbaikan lalu ajukan ulang.';
    }
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/approval/detail.css') }}?v={{ filemtime(public_path('css/payroll/rules/approval/detail.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/repository/rule-detail.css') }}?v={{ filemtime(public_path('css/payroll/rules/repository/rule-detail.css')) }}">
    <style>
        .rule-approval-page .detail-head-actions-wrap {
            flex: 0 0 auto;
            max-width: 100%;
        }

        .rule-approval-page .detail-head-actions-row,
        .rule-approval-page .hrd-head-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 8px;
        }

        .rule-approval-page .hrd-head-actions form {
            display: inline-flex;
            margin: 0;
        }

        .rule-approval-page .hrd-head-actions .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 32px;
            margin: 0;
            white-space: nowrap;
        }

        @media (max-width: 575.98px) {
            .rule-approval-page .detail-head-actions-wrap {
                width: 100%;
            }

            .rule-approval-page .detail-head-actions-row,
            .rule-approval-page .hrd-head-actions {
                justify-content: flex-start;
            }
        }
    </style>
@endpush

@section('main')
    <div class="main-content rule-approval-page">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap:12px;">
                <div>
                    <h1 class="mb-0">Detail Tarif</h1>
                    <div class="text-muted">Tinjau detail tarif dan riwayat versinya sebelum mengajukan keputusan lebih lanjut.</div>
                </div>
                <a href="{{ route('hrd.rate-settings') }}" class="btn btn-light">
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
                                <h5 class="mb-1">{{ $displayName }}</h5>
                                <p class="text-muted mb-0">Key {{ $rateSetting->rate_key }} | Versi saat ini v{{ $versionNumber }}</p>
                            </div>
                            <div class="detail-head-actions-wrap">
                                <div class="detail-head-actions-row">
                                    <div class="hrd-head-actions">
                                        @if ($isApproved)
                                            <a href="{{ route('hrd.rate-settings.create', ['source_rate_setting_id' => $rateSetting->rate_setting_id]) }}"
                                                class="btn btn-primary btn-sm">
                                                Buat Versi Baru
                                            </a>
                                            @if ($rateSetting->is_active)
                                                <form method="POST" action="{{ route('hrd.rate-settings.deactivate', $rateSetting) }}"
                                                    onsubmit="return confirm('Nonaktifkan master tarif approved ini?');">
                                                    @csrf
                                                    <button type="submit" class="btn btn-danger btn-sm">Nonaktifkan</button>
                                                </form>
                                            @else
                                                <button type="button" class="btn btn-light btn-sm" disabled>Sudah Nonaktif</button>
                                            @endif
                                        @elseif ($isDraft)
                                            <a href="{{ route('hrd.rate-settings.edit', $rateSetting) }}"
                                                class="btn btn-light btn-sm" style="padding: 0 2rem;">
                                                Edit
                                            </a>
                                            <form method="POST" action="{{ route('hrd.rate-settings.submit', $rateSetting) }}"
                                                class="js-submit-director-rate-form">
                                                @csrf
                                                <button type="submit" class="btn btn-primary btn-sm">Ajukan ke Direktur</button>
                                            </form>
                                        @elseif ($isRejected)
                                            <a href="{{ route('hrd.rate-settings.repair', $rateSetting) }}"
                                                class="btn btn-light btn-sm">
                                                Perbaiki
                                            </a>
                                            <form method="POST" action="{{ route('hrd.rate-settings.submit', $rateSetting) }}"
                                                class="js-submit-director-rate-form">
                                                @csrf
                                                <button type="submit" class="btn btn-primary btn-sm">Ajukan Ulang</button>
                                            </form>
                                        @endif
                                    </div>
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
                                <span class="label">Periode Berlaku</span>
                                <span class="value">{{ $rateSetting->effective_date?->format('d M Y') ?? '-' }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Periode Berakhir</span>
                                <span class="value">{{ $rateSetting->end_date?->format('d M Y') ?? 'Tanpa Batas' }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Diajukan</span>
                                <span class="value">{{ $rateSetting->submitted_at?->format('d M Y H:i') ?? '-' }}</span>
                            </div>
                            <div class="detail-item-clean">
                                <span class="label">Diputuskan</span>
                                <span class="value">
                                    @if ($rateSetting->approved_at)
                                        Approved {{ $rateSetting->approved_at->format('d M Y H:i') }}
                                    @elseif ($rateSetting->rejected_at)
                                        Rejected {{ $rateSetting->rejected_at->format('d M Y H:i') }}
                                    @else
                                        -
                                    @endif
                                </span>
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
                                            <a href="{{ route('hrd.rate-settings.detail', $versionItem) }}"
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
                                <span class="role">Direktur</span>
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
                            <div class="approval-row-clean current-stage">
                                <span class="role">Catatan Aktivasi</span>
                                <span class="stage-text">{{ $noteText }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card detail-clean-card">
                    <div class="card-body">
                        <h5 class="detail-section-title">Keterangan Tarif</h5>
                        <div class="detail-note-grid-clean">
                            <div class="note-item note-item-full">
                                <span class="label">Deskripsi</span>
                                <p>{{ $rateSetting->description ?: '-' }}</p>
                            </div>
                            <div class="note-item">
                                <span class="label">Dipakai di Rule</span>
                                <p>{{ $isUsedInRules ? 'Ya, tarif sudah dipakai rule.' : 'Belum, tarif belum dipakai rule.' }}</p>
                            </div>
                            <div class="note-item">
                                <span class="label">Catatan Direktur</span>
                                <p>{{ $rateSetting->decision_notes ?: '-' }}</p>
                            </div>
                        </div>

                        @if ($isRejected)
                            <div class="alert alert-danger mb-2">
                                Tarif ini berstatus <b>Rejected</b>. Lakukan perbaikan lalu ajukan ulang ke direktur.
                            </div>
                            @if ($hasRejectedChanges)
                                <div class="alert alert-info mb-2">
                                    Perbaikan sudah disimpan. Lanjutkan dengan tombol <b>Ajukan Ulang</b>.
                                </div>
                            @endif
                        @endif

                        @if ($isPending)
                            <div class="approval-static-note mt-3">
                                Tarif ini sedang menunggu keputusan direktur.
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </section>

        <div class="modal fade" id="confirmRateSubmitModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Konfirmasi Pengajuan</h5>
                    </div>
                    <div class="modal-body">
                        Apakah anda sudah yakin benar?
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal" data-bs-dismiss="modal">Batal</button>
                        <button type="button" class="btn btn-primary" id="confirmRateSubmitButton">Ya, lanjutkan</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function initRateSubmitConfirmation() {
            document.addEventListener('DOMContentLoaded', function() {
                const forms = Array.from(document.querySelectorAll('.js-submit-director-rate-form'));
                if (forms.length === 0) {
                    return;
                }

                const modalElement = document.getElementById('confirmRateSubmitModal');
                const confirmButton = document.getElementById('confirmRateSubmitButton');
                let pendingForm = null;
                let modalInstance = null;

                const submitWithBrowserConfirm = (form) => {
                    const isConfirmed = window.confirm('Apakah anda sudah yakin benar?');
                    if (isConfirmed) {
                        form.submit();
                    }
                };

                forms.forEach((form) => {
                    form.addEventListener('submit', function(event) {
                        if (!modalElement || !window.bootstrap || !window.bootstrap.Modal || !confirmButton) {
                            event.preventDefault();
                            submitWithBrowserConfirm(form);
                            return;
                        }

                        event.preventDefault();
                        pendingForm = form;

                        if (!modalInstance) {
                            modalInstance = new bootstrap.Modal(modalElement);
                        }

                        modalInstance.show();
                    });
                });

                if (confirmButton) {
                    confirmButton.addEventListener('click', function() {
                        if (!pendingForm) {
                            return;
                        }

                        confirmButton.disabled = true;
                        pendingForm.submit();
                    });
                }

                if (modalElement) {
                    modalElement.addEventListener('hidden.bs.modal', function() {
                        pendingForm = null;
                        if (confirmButton) {
                            confirmButton.disabled = false;
                        }
                    });
                }
            });
        })();
    </script>
@endpush
