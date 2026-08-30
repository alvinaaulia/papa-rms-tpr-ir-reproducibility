(function (window, document) {
    'use strict';

    function formatMoney(value) {
        const number = Number(value || 0);
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        }).format(Number.isFinite(number) ? number : 0);
    }

    function initSimulationResults(options = {}) {
        const factsElement = document.getElementById(options.factsElementId || 'wizardFactsPreview');
        const factsPerPage = Number(options.factsPerPage || 2);
        let latestPreview = null;
        let factsPagination = {
            page: 1,
            samples: [],
            payload: null,
        };

        function formatPlain(value) {
            if (value === null || value === undefined || value === '') {
                return '-';
            }
            if (typeof value === 'number') {
                return new Intl.NumberFormat('id-ID').format(value);
            }
            return String(value);
        }

        function escapeHtml(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function factItem(label, value) {
            return `
                <div class="wizard-fact-item">
                    <span class="wizard-fact-label">${escapeHtml(label)}</span>
                    <span class="wizard-fact-value">${escapeHtml(formatPlain(value))}</span>
                </div>
            `;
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

        function extractFormulaVariableTokens(formula) {
            if (window.PayrollRuleGuidance?.extractFormulaVariableTokens) {
                return window.PayrollRuleGuidance.extractFormulaVariableTokens(String(formula || ''));
            }

            return Array.from(String(formula || '').matchAll(/[a-zA-Z_][a-zA-Z0-9_.]*/g))
                .map((match) => match[0])
                .filter((token) => token.includes('.'));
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

        document.addEventListener('payroll-rule-builder:preview', (event) => {
            latestPreview = event.detail || null;
        });

        document.addEventListener('payroll-rule-builder:simulation', (event) => {
            latestPreview = event.detail || latestPreview;
            renderFacts(event.detail?.result || {}, event.detail?.payload || null);

            if (typeof options.onRender === 'function') {
                options.onRender(event.detail || {});
            }
        });

        return {
            renderFacts,
        };
    }

    window.PayrollRuleSimulationResults = {
        init: initSimulationResults,
        formatMoney,
    };
})(window, document);
