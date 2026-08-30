@extends('layouts.app-director')

@section('title', 'Slip Gaji Direktur')

@push('customStyle')
    <link rel="stylesheet" href="{{ asset('css/payroll/direktur/payslip.css') }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="mb-0">Slip Gaji Direktur</h1>
                    <div class="page-subtitle" style="margin-top: 1px;">
                        Direktur hanya dapat melihat riwayat slip gaji yang sudah tergenerate.
                    </div>
                </div>
            </div>

            <div class="summary-grid">
                <div class="summary-card">
                    <div class="summary-label">Menunggu Pembayaran</div>
                    <div class="summary-value" id="pendingCount">0</div>
                    <div class="summary-note">Karyawan aktif yang belum menerima gaji di periode ini</div>
                </div>
                <div class="summary-card">
                    <div class="summary-label">Slip Tergenerate</div>
                    <div class="summary-value" id="paidCount">0</div>
                    <div class="summary-note">Slip gaji yang sudah dibuat dari upload bukti transfer</div>
                </div>
                <div class="summary-card">
                    <div class="summary-label">Periode Pembayaran</div>
                    <div class="summary-value" id="selectedPeriodLabel">-</div>
                    <div class="summary-note">Gunakan filter tanggal untuk mengatur batch pembayaran</div>
                </div>
            </div>

            <div class="content-card">
                <div class="content-card-header">
                    <div>
                        <h3 class="content-card-title">Riwayat Slip Gaji</h3>
                        <div class="content-card-subtitle">Slip yang sudah tergenerate setelah pembayaran divalidasi.</div>
                    </div>

                    <div class="d-flex align-items-center" style="gap:10px;">
                        <input type="date" id="paymentDateFilter" class="form-control" style="width: 190px;">
                        <input type="hidden" id="periodFilter" value="">
                        <button class="btn btn-light" id="refreshButton">
                            <i class="fas fa-sync-alt"></i> Refresh Riwayat
                        </button>
                    </div>
                </div>

                <div class="content-card-body">
                    <div id="errorMessage" class="alert alert-danger d-none"></div>

                    <div class="table-responsive" id="salaryTableWrapper">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Karyawan</th>
                                    <th>Tanggal Pembayaran</th>
                                    <th>Jumlah Dibayarkan</th>
                                    <th>Bukti Transfer</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="salaryTableBody"></tbody>
                        </table>
                    </div>

                    <div id="emptyState" class="empty-state-box d-none">
                        <div><i class="fas fa-file-invoice-dollar"></i></div>
                        <div class="font-weight-600 mb-1">Belum ada slip gaji</div>
                        <div>Slip akan muncul otomatis setelah bukti transfer diunggah.</div>
                    </div>
                    <div class="d-none">
                        <span id="totalSlipCount">0</span>
                        <span id="totalPayrollAmount">0</span>
                        <span id="averagePayrollAmount">0</span>
                        <span id="selectedPeriodText">-</span>
                        <span id="proofCount">0</span>
                        <span id="uniqueEmployeeCount">0</span>
                        <span id="latestPaymentText">-</span>
                        <span id="reportPeriodText">-</span>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <div class="modal fade" id="proofModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="proofModalLabel">Bukti Transfer</h5>
                </div>
                <div class="modal-body text-center">
                    <img id="proofImage" src="" alt="Bukti Transfer" class="img-fluid rounded shadow-sm d-none"
                        style="max-height: 70vh; object-fit: contain;">
                    <iframe id="proofPdf" class="w-100 d-none" style="min-height: 70vh; border:0;"></iframe>
                </div>
                <div class="modal-footer">
                    <a id="proofDownloadLink" href="#" class="btn btn-primary" download>
                        <i class="fas fa-download"></i> Download
                    </a>
                    <button type="button" class="btn btn-secondary" onclick="closeProofModal()">Tutup</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('customScript')
    <script type="application/json" id="payroll-director-payslip-config">
        @json([
            'storageBaseUrl' => Storage::url(''),
            'printCssUrl' => asset('css/payroll/direktur/payslip-print.css'),
        ])
    </script>
    <script src="{{ asset('js/payroll/direktur/payslip.js') }}"></script>
@endpush
