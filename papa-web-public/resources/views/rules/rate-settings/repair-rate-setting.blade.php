@extends('layouts.app-hrd')

@section('title', 'Perbaikan Master Tarif Payroll')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/tax/repair-tax.css') }}?v={{ filemtime(public_path('css/payroll/rules/tax/repair-tax.css')) }}">
    <style>
        .main-navbar #topbar-dynamic-title {
            display: none !important;
        }

        #repairRateSettingForm .form-control {
            border-radius: 8px;
        }

        #repairRateSettingForm .form-control[readonly] {
            background-color: #f1f5f9;
            color: #64748b;
            cursor: not-allowed;
            opacity: 1;
        }

        #repairRateSettingForm #rate_key + .select2-container {
            width: 100% !important;
        }

        #repairRateSettingForm #rate_key + .select2-container.select2-container--default .select2-selection--single {
            min-height: 42px;
            border: 1px solid #dbe3ee;
            border-radius: 8px;
            background: #fff;
        }

        #repairRateSettingForm #rate_key + .select2-container.select2-container--default .select2-selection--single .select2-selection__rendered {
            padding-right: 34px;
            padding-left: 12px;
            color: #0f172a;
            font-size: 14px;
            line-height: 40px;
        }

        #repairRateSettingForm #rate_key + .select2-container.select2-container--default .select2-selection--single .select2-selection__arrow {
            right: 8px;
            height: 40px;
        }

        #repairRateSettingForm #rate_key + .select2-container.select2-container--default.select2-container--focus .select2-selection--single,
        #repairRateSettingForm #rate_key + .select2-container.select2-container--default.select2-container--open .select2-selection--single {
            border-color: #93c5fd;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, .12);
        }

        #repairRateSettingForm #rate_key.select2-hidden-accessible.is-invalid + .select2-container .select2-selection--single,
        #repairRateSettingForm #rate_key + .select2-container .select2-selection--single.is-invalid {
            border-color: #dc3545;
        }
    </style>
@endpush

