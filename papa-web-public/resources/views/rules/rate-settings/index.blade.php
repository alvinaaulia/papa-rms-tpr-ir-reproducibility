@extends('layouts.app-hrd')

@section('title', 'Master Tarif Payroll')

@php
    use App\Models\Rules\PayrollRateSetting;

    $rates = $rates ?? new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10);
    $versionSnapshots = $versionSnapshots ?? [];
    $rateOptions = $rateOptions ?? PayrollRateSetting::availableKeyOptions();
    $summary = $summary ?? [];
    $totalCount = (int) data_get($summary, 'total', method_exists($rates, 'total') ? $rates->total() : $rates->count());
    $pendingCount = (int) data_get($summary, 'pending', 0);
    $approvedCount = (int) data_get($summary, 'approved', 0);
    $rejectedCount = (int) data_get($summary, 'rejected', 0);

    $approvalMap = [
        PayrollRateSetting::APPROVAL_DRAFT => ['Draft', 'status-draft'],
        PayrollRateSetting::APPROVAL_PENDING => ['Menunggu Approval', 'status-pending'],
        PayrollRateSetting::APPROVAL_APPROVED => ['Approved', 'status-approved'],
        PayrollRateSetting::APPROVAL_REJECTED => ['Rejected', 'status-rejected'],
    ];
    $rateTypeMap = [
        PayrollRateSetting::RATE_TYPE_EARNING => ['Earning', 'status-active'],
        PayrollRateSetting::RATE_TYPE_DEDUCTION => ['Deduction', 'status-rejected'],
    ];
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/tax/index.css') }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap:12px;">
                <div>
                    <h1 class="mb-0">Master Tarif</h1>
                    <div class="text-muted">Kelola tarif komponen gaji dan ajukan approval ke direktur sebelum tarif aktif dipakai.</div>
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
                                    <div class="tax-stat-value">{{ $totalCount }}</div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Versi Tarif Pending</div>
                                    <div class="tax-stat-value">{{ $pendingCount }}</div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Versi Tarif Approved</div>
                                    <div class="tax-stat-value is-active">{{ $approvedCount }}</div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Versi Tarif Rejected</div>
                                    <div class="tax-stat-value is-inactive">{{ $rejectedCount }}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card tax-card">
                <div class="card-body">
                    <div class="tax-tools">
                        <form id="rateFilterForm" class="tax-filter-form">
                            <div class="tax-filter-bar">
                                <label for="statusFilter" class="mb-1 font-weight-600">Filter Status</label>
                                <select id="statusFilter" class="form-control select2">
                                    <option value="all">Semua Status</option>
                                    <option value="draft">Draft</option>
                                    <option value="pending">Menunggu Approval</option>
                                    <option value="approved">Approved</option>
                                    <option value="rejected">Rejected</option>
                                </select>
                            </div>

                            <div class="tax-search-bar">
                                <label for="searchInput" class="mb-1 font-weight-600">Cari Tarif</label>
                                <input type="text" id="searchInput" class="form-control tax-search-input"
                                    placeholder="Cari nama, key, unit, atau deskripsi tarif...">
                            </div>
                        </form>

                        <div class="tax-action">
                            <a href="{{ route('hrd.rate-key-catalog') }}" class="btn btn-light mr-2">
                                <i class="fas fa-list"></i> Katalog Kunci
                            </a>
                            <a href="{{ route('hrd.rate-settings.create') }}" class="btn btn-primary">
                                <i class="fas fa-plus"></i> Tambah Tarif
                            </a>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover tax-table mb-0">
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
                                        [$approvalLabel, $approvalClass] = $approvalMap[$rate->approval_status ?? PayrollRateSetting::APPROVAL_DRAFT] ?? ['Belum Diatur', 'status-draft'];
                                        $option = $rateOptions[$rate->rate_key] ?? null;
                                        $displayName = $rate->rate_name ?: ($option['label'] ?? PayrollRateSetting::humanizeRateKey((string) $rate->rate_key));
                                        $resolvedRateType = PayrollRateSetting::normalizeRateType((string) ($rate->rate_type ?? ($option['rate_type'] ?? '')));
                                        if ($resolvedRateType === '') {
                                            $resolvedRateType = PayrollRateSetting::expectedRateTypeForRateKey((string) $rate->rate_key) ?? PayrollRateSetting::RATE_TYPE_EARNING;
                                        }
                                        [$rateTypeLabel, $rateTypeClass] = $rateTypeMap[$resolvedRateType] ?? ['Earning', 'status-active'];
                                        $versionNumber = (int) ($rate->version ?? 1);
                                        $versionItems = $versionSnapshots[(string) $rate->rate_key] ?? collect();
                                        $versionTotal = max((int) ($rate->version_total ?? $versionItems->count() ?: 1), 1);
                                        $versionTitle = $versionItems->count() > 1
                                            ? 'Riwayat: ' . $versionItems->map(static fn ($item) => 'v' . (int) ($item->version ?? 1))->implode(', ')
                                            : 'Versi v' . $versionNumber;
                                    @endphp
                                    <tr class="tax-row"
                                        data-status="{{ strtolower($rate->approval_status ?? PayrollRateSetting::APPROVAL_DRAFT) }}"
                                        data-type="{{ strtolower($resolvedRateType) }}">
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
                                        <td>
                                            <span class="status-badge {{ $rate->is_active ? 'status-active' : 'status-inactive' }}">
                                                {{ strtoupper((string) $rate->status) === PayrollRateSetting::STATUS_EXPIRED ? 'Expired' : ($rate->is_active ? 'Aktif' : 'Nonaktif') }}
                                            </span>
                                        </td>
                                        <td>
                                            <a href="{{ route('hrd.rate-settings.detail', $rate) }}" class="btn btn-sm btn-primary">Detail</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-5">
                                            Belum ada master tarif. Silakan tambahkan data tarif payroll pertama.
                                        </td>
                                    </tr>
                                @endforelse
                                <tr id="filtered-empty-row" style="display:none;">
                                    <td colspan="8" class="text-center text-muted py-4">
                                        Tidak ada tarif yang cocok dengan filter.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="table-footer">
                        <div>
                            <small class="text-muted">
                                @if (method_exists($rates, 'total'))
                                    Menampilkan {{ $rates->firstItem() ?? 0 }} sampai {{ $rates->lastItem() ?? 0 }} dari {{ $rates->total() }} data tarif
                                @else
                                    Menampilkan {{ $rates->count() }} data tarif
                                @endif
                            </small>
                        </div>
                        <div>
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
    <script src="{{ asset('js/payroll/rules/rate-settings/index.js') }}?v={{ filemtime(public_path('js/payroll/rules/rate-settings/index.js')) }}"></script>
@endpush
