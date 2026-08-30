@extends('layouts.app-director')

@section('title', 'Approval Pajak')

@php
    use App\Models\Rules\CompanyTax;

    $taxes = $taxes ?? new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10);
    $pendingTaxes = $pendingTaxes ?? new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10);
    $approvalEnabled = $approvalEnabled ?? false;
    $versionStats = $versionStats ?? ['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];

    $approvalMap = [
        CompanyTax::APPROVAL_DRAFT => ['Draft', 'status-draft'],
        CompanyTax::APPROVAL_PENDING => ['Menunggu Approval', 'status-pending'],
        CompanyTax::APPROVAL_APPROVED => ['Approved', 'status-approved'],
        CompanyTax::APPROVAL_REJECTED => ['Rejected', 'status-rejected'],
    ];
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/tax/director-index.css') }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap:12px;">
                <div>
                    <h1 class="mb-0">Persetujuan Pajak</h1>
                    <div class="text-muted">Tinjau pajak yang diajukan HRD dan ambil keputusan approval dari satu halaman.
                    </div>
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
                    Approval pajak belum aktif karena migration terbaru belum dijalankan.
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
                                    <div class="tax-stat-value">
                                        {{ (int) ($versionStats['pending'] ?? 0) }}
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Jumlah Versi Approved</div>
                                    <div class="tax-stat-value is-active">
                                        {{ (int) ($versionStats['approved'] ?? 0) }}
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Jumlah Versi Rejected</div>
                                    <div class="tax-stat-value is-inactive">
                                        {{ (int) ($versionStats['rejected'] ?? 0) }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="approval-tabs">
                <button type="button" class="approval-tab" data-target="panel-all">Semua Pajak</button>
                <button type="button" class="approval-tab active" data-target="panel-pending">Menunggu Approval</button>
            </div>

            <div id="panel-pending" class="tab-panel active">
                <div class="card approval-card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover approval-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Pajak</th>
                                        <th>Tipe</th>
                                        <th>Metode</th>
                                        <th>Diajukan</th>
                                        <th>Status</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($pendingTaxes as $tax)
                                        <tr>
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
                                            <td>{{ $tax->submitted_at?->format('d M Y H:i') ?? '-' }}</td>
                                            <td><span class="status-badge status-pending">Menunggu Approval</span></td>
                                            <td>
                                                <a href="{{ route('director-tax-detail', $tax) }}"
                                                    class="btn btn-sm btn-primary">
                                                    Detail
                                                </a>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="text-center text-muted py-5">
                                                Belum ada pajak yang menunggu approval.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex justify-content-end mt-3">
                            @if (method_exists($pendingTaxes, 'links'))
                                {{ $pendingTaxes->links() }}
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
                                        <th>Pajak</th>
                                        <th>Tipe</th>
                                        <th>Metode</th>
                                        <th>Status Approval</th>
                                        <th>Status Aktif</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($taxes as $tax)
                                        @php
                                            [$approvalLabel, $approvalClass] = $approvalMap[
                                                $tax->approval_status ?? CompanyTax::APPROVAL_DRAFT
                                            ] ?? ['Belum Diatur', 'status-draft'];
                                            $operationalLabel = $tax->operationalStatusLabel();
                                            $operationalClass = $tax->operationalStatusClass();
                                        @endphp
                                        <tr>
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
                                            <td><span
                                                    class="status-badge {{ $approvalClass }}">{{ $approvalLabel }}</span>
                                            </td>
                                            <td><span class="status-badge {{ $operationalClass }}">{{ $operationalLabel }}</span></td>
                                            <td>
                                                <a href="{{ route('director-tax-detail', $tax) }}"
                                                    class="btn btn-sm btn-primary">
                                                    Detail
                                                </a>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="text-center text-muted py-5">
                                                Belum ada master pajak yang tersedia.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex justify-content-end mt-3">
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
    <script src="{{ asset('js/payroll/rules/tax/director-index.js') }}"></script>
@endpush
