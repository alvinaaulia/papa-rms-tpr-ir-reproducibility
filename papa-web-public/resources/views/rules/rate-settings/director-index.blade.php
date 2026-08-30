@extends('layouts.app-director')

@section('title', 'Approval Master Tarif Payroll')

@php
    use App\Models\Rules\PayrollRateSetting;

    $rates = $rates ?? new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10);
    $pendingRates = $pendingRates ?? new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10);
    $versionSnapshots = $versionSnapshots ?? [];
    $rateOptions = $rateOptions ?? PayrollRateSetting::availableKeyOptions();
    $summary = $summary ?? [];

    $approvalMap = [
        PayrollRateSetting::APPROVAL_DRAFT => ['Draft', 'status-draft'],
        PayrollRateSetting::APPROVAL_PENDING => ['Menunggu Approval', 'status-pending'],
        PayrollRateSetting::APPROVAL_APPROVED => ['Approved', 'status-approved'],
        PayrollRateSetting::APPROVAL_REJECTED => ['Rejected', 'status-rejected'],
    ];
    $rateTypeMap = [
        PayrollRateSetting::RATE_TYPE_EARNING => ['Earning', 'status-approved'],
        PayrollRateSetting::RATE_TYPE_DEDUCTION => ['Deduction', 'status-rejected'],
    ];

    $totalRates = (int) data_get($summary, 'total', 0);
    $totalPending = (int) data_get($summary, 'pending', 0);
    $totalApproved = (int) data_get($summary, 'approved', 0);
    $totalRejected = (int) data_get($summary, 'rejected', 0);
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/tax/director-index.css') }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap:12px;">
                <div>
                    <h1 class="mb-0">Persetujuan Tarif</h1>
                    <div class="text-muted">Tinjau tarif payroll yang diajukan HRD, lalu approve atau reject dari satu halaman.</div>
                </div>
            </div>

            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            @if (session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif

            <div class="card tax-summary-card">
                <div class="card-body pb-1">
                    <div class="tax-summary">
                        <div class="row mb-0">
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Total Versi Tarif</div>
                                    <div class="tax-stat-value">{{ $totalRates }}</div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Versi Tarif Pending</div>
                                    <div class="tax-stat-value">{{ $totalPending }}</div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Versi Tarif Approved</div>
                                    <div class="tax-stat-value is-active">{{ $totalApproved }}</div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Versi Tarif Rejected</div>
                                    <div class="tax-stat-value is-inactive">{{ $totalRejected }}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="approval-tabs">
                <button type="button" class="approval-tab" data-target="panel-all">Semua Tarif</button>
                <button type="button" class="approval-tab active" data-target="panel-pending">Menunggu Approval</button>
            </div>

            <div id="panel-pending" class="tab-panel active">
                <div class="card approval-card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover approval-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Tarif</th>
                                        <th>Versi</th>
                                        <th>Nilai</th>
                                        <th>Status Tarif</th>
                                        <th>Periode</th>
                                        <th>Diajukan</th>
                                        <th>Status</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($pendingRates as $rate)
                                        @php
                                            $option = $rateOptions[$rate->rate_key] ?? null;
                                            $displayName = $rate->rate_name ?: ($option['label'] ?? PayrollRateSetting::humanizeRateKey((string) $rate->rate_key));
                                            $resolvedRateType = PayrollRateSetting::normalizeRateType((string) ($rate->rate_type ?? ($option['rate_type'] ?? '')));
                                            if ($resolvedRateType === '') {
                                                $resolvedRateType = PayrollRateSetting::expectedRateTypeForRateKey((string) $rate->rate_key) ?? PayrollRateSetting::RATE_TYPE_EARNING;
                                            }
                                            [$rateTypeLabel, $rateTypeClass] = $rateTypeMap[$resolvedRateType] ?? ['Earning', 'status-approved'];
                                            $versionNumber = (int) ($rate->version ?? 1);
                                            $versionItems = $versionSnapshots[(string) $rate->rate_key] ?? collect();
                                            $versionTotal = max((int) ($rate->version_total ?? $versionItems->count() ?: 1), 1);
                                            $versionTitle = $versionItems->count() > 1
                                                ? 'Riwayat: ' . $versionItems->map(static fn ($item) => 'v' . (int) ($item->version ?? 1))->implode(', ')
                                                : 'Versi v' . $versionNumber;
                                        @endphp
                                        <tr>
                                            <td>
                                                <div class="tax-name">{{ $displayName }}</div>
                                                <div class="tax-code">{{ $rate->rate_key }}</div>
                                            </td>
                                            <td>
                                                <div class="version-cell" title="{{ $versionTitle }}">
                                                    <span class="version-badge">v{{ $versionNumber }}</span>
                                                    <span class="version-total">{{ $versionTotal }} versi</span>
                                                </div>
                                            </td>
                                            <td>
                                                {{ $rate->rate_value !== null ? rtrim(rtrim(number_format((float) $rate->rate_value, 4, '.', ''), '0'), '.') : '-' }}
                                                <div class="tax-code">{{ $rate->unit ?: ($option['unit'] ?? '-') }}</div>
                                            </td>
                                            <td><span class="status-badge {{ $rateTypeClass }}">{{ $rateTypeLabel }}</span></td>
                                            <td>
                                                {{ $rate->effective_date?->format('d M Y') ?? '-' }}
                                                <div class="tax-code">s/d {{ $rate->end_date?->format('d M Y') ?? 'Tanpa Batas' }}</div>
                                            </td>
                                            <td>{{ $rate->submitted_at?->format('d M Y H:i') ?? '-' }}</td>
                                            <td><span class="status-badge status-pending">Menunggu Approval</span></td>
                                            <td>
                                                <a href="{{ route('director-rate-settings.detail', $rate) }}"
                                                    class="btn btn-sm btn-primary">
                                                    Detail
                                                </a>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="8" class="text-center text-muted py-5">
                                                Belum ada tarif yang menunggu approval direktur.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex justify-content-end mt-3">
                            @if (method_exists($pendingRates, 'links'))
                                {{ $pendingRates->links() }}
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div id="panel-all" class="tab-panel">
                <div class="card approval-card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover approval-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Tarif</th>
                                        <th>Versi</th>
                                        <th>Nilai</th>
                                        <th>Status Tarif</th>
                                        <th>Periode</th>
                                        <th>Status Approval</th>
                                        <th>Status Aktif</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($rates as $rate)
                                        @php
                                            [$approvalLabel, $approvalClass] = $approvalMap[
                                                $rate->approval_status ?? PayrollRateSetting::APPROVAL_DRAFT
                                            ] ?? ['Belum Diatur', 'status-draft'];
                                            $option = $rateOptions[$rate->rate_key] ?? null;
                                            $displayName = $rate->rate_name ?: ($option['label'] ?? PayrollRateSetting::humanizeRateKey((string) $rate->rate_key));
                                            $resolvedRateType = PayrollRateSetting::normalizeRateType((string) ($rate->rate_type ?? ($option['rate_type'] ?? '')));
                                            if ($resolvedRateType === '') {
                                                $resolvedRateType = PayrollRateSetting::expectedRateTypeForRateKey((string) $rate->rate_key) ?? PayrollRateSetting::RATE_TYPE_EARNING;
                                            }
                                            [$rateTypeLabel, $rateTypeClass] = $rateTypeMap[$resolvedRateType] ?? ['Earning', 'status-approved'];
                                            $versionNumber = (int) ($rate->version ?? 1);
                                            $versionItems = $versionSnapshots[(string) $rate->rate_key] ?? collect();
                                            $versionTotal = max((int) ($rate->version_total ?? $versionItems->count() ?: 1), 1);
                                            $versionTitle = $versionItems->count() > 1
                                                ? 'Riwayat: ' . $versionItems->map(static fn ($item) => 'v' . (int) ($item->version ?? 1))->implode(', ')
                                                : 'Versi v' . $versionNumber;
                                        @endphp
                                        <tr>
                                            <td>
                                                <div class="tax-name">{{ $displayName }}</div>
                                                <div class="tax-code">{{ $rate->rate_key }}</div>
                                            </td>
                                            <td>
                                                <div class="version-cell" title="{{ $versionTitle }}">
                                                    <span class="version-badge">v{{ $versionNumber }}</span>
                                                    <span class="version-total">{{ $versionTotal }} versi</span>
                                                </div>
                                            </td>
                                            <td>
                                                {{ $rate->rate_value !== null ? rtrim(rtrim(number_format((float) $rate->rate_value, 4, '.', ''), '0'), '.') : '-' }}
                                                <div class="tax-code">{{ $rate->unit ?: ($option['unit'] ?? '-') }}</div>
                                            </td>
                                            <td><span class="status-badge {{ $rateTypeClass }}">{{ $rateTypeLabel }}</span></td>
                                            <td>
                                                {{ $rate->effective_date?->format('d M Y') ?? '-' }}
                                                <div class="tax-code">s/d {{ $rate->end_date?->format('d M Y') ?? 'Tanpa Batas' }}</div>
                                            </td>
                                            <td><span class="status-badge {{ $approvalClass }}">{{ $approvalLabel }}</span></td>
                                            <td>{{ strtoupper((string) $rate->status) === PayrollRateSetting::STATUS_EXPIRED ? 'Expired' : ($rate->is_active ? 'Aktif' : 'Nonaktif') }}</td>
                                            <td>
                                                <a href="{{ route('director-rate-settings.detail', $rate) }}"
                                                    class="btn btn-sm btn-primary">
                                                    Detail
                                                </a>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="8" class="text-center text-muted py-5">
                                                Belum ada master tarif payroll.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex justify-content-end mt-3">
                            @if (method_exists($rates, 'links'))
                                {{ $rates->links() }}
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/payroll/rules/rate-settings/director-index.js') }}?v={{ filemtime(public_path('js/payroll/rules/rate-settings/director-index.js')) }}"></script>
@endpush
