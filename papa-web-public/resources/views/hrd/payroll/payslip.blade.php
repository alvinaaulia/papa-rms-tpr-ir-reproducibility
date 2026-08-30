@extends('layouts.app-hrd')

@section('title', 'Slip Gaji')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/tax/index.css') }}">
    <link rel="stylesheet" href="{{ asset('css/payroll/hrd/payslip.css') }}?v={{ filemtime(public_path('css/payroll/hrd/payslip.css')) }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="mb-0">Slip Gaji & Validasi Pembayaran</h1>
                    <div class="page-subtitle" style="margin-top: 1px;">
                    Halaman ini menampilkan otomatis daftar karyawan yang menunggu pembayaran gaji
                    </div>
                </div>
            </div>

            <div class="card tax-summary-card">
                <div class="card-body pb-1">
                    <div class="tax-summary">
                        <div class="row mb-0">
                            <div class="col-md-4 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Menunggu Pembayaran</div>
                                    <div class="tax-stat-value" id="pendingCount">0</div>
                                    <div class="summary-note">Karyawan aktif yang belum menerima gaji di periode ini</div>
                                </div>
                            </div>
                            <div class="col-md-4 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Slip Tergenerate</div>
                                    <div class="tax-stat-value is-active" id="paidCount">0</div>
                                    <div class="summary-note">Slip gaji yang sudah dibuat dari upload bukti transfer</div>
                                </div>
                            </div>
                            <div class="col-md-4 col-sm-12 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Periode Pembayaran</div>
                                    <div class="tax-stat-value" id="selectedPeriodLabel">-</div>
                                    <div class="summary-note">Gunakan filter tanggal untuk mengatur batch pembayaran</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="approval-tabs" role="tablist" aria-label="Grup tabel slip gaji">
                <button type="button" class="approval-tab active" id="pendingTabButton" data-panel-target="pendingPanel"
                    role="tab" aria-selected="true">
                    Menunggu Pembayaran
                </button>
                <button type="button" class="approval-tab" id="historyTabButton" data-panel-target="historyPanel"
                    role="tab" aria-selected="false">
                    Riwayat Pembayaran
                </button>
            </div>

            <div id="pendingPanel" class="tab-panel active" role="tabpanel">
                <div class="content-card tax-card mb-4">
                    <div class="content-card-header">
                        <div>
                            <h3 class="content-card-title">Karyawan Menunggu Pembayaran</h3>
                            <div class="content-card-subtitle">Upload bukti transfer untuk membuat slip gaji secara otomatis.</div>
                        </div>

                        <div class="d-flex align-items-center" style="gap:10px;">
                            <input type="date" id="paymentDateFilter" class="form-control" style="width: 190px;">
                            <button class="btn btn-light" id="refreshPendingButton">
                                <i class="fas fa-sync-alt"></i> Refresh
                            </button>
                        </div>
                    </div>

                    <div class="content-card-body">
                        <div id="pendingError" class="alert alert-danger d-none"></div>

                        <div class="table-responsive" id="pendingTableWrapper">
                            <table class="table table-hover tax-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Karyawan</th>
                                        <th>Basic Salary</th>
                                        <th>Pajak</th>
                                        <th>Potongan Rule</th>
                                        <th>Earning Rule</th>
                                        <th>Take Home Pay</th>
                                        <th>Status</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="pendingTableBody">
                                    <tr class="table-state-row">
                                        <td colspan="8">
                                            <div class="table-state-content" aria-live="polite">
                                                <i class="fas fa-spinner fa-spin"></i>
                                                <div>
                                                    <div class="table-state-title">Memuat karyawan menunggu pembayaran...</div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div id="pendingEmptyState" class="empty-state-box d-none">
                            <div><i class="fas fa-check-circle"></i></div>
                            <div class="font-weight-600 mb-1">Tidak ada pembayaran yang menunggu</div>
                            <div>Semua karyawan aktif pada periode ini sudah memiliki slip gaji.</div>
                        </div>
                    </div>
                </div>
            </div>

            <div id="historyPanel" class="tab-panel" role="tabpanel">
                <div class="content-card tax-card">
                    <div class="content-card-header">
                        <div>
                            <h3 class="content-card-title">Riwayat Slip Gaji</h3>
                            <div class="content-card-subtitle">Slip yang sudah tergenerate setelah pembayaran divalidasi.</div>
                        </div>

                        <button class="btn btn-light" id="refreshHistoryButton">
                            <i class="fas fa-sync-alt"></i> Refresh Riwayat
                        </button>
                    </div>

                    <div class="content-card-body">
                        <div id="historyError" class="alert alert-danger d-none"></div>
                        <div id="historySuccess" class="alert alert-success d-none"></div>

                        <div class="table-responsive" id="historyTableWrapper">
                            <table class="table table-hover tax-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Karyawan</th>
                                        <th>Tanggal Pembayaran</th>
                                        <th>Jumlah Dibayarkan</th>
                                        <th>Bukti Transfer</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="historyTableBody">
                                    <tr class="table-state-row">
                                        <td colspan="5">
                                            <div class="table-state-content" aria-live="polite">
                                                <i class="fas fa-spinner fa-spin"></i>
                                                <div>
                                                    <div class="table-state-title">Memuat riwayat slip gaji...</div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div id="historyEmptyState" class="empty-state-box d-none">
                            <div><i class="fas fa-file-invoice-dollar"></i></div>
                            <div class="font-weight-600 mb-1">Belum ada slip gaji</div>
                            <div>Slip akan muncul otomatis setelah bukti transfer diunggah.</div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <div class="modal fade" id="uploadTransferModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="uploadTransferForm">
                    <div class="modal-header">
                        <h5 class="modal-title" id="uploadTransferModalLabel">Upload Bukti Transfer</h5>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="uploadMasterSalaryId" name="id_master_salary">
                        <input type="hidden" id="uploadSalaryDate" name="salary_date">

                        <div class="mb-2 text-muted small" id="uploadEmployeeCaption"></div>

                        <div class="transfer-breakdown" id="uploadTransferBreakdown">
                            <div class="transfer-breakdown-title">Detail Earning & Potongan</div>
                            <div class="transfer-breakdown-grid">
                                <div class="transfer-breakdown-item">
                                    <div class="transfer-breakdown-label">Earning Rule</div>
                                    <div class="transfer-breakdown-value text-success" id="uploadRuleEarningAmount">Rp0</div>
                                </div>
                                <div class="transfer-breakdown-item">
                                    <div class="transfer-breakdown-label">Potongan Pajak</div>
                                    <div class="transfer-breakdown-value text-danger" id="uploadTaxDeductionAmount">Rp0</div>
                                </div>
                                <div class="transfer-breakdown-item">
                                    <div class="transfer-breakdown-label">Potongan Rule</div>
                                    <div class="transfer-breakdown-value text-danger" id="uploadRuleDeductionAmount">Rp0</div>
                                </div>
                                <div class="transfer-breakdown-item">
                                    <div class="transfer-breakdown-label">Total Potongan</div>
                                    <div class="transfer-breakdown-value text-danger" id="uploadTotalDeductionAmount">Rp0</div>
                                </div>
                            </div>

                            <div class="transfer-breakdown-detail-grid">
                                <div class="transfer-breakdown-detail-section">
                                    <div class="transfer-breakdown-detail-title">Rincian Earning</div>
                                    <div class="transfer-breakdown-detail-list" id="uploadEarningDetailList">
                                        <div class="transfer-breakdown-empty">Belum ada komponen earning.</div>
                                    </div>
                                </div>
                                <div class="transfer-breakdown-detail-section">
                                    <div class="transfer-breakdown-detail-title">Rincian Potongan</div>
                                    <div class="transfer-breakdown-detail-list" id="uploadDeductionDetailList">
                                        <div class="transfer-breakdown-empty">Belum ada komponen potongan.</div>
                                    </div>
                                </div>
                            </div>

                            <div class="transfer-breakdown-net">
                                <div>
                                    <div class="transfer-breakdown-net-label">Total Didapatkan</div>
                                    <div class="transfer-breakdown-net-caption">Nominal bersih yang diterima karyawan.</div>
                                </div>
                                <div class="transfer-breakdown-net-value" id="uploadNetSalaryAmount">Rp0</div>
                            </div>
                        </div>

                        <label for="uploadTransferProof" class="font-weight-600 mb-1">Pilih file bukti transfer</label>
                        <input type="file" id="uploadTransferProof" name="transfer_proof"
                            accept=".jpg,.jpeg,.png,.pdf" class="form-control" required>
                        <div class="text-muted small mt-2">Format: JPG, PNG, atau PDF.</div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" onclick="closeUploadModal()">Batal</button>
                        <button type="submit" class="btn btn-primary" id="uploadTransferSubmitButton">
                            <i class="fas fa-upload"></i> Upload & Generate
                        </button>
                    </div>
                </form>
            </div>
        </div>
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
                    <button type="button" class="btn btn-secondary" data-dismiss="modal" onclick="closeProofModal()">Tutup</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('customScript')
    <script type="application/json" id="payroll-hrd-payslip-config">
        @json([
            'detailUrl' => route('hrd.payslip-details'),
            'storageBaseUrl' => Storage::url(''),
        ])
    </script>
    <script src="{{ asset('js/payroll/hrd/payslip.js') }}"></script>
@endpush
