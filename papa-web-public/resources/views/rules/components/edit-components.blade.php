@extends('layouts.app-hrd')

@section('title', 'Edit Komponen Gaji')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/components/add-components.css') }}?v={{ filemtime(public_path('css/payroll/rules/components/add-components.css')) }}">
    <style>
        .main-navbar #topbar-dynamic-title {
            display: none !important;
        }
    </style>
@endpush

@section('main')
    @php
        $existingCodes = ($components ?? collect())
            ->pluck('component_code')
            ->map(function ($code) {
                return strtoupper(trim((string) $code));
            })
            ->values()
            ->all();

        $currentType = strtoupper((string) ($component->component_type ?? 'EARNING'));
        if (!in_array($currentType, ['EARNING', 'DEDUCTION'], true)) {
            $currentType = 'EARNING';
        }

        $currentTaxable = (bool) ($component->is_taxable ?? true);
        $componentCollection = collect([$component])->merge($components ?? collect());
    @endphp

    <div class="main-content">
        <section class="section component-page-layout component-create-layout">
            <div class="card component-header-card">
                <div class="card-body component-header-card-body">
                    <div class="component-header-head">
                        <div class="component-header-copy">
                            <h2 class="component-summary-title mb-1">Edit Komponen Gaji</h2>
                            <p class="component-summary-subtitle mb-0">
                                Perbarui informasi komponen agar tetap konsisten dengan kebutuhan payroll.
                            </p>
                        </div>
                        {{-- <a href="{{ route('hrd.components.detail', $component) }}" class="btn btn-light component-back-btn">
                            <i class="fas fa-arrow-left"></i> Kembali
                        </a> --}}
                    </div>
                </div>
            </div>

            @if ($isUsed ?? false)
                <div class="alert alert-warning mb-0" role="alert">
                    Komponen ini sudah digunakan di rule payroll. Data komponen dikunci dan tidak dapat diubah.
                </div>
            @endif

            <div class="section-body">
                <div class="row component-layout-row">
                    <div class="col-xl-8 col-lg-7">
                        <div class="card component-form-card">
                            <div class="card-body">
                                <form id="componentEditForm" class="component-form-shell" novalidate>
                                    <input type="hidden" name="component_type" id="component_type" value="{{ $currentType }}">

                                    <div class="component-form-block">
                                        <div class="component-form-block-head">
                                            <h6>Informasi Dasar</h6>
                                            <p>Perbarui identitas komponen yang digunakan di slip gaji dan rule payroll.</p>
                                        </div>

                                        <div class="form-group">
                                            <label for="component_name">Nama Komponen</label>
                                            <input type="text" name="component_name" id="component_name" class="form-control"
                                                value="{{ $component->component_name }}"
                                                placeholder="Contoh: Tunjangan Transport" autocomplete="off"
                                                required {{ ($isUsed ?? false) ? 'disabled' : '' }}>
                                            <small class="form-text text-muted">
                                                Gunakan nama yang mudah dipahami HR, Finance, dan karyawan.
                                            </small>
                                            <div class="invalid-feedback" id="error_component_name"></div>
                                        </div>

                                        <div class="form-group mb-0">
                                            <div class="label-row">
                                                <label for="component_code" class="mb-0">Kode Komponen</label>
                                                <div class="code-tools">
                                                    <button type="button" class="btn btn-link p-0" id="toggle_code_mode"
                                                        {{ ($isUsed ?? false) ? 'disabled' : '' }}>Edit manual</button>
                                                    <button type="button" class="btn btn-link p-0" id="apply_code_suggestion"
                                                        {{ ($isUsed ?? false) ? 'disabled' : '' }}>Gunakan saran</button>
                                                </div>
                                            </div>
                                            <input type="text" name="component_code" id="component_code" class="form-control"
                                                value="{{ $component->component_code }}"
                                                placeholder="CMP_TUNJANGAN_TRANSPORT" autocomplete="off"
                                                required {{ ($isUsed ?? false) ? 'disabled' : '' }}>
                                            <small class="form-text text-muted" id="component_code_suggestion">
                                                Kode akan dibuat otomatis dari nama komponen.
                                            </small>
                                            <div id="duplicate_code_warning" class="warning-duplicate">
                                                Kode komponen sudah terdaftar. Gunakan kode lain.
                                            </div>
                                            <div class="invalid-feedback" id="error_component_code"></div>
                                        </div>
                                    </div>

                                    <div class="component-form-block">
                                        <div class="component-form-block-head">
                                            <h6>Perilaku Komponen</h6>
                                            <p>Pilih dampak komponen ke gaji dan perlakuan pajaknya.</p>
                                        </div>

                                        <div class="form-group">
                                            <label class="d-block">Tipe Komponen</label>
                                            <div class="segmented-control" id="typeControl">
                                                <button type="button" class="segment-btn {{ $currentType === 'EARNING' ? 'is-active' : '' }}"
                                                    data-type="EARNING" {{ ($isUsed ?? false) ? 'disabled' : '' }}>
                                                    Earning (Menambah)
                                                </button>
                                                <button type="button" class="segment-btn {{ $currentType === 'DEDUCTION' ? 'is-active' : '' }}"
                                                    data-type="DEDUCTION" {{ ($isUsed ?? false) ? 'disabled' : '' }}>
                                                    Deduction (Mengurangi)
                                                </button>
                                            </div>
                                            <small class="form-text text-muted">
                                                Tentukan apakah komponen menambah atau mengurangi pendapatan.
                                            </small>
                                            <div class="invalid-feedback d-block" id="error_component_type"></div>
                                        </div>

                                        <div class="form-group mb-0">
                                            <label class="d-block">Dikenakan Pajak</label>
                                            <div class="tax-option-list">
                                                <label class="tax-option-item">
                                                    <input type="radio" name="tax_option" value="1"
                                                        {{ $currentTaxable ? 'checked' : '' }} {{ ($isUsed ?? false) ? 'disabled' : '' }}>
                                                    <span>
                                                        <strong>Kena Pajak</strong>
                                                        <small>Nilai komponen ikut perhitungan pajak.</small>
                                                    </span>
                                                </label>
                                                <label class="tax-option-item">
                                                    <input type="radio" name="tax_option" value="0"
                                                        {{ !$currentTaxable ? 'checked' : '' }} {{ ($isUsed ?? false) ? 'disabled' : '' }}>
                                                    <span>
                                                        <strong>Tidak Kena Pajak</strong>
                                                        <small>Nilai komponen tidak menambah objek pajak.</small>
                                                    </span>
                                                </label>
                                            </div>
                                            <small class="form-text text-muted" id="tax_hint">
                                                Pilih sesuai kebijakan perpajakan komponen ini.
                                            </small>
                                            <div class="invalid-feedback d-block" id="error_tax_option"></div>
                                        </div>
                                    </div>

                                    <div class="component-form-block">
                                        <div class="form-group mb-0">
                                            <label for="description">Deskripsi (Opsional)</label>
                                            <textarea name="description" id="description" class="form-control" rows="3"
                                                placeholder="Contoh: Diberikan setiap akhir bulan untuk dukungan transportasi."
                                                {{ ($isUsed ?? false) ? 'disabled' : '' }}>{{ $component->description }}</textarea>
                                            <small class="form-text text-muted description-meta">
                                                <span>Tambahkan konteks singkat agar tidak ambigu.</span>
                                                <span id="description_counter">0/300</span>
                                            </small>
                                            <div class="invalid-feedback" id="error_description"></div>
                                        </div>
                                    </div>

                                    <div class="next-step-note">
                                        Jika komponen sudah dipakai oleh rule aktif, perubahan data utama akan dikunci untuk menjaga konsistensi payroll.
                                    </div>

                                    <div class="form-actions">
                                        <a href="{{ route('hrd.components.detail', $component) }}" class="btn btn-light">Batal</a>
                                        <button type="submit" class="btn btn-primary" id="btnSubmit"
                                            {{ ($isUsed ?? false) ? 'disabled' : '' }}>
                                            <i class="fas fa-save"></i> Simpan Perubahan
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-4 col-lg-5 component-sidebar-col">
                        <div class="component-sidebar-stack">
                            <div class="card component-preview-card">
                                <div class="card-body">
                                    <h6 class="preview-title mb-2">Ringkasan Komponen</h6>
                                    <div class="preview-kv">
                                        <div><span>Nama</span><strong id="preview_name">-</strong></div>
                                        <div><span>Kode</span><strong id="preview_code">-</strong></div>
                                        <div><span>Tipe</span><strong id="preview_type">-</strong></div>
                                        <div><span>Pajak</span><strong id="preview_tax">-</strong></div>
                                    </div>
                                    <ul class="preview-impact-list mb-0" id="preview_impact_list">
                                        <li>Komponen ini akan dianalisis sesuai tipe yang dipilih.</li>
                                    </ul>
                                </div>
                            </div>

                            <div class="card component-list-panel">
                                <div class="card-body p-0">
                                    <div class="p-3 border-bottom">
                                        <h6 class="mb-1">Daftar Komponen</h6>
                                        <small class="text-muted">Menampilkan komponen yang sudah dibuat</small>
                                    </div>

                                    <div class="component-list-scroll">
                                        @forelse ($componentCollection as $componentItem)
                                            <div class="component-list-item">
                                                <div class="component-main">
                                                    <div class="component-icon">
                                                        <i class="fas fa-cube"></i>
                                                    </div>
                                                    <div>
                                                        <div class="component-code">{{ $componentItem->component_code }}</div>
                                                        <div class="component-name">{{ $componentItem->component_name }}</div>
                                                    </div>
                                                </div>
                                                <span class="status-badge {{ $componentItem->is_active ? 'status-active' : 'status-inactive' }}">
                                                    {{ $componentItem->is_active ? 'Aktif' : 'Nonaktif' }}
                                                </span>
                                            </div>
                                        @empty
                                            <div class="text-muted small p-3">Belum ada komponen yang dibuat.</div>
                                        @endforelse
                                    </div>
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
    <script type="application/json" id="payroll-edit-component-config">
        {!! json_encode([
            'componentId' => $component->component_id,
            'currentCode' => strtoupper((string) $component->component_code),
            'existingCodes' => $existingCodes,
            'updateUrl' => url('/api/hrd/components/' . $component->component_id),
            'detailUrl' => route('hrd.components.detail', $component),
            'isUsed' => (bool) ($isUsed ?? false),
            'initialType' => $currentType,
            'initialTaxable' => $currentTaxable,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
    <script src="{{ asset('js/payroll/rules/components/edit-components.js') }}?v={{ filemtime(public_path('js/payroll/rules/components/edit-components.js')) }}"></script>
@endpush
