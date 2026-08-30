@extends('layouts.app-hrd')

@section('title', 'Tambah Tarif Payroll')

@php
    $prefill = is_array($prefill ?? null) ? $prefill : [];
    $rateTypeOptions = $rateTypeOptions ?? \App\Models\Rules\PayrollRateSetting::rateTypeOptions();
    $rateOptionLabels = [];
    $rateOptionUnits = [];
    $rateOptionTypes = [];

    $prefillSourceRateSettingId = (int) ($prefill['source_rate_setting_id'] ?? 0);
    $prefillSourceVersion = (int) ($prefill['source_version'] ?? 0);
    $prefillRateKey = \App\Models\Rules\PayrollRateSetting::normalizeRateKey((string) ($prefill['rate_key'] ?? ''));
    $prefillRateName = trim((string) ($prefill['rate_name'] ?? ''));
    $prefillRateValue = $prefill['rate_value'] ?? null;
    if ($prefillRateValue === null) {
        $prefillRateValue = '';
    } else {
        $prefillRateValue = trim((string) $prefillRateValue);
        if (str_contains($prefillRateValue, '.')) {
            $prefillRateValue = rtrim(rtrim($prefillRateValue, '0'), '.');
        }
    }
    $prefillRateType = \App\Models\Rules\PayrollRateSetting::normalizeRateType((string) ($prefill['rate_type'] ?? ''));
    $prefillUnit = \App\Models\Rules\PayrollRateSetting::normalizeUnit((string) ($prefill['unit'] ?? ''));
    $prefillEffectiveDate = trim((string) ($prefill['effective_date'] ?? ''));
    $prefillEndDate = trim((string) ($prefill['end_date'] ?? ''));
    $prefillDescription = trim((string) ($prefill['description'] ?? ''));

    foreach ($rateOptions as $key => $option) {
        $rateOptionLabels[$key] = (string) ($option['label'] ?? $key);
        $rateOptionUnits[$key] = \App\Models\Rules\PayrollRateSetting::normalizeUnit((string) ($option['unit'] ?? ''));
        $rateOptionTypes[$key] = \App\Models\Rules\PayrollRateSetting::normalizeRateType((string) ($option['rate_type'] ?? ''));
    }

    $addRateSettingConfig = [
        'storeUrl' => route('hrd.rate-settings.store'),
        'indexUrl' => route('hrd.rate-settings'),
        'supportedUnits' => array_values(array_keys($unitOptions)),
        'supportedRateTypes' => array_values(array_keys($rateTypeOptions)),
        'supportedRateKeys' => array_values(array_keys($rateOptions)),
        'rateOptionLabels' => $rateOptionLabels,
        'rateOptionUnits' => $rateOptionUnits,
        'rateOptionTypes' => $rateOptionTypes,
        'unitLabels' => $unitOptions,
        'rateTypeLabels' => $rateTypeOptions,
    ];
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/tax/repair-tax.css') }}?v={{ filemtime(public_path('css/payroll/rules/tax/repair-tax.css')) }}">
    <style>
        .main-navbar #topbar-dynamic-title {
            display: none !important;
        }

        #rateSettingForm .form-control {
            border-radius: 8px;
        }

        #rateSettingForm .form-control:disabled,
        #rateSettingForm .form-control[readonly] {
            background-color: #f1f5f9;
            color: #64748b;
            cursor: not-allowed;
            opacity: 1;
        }

        #rateSettingForm #rate_key + .select2-container {
            width: 100% !important;
        }

        #rateSettingForm #rate_key + .select2-container.select2-container--default .select2-selection--single {
            min-height: 42px;
            border: 1px solid #dbe3ee;
            border-radius: 8px;
            background: #fff;
        }

        #rateSettingForm #rate_key + .select2-container.select2-container--default .select2-selection--single .select2-selection__rendered {
            padding-right: 34px;
            padding-left: 12px;
            color: #0f172a;
            font-size: 14px;
            line-height: 40px;
        }

        #rateSettingForm #rate_key + .select2-container.select2-container--default .select2-selection--single .select2-selection__placeholder {
            color: #94a3b8;
        }

        #rateSettingForm #rate_key + .select2-container.select2-container--default .select2-selection--single .select2-selection__arrow {
            right: 8px;
            height: 40px;
        }

        #rateSettingForm #rate_key + .select2-container.select2-container--default.select2-container--focus .select2-selection--single,
        #rateSettingForm #rate_key + .select2-container.select2-container--default.select2-container--open .select2-selection--single {
            border-color: #93c5fd;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, .12);
        }

        #rateSettingForm #rate_key + .select2-container .select2-selection--single.is-invalid {
            border-color: #dc3545;
        }

        #rateSettingForm #rate_key.select2-hidden-accessible.is-invalid + .select2-container .select2-selection--single {
            border-color: #dc3545;
        }
    </style>
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap:12px;">
                <div>
                    <h1>Tambah Master Tarif Payroll</h1>
                    <div class="page-subtitle" style="margin-top: 1px;">
                        @if ($prefillSourceRateSettingId > 0)
                            Buat versi baru tarif payroll dari data sebelumnya.
                        @else
                            Tambahkan nilai dan kebijakan tarif yang dipakai dalam proses payroll.
                        @endif
                    </div>
                </div>

                <a href="{{ route('hrd.rate-settings') }}" class="btn btn-light">
                    <i class="fas fa-arrow-left"></i> Kembali
                </a>
            </div>

            <div class="section-body">
                <div class="row">
                    <div class="col-12">
                        <div class="repair-page-card">
                            <div class="repair-head">
                                <div>
                                    <div class="repair-title">
                                        {{ $prefillSourceRateSettingId > 0 ? 'Versi Master Tarif Baru' : 'Master Tarif Baru' }}
                                    </div>
                                    <p class="repair-sub">
                                        @if ($prefillSourceRateSettingId > 0)
                                            Sesuaikan data tarif versi sebelumnya sebelum disimpan dan diajukan ke direktur.
                                        @else
                                            Lengkapi identitas, nilai, periode, dan keterangan tarif sebelum diajukan ke direktur.
                                        @endif
                                    </p>
                                </div>
                            </div>

                            <div class="repair-intro">
                                <div class="repair-intro-title">
                                    {{ $prefillSourceRateSettingId > 0 ? 'Mode Versi Baru' : 'Checklist Singkat' }}
                                </div>
                                <p class="repair-intro-text">
                                    @if ($prefillSourceRateSettingId > 0)
                                        Data berasal dari tarif
                                        @if ($prefillSourceVersion > 0)
                                            versi {{ $prefillSourceVersion }}.
                                        @else
                                            sebelumnya.
                                        @endif
                                        Periksa kembali nilai, satuan, dan periode sebelum diajukan.
                                    @else
                                        Pastikan kunci tarif sesuai, nilai dan satuan sudah benar, serta periode berlaku mengikuti kebijakan perusahaan.
                                    @endif
                                </p>
                            </div>

                            <form id="rateSettingForm" class="repair-form">
                                @if ($prefillSourceRateSettingId > 0)
                                    <input type="hidden" name="source_rate_setting_id"
                                        id="source_rate_setting_id" value="{{ $prefillSourceRateSettingId }}">
                                @endif

                                <div class="field-panel">
                                    <div class="field-panel-title">Identitas Tarif</div>
                                    <div class="form-row">
                                        <div class="form-group col-md-4">
                                            <label for="rate_name">Nama Tarif</label>
                                            <input type="text" name="rate_name" id="rate_name" class="form-control"
                                                placeholder="Contoh: Tarif Lembur Normal"
                                                value="{{ $prefillRateName }}" required>
                                            <small class="form-text text-muted">Gunakan nama yang mudah dikenali pada daftar master tarif.</small>
                                            <div class="invalid-feedback" id="error_rate_name"></div>
                                        </div>
                                        <div class="form-group col-md-4">
                                            <label for="rate_key">Kode Kunci Tarif</label>
                                            <select name="rate_key" id="rate_key"
                                                class="form-control select2 js-rate-key-select" required>
                                                <option value="">Pilih kunci tarif</option>
                                                @foreach ($rateOptions as $key => $option)
                                                    <option value="{{ $key }}"
                                                        data-unit="{{ \App\Models\Rules\PayrollRateSetting::normalizeUnit((string) ($option['unit'] ?? '')) }}"
                                                        data-rate-type="{{ \App\Models\Rules\PayrollRateSetting::normalizeRateType((string) ($option['rate_type'] ?? '')) }}"
                                                        @selected($prefillRateKey === $key)>
                                                        {{ $option['label'] }} ({{ $key }})
                                                    </option>
                                                @endforeach
                                            </select>
                                            <small class="form-text text-muted">
                                                Pilih dari katalog kunci tarif.
                                                <a href="{{ route('hrd.rate-key-catalog') }}">Kelola katalog</a>
                                            </small>
                                            <div class="invalid-feedback" id="error_rate_key"></div>
                                        </div>
                                        <div class="form-group col-md-4 mb-md-0">
                                            <label for="rate_type_display">Status Tarif</label>
                                            <input type="text" id="rate_type_display" class="form-control"
                                                value="{{ $rateTypeOptions[$prefillRateType] ?? '' }}"
                                                placeholder="Pilih kode kunci tarif" readonly>
                                            <input type="hidden" name="rate_type" id="rate_type" value="{{ $prefillRateType }}">
                                            <small class="form-text text-muted">Status akan mengikuti rekomendasi kunci tarif yang dipilih.</small>
                                            <div class="invalid-feedback" id="error_rate_type"></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="field-panel">
                                    <div class="field-panel-title">Nilai dan Periode Berlaku</div>
                                    <div class="form-row">
                                        <div class="form-group col-md-6">
                                            <label for="rate_value_display">Nilai Tarif</label>
                                            <input type="text" id="rate_value_display"
                                                class="form-control" placeholder="Contoh: 25.000"
                                                value="{{ $prefillRateValue }}" data-raw-value="{{ $prefillRateValue }}"
                                                inputmode="decimal" autocomplete="off" required>
                                            <input type="hidden" name="rate_value" id="rate_value" value="{{ $prefillRateValue }}">
                                            <div class="invalid-feedback" id="error_rate_value"></div>
                                        </div>
                                        <div class="form-group col-md-6">
                                            <label for="unit_display">Satuan</label>
                                            <input type="text" id="unit_display" class="form-control"
                                                value="{{ $unitOptions[$prefillUnit] ?? '' }}"
                                                placeholder="Pilih kode kunci tarif" readonly>
                                            <input type="hidden" name="unit" id="unit" value="{{ $prefillUnit }}">
                                            <div class="invalid-feedback" id="error_unit"></div>
                                        </div>
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group col-md-6">
                                            <label for="effective_date">Tanggal Berlaku</label>
                                            <input type="date" name="effective_date" id="effective_date"
                                                class="form-control" value="{{ $prefillEffectiveDate }}">
                                            <div class="invalid-feedback" id="error_effective_date"></div>
                                        </div>
                                        <div class="form-group col-md-6 mb-md-0">
                                            <label for="end_date">Tanggal Berakhir</label>
                                            <input type="date" name="end_date" id="end_date"
                                                class="form-control" value="{{ $prefillEndDate }}">
                                            <div class="invalid-feedback" id="error_end_date"></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="field-panel">
                                    <div class="field-panel-title">Keterangan</div>
                                    <div class="form-group">
                                        <label for="description">Deskripsi</label>
                                        <textarea name="description" id="description" class="form-control" rows="4"
                                            placeholder="Jelaskan kebijakan atau kondisi penggunaan tarif payroll">{{ $prefillDescription }}</textarea>
                                        <div class="invalid-feedback" id="error_description"></div>
                                    </div>
                                </div>

                                <div class="form-footer">
                                    <div class="form-footer-note">
                                        Tarif akan disimpan sebagai <b>Draft</b>. Ajukan ke direktur melalui halaman detail
                                        setelah seluruh data dipastikan benar.
                                    </div>
                                    <button type="submit" class="btn btn-primary" id="btnSubmitRateSetting">
                                        <i class="fas fa-save"></i> Simpan Draft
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
    <script type="application/json" id="payroll-add-rate-setting-config">
        @json($addRateSettingConfig)
    </script>
    <script src="{{ asset('js/payroll/rules/rate-settings/add-rate-setting.js') }}?v={{ filemtime(public_path('js/payroll/rules/rate-settings/add-rate-setting.js')) }}"></script>
@endpush
