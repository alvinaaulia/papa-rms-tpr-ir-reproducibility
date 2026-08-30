@extends('layouts.app')

@section('title', 'Slip Gaji')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/hrd/payslip.css') }}?v={{ filemtime(public_path('css/payroll/hrd/payslip.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/payroll/karyawan/payslip.css') }}?v={{ filemtime(public_path('css/payroll/karyawan/payslip.css')) }}">
@endpush

@section('main')
    <div class="main-content employee-payslip-page">
        <section class="section">
            <div class="section-header">
                <h1>Slip Gaji</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-employee') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Slip Gaji</div>
                </div>
            </div>

            <div class="section-body">
                {{-- <div class="card tax-summary-card">
                    <div class="card-body pb-1">
                        <div class="tax-summary">
                            <div class="row mb-0">
                                <div class="col-md-4 col-sm-6 mb-3">
                                    <div class="tax-stat-card">
                                        <div class="tax-stat-label">Slip Tersedia</div>
                                        <div class="tax-stat-value" id="employeePayslipCount">0</div>
                                        <div class="summary-note">Total slip gaji kamu</div>
                                    </div>
                                </div>
                                <div class="col-md-4 col-sm-6 mb-3">
                                    <div class="tax-stat-card">
                                        <div class="tax-stat-label">Terakhir Dibayarkan</div>
                                        <div class="tax-stat-value is-active" id="employeeLatestNet">Rp0</div>
                                        <div class="summary-note" id="employeeLatestPeriod">-</div>
                                    </div>
                                </div>
                                <div class="col-md-4 col-sm-12 mb-3">
                                    <div class="tax-stat-card">
                                        <div class="tax-stat-label">Total Potongan Terakhir</div>
                                        <div class="tax-stat-value" id="employeeLatestDeduction">Rp0</div>
                                        <div class="summary-note">Pajak dan deduction rule</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div> --}}

                <div class="row">
                    <div class="col-12">
                        <div id="payslipError" class="alert alert-danger d-none"></div>

                        <div class="card payslip-card">
                            <div class="payslip-card-header" style="padding: 1rem 1.6rem; display: flex; justify-content: space-between; align-items: center;">
                                <div>
                                    <h3 class="payslip-card-title">Riwayat Slip Gaji</h3>
                                    <div class="payslip-card-subtitle">Pilih cetak untuk melihat rincian komponen pendapatan dan potongan.</div>
                                </div>
                                <button type="button" class="btn btn-primary" id="refreshPayslipButton">
                                    <i class="fas fa-sync-alt"></i> Refresh
                                </button>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive" id="employeePayslipTableWrapper">
                                    <table class="table table-hover payslip-table mb-0">
                                        <thead>
                                            <tr>
                                                <th class="text-center">No.</th>
                                                <th>Periode</th>
                                                <th>Tanggal Pembayaran</th>
                                                <th class="text-right">Gaji Pokok</th>
                                                <th class="text-right">Total Didapatkan</th>
                                                <th class="text-center">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody id="employeePayslipTableBody">
                                            <tr class="table-state">
                                                <td colspan="7">
                                                    <div class="table-state-content">
                                                        <span class="state-icon"><i class="fas fa-spinner fa-spin"></i></span>
                                                        <div class="state-title">Memuat slip gaji...</div>
                                                    </div>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>

                                <div id="employeePayslipEmptyState" class="empty-state d-none">
                                    <span class="state-icon"><i class="fas fa-file-invoice-dollar"></i></span>
                                    <div class="state-title">Belum ada slip gaji</div>
                                    <div class="text-muted">Slip gaji akan muncul setelah HRD generate pembayaran.</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script type="application/json" id="employee-payslip-config">
        @json([
            'detailUrl' => route('payslip-details'),
            'printCssUrl' => asset('css/payroll/direktur/payslip-print.css'),
        ])
    </script>
    <script src="{{ asset('js/payroll/karyawan/payslip.js') }}?v={{ filemtime(public_path('js/payroll/karyawan/payslip.js')) }}"></script>
@endpush