@php
    $rateTypeOptions = $rateTypeOptions ?? \App\Models\Rules\PayrollRateSetting::rateTypeOptions();
    $isEditMode = (bool) ($isEditMode ?? false);
    $currentUnit = \App\Models\Rules\PayrollRateSetting::normalizeUnit((string) ($rateSetting->unit ?? ''));
    $currentRateType = \App\Models\Rules\PayrollRateSetting::normalizeRateType((string) ($rateSetting->rate_type ?? ''));
    if ($currentUnit === '') {
        $currentUnit = \App\Models\Rules\PayrollRateSetting::normalizeUnit((string) ($rateOptions[$rateSetting->rate_key]['unit'] ?? ''));
    }
    if ($currentRateType === '') {
        $currentRateType = \App\Models\Rules\PayrollRateSetting::normalizeRateType((string) ($rateOptions[$rateSetting->rate_key]['rate_type'] ?? ''));
    }
    if ($currentRateType === '') {
        $currentRateType = \App\Models\Rules\PayrollRateSetting::expectedRateTypeForRateKey((string) $rateSetting->rate_key)
            ?? \App\Models\Rules\PayrollRateSetting::RATE_TYPE_EARNING;
    }

    $displayRateValue = $rateSetting->rate_value === null
        ? ''
        : (string) $rateSetting->rate_value;
    if (str_contains($displayRateValue, '.')) {
        $displayRateValue = rtrim(rtrim($displayRateValue, '0'), '.');
    }

    $rateOptionLabels = [];
    $rateOptionUnits = [];
    $rateOptionTypes = [];
    foreach ($rateOptions as $key => $option) {
        $rateOptionLabels[$key] = (string) ($option['label'] ?? $key);
        $rateOptionUnits[$key] = \App\Models\Rules\PayrollRateSetting::normalizeUnit((string) ($option['unit'] ?? ''));
        $rateOptionTypes[$key] = \App\Models\Rules\PayrollRateSetting::normalizeRateType((string) ($option['rate_type'] ?? ''));
    }

    $repairRateSettingConfig = [
        'updateUrl' => route('hrd.rate-settings.update', $rateSetting),
        'detailUrl' => route('hrd.rate-settings.detail', $rateSetting),
        'successMessage' => $isEditMode
            ? 'Perubahan master tarif berhasil disimpan.'
            : 'Perbaikan master tarif berhasil disimpan.',
        'genericSaveErrorMessage' => $isEditMode
            ? 'Terjadi kesalahan saat menyimpan perubahan tarif.'
            : 'Terjadi kesalahan saat menyimpan perbaikan tarif.',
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

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap:12px;">
                <div>
                    <h1>{{ $isEditMode ? 'Edit Master Tarif Payroll' : 'Perbaikan Master Tarif Payroll' }}</h1>
                    <div class="page-subtitle" style="margin-top: 1px;">
                        {{ $isEditMode ? 'Ubah data tarif payroll sebelum diajukan kembali.' : 'Revisi tarif ' . $rateSetting->rate_key . ' sesuai catatan direktur' }}
                    </div>
                </div>

                <a href="{{ route('hrd.rate-settings.detail', $rateSetting) }}" class="btn btn-light">
                    <i class="fas fa-arrow-left"></i> Kembali ke Detail
                </a>
            </div>

            <div class="section-body">
                <div class="row">
                    <div class="col-12">
                        <div class="repair-page-card">
                            <div class="repair-head">
                                <div>
                                    <div class="repair-title">{{ $rateSetting->rate_name }}</div>
                                    <p class="repair-sub">
                                        {{ $isEditMode
                                            ? 'Edit tarif payroll, simpan perubahan, lalu ajukan ke direktur dari halaman detail bila diperlukan.'
                                            : 'Perbaiki tarif yang ditolak direktur, simpan perubahan, lalu ajukan ulang dari halaman detail.' }}
                                    </p>
                                </div>
                            </div>

                            <div class="repair-intro">
                                <div class="repair-intro-title">Checklist Singkat</div>
                                <p class="repair-intro-text">
                                    {{ $isEditMode
                                        ? 'Periksa nilai tarif, satuan, periode berlaku, dan catatan kebijakan sebelum menyimpan perubahan.'
                                        : 'Periksa nilai tarif, satuan, periode berlaku, dan catatan kebijakan. Setelah disimpan, status tetap rejected sampai diajukan ulang.' }}
                                </p>
                            </div>

                            <form id="repairRateSettingForm" class="repair-form">
                                <div class="field-panel">
                                    <div class="field-panel-title">Identitas Tarif</div>
                                    <div class="form-row">
                                        <div class="form-group col-md-4">
                                            <label for="rate_name">Nama Tarif</label>
                                            <input type="text" name="rate_name" id="rate_name" class="form-control"
                                                placeholder="Contoh: Tarif Lembur Normal"
                                                value="{{ $rateSetting->rate_name }}" required>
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
                                                        @selected($rateSetting->rate_key === $key)>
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
                                                value="{{ $rateTypeOptions[$currentRateType] ?? '' }}"
                                                placeholder="Pilih kode kunci tarif" readonly>
                                            <input type="hidden" name="rate_type" id="rate_type" value="{{ $currentRateType }}">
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
                                                value="{{ $displayRateValue }}" data-raw-value="{{ $displayRateValue }}"
                                                inputmode="decimal" autocomplete="off" required>
                                            <input type="hidden" name="rate_value" id="rate_value" value="{{ $displayRateValue }}">
                                            <div class="invalid-feedback" id="error_rate_value"></div>
                                        </div>
                                        <div class="form-group col-md-6">
                                            <label for="unit_display">Satuan</label>
                                            <input type="text" id="unit_display" class="form-control"
                                                value="{{ $unitOptions[$currentUnit] ?? '' }}"
                                                placeholder="Pilih kode kunci tarif" readonly>
                                            <input type="hidden" name="unit" id="unit" value="{{ $currentUnit }}">
                                            <div class="invalid-feedback" id="error_unit"></div>
                                        </div>
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group col-md-6">
                                            <label for="effective_date">Tanggal Berlaku</label>
                                            <input type="date" name="effective_date" id="effective_date"
                                                class="form-control" value="{{ $rateSetting->effective_date?->format('Y-m-d') }}">
                                            <div class="invalid-feedback" id="error_effective_date"></div>
                                        </div>
                                        <div class="form-group col-md-6 mb-md-0">
                                            <label for="end_date">Tanggal Berakhir</label>
                                            <input type="date" name="end_date" id="end_date"
                                                class="form-control" value="{{ $rateSetting->end_date?->format('Y-m-d') }}">
                                            <div class="invalid-feedback" id="error_end_date"></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="field-panel">
                                    <div class="field-panel-title">Keterangan</div>
                                    <div class="form-group">
                                        <label for="description">Deskripsi</label>
                                        <textarea name="description" id="description" class="form-control" rows="4"
                                            placeholder="Jelaskan kebijakan atau kondisi penggunaan tarif payroll">{{ $rateSetting->description }}</textarea>
                                        <div class="invalid-feedback" id="error_description"></div>
                                    </div>
                                </div>

                                <div class="form-footer">
                                    <div class="form-footer-note">
                                        {{ $isEditMode
                                            ? 'Simpan perubahan tarif, lalu kembali ke halaman detail untuk melanjutkan proses approval jika dibutuhkan.'
                                            : 'Simpan perbaikan terlebih dahulu, lalu kembali ke halaman detail dan pilih <b>Ajukan Ulang</b> untuk dikirim lagi ke direktur.' }}
                                    </div>
                                    <button type="submit" class="btn btn-primary" id="btnRepairRateSubmit">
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
    <script type="application/json" id="payroll-repair-rate-setting-config">
        @json($repairRateSettingConfig)
    </script>
    <script src="{{ asset('js/payroll/rules/rate-settings/repair-rate-setting.js') }}?v={{ filemtime(public_path('js/payroll/rules/rate-settings/repair-rate-setting.js')) }}"></script>
@endpush
