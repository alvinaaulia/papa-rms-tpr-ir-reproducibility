@extends('layouts.app-hrd')

@section('title', ($isEditMode ?? false) ? 'Edit Pajak' : 'Perbaikan Pajak')

@php
    use App\Models\Rules\CompanyTax;

    $isEditMode = (bool) ($isEditMode ?? false);
    $taxApplicability = $taxApplicability ?? [
        'employment_scope' => CompanyTax::employmentScopeOptions(),
        'npwp_scope' => CompanyTax::npwpScopeOptions(),
        'ptkp_scope' => CompanyTax::ptkpScopeOptions(),
    ];
    $displayTaxRate = $tax->tax_rate !== null ? rtrim(rtrim(number_format((float) $tax->tax_rate, 4, '.', ''), '0'), '.') : '';
    $displayIncomeMin = $tax->income_min !== null ? number_format((float) $tax->income_min, 0, ',', '.') : '';
    $displayIncomeMax = $tax->income_max !== null ? number_format((float) $tax->income_max, 0, ',', '.') : '';
    $taxVersion = (int) ($tax->version ?? 1);
    $isVersionIdentityLocked = $taxVersion > 1;
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/tax/repair-tax.css') }}?v={{ filemtime(public_path('css/payroll/rules/tax/repair-tax.css')) }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap:12px;">
                <div>
                    <h1>{{ $isEditMode ? 'Edit Pajak' : 'Perbaikan Pajak' }}</h1>
                    <div class="page-subtitle" style="margin-top: 1px;">
                        {{ $isVersionIdentityLocked
                            ? 'Ubah perhitungan dan keterangan untuk versi baru ' . $tax->tax_code
                            : ($isEditMode
                            ? 'Ubah data pajak ' . $tax->tax_code . ' sebelum diajukan untuk approval'
                            : 'Revisi data pajak ' . $tax->tax_code . ' sesuai catatan direktur') }}
                    </div>
                </div>

                <a href="{{ route('hrd.tax.detail', $tax) }}" class="btn btn-light">
                    <i class="fas fa-arrow-left"></i> Kembali ke Detail
                </a>
            </div>

            <div class="section-body">
                <div class="row">
                    <div class="col-12">
                        <div class="repair-page-card">
                            <div class="repair-head">
                                <div>
                                    <div class="repair-title">{{ $tax->tax_name }}</div>
                                    <p class="repair-sub">
                                        {{ $isVersionIdentityLocked
                                            ? 'Identitas pajak dikunci untuk menjaga kesinambungan versi. Ubah bagian perhitungan, periode, dan keterangan saja.'
                                            : ($isEditMode
                                            ? 'Sesuaikan identitas, cakupan, nilai, dan periode pajak. Perubahan tetap disimpan sebagai draft.'
                                            : 'Gunakan halaman ini untuk memperbaiki data pajak yang sebelumnya ditolak. Setelah disimpan, status akan tetap rejected sampai Anda mengajukan ulang dari halaman detail.') }}
                                    </p>
                                </div>
                            </div>

                            <div class="repair-intro">
                                <div class="repair-intro-title">Checklist Singkat</div>
                                <p class="repair-intro-text">
                                    {{ $isVersionIdentityLocked
                                        ? 'Kode, nama, dan tipe pajak mengikuti versi aktif sebelumnya. Pastikan metode, tarif, range income, dan periode berlaku versi baru sudah benar.'
                                        : ($isEditMode
                                        ? 'Pastikan kode pajak unik, nominal income sudah benar, dan periode berlaku sesuai kebijakan perusahaan.'
                                        : 'Cek metode, tarif, rentang income, dan periode. Simpan perbaikan lalu kembali ke halaman detail untuk mengajukan ulang ke direktur.') }}
                                </p>
                            </div>

                            <form id="repairTaxForm" class="repair-form">
                                <div class="field-panel">
                                    <div class="field-panel-title">Identitas</div>
                                    <div class="form-row">
                                        <div class="form-group col-md-4">
                                            <label>Kode Pajak</label>
                                            <input type="text" name="tax_code" class="form-control" value="{{ $tax->tax_code }}" required
                                                @readonly($isVersionIdentityLocked)>
                                            <div class="invalid-feedback" id="error_tax_code"></div>
                                        </div>
                                        <div class="form-group col-md-4">
                                            <label>Nama Pajak</label>
                                            <input type="text" name="tax_name" class="form-control" value="{{ $tax->tax_name }}" required
                                                @readonly($isVersionIdentityLocked)>
                                            <div class="invalid-feedback" id="error_tax_name"></div>
                                        </div>
                                        <div class="form-group col-md-4 mb-md-0">
                                            <label>Tipe Pajak</label>
                                            <select name="tax_type" class="form-control select2 js-repair-tax-select" required
                                                @disabled($isVersionIdentityLocked)>
                                                <option value="PPH21" {{ $tax->tax_type === 'PPH21' ? 'selected' : '' }}>PPH21</option>
                                                <option value="OTHER" {{ $tax->tax_type === 'OTHER' ? 'selected' : '' }}>OTHER</option>
                                            </select>
                                            <div class="invalid-feedback" id="error_tax_type"></div>
                                        </div>
                                    </div>
                                    @if ($isVersionIdentityLocked)
                                        <div class="text-muted small mt-2">
                                            Identitas pajak mengikuti versi sebelumnya dan tidak dapat diubah pada versi baru.
                                        </div>
                                    @endif
                                </div>

                                <div class="field-panel">
                                    <div class="field-panel-title">Perhitungan</div>
                                    <div class="form-row">
                                        <div class="form-group col-md-4">
                                            <label>Metode</label>
                                            <select name="calculation_method" class="form-control select2 js-repair-tax-select" required>
                                                <option value="PERCENTAGE" {{ $tax->calculation_method === 'PERCENTAGE' ? 'selected' : '' }}>PERCENTAGE</option>
                                                <option value="FIXED" {{ $tax->calculation_method === 'FIXED' ? 'selected' : '' }}>FIXED</option>
                                                <option value="PROGRESSIVE" {{ $tax->calculation_method === 'PROGRESSIVE' ? 'selected' : '' }}>PROGRESSIVE</option>
                                            </select>
                                            <div class="invalid-feedback" id="error_calculation_method"></div>
                                        </div>
                                        <div class="form-group col-md-4">
                                            <label>Berlaku Untuk</label>
                                            <select name="employment_scope" class="form-control select2 js-repair-tax-select" required>
                                                @foreach ($taxApplicability['employment_scope'] as $value => $label)
                                                    <option value="{{ $value }}" {{ ($tax->employment_scope ?? CompanyTax::EMPLOYMENT_SCOPE_ALL) === $value ? 'selected' : '' }}>
                                                        {{ $label }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            <div class="invalid-feedback" id="error_employment_scope"></div>
                                        </div>
                                        <div class="form-group col-md-4">
                                            <label>Status NPWP</label>
                                            <select name="npwp_scope" class="form-control select2 js-repair-tax-select" required>
                                                @foreach ($taxApplicability['npwp_scope'] as $value => $label)
                                                    <option value="{{ $value }}" {{ ($tax->npwp_scope ?? CompanyTax::NPWP_SCOPE_ALL) === $value ? 'selected' : '' }}>
                                                        {{ $label }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            <div class="invalid-feedback" id="error_npwp_scope"></div>
                                        </div>
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group col-md-4">
                                            <label>Status PTKP</label>
                                            <select name="ptkp_scope" class="form-control select2 js-repair-tax-select" required>
                                                @foreach ($taxApplicability['ptkp_scope'] as $value => $label)
                                                    <option value="{{ $value }}" {{ ($tax->ptkp_scope ?? CompanyTax::PTKP_SCOPE_ALL) === $value ? 'selected' : '' }}>
                                                        {{ $label }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            <div class="invalid-feedback" id="error_ptkp_scope"></div>
                                        </div>
                                        <div class="form-group col-md-4">
                                            <label>Income Min</label>
                                            <input type="text" inputmode="numeric" name="income_min" class="form-control js-money-input" value="{{ $displayIncomeMin }}" placeholder="0" autocomplete="off">
                                            <div class="invalid-feedback" id="error_income_min"></div>
                                        </div>
                                        <div class="form-group col-md-4">
                                            <label>Income Max</label>
                                            <input type="text" inputmode="numeric" name="income_max" class="form-control js-money-input" value="{{ $displayIncomeMax }}" placeholder="60.000.000" autocomplete="off">
                                            <div class="invalid-feedback" id="error_income_max"></div>
                                        </div>
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group col-md-4">
                                            <label>Tarif</label>
                                            <input type="number" step="0.0001" name="tax_rate" class="form-control" value="{{ $displayTaxRate }}">
                                            <div class="invalid-feedback" id="error_tax_rate"></div>
                                        </div>
                                        <div class="form-group col-md-4">
                                            <label>Tgl Berlaku</label>
                                            <input type="date" name="effective_date" class="form-control" value="{{ $tax->effective_date?->format('Y-m-d') }}">
                                            <div class="invalid-feedback" id="error_effective_date"></div>
                                        </div>
                                        <div class="form-group col-md-4 mb-md-0">
                                            <label>Tgl Berakhir</label>
                                            <input type="date" name="end_date" class="form-control" value="{{ $tax->end_date?->format('Y-m-d') }}">
                                            <div class="invalid-feedback" id="error_end_date"></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="field-panel">
                                    <div class="field-panel-title">Keterangan</div>
                                    <div class="form-group">
                                        <label>Deskripsi</label>
                                        <textarea name="description" class="form-control" rows="4">{{ $tax->description }}</textarea>
                                        <div class="invalid-feedback" id="error_description"></div>
                                    </div>
                                </div>

                                <div class="form-footer">
                                    <div class="form-footer-note">
                                        {!! $isEditMode
                                            ? 'Perubahan disimpan sebagai <b>Draft</b>. Ajukan ke direktur dari halaman detail setelah data dipastikan benar.'
                                            : 'Saat disimpan, status tetap <b>Rejected</b>. Setelah itu kembali ke halaman detail dan tekan <b>Ajukan Ulang</b> jika revisi sudah siap.' !!}
                                    </div>
                                    <button type="submit" class="btn btn-primary" id="btnRepairSubmit">
                                        <i class="fas fa-save"></i> {{ $isEditMode ? 'Simpan Perubahan' : 'Simpan Perbaikan' }}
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
    <script type="application/json" id="payroll-repair-tax-config">
        {!! json_encode([
            'updateUrl' => route('hrd.tax.update', $tax),
            'detailUrl' => route('hrd.tax.detail', $tax),
            'isEditMode' => $isEditMode,
        ]) !!}
    </script>
    <script src="{{ asset('js/payroll/rules/tax/money-input.js') }}?v={{ filemtime(public_path('js/payroll/rules/tax/money-input.js')) }}"></script>
    <script src="{{ asset('js/payroll/rules/tax/repair-tax.js') }}?v={{ filemtime(public_path('js/payroll/rules/tax/repair-tax.js')) }}"></script>
@endpush
