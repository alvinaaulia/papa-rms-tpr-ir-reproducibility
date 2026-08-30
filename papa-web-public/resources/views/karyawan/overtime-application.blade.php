@extends('layouts.app')

@section('title', 'Formulir Pengajuan Lembur')

@push('customStyle')
    <link rel="stylesheet" href="{{ asset('css/custom.css') }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Pengajuan Lembur</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-employee') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Pengajuan Lembur</div>
                </div>
            </div>

            <div class="section-body">
                <div class="sub-head-overtime">
                    <div class="title-overtime">
                        <div class="title-lead">
                            Formulir Pengajuan Lembur
                        </div>
                        <div class="sub-lead" style="font-size: 1rem; padding-left: 20px;">
                            Daftar pengajuan lemburmu di sini!
                        </div>
                    </div>
                </div>

                <div id="overtimeApplicationAlert" class="mb-3"></div>

                <div class="row">
                    <div class="col-12">
                        <form id="overtimeApplicationForm" data-history-url="{{ route('overtime-histories') }}"
                            data-submit-url="/api/overtime-employee">
                            <div class="card">
                                <div class="card-header-overtime">
                                    <h4>Waktu Lembur</h4>
                                </div>
                                <div class="card-body">
                                    <div class="row align-items-center">
                                        <div class="overtime-custom" style="padding: 0">
                                            <div class="overtime-time">
                                                <label for="tgl" style="font-weight: bold">Tanggal Lembur*</label>
                                                <div class="form-group">
                                                    <input type="date" class="form-control" id="tgl-mulai" name="tanggal_mulai"
                                                        required>
                                                </div>
                                            </div>
                                            <div class="input-time-overtime">
                                                <div class="overtime-time">
                                                    <label for="jamMulai" style="font-weight: bold">Jam Lembur Mulai*</label>
                                                    <div class="form-group">
                                                        <input type="time" class="form-control" id="jamMulai" name="jam_mulai"
                                                            required>
                                                    </div>
                                                </div>
                                                <div class="overtime-time">
                                                    <label for="jamAkhir" style="font-weight: bold">Jam Lembur Berakhir*</label>
                                                    <div class="form-group">
                                                        <input type="time" class="form-control" id="jamAkhir" name="jam_akhir"
                                                            required>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card">
                                <div class="card-header-overtime">
                                    <h4>Deskripsi Lembur</h4>
                                </div>
                                <div class="card-body">
                                    <div class="overtime-group">
                                        <label style="font-weight: bold">Uraian kegiatan lembur*</label>
                                        <textarea class="form-control" name="alasan" style="height: 120px;" required></textarea>
                                    </div>
                                </div>
                            </div>
                            <div class="card">
                                <div class="card-header-overtime">
                                    <h4>Bukti Lembur</h4>
                                </div>
                                <div class="card-body">
                                    <div class="overtime-group">
                                        <label for="inputEvidence" style="font-weight: bold">File Bukti*</label>
                                        <div class="overtime-proof-uploader mt-2">
                                            <input type="file" id="inputEvidence" name="proof" accept=".pdf,.jpg,.jpeg,.png"
                                                hidden>
                                            <div class="overtime-proof-dropzone" id="overtimeProofDropzone" tabindex="0"
                                                role="button" aria-label="Upload bukti lembur">
                                                <div class="overtime-proof-empty" id="overtimeProofEmptyState">
                                                    <div class="overtime-proof-empty-icon">
                                                        <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor"
                                                            viewBox="0 0 16 16">
                                                            <path
                                                                d="M4 0h5.293A1 1 0 0 1 10 .293L13.707 4a1 1 0 0 1 .293.707V14a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V2a2 2 0 0 1 2-2m5.5 1.5v2a1 1 0 0 0 1 1h2z" />
                                                        </svg>
                                                    </div>
                                                    <div>
                                                        <h5>Upload bukti lembur</h5>
                                                        <p>Format PDF/JPG/JPEG/PNG, maksimal 2MB.</p>
                                                    </div>
                                                    <label for="inputEvidence"
                                                        class="btn btn-outline-danger btn-sm mb-0">Pilih File</label>
                                                </div>
                                                <div class="overtime-proof-preview d-none" id="overtimeProofPreviewState">
                                                    <div class="overtime-proof-media">
                                                        <span class="overtime-proof-file-badge"
                                                            id="overtimeProofTypeBadge">FILE</span>
                                                        <img id="overtimeProofPreviewImage"
                                                            class="overtime-proof-preview-image d-none"
                                                            alt="Preview bukti lembur">
                                                        <iframe id="overtimeProofPreviewPdf"
                                                            class="overtime-proof-preview-frame d-none"
                                                            title="Preview bukti lembur PDF"></iframe>
                                                    </div>
                                                    <div class="overtime-proof-preview-info">
                                                        <div>
                                                            <div class="overtime-proof-name" id="overtimeProofFileName">-</div>
                                                            <div class="overtime-proof-meta" id="overtimeProofFileMeta">-</div>
                                                        </div>
                                                        <div class="overtime-proof-actions">
                                                            <button type="button" class="btn btn-outline-danger btn-sm"
                                                                id="changeEvidenceBtn">Ganti File</button>
                                                            <button type="button" class="btn btn-light btn-sm"
                                                                id="removeEvidenceBtn">Hapus</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="overtime-proof-hint">
                                                <p class="text-muted">Bukti akan ditampilkan di halaman detail lembur.</p>
                                                <p class="text-muted" id="overtimeProofValidationHint">Belum ada file dipilih.</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="overtime-button">
                                <a href="{{ route('overtime-histories') }}" class="btn btn-light">Batal</a>
                                <button type="submit" class="btn btn-danger" id="submitOvertimeButton">Ajukan Lembur</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('customScript')
    <script src="{{ asset('assets/js/page/forms-advanced-forms.js') }}"></script>
    <script src="{{ asset('js/overtime/employee/form.js') }}?v={{ filemtime(public_path('js/overtime/employee/form.js')) }}"></script>
@endpush
