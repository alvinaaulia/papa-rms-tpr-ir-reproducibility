function readJsonConfig(elementId) {
    const element = document.getElementById(elementId);
    if (!element) {
        return {};
    }

    try {
        return JSON.parse(element.textContent || '{}');
    } catch (error) {
        console.error('Invalid JSON config:', elementId, error);
        return {};
    }
}

const addRuleConfig = readJsonConfig('payroll-add-rule-config');

document.addEventListener('DOMContentLoaded', function () {
    const wizard = initRuleWizard();

    if (typeof window.createPayrollRuleBuilder !== 'function') {
        console.error('createPayrollRuleBuilder belum tersedia.');
        return;
    }

    const builder = window.createPayrollRuleBuilder({
        mode: 'create',
        api: {
            storeUrl: addRuleConfig.storeUrl || '/api/hrd/rules',
            simulateUrl: addRuleConfig.simulateUrl || '/api/hrd/rules/simulate',
        },
        redirect: {
            rulesIndexUrl: addRuleConfig.rulesIndexUrl || '/hrd/rules',
        },
    });

    builder.init();
    wizard.refreshSummary();
});

function initRuleWizard() {
    const stageButtons = Array.from(document.querySelectorAll('[data-rule-step]'));
    const helpPanels = Array.from(document.querySelectorAll('[data-rule-help]'));
    const helpToggleButtons = Array.from(document.querySelectorAll('[data-rule-help-toggle]'));
    const panels = Array.from(document.querySelectorAll('[data-rule-panel]'));
    const previousButton = document.getElementById('ruleWizardPrev');
    const nextButton = document.getElementById('ruleWizardNext');
    const saveButton = document.getElementById('btnSaveRule');
    const summaryElement = document.getElementById('wizardRuleSummaryText');
    const factsElement = document.getElementById('wizardFactsPreview');
    const factsPerPage = 2;
    let factsPagination = {
        page: 1,
        samples: [],
        payload: null,
    };
    let currentStep = 1;
    let latestPreview = null;

    function normalizeStep(step) {
        return Math.max(1, Math.min(3, Number(step) || 1));
    }

    function setStep(step, options = {}) {
        const targetStep = normalizeStep(step);

        if (!options.skipValidation && targetStep > 1 && !validateStepOne()) {
            return;
        }

        currentStep = targetStep;

        stageButtons.forEach((button) => {
            const isActive = Number(button.dataset.ruleStep) === currentStep;
            button.classList.toggle('is-active', isActive);
            button.setAttribute('aria-current', isActive ? 'step' : 'false');
        });

        helpPanels.forEach((panel) => {
            const isActive = Number(panel.dataset.ruleHelp) === currentStep;
            panel.classList.toggle('is-active', isActive);
            panel.classList.toggle('is-open', isActive);
            const toggle = panel.querySelector('[data-rule-help-toggle]');
            toggle?.setAttribute('aria-expanded', isActive ? 'true' : 'false');
        });

        panels.forEach((panel) => {
            panel.classList.toggle('is-active', Number(panel.dataset.rulePanel) === currentStep);
        });

        previousButton?.classList.toggle('d-none', currentStep === 1);
        nextButton?.classList.toggle('d-none', currentStep === 3);
        saveButton?.classList.toggle('d-none', currentStep !== 3);

        if (currentStep === 3) {
            refreshSummary();
        }

        if (window.jQuery && typeof window.jQuery.fn.select2 === 'function') {
            setTimeout(() => {
                window.jQuery('.rule-step-panel.is-active select.select2').trigger('change.select2');
            }, 0);
        }
    }

    function getSelect2Container(element) {
        if (!element) {
            return null;
        }

        const nextElement = element.nextElementSibling;
        if (nextElement?.classList?.contains('select2-container')) {
            return nextElement;
        }

        return null;
    }

    function getFieldWrap(element) {
        return element?.closest('.rule-meta-row > div, .mb-3') || element?.parentElement || null;
    }

    function clearFieldError(element) {
        if (!element) {
            return;
        }

        element.classList.remove('is-invalid');
        getSelect2Container(element)?.classList.remove('is-invalid');
        getFieldWrap(element)?.querySelector('.wizard-field-error')?.remove();
    }

    function markFieldError(element, message) {
        if (!element) {
            return;
        }

        clearFieldError(element);
        element.classList.add('is-invalid');
        getSelect2Container(element)?.classList.add('is-invalid');

        const wrap = getFieldWrap(element);
        if (!wrap) {
            return;
        }

        const error = document.createElement('div');
        error.className = 'wizard-field-error';
        error.textContent = message;
        wrap.appendChild(error);
    }

    function validateStepOne() {
        const fields = {
            ruleName: document.getElementById('ruleName'),
            ruleDescription: document.getElementById('ruleDescription'),
            rulePriority: document.getElementById('rulePriority'),
            effectiveDate: document.getElementById('effectiveDate'),
            endDateMode: document.getElementById('endDateMode'),
            endDate: document.getElementById('endDate'),
        };

        Object.values(fields).forEach(clearFieldError);

        const errors = [];
        const addError = (element, message) => {
            errors.push({ element, message });
            markFieldError(element, message);
        };

        if (!fields.ruleName?.value?.trim()) {
            addError(fields.ruleName, 'Nama aturan wajib diisi.');
        }

        if (!fields.ruleDescription?.value?.trim()) {
            addError(fields.ruleDescription, 'Deskripsi wajib diisi.');
        }

        if (!fields.rulePriority?.value) {
            addError(fields.rulePriority, 'Prioritas eksekusi wajib dipilih.');
        }

        if (!fields.effectiveDate?.value) {
            addError(fields.effectiveDate, 'Tanggal berlaku wajib diisi.');
        }

        if (!fields.endDateMode?.value) {
            addError(fields.endDateMode, 'Pilihan tanggal berakhir wajib dipilih.');
        }

        if (fields.endDateMode?.value === 'DATE' && !fields.endDate?.value) {
            addError(fields.endDate, 'Tanggal berakhir wajib diisi.');
        }

        if (
            fields.effectiveDate?.value &&
            fields.endDateMode?.value === 'DATE' &&
            fields.endDate?.value &&
            fields.endDate.value < fields.effectiveDate.value
        ) {
            addError(fields.endDate, 'Tanggal berakhir tidak boleh sebelum tanggal berlaku.');
        }

        if (errors.length === 0) {
            return true;
        }

        setStep(1, { skipValidation: true });
        errors[0].element?.focus();
        alert('Lengkapi data pada tahap Informasi Aturan terlebih dahulu sebelum lanjut ke tahap berikutnya.');
        return false;
    }

    function selectedText(selector, fallback = '-') {
        const element = document.querySelector(selector);
        if (!element) {
            return fallback;
        }

        if (element.tagName === 'SELECT') {
            const option = element.options[element.selectedIndex];
            return option?.textContent?.trim() || fallback;
        }

        return element.value?.trim() || fallback;
    }

    function getConditionRowsText() {
        const rows = Array.from(document.querySelectorAll('#conditionsRoot .condition-row'));
        const operatorLabels = {
            '==': 'sama dengan',
            '!=': 'tidak sama dengan',
            '>': 'lebih besar dari',
            '<': 'lebih kecil dari',
            '>=': 'lebih besar atau sama dengan',
            '<=': 'lebih kecil atau sama dengan',
            IN: 'ada di dalam daftar',
            NOT_IN: 'tidak ada di dalam daftar',
            CONTAINS: 'mengandung',
        };

        const texts = rows.map((row) => {
            const fieldSelect = row.querySelector('.field');
            const operatorSelect = row.querySelector('.operator');
            const valueInput = row.querySelector('.value');
            const fieldLabel = fieldSelect?.options[fieldSelect.selectedIndex]?.textContent?.trim() || '';
            const fieldValue = fieldSelect?.value || '';
            const operator = operatorSelect?.value || '';
            const value = valueInput?.value?.trim() || '';

            if (!fieldValue || !operator || !value) {
                return '';
            }

            return `${fieldLabel} ${operatorLabels[operator] || operator} ${value}`;
        }).filter(Boolean);

        return texts.length > 0 ? texts.join('; ') : 'kondisi belum lengkap';
    }

    function refreshSummary() {
        if (!summaryElement) {
            return;
        }

        const ruleName = document.getElementById('ruleName')?.value?.trim() || 'aturan baru';
        const description = document.getElementById('ruleDescription')?.value?.trim() || 'belum ada deskripsi';
        const priority = selectedText('#rulePriority', 'Normal');
        const effectiveDate = document.getElementById('effectiveDate')?.value || 'belum ditentukan';
        const endDateMode = document.getElementById('endDateMode')?.value;
        const endDate = endDateMode === 'DATE'
            ? (document.getElementById('endDate')?.value || 'belum ditentukan')
            : 'tanpa batas akhir';
        const target = selectedText('#actionCode', 'komponen target belum dipilih');
        const actionType = selectedText('#actionType', 'aksi belum dipilih');
        const formula = document.getElementById('actionFormulaReadableText')?.textContent?.trim()
            || document.getElementById('actionFormulaPreviewText')?.textContent?.trim()
            || 'rumus belum lengkap';
        const conditions = getConditionRowsText();

        summaryElement.innerHTML = [
            `<p><b>${escapeHtml(ruleName)}</b> adalah aturan dengan prioritas <b>${escapeHtml(priority)}</b>. Aturan ini berlaku mulai <b>${escapeHtml(effectiveDate)}</b> sampai <b>${escapeHtml(endDate)}</b>.</p>`,
            `<p>Deskripsi: ${escapeHtml(description)}.</p>`,
            `<p>Secara sederhana, jika <b>${escapeHtml(conditions)}</b>, maka sistem akan menjalankan aksi <b>${escapeHtml(actionType)}</b> pada <b>${escapeHtml(target)}</b> menggunakan perhitungan <b>${escapeHtml(formula)}</b>.</p>`,
        ].join('');
    }

    function formatMoney(value) {
        const number = Number(value || 0);
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        }).format(Number.isFinite(number) ? number : 0);
    }

    function formatPlain(value) {
        if (value === null || value === undefined || value === '') {
            return '-';
        }
        if (typeof value === 'number') {
            return new Intl.NumberFormat('id-ID').format(value);
        }
        return String(value);
    }

    function renderFacts(result, payload = null) {
        if (!factsElement) {
            return;
        }

        factsPagination = {
            page: 1,
            samples: Array.isArray(result?.samples) ? result.samples.slice(0, 20) : [],
            payload,
        };

        renderFactsPage();
    }

    function renderFactsPage() {
        if (!factsElement) {
            return;
        }

        const samples = factsPagination.samples;
        if (samples.length === 0) {
            factsElement.innerHTML = '<div class="sim-status-note">Simulasi berhasil, tetapi tidak ada detail contoh karyawan yang bisa ditampilkan.</div>';
            return;
        }

        const totalPages = Math.max(Math.ceil(samples.length / factsPerPage), 1);
        factsPagination.page = Math.max(1, Math.min(factsPagination.page, totalPages));

        const startIndex = (factsPagination.page - 1) * factsPerPage;
        const pageSamples = samples.slice(startIndex, startIndex + factsPerPage);
        const definition = factsPagination.payload?.definition || latestPreview?.payload?.definition || {};
        const relevantFactPaths = collectRelevantFactPaths(definition);
        const employeeFactPaths = relevantFactPaths.filter((path) => !String(path).startsWith('rates.'));
        const ruleInfoCard = renderSimulationRuleInfo(definition, relevantFactPaths, samples);

        const cards = pageSamples.map((sample) => {
            const facts = sample.facts_summary || {};
            const badgeClass = sample.matched ? 'is-match' : 'is-skip';
            const badgeText = sample.matched ? 'Memenuhi Aturan' : 'Tidak Memenuhi';
            const sourceLabel = sample.sample_source_label || (
                sample.sample_source === 'system_test' ? 'Data Uji Sistem' : 'Data asli database'
            );
            const relevantFacts = employeeFactPaths
                .map((path) => factItem(getVariableLabel(path), getFactValue(path, facts, sample)))
                .join('');
            const generatedComponents = renderGeneratedComponents(sample.generated_components || []);
            const salarySummary = sample.salary_summary || {};
            const formulaResult = getTargetFormulaResult(sample, definition);

            return `
                <div class="wizard-employee-card">
                    <div class="wizard-employee-head">
                        <div>
                            <div class="wizard-employee-name">${escapeHtml(sample.employee_name || 'Karyawan')}</div>
                            <div class="wizard-employee-meta">ID ${escapeHtml(sample.employee_id || '-')} - ${escapeHtml(sample.employee_role || '-')} - ${escapeHtml(sourceLabel)} - sumber absensi ${escapeHtml(sample.attendance_source || '-')}</div>
                        </div>
                        <span class="wizard-employee-badge ${badgeClass}">${badgeText}</span>
                    </div>

                    <div class="wizard-employee-data-grid">
                        ${factItem('Gaji Pokok', formatMoney(salarySummary.basic_salary ?? facts.basic_salary ?? sample.salary_amount))}
                        ${relevantFacts || factItem('Data Karyawan', 'Tidak ada fakta karyawan khusus yang dipakai aturan')}
                    </div>

                    <div class="wizard-payroll-result-grid">
                        <div class="wizard-payroll-result-box">
                            <span class="wizard-payroll-result-label">Hasil Rumus Karyawan Ini</span>
                            <span class="wizard-payroll-result-value">${escapeHtml(formatMoney(formulaResult))}</span>
                        </div>
                        <div class="wizard-payroll-result-box">
                            <span class="wizard-payroll-result-label">Komponen yang Dihasilkan</span>
                            <span class="wizard-payroll-result-value">${generatedComponents}</span>
                        </div>
                        <div class="wizard-payroll-result-box is-total">
                            <span class="wizard-payroll-result-label">Total Gaji Setelah Simulasi</span>
                            <span class="wizard-payroll-result-value">${escapeHtml(formatMoney(salarySummary.net_salary ?? sample.salary_amount))}</span>
                        </div>
                    </div>
                </div>
            `;
        }).join('');

        factsElement.innerHTML = `
            ${ruleInfoCard}
            <div class="wizard-facts-page-list">
                ${cards}
            </div>
            ${renderFactsPagination(totalPages, samples.length)}
        `;

        factsElement.querySelector('[data-facts-page="prev"]')?.addEventListener('click', () => {
            factsPagination.page -= 1;
            renderFactsPage();
        });

        factsElement.querySelector('[data-facts-page="next"]')?.addEventListener('click', () => {
            factsPagination.page += 1;
            renderFactsPage();
        });
    }

    function renderFactsPagination(totalPages, totalSamples) {
        if (totalPages <= 1) {
            return '';
        }

        const start = ((factsPagination.page - 1) * factsPerPage) + 1;
        const end = Math.min(start + factsPerPage - 1, totalSamples);
        const isFirstPage = factsPagination.page <= 1;
        const isLastPage = factsPagination.page >= totalPages;

        return `
            <div class="wizard-facts-pagination">
                <div class="wizard-facts-page-info">
                    Menampilkan ${escapeHtml(start)}-${escapeHtml(end)} dari ${escapeHtml(totalSamples)} data
                </div>
                <div class="wizard-facts-page-actions">
                    <button type="button" class="btn btn-light btn-sm" data-facts-page="prev" ${isFirstPage ? 'disabled' : ''}>
                        <i class="fas fa-chevron-left mr-1"></i> Sebelumnya
                    </button>
                    <span class="wizard-facts-page-number">Halaman ${escapeHtml(factsPagination.page)} / ${escapeHtml(totalPages)}</span>
                    <button type="button" class="btn btn-light btn-sm" data-facts-page="next" ${isLastPage ? 'disabled' : ''}>
                        Selanjutnya <i class="fas fa-chevron-right ml-1"></i>
                    </button>
                </div>
            </div>
        `;
    }

    function renderSimulationRuleInfo(definition, relevantFactPaths, samples) {
        const ratePaths = relevantFactPaths.filter((path) => String(path).startsWith('rates.'));
        const firstFacts = samples.find((sample) => sample?.facts_summary)?.facts_summary || {};
        const target = definition?.action?.code || document.getElementById('actionCode')?.value || '-';
        const targetType = getSelectedComponentTypeLabel(target);
        const rawFormula = definition?.action?.formula || document.getElementById('actionFormulaPreviewText')?.textContent?.trim() || '';
        const formula = window.PayrollRuleGuidance?.humanizeFormula(rawFormula) || rawFormula || '-';
        const conditionItems = collectConditionSummaries(definition?.conditions || {});
        const rateValueLines = ratePaths.map((path) => {
            const value = firstFacts.rates?.[String(path).replace('rates.', '')];
            return `${escapeHtml(getVariableLabel(path))}: ${escapeHtml(value === undefined || value === null ? '-' : formatMoney(value))}`;
        });

        return `
            <div class="wizard-rule-info-card">
                <div class="wizard-rule-info-head">
                    <div>
                        <div class="wizard-rule-info-title">Informasi Aturan yang Disimulasikan</div>
                        <div class="wizard-rule-info-subtitle">Data aturan ditampilkan satu kali agar card karyawan hanya berisi data dan hasil payroll.</div>
                    </div>
                    <span class="wizard-rule-info-badge">${escapeHtml(ratePaths.length)} tarif</span>
                </div>

                <div class="wizard-rule-info-grid">
                    <div class="wizard-rule-info-item">
                        <span class="wizard-rule-info-label">Target Komponen</span>
                        <span class="wizard-rule-info-value">${escapeHtml(target)}</span>
                    </div>
                    <div class="wizard-rule-info-item">
                        <span class="wizard-rule-info-label">Tipe Komponen</span>
                        <span class="wizard-rule-info-value">${escapeHtml(targetType)}</span>
                    </div>
                    <div class="wizard-rule-info-item is-wide">
                        <span class="wizard-rule-info-label">Kondisi Aturan</span>
                        <span class="wizard-rule-info-value">${conditionItems.length > 0 ? conditionItems.map(escapeHtml).join('<br>') : 'Kondisi aturan belum lengkap'}</span>
                    </div>
                    <div class="wizard-rule-info-item is-wide">
                        <span class="wizard-rule-info-label">Rumus Aturan</span>
                        <span class="wizard-rule-info-value">${escapeHtml(formula)}</span>
                    </div>
                    <div class="wizard-rule-info-item">
                        <span class="wizard-rule-info-label">Jumlah Tarif Disimulasikan</span>
                        <span class="wizard-rule-info-value">${escapeHtml(ratePaths.length)}</span>
                    </div>
                    <div class="wizard-rule-info-item">
                        <span class="wizard-rule-info-label">Nominal Tarif</span>
                        <span class="wizard-rule-info-value">${rateValueLines.length > 0 ? rateValueLines.join('<br>') : 'Aturan ini tidak memakai master tarif.'}</span>
                    </div>
                </div>
            </div>
        `;
    }

    function getSelectedComponentTypeLabel(targetCode) {
        const normalizedTarget = String(targetCode || '').trim().toUpperCase();
        const actionCodeInput = document.getElementById('actionCode');
        const selectedOption = Array.from(actionCodeInput?.options || [])
            .find((option) => String(option.value || '').trim().toUpperCase() === normalizedTarget)
            || actionCodeInput?.options?.[actionCodeInput.selectedIndex];
        const rawType = String(selectedOption?.dataset?.componentType || '').trim().toUpperCase();
        const labels = {
            EARNING: 'Earning',
            DEDUCTION: 'Deduction',
            ALLOWANCE: 'Allowance',
            BENEFIT: 'Benefit',
        };

        return labels[rawType] || rawType || '-';
    }

    function collectConditionSummaries(node) {
        const operatorLabels = {
            '==': 'sama dengan',
            '!=': 'tidak sama dengan',
            '>': 'lebih besar dari',
            '<': 'lebih kecil dari',
            '>=': 'lebih besar atau sama dengan',
            '<=': 'lebih kecil atau sama dengan',
            IN: 'ada di dalam daftar',
            NOT_IN: 'tidak ada di dalam daftar',
            CONTAINS: 'mengandung',
        };
        const results = [];

        function walk(currentNode) {
            if (!currentNode || typeof currentNode !== 'object') {
                return;
            }

            if (Array.isArray(currentNode.rules)) {
                currentNode.rules.forEach(walk);
                return;
            }

            const field = String(currentNode.field || '').trim();
            const operator = String(currentNode.operator || '').trim();
            const value = currentNode.value;
            if (!field || !operator || value === undefined || value === null || value === '') {
                return;
            }

            results.push(`${getVariableLabel(field)} ${operatorLabels[operator] || operator} ${formatPlain(value)}`);
        }

        walk(node);
        return results;
    }

    function collectRelevantFactPaths(definition) {
        const paths = new Set();

        collectConditionFields(definition?.conditions || {}, paths);

        const formula = definition?.action?.formula || document.getElementById('actionFormulaPreviewText')?.textContent || '';
        extractFormulaVariableTokens(formula).forEach((path) => paths.add(path));

        ['employee.basic_salary', 'components.BASIC_SALARY'].forEach((path) => paths.delete(path));
        const targetComponentPath = `components.${String(definition?.action?.code || '').trim().toUpperCase()}`;
        paths.forEach((path) => {
            if (String(path).toUpperCase() === targetComponentPath.toUpperCase()) {
                paths.delete(path);
            }
        });

        return Array.from(paths).filter((path) => path && path.includes('.'));
    }

    function collectConditionFields(node, paths) {
        if (!node || typeof node !== 'object') {
            return;
        }

        if (Array.isArray(node.rules)) {
            node.rules.forEach((child) => collectConditionFields(child, paths));
            return;
        }

        if (node.field) {
            paths.add(String(node.field));
        }
    }

    function extractFormulaVariableTokens(formula) {
        if (window.PayrollRuleGuidance?.extractFormulaVariableTokens) {
            return window.PayrollRuleGuidance.extractFormulaVariableTokens(String(formula || ''));
        }

        return Array.from(String(formula || '').matchAll(/[a-zA-Z_][a-zA-Z0-9_.]*/g))
            .map((match) => match[0])
            .filter((token) => token.includes('.'));
    }

    function getVariableLabel(path) {
        const label = window.PayrollRuleGuidance?.getVariableLabel
            ? window.PayrollRuleGuidance.getVariableLabel(path)
            : path;

        if (String(path).startsWith('rates.')) {
            return `Tarif: ${label}`;
        }

        if (String(path).startsWith('components.')) {
            return `Komponen Awal: ${label}`;
        }

        return label;
    }

    function getFactValue(path, facts, sample) {
        const directMap = {
            'employee.status': facts.employee_status,
            'employee.contract_type': facts.contract_type,
            'employee.grade': facts.employee_grade,
            'employee.join_date': facts.join_date,
            'employee.years_of_service': facts.years_of_service,
            'employee.performance_score': facts.performance_score,
            'employee.basic_salary': facts.basic_salary ?? sample.salary_amount,
            'attendance.days_present': facts.days_present,
            'attendance.work_hours': facts.work_hours,
            'attendance.work_minutes': facts.work_minutes,
            'attendance.days_absent': facts.days_absent,
            'attendance.late_minutes': facts.late_minutes,
            'attendance.unpaid_leave_days': facts.unpaid_leave_days,
            'attendance.overtime_minutes': facts.overtime_minutes,
            'attendance.overtime_hours': facts.overtime_hours,
        };

        if (Object.prototype.hasOwnProperty.call(directMap, path)) {
            return formatFactValue(path, directMap[path]);
        }

        if (path.startsWith('rates.')) {
            return formatFactValue(path, facts.rates?.[path.replace('rates.', '')]);
        }

        if (path.startsWith('components.')) {
            return formatFactValue(path, facts.components?.[path.replace('components.', '')]);
        }

        return '-';
    }

    function formatFactValue(path, value) {
        if (path === 'employee.basic_salary' || path.startsWith('rates.') || path.startsWith('components.')) {
            return formatMoney(value);
        }

        if (path.includes('hours')) {
            return `${formatPlain(value)} jam`;
        }

        if (path.includes('minutes')) {
            return `${formatPlain(value)} menit`;
        }

        if (path.includes('days')) {
            return `${formatPlain(value)} hari`;
        }

        return formatPlain(value);
    }

    function renderGeneratedComponents(components) {
        if (!Array.isArray(components) || components.length === 0) {
            return 'Tidak ada komponen yang dijalankan';
        }

        return components
            .map((component) => {
                const code = component.code || 'KOMPONEN';
                return `${escapeHtml(code)}: ${escapeHtml(formatMoney(component.amount))}`;
            })
            .join('<br>');
    }

    function getTargetFormulaResult(sample, definition) {
        const targetCode = String(definition?.action?.code || '').trim().toUpperCase();
        const components = Array.isArray(sample?.generated_components) ? sample.generated_components : [];

        if (targetCode) {
            const targetComponent = components.find((component) => String(component?.code || '').trim().toUpperCase() === targetCode);
            if (targetComponent) {
                return targetComponent.amount;
            }
        }

        if (components.length > 0) {
            return components.reduce((total, component) => total + Number(component?.amount || 0), 0);
        }

        return 0;
    }

    function compactKeyValues(value) {
        if (!value || typeof value !== 'object') {
            return '-';
        }

        const entries = Object.entries(value).slice(0, 3);
        if (entries.length === 0) {
            return '-';
        }

        return entries
            .map(([key, itemValue]) => `${key}: ${formatPlain(itemValue)}`)
            .join(', ');
    }

    function factItem(label, value) {
        return `
            <div class="wizard-fact-item">
                <span class="wizard-fact-label">${escapeHtml(label)}</span>
                <span class="wizard-fact-value">${escapeHtml(formatPlain(value))}</span>
            </div>
        `;
    }

    function rateResultItem(label, rateValue, formulaResult) {
        return `
            <div class="wizard-rate-result-row">
                <div class="wizard-fact-item">
                    <span class="wizard-fact-label">${escapeHtml(label)}</span>
                    <span class="wizard-fact-value">${escapeHtml(formatPlain(rateValue))}</span>
                </div>
                <div class="wizard-fact-item is-formula-result">
                    <span class="wizard-fact-label">Hasil Rumus untuk Sample Ini</span>
                    <span class="wizard-fact-value">${escapeHtml(formatMoney(formulaResult))}</span>
                </div>
            </div>
        `;
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    stageButtons.forEach((button) => {
        button.addEventListener('click', () => setStep(button.dataset.ruleStep));
    });

    helpToggleButtons.forEach((button) => {
        button.addEventListener('click', () => {
            const panel = document.querySelector(`[data-rule-help="${button.dataset.ruleHelpToggle}"]`);
            if (!panel?.classList.contains('is-active')) {
                return;
            }

            const isOpen = !panel.classList.contains('is-open');
            panel.classList.toggle('is-open', isOpen);
            button.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    });

    ['ruleName', 'ruleDescription', 'rulePriority', 'effectiveDate', 'endDateMode', 'endDate'].forEach((id) => {
        const element = document.getElementById(id);
        element?.addEventListener('input', () => clearFieldError(element));
        element?.addEventListener('change', () => clearFieldError(element));
    });

    previousButton?.addEventListener('click', () => setStep(currentStep - 1));
    nextButton?.addEventListener('click', () => setStep(currentStep + 1));

    document.addEventListener('payroll-rule-builder:preview', (event) => {
        latestPreview = event.detail || null;
        if (currentStep === 3) {
            refreshSummary();
        }
    });

    document.addEventListener('payroll-rule-builder:simulation', (event) => {
        latestPreview = event.detail || latestPreview;
        renderFacts(event.detail?.result || {}, event.detail?.payload || null);
        refreshSummary();
    });

    setStep(1);

    return {
        refreshSummary,
    };
}
