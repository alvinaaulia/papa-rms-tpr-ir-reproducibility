@extends('layouts.app-hrd')

@section('title', 'Tambah Pajak')

@php
    use App\Models\Rules\CompanyTax;

    $taxApplicability = $taxApplicability ?? [
        'employment_scope' => CompanyTax::employmentScopeOptions(),
        'npwp_scope' => CompanyTax::npwpScopeOptions(),
        'ptkp_scope' => CompanyTax::ptkpScopeOptions(),
    ];
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/tax/repair-tax.css') }}?v={{ filemtime(public_path('css/payroll/rules/tax/repair-tax.css')) }}">
    <style>
        .main-navbar #topbar-dynamic-title {
            display: none !important;
        }
    </style>
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap:12px;">
                <div>
                    <h1>Tambah Pajak</h1>
                    <div class="page-subtitle" style="margin-top: 1px;">
                        Tambahkan tarif atau kebijakan pajak yang dipakai perusahaan.
                    </div>
                </div>

                <a href="{{ route('hrd.tax') }}" class="btn btn-light">
                    <i class="fas fa-arrow-left"></i> Kembali
                </a>
            </div>

            <div class="section-body">
                <div class="row">
                    <div class="col-12">
                        <div class="repair-page-card">
                            <div class="repair-head">
                                <div>
                                    <div class="repair-title">Master Pajak Baru</div>
                                    <p class="repair-sub">Lengkapi identitas, cakupan, nilai, dan periode pajak sebelum disimpan sebagai draft.</p>
                                </div>
                            </div>

                            <div class="repair-intro">
                                <div class="repair-intro-title">Checklist Singkat</div>
                                <p class="repair-intro-text">Pastikan kode pajak unik, nominal income sudah benar, dan periode berlaku sesuai kebijakan perusahaan.</p>
                            </div>

                            <form id="taxForm" class="repair-form">
                                @csrf
                                <div class="field-panel">
                                    <div class="field-panel-title">Identitas</div>
                                    <div class="form-row">
                                        <div class="form-group col-md-4">
                                            <div class="tax-field-label-row tax-code-label-row">
                                                <label for="tax_code" class="mb-0">Kode Pajak</label>
                                                <div class="tax-code-tools">
                                                    <button type="button" class="btn btn-link p-0" id="toggle_tax_code_mode">Edit manual</button>
                                                    <button type="button" class="btn btn-link p-0" id="apply_tax_code_suggestion">Gunakan saran</button>
                                                </div>
                                            </div>
                                            <input type="text" name="tax_code" id="tax_code" class="form-control"
                                                placeholder="PPH21-EMP" maxlength="50" autocomplete="off" required>
                                            <small class="form-text text-muted tax-code-suggestion" id="tax_code_suggestion">
                                                Kode akan dibuat otomatis dari nama pajak.
                                            </small>
                                            <div id="tax_code_validation_warning" class="tax-code-warning">
                                                Kode pajak sudah terdaftar. Gunakan kode lain.
                                            </div>
                                            <div class="invalid-feedback" id="error_tax_code"></div>
                                        </div>
                                        <div class="form-group col-md-4">
                                            <div class="tax-field-label-row">
                                                <label for="tax_name" class="mb-0">Nama Pajak</label>
                                            </div>
                                            <input type="text" name="tax_name" id="tax_name" class="form-control" placeholder="PPh 21 Pegawai Tetap" required>
                                            <div class="invalid-feedback" id="error_tax_name"></div>
                                        </div>
                                        <div class="form-group col-md-4 mb-md-0">
                                            <div class="tax-field-label-row">
                                                <label for="tax_type" class="mb-0">Tipe Pajak</label>
                                            </div>
                                            <select id="tax_type" name="tax_type" class="form-control select2 js-add-tax-select" required>
                                                <option value="PPH21">PPH21</option>
                                                <option value="OTHER">OTHER</option>
                                            </select>
                                            <div class="invalid-feedback" id="error_tax_type"></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="field-panel">
                                    <div class="field-panel-title">Perhitungan</div>
                                    <div class="form-row">
                                        <div class="form-group col-md-4">
                                            <label>Metode</label>
                                            <select id="calculation_method" name="calculation_method" class="form-control select2 js-add-tax-select" required>
                                                <option value="PERCENTAGE">PERCENTAGE</option>
                                                <option value="FIXED">FIXED</option>
                                                <option value="PROGRESSIVE">PROGRESSIVE</option>
                                            </select>
                                            <div class="invalid-feedback" id="error_calculation_method"></div>
                                        </div>
                                        <div class="form-group col-md-4">
                                            <label>Berlaku Untuk</label>
                                            <select id="employment_scope" name="employment_scope" class="form-control select2 js-add-tax-select" required>
                                                @foreach ($taxApplicability['employment_scope'] as $value => $label)
                                                    <option value="{{ $value }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            <div class="invalid-feedback" id="error_employment_scope"></div>
                                        </div>
                                        <div class="form-group col-md-4">
                                            <label>Status NPWP</label>
                                            <select id="npwp_scope" name="npwp_scope" class="form-control select2 js-add-tax-select" required>
                                                @foreach ($taxApplicability['npwp_scope'] as $value => $label)
                                                    <option value="{{ $value }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            <div class="invalid-feedback" id="error_npwp_scope"></div>
                                        </div>
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group col-md-4">
                                            <label>Status PTKP</label>
                                            <select id="ptkp_scope" name="ptkp_scope" class="form-control select2 js-add-tax-select" required>
                                                @foreach ($taxApplicability['ptkp_scope'] as $value => $label)
                                                    <option value="{{ $value }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            <div class="invalid-feedback" id="error_ptkp_scope"></div>
                                        </div>
                                        <div class="form-group col-md-4">
                                            <label>Income Min</label>
                                            <input type="text" inputmode="numeric" name="income_min" class="form-control js-money-input" placeholder="0" autocomplete="off">
                                            <div class="invalid-feedback" id="error_income_min"></div>
                                        </div>
                                        <div class="form-group col-md-4">
                                            <label>Income Max</label>
                                            <input type="text" inputmode="numeric" name="income_max" class="form-control js-money-input" placeholder="60.000.000" autocomplete="off">
                                            <div class="invalid-feedback" id="error_income_max"></div>
                                        </div>
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group col-md-4">
                                            <label>Tarif</label>
                                            <input type="number" step="0.0001" name="tax_rate" class="form-control" placeholder="5">
                                            <div class="invalid-feedback" id="error_tax_rate"></div>
                                        </div>
                                        <div class="form-group col-md-4">
                                            <label>Tgl Berlaku</label>
                                            <input type="date" name="effective_date" class="form-control">
                                            <div class="invalid-feedback" id="error_effective_date"></div>
                                        </div>
                                        <div class="form-group col-md-4 mb-md-0">
                                            <label>Tgl Berakhir</label>
                                            <input type="date" name="end_date" class="form-control">
                                            <div class="invalid-feedback" id="error_end_date"></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="field-panel">
                                    <div class="field-panel-title">Keterangan</div>
                                    <div class="form-group">
                                        <label>Deskripsi</label>
                                        <textarea name="description" class="form-control" rows="4" placeholder="Keterangan kebijakan atau tarif pajak"></textarea>
                                        <div class="invalid-feedback" id="error_description"></div>
                                    </div>
                                </div>

                                <div class="form-footer">
                                    <div class="form-footer-note">Saat disimpan, pajak akan dibuat sebagai <b>Draft</b> dan belum aktif sampai proses approval selesai.</div>
                                    <button type="submit" class="btn btn-primary" id="btnSubmit">
                                        <i class="fas fa-save"></i> Simpan Pajak
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script type="application/json" id="payroll-add-tax-config">
        {!! json_encode([
            'storeUrl' => route('hrd.tax.store'),
            'indexUrl' => route('hrd.tax'),
            'existingTaxCodes' => $existingTaxCodes ?? [],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
    <script src="{{ asset('js/payroll/rules/tax/money-input.js') }}?v={{ filemtime(public_path('js/payroll/rules/tax/money-input.js')) }}"></script>
    <script src="{{ asset('js/payroll/rules/tax/add-tax.js') }}?v={{ filemtime(public_path('js/payroll/rules/tax/add-tax.js')) }}"></script>
@endpush
