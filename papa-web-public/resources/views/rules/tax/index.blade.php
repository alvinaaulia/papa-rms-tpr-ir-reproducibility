@extends('layouts.app-hrd')

@section('title', 'Pengelolaan Pajak')

@php
    use App\Models\Rules\CompanyTax;

    $taxes = $taxes ?? new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10);
    $approvalEnabled = $approvalEnabled ?? false;
    $versionStats = $versionStats ?? ['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
    $pendingCount = (int) ($versionStats['pending'] ?? 0);
    $approvedCount = (int) ($versionStats['approved'] ?? 0);
    $rejectedCount = (int) ($versionStats['rejected'] ?? 0);

    $approvalMap = [
        CompanyTax::APPROVAL_DRAFT => ['Draft', 'status-draft'],
        CompanyTax::APPROVAL_PENDING => ['Menunggu Approval', 'status-pending'],
        CompanyTax::APPROVAL_APPROVED => ['Approved', 'status-approved'],
        CompanyTax::APPROVAL_REJECTED => ['Rejected', 'status-rejected'],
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
                    <h1 class="mb-0">Pengelolaan Pajak</h1>
                    <div class="text-muted">Kelola master pajak perusahaan dan ajukan approval ke direktur sebelum dipakai.</div>
                </div>
            </div>

            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            @if (session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif
            @if (!$approvalEnabled)
                <div class="alert alert-warning">
                    Mekanisme approval pajak belum aktif sepenuhnya. Jalankan migration terbaru agar alur submit ke direktur dapat digunakan.
                </div>
            @endif

            <div class="card tax-summary-card">
                <div class="card-body pb-1">
                    <div class="tax-summary">
                        <div class="row mb-0">
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Total Versi Pajak</div>
                                    <div class="tax-stat-value">{{ (int) ($versionStats['total'] ?? 0) }}</div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Jumlah Versi Pending</div>
                                    <div class="tax-stat-value">{{ $pendingCount }}</div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Jumlah Versi Approved</div>
                                    <div class="tax-stat-value is-active">{{ $approvedCount }}</div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Jumlah Versi Rejected</div>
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
                        <form id="taxFilterForm" method="GET" action="{{ route('hrd.tax') }}" class="tax-filter-form">
                            <div class="tax-filter-bar">
                                <label for="statusFilter" class="mb-1 font-weight-600">Filter Status</label>
                                <select id="statusFilter" name="status" class="form-control select2">
                                    <option value="all">Semua Status</option>
                                    <option value="draft">Draft</option>
                                    <option value="pending">Menunggu Approval</option>
                                    <option value="approved">Approved</option>
                                    <option value="rejected">Rejected</option>
                                </select>
                            </div>

                            <div class="tax-type-filter-bar">
                                <label for="typeFilter" class="mb-1 font-weight-600">Filter Tipe</label>
                                <select id="typeFilter" name="type" class="form-control select2">
                                    <option value="all">Semua Tipe</option>
                                    <option value="pph21">PPH21</option>
                                    <option value="other">OTHER</option>
                                </select>
                            </div>
                            <div class="tax-search-bar">
                                <label for="searchInput" class="mb-1 font-weight-600">Cari Pajak</label>
                                <input type="text" id="searchInput" name="search" class="form-control tax-search-input"
                                    placeholder="Cari nama, kode, tipe, atau metode pajak...">
                            </div>
                        </form>

                        <div class="tax-action">
                            <a href="{{ route('hrd.tax.create') }}" class="btn btn-primary">
                                <i class="fas fa-plus"></i> Tambah Pajak
                            </a>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover tax-table mb-0">
                            <thead>
                                <tr>
                                    <th>Pajak</th>
                                    <th>Tipe</th>
                                    <th>Metode</th>
                                    <th>Tarif</th>
                                    <th>Status Approval</th>
                                    <th>Status Aktif</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($taxes as $tax)
                                    @php
                                        [$approvalLabel, $approvalClass] = $approvalMap[$tax->approval_status ?? CompanyTax::APPROVAL_DRAFT] ?? ['Belum Diatur', 'status-draft'];
                                        $operationalLabel = $tax->operationalStatusLabel();
                                        $operationalClass = $tax->operationalStatusClass();
                                    @endphp
                                    <tr class="tax-row" data-status="{{ strtolower($tax->approval_status ?? CompanyTax::APPROVAL_DRAFT) }}" data-type="{{ strtolower($tax->tax_type) }}">
                                        <td>
                                            <div class="tax-name">{{ $tax->tax_name }}</div>
                                            <div class="tax-code">
                                                {{ $tax->tax_code }}
                                                @if (!empty($tax->version))
                                                    <span class="text-muted">Versi terbaru v{{ $tax->latest_version ?? $tax->version }}</span>
                                                    @if ((int) ($tax->version_total ?? 1) > 1)
                                                        <span class="text-muted">| {{ (int) $tax->version_total }} versi</span>
                                                    @endif
                                                @endif
                                            </div>
                                        </td>
                                        <td>{{ $tax->tax_type }}</td>
                                        <td>{{ $tax->calculation_method }}</td>
                                        <td>{{ $tax->tax_rate !== null ? rtrim(rtrim(number_format((float) $tax->tax_rate, 4, '.', ''), '0'), '.') . '%' : '-' }}</td>
                                        <td>
                                            <span class="status-badge {{ $approvalClass }}">{{ $approvalLabel }}</span>
                                        </td>
                                        <td>
                                            <span class="status-badge {{ $operationalClass }}">
                                                {{ $operationalLabel }}
                                            </span>
                                        </td>
                                        <td>
                                            <a href="{{ route('hrd.tax.detail', $tax) }}" class="btn btn-sm btn-primary">
                                                Detail
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-5">
                                            Belum ada master pajak. Silakan tambahkan data pajak perusahaan pertama.
                                        </td>
                                    </tr>
                                @endforelse
                                <tr id="filtered-empty-row" style="display: none;">
                                    <td colspan="7" class="text-center text-muted py-4">
                                        Tidak ada pajak yang cocok dengan filter.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="table-footer">
                        <div>
                            <small class="text-muted">
                                @if (method_exists($taxes, 'total'))
                                    Menampilkan {{ $taxes->firstItem() ?? 0 }} sampai {{ $taxes->lastItem() ?? 0 }} dari {{ $taxes->total() }} data pajak
                                @else
                                    Menampilkan {{ $taxes->count() }} data pajak
                                @endif
                            </small>
                        </div>

                        <div>
                            @if (method_exists($taxes, 'links'))
                                {{ $taxes->links() }}
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/payroll/rules/tax/index.js') }}"></script>
@endpush
