@once
    @push('style')
        <link rel="stylesheet" href="{{ asset('css/payroll/rules/repository/partials/right-panel.css') }}?v={{ filemtime(public_path('css/payroll/rules/repository/partials/right-panel.css')) }}">
    @endpush
@endonce

<div class="right-panel-stack">
    <div class="rule-review-grid">
        <div class="sim-section rule-formula-section">
            <div class="sim-title">
                <i class="fas fa-eye"></i>
                Rumus dan Pemeriksaan
            </div>

            <div class="action-formula-preview">
                <div class="action-formula-preview-label">Kondisi Aturan</div>
                <div id="actionConditionPreviewText" class="formula-readable-text">Kondisi aturan belum lengkap.</div>
            </div>

            <div class="action-formula-preview mt-2">
                <div class="action-formula-preview-label">Rumus Sistem</div>
                <code id="actionFormulaPreviewText">-</code>
            </div>

            <div class="action-formula-preview mt-2">
                <div class="action-formula-preview-label">Makna Rumus</div>
                <div id="actionFormulaReadableText" class="formula-readable-text">-</div>
            </div>

            <div id="semanticValidationBox" class="semantic-validation-box d-none mt-2">
                <div class="semantic-validation-title">Validasi Bisnis Penggajian</div>
                <ul id="semanticValidationList" class="semantic-validation-list mb-0"></ul>
            </div>

            <div id="inlineActionGuidance" class="builder-inline-guidance mt-2">
                Rumus penggajian idealnya memakai variabel yang relevan dengan komponen target.
            </div>

            @if (!empty($isEditMode))
                <div class="existing-value mt-2">
                    <b>Data saat ini:</b>
                    <span id="existingActionFormula">{{ data_get($initialRule, 'definition.action.formula', '-') }}</span>
                </div>
            @endif

            <div class="muted mt-2">
                Gunakan variabel seperti employee.*, attendance.*, components.*, rates.*
            </div>
        </div>
    </div>

    <div class="sim-section">
        <div class="sim-title">
            <i class="fas fa-flask"></i>
            Simulasi & Pengujian
        </div>

        <div class="sim-caption">
            Uji aturan dengan data contoh dari database sebelum aturan diaktifkan.
        </div>

        <button id="btnRunSim" type="button" class="btn btn-warning sim-button">
            <i class="fas fa-play"></i>
            Jalankan Simulasi
        </button>
    </div>

    <div class="sim-section">
        <div class="sim-title">
            <i class="fas fa-check-circle"></i>
            Hasil Evaluasi
        </div>

        <div class="sim-results">
            <div class="result-card ok">
                <div class="result-title">
                    <i class="fas fa-check"></i>
                    Sintaks Benar
                </div>
                <div class="muted" id="simSyntaxText">
                    Sintaks tidak memiliki kesalahan
                </div>
            </div>

            <div class="result-card info">
                <div class="result-title">
                    <i class="fas fa-database"></i>
                    Data yang Cocok
                </div>
                <div class="muted">
                    <span id="matchCount">0</span> contoh memenuhi kondisi
                </div>
            </div>

            <div class="result-card warn">
                <div class="result-title">
                    <i class="fas fa-exclamation-triangle"></i>
                    Peringatan
                </div>
                <div class="muted">
                    Aturan mengeksekusi <b><span id="actionCount">0</span> aksi</b>
                </div>
            </div>

            <div class="result-card confidence-neutral" id="ruleConfidenceCard">
                <div class="result-title">
                    <i class="fas fa-shield-alt"></i>
                    Tingkat Keyakinan Aturan
                </div>
                <div class="muted" id="ruleConfidenceText">
                    Belum ada evaluasi bisnis.
                </div>
            </div>

            <div class="sim-status-note" id="simMetaInfo">
                Simulasi belum dijalankan.
            </div>
        </div>
    </div>

    <div class="sim-section">
        <div class="sim-title">
            <i class="fas fa-users"></i>
            Informasi Aturan dan Hasil Simulasi Karyawan
        </div>
        <div class="sim-caption">
            Setelah simulasi dijalankan, bagian ini memisahkan ringkasan aturan dari hasil perhitungan tiap karyawan.
        </div>
        <div id="wizardFactsPreview" class="wizard-facts-preview mt-3">
            <div class="sim-status-note">
                Belum ada data simulasi. Klik Jalankan Simulasi untuk melihat contoh karyawan dan fakta.
            </div>
        </div>
    </div>
</div>
