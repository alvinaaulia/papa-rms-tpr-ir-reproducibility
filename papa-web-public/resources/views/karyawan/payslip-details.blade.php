@extends('layouts.app')

@section('title', 'Rincian Slip Gaji')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/tax/index.css') }}">
    <link rel="stylesheet"
        href="{{ asset('css/payroll/hrd/payslip-details.css') }}?v={{ filemtime(public_path('css/payroll/hrd/payslip-details.css')) }}">
@endpush

@section('main')
    <div class="main-content payslip-detail-page">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="mb-0">Rincian Slip Gaji</h1>
                    <div class="page-subtitle">Tinjau rincian slip gaji kamu.</div>
                </div>
                <div>
                    <a href="{{ route('payslip') }}" class="btn btn-light border">
                        <i class="fas fa-arrow-left"></i> Kembali
                    </a>
                </div>
            </div>

            <div class="section-body">
                <div id="loading-indicator" class="content-card tax-card mb-4">
                    <div class="content-card-body loading-state">
                        <div class="spinner-border text-primary" role="status">
                            <span class="sr-only">Loading...</span>
                        </div>
                        <p class="mb-0 mt-2">Memuat data slip gaji...</p>
                    </div>
                </div>

                <div id="error-message" class="alert alert-danger d-none">
                    <i class="fas fa-exclamation-circle"></i>
                    <span id="error-text"></span>
                    <button type="button" class="btn btn-sm btn-light ml-2" onclick="retryLoadData()">
                        <i class="fas fa-redo"></i> Coba Lagi
                    </button>
                </div>

                <div class="row d-none" id="detail-content">
                    <div class="col-12">
                        <div class="content-card tax-card mb-4">
                            <div class="content-card-header">
                                <div>
                                    <h3 class="content-card-title">Informasi Slip Gaji</h3>
                                    <div class="content-card-subtitle">
                                        Ringkasan karyawan, tanggal bayar, serta nominal pembayaran.
                                    </div>
                                </div>
                            </div>
                            <div class="content-card-body">
                                <div class="detail-grid">
                                    <div class="detail-field">
                                        <label for="employee-name">Nama Karyawan</label>
                                        <input type="text" class="form-control" id="employee-name" readonly>
                                    </div>
                                    <div class="detail-field">
                                        <label for="salary-date">Tanggal Penyerahan</label>
                                        <input type="text" class="form-control" id="salary-date" readonly>
                                    </div>
                                    <div class="detail-field">
                                        <label for="salary-amount">Jumlah Dibayarkan</label>
                                        <input type="text" class="form-control total-pay" id="salary-amount" readonly>
                                    </div>
                                </div>

                                <div class="salary-map-title">
                                    <i class="fas fa-chart-line"></i>
                                    Detail Perhitungan
                                </div>
                                <div class="salary-summary-map">
                                    <div class="summary-map-item">
                                        <div class="summary-map-label">Gaji Pokok</div>
                                        <div class="summary-map-value" id="gross-salary-display">-</div>
                                    </div>
                                    <div class="summary-map-item">
                                        <div class="summary-map-label">Total Potongan</div>
                                        <div class="summary-map-value text-danger" id="pph21-display">-</div>
                                    </div>
                                    <div class="summary-map-item">
                                        <div class="summary-map-label">Take Home Pay (Net)</div>
                                        <div class="summary-map-value text-success" id="net-salary-display">-</div>
                                    </div>
                                    <div class="summary-map-item">
                                        <div class="summary-map-label">Sumber Perhitungan Pajak</div>
                                        <div class="summary-map-subvalue" id="tax-source-display">-</div>
                                    </div>
                                    <div class="summary-map-item">
                                        <div class="summary-map-label">Basis Pajak (Taxable Income)</div>
                                        <div class="summary-map-subvalue" id="taxable-income-display">-</div>
                                    </div>
                                    <div class="summary-map-item">
                                        <div class="summary-map-label">Pajak Terkalkulasi</div>
                                        <div class="summary-map-subvalue" id="computed-tax-display">-</div>
                                    </div>
                                </div>

                                <div class="detail-section-divider"></div>

                                <div class="detail-section-title">
                                    <i class="fas fa-layer-group"></i>
                                    Rincian Komponen Pendapatan & Potongan
                                </div>
                                <div class="component-breakdown-grid integrated">
                                    <div class="component-breakdown-card earning">
                                        <div class="component-breakdown-head">
                                            <div class="component-breakdown-title">Pendapatan</div>
                                            <div class="component-breakdown-total" id="earning-component-total">Rp0</div>
                                        </div>
                                        <div class="component-breakdown-list" id="earning-component-list">
                                            <div class="component-breakdown-empty">Belum ada komponen pendapatan.</div>
                                        </div>
                                    </div>

                                    <div class="component-breakdown-card deduction">
                                        <div class="component-breakdown-head">
                                            <div class="component-breakdown-title">Potongan</div>
                                            <div class="component-breakdown-total" id="deduction-component-total">Rp0</div>
                                        </div>
                                        <div class="component-breakdown-list" id="deduction-component-list">
                                            <div class="component-breakdown-empty">Belum ada komponen potongan.</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="content-card tax-card mb-4">
                            <div class="content-card-header">
                                <div>
                                    <h3 class="content-card-title">Bukti Transfer</h3>
                                    <div class="content-card-subtitle">Dokumen transfer yang digunakan sebagai validasi pembayaran.</div>
                                </div>
                            </div>
                            <div class="content-card-body">
                                <div class="proof-wrapper">
                                    <div class="proof-preview" id="proof-container">
                                        <div class="proof-empty-icon" id="no-proof-icon">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"
                                                fill="currentColor" class="bi bi-file-earmark-fill" viewBox="0 0 16 16">
                                                <path
                                                    d="M4 0h5.293A1 1 0 0 1 10 .293L13.707 4a1 1 0 0 1 .293.707V14a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V2a2 2 0 0 1 2-2m5.5 1.5v2a1 1 0 0 0 1 1h2z" />
                                            </svg>
                                        </div>
                                    </div>

                                    <div id="proof-actions" class="proof-actions d-none">
                                        <a id="view-proof-btn" href="#" class="btn btn-info"
                                            onclick="openProofModal(); return false;">
                                            <i class="fas fa-eye"></i> Lihat Bukti
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="detail-footer-actions">
                            <a href="{{ route('payslip') }}" class="btn btn-light border">
                                <i class="fas fa-arrow-left"></i> Kembali
                            </a>
                            <button type="button" class="btn btn-info btn-cetak" id="cetak-button">
                                <i class="fas fa-print"></i> Cetak
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <div class="modal fade" id="proofModal" tabindex="-1" aria-labelledby="proofModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="proofModalLabel">Bukti Transfer</h5>
                </div>
                <div class="modal-body text-center">
                    <img id="modal-proof-image" src="" alt="Bukti Transfer" class="img-fluid rounded shadow-sm"
                        style="max-height: 70vh; object-fit: contain;">
                </div>
                <div class="modal-footer">
                    <a id="modal-download-link" href="#" class="btn btn-primary" download>
                        <i class="fas fa-download"></i> Download
                    </a>
                    <button type="button" class="btn btn-secondary" onclick="closeProofModal()">Tutup</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('customScript')
    <script src="{{ asset('js/payslip-details.js') }}?v={{ filemtime(public_path('js/payslip-details.js')) }}"></script>
    <script>
        function openProofModal() {
            if (!currentSalaryData || !currentSalaryData.transfer_proof) {
                return;
            }

            const modalEl = document.getElementById("proofModal");
            const modalImage = document.getElementById("modal-proof-image");
            const modalDownload = document.getElementById("modal-download-link");
            const modalTitle = document.getElementById("proofModalLabel");

            const storageUrl = `{{ Storage::url('') }}${currentSalaryData.transfer_proof}`;

            modalTitle.textContent = `Bukti Transfer - ${currentSalaryData.employee_name}`;
            modalImage.src = storageUrl;
            modalDownload.href = storageUrl;

            proofModalInstance = new bootstrap.Modal(modalEl);
            proofModalInstance.show();
        }

        function closeProofModal() {
            if (proofModalInstance) {
                proofModalInstance.hide();
            }
        }
    </script>
@endpush
