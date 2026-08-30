(function (window, document) {
    'use strict';

    const ACTION_TYPE_LABEL = {
        VARIABLE: 'Variabel',
        OPERATOR: 'Operasi',
        NUMBER: 'Angka',
        OPEN_PAREN: 'Kurung Buka',
        CLOSE_PAREN: 'Kurung Tutup',
        RAW_TEXT: 'Teks Manual',
    };

    const STATIC_ACTION_VALUE_OPTIONS = {
        OPERATOR: [
            { value: '+', label: '+' },
            { value: '-', label: '-' },
            { value: '*', label: '*' },
            { value: '/', label: '/' },
        ],
        OPEN_PAREN: [{ value: '(', label: '(' }],
        CLOSE_PAREN: [{ value: ')', label: ')' }],
    };
    const MAX_CONDITION_GROUP_DEPTH = 2;
    const DATE_CONDITION_FIELDS = new Set([
        'employee.join_date',
    ]);
    const NUMERIC_CONDITION_FIELDS = new Set([
        'employee.years_of_service',
        'employee.performance_score',
        'employee.basic_salary',
        'attendance.days_present',
        'attendance.work_hours',
        'attendance.work_minutes',
        'attendance.days_absent',
        'attendance.late_minutes',
        'attendance.unpaid_leave_days',
        'attendance.overtime_minutes',
        'attendance.overtime_hours',
    ]);
    const BOOLEAN_CONDITION_FIELDS = new Set([
        'employee.has_npwp',
    ]);
    const CONDITION_VALUE_FALLBACK_OPTIONS = {
        'employee.status': [
            { value: 'tetap', label: 'Tetap' },
            { value: 'freelance', label: 'Freelance' },
            { value: 'aktif', label: 'Aktif' },
            { value: 'nonaktif', label: 'Nonaktif' },
        ],
        'employee.contract_type': [
            { value: 'karyawan_tetap', label: 'Karyawan Tetap' },
            { value: 'freelancer', label: 'Freelancer' },
        ],
        'employee.has_npwp': [
            { value: 'true', label: 'Ya' },
            { value: 'false', label: 'Tidak' },
        ],
        'employee.ptkp_status': [
            { value: 'TK/0', label: 'TK/0' },
            { value: 'TK/1', label: 'TK/1' },
            { value: 'TK/2', label: 'TK/2' },
            { value: 'TK/3', label: 'TK/3' },
            { value: 'K/0', label: 'K/0' },
            { value: 'K/1', label: 'K/1' },
            { value: 'K/2', label: 'K/2' },
            { value: 'K/3', label: 'K/3' },
        ],
    };

    function parseMinSearchValue(rawValue) {
        if (rawValue === undefined || rawValue === null || rawValue === '') {
            return 0;
        }

        if (rawValue === 'Infinity') {
            return Infinity;
        }

        const parsed = Number(rawValue);
        return Number.isFinite(parsed) ? parsed : 0;
    }

    function normalizeString(value) {
        return String(value || '').trim();
    }

    function normalizeConditionValueByField(field, value) {
        if (typeof value !== 'string') {
            return value;
        }

        const normalizedField = normalizeString(field).toLowerCase();
        const normalizedValue = normalizeString(value).toLowerCase().replace(/\s+/g, '_');

        if (normalizedField === 'employee.status') {
            if (['tetap', 'karyawan_tetap', 'pegawai_tetap', 'permanent'].includes(normalizedValue)) {
                return 'tetap';
            }
            if (['freelancer', 'freelance', 'karyawan_freelance', 'kontrak', 'contract'].includes(normalizedValue)) {
                return 'freelance';
            }
            if (['aktif', 'active'].includes(normalizedValue)) {
                return 'aktif';
            }
            if (['nonaktif', 'inactive'].includes(normalizedValue)) {
                return 'nonaktif';
            }
        }

        if (normalizedField === 'employee.contract_type') {
            if (['tetap', 'karyawan_tetap', 'pegawai_tetap', 'permanent'].includes(normalizedValue)) {
                return 'karyawan_tetap';
            }
            if (['freelancer', 'freelance', 'karyawan_freelance', 'kontrak', 'contract'].includes(normalizedValue)) {
                return 'freelancer';
            }
        }

        return value;
    }

    function parseValue(rawValue, operator, field = '') {
        const trimmed = normalizeString(rawValue);

        if (operator === 'IN' || operator === 'NOT_IN') {
            return trimmed
                .split(',')
                .map((item) => item.trim())
                .filter((item) => item !== '')
                .map((item) => normalizeConditionValueByField(field, item));
        }

        if (trimmed === 'true') {
            return true;
        }
        if (trimmed === 'false') {
            return false;
        }
        if (trimmed === 'null') {
            return null;
        }

        if (trimmed !== '' && !Number.isNaN(Number(trimmed))) {
            return Number(trimmed);
        }

        return normalizeConditionValueByField(field, trimmed);
    }

    function countValidLeafRules(group) {
        if (!group || !Array.isArray(group.rules)) {
            return 0;
        }

        let count = 0;
        group.rules.forEach((rule) => {
            if (Array.isArray(rule.rules)) {
                count += countValidLeafRules(rule);
                return;
            }

            const hasField = normalizeString(rule.field) !== '';
            const hasOperator = normalizeString(rule.operator) !== '';
            const hasValue = !(rule.value === '' || rule.value === undefined);

            if (hasField && hasOperator && hasValue) {
                count += 1;
            }
        });

        return count;
    }

    function getMaxConditionGroupDepth(node, depth = 0) {
        if (!node || !Array.isArray(node.rules)) {
            return depth;
        }

        let maxDepth = depth;
        node.rules.forEach((rule) => {
            if (rule && Array.isArray(rule.rules)) {
                const nestedDepth = getMaxConditionGroupDepth(rule, depth + 1);
                if (nestedDepth > maxDepth) {
                    maxDepth = nestedDepth;
                }
            }
        });

        return maxDepth;
    }

    function extractApiErrorMessage(result, fallbackMessage) {
        if (result && typeof result.message === 'string' && result.message.trim() !== '') {
            return result.message;
        }

        if (result && result.errors && typeof result.errors === 'object') {
            const firstError = Object.values(result.errors)
                .flat()
                .find((item) => typeof item === 'string' && item.trim() !== '');
            if (firstError) {
                return firstError;
            }
        }

        return fallbackMessage;
    }

    function getCookieValue(name) {
        const cookie = document.cookie
            .split('; ')
            .find((row) => row.startsWith(`${name}=`));

        return cookie ? decodeURIComponent(cookie.split('=').slice(1).join('=')) : '';
    }

    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
            || document.querySelector('input[name="_token"]')?.value
            || '';
    }

    function jsonRequestHeaders() {
        const headers = {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };
        const xsrfToken = getCookieValue('XSRF-TOKEN');
        if (xsrfToken) {
            headers['X-XSRF-TOKEN'] = xsrfToken;
        } else {
            headers['X-CSRF-TOKEN'] = getCsrfToken();
        }

        return headers;
    }

    async function readJsonResponse(response) {
        const text = await response.text();
        if (!text) {
            return {};
        }

        try {
            return JSON.parse(text);
        } catch (error) {
            return {
                message: text,
            };
        }
    }

    function handleSessionFailure(response) {
        if (response.status === 401) {
            alert('Sesi login sudah berakhir. Silakan login kembali.');
            window.location.href = '/login';
            return true;
        }

        if (response.status === 419) {
            alert('Sesi keamanan halaman sudah kedaluwarsa. Halaman akan dimuat ulang, lalu jalankan simulasi lagi.');
            window.location.reload();
            return true;
        }

        return false;
    }

    function tokenizeActionFormula(formula) {
        const source = normalizeString(formula);
        if (!source) {
            return [];
        }

        const matches = source.match(/[A-Za-z_][A-Za-z0-9_.]*|\d+(?:\.\d+)?|[()+\-*/]/g);
        if (!Array.isArray(matches)) {
            return [{ type: 'RAW_TEXT', value: source }];
        }

        return matches.map((token) => {
            if (token === '(') {
                return { type: 'OPEN_PAREN', value: token };
            }
            if (token === ')') {
                return { type: 'CLOSE_PAREN', value: token };
            }
            if (/^[+\-*/]$/.test(token)) {
                return { type: 'OPERATOR', value: token };
            }
            if (/^\d+(?:\.\d+)?$/.test(token)) {
                return { type: 'NUMBER', value: token };
            }
            return { type: 'VARIABLE', value: token };
        });
    }

    function createPayrollRuleBuilder(config) {
        const guidance = window.PayrollRuleGuidance;
        if (!guidance) {
            throw new Error('PayrollRuleGuidance belum dimuat.');
        }

        const mode = config.mode === 'edit' ? 'edit' : 'create';
        const initialRule = config.initialRule || {};

        const refs = {
            conditionsRoot: document.getElementById('conditionsRoot'),
            definitionInput: document.getElementById('definitionJson'),
            ruleNameInput: document.getElementById('ruleName'),
            ruleDescriptionInput: document.getElementById('ruleDescription'),
            rulePriorityInput: document.getElementById('rulePriority'),
            effectiveDateInput: document.getElementById('effectiveDate'),
            endDateModeInput: document.getElementById('endDateMode'),
            endDateInput: document.getElementById('endDate'),
            actionCodeInput: document.getElementById('actionCode'),
            actionTypeInput: document.getElementById('actionType'),
            actionValueInput: document.getElementById('actionValue'),
            actionComponentsRoot: document.getElementById('actionComponentsRoot'),
            addActionComponentMenu: document.getElementById('addActionComponentMenu'),
            actionConditionPreviewText: document.getElementById('actionConditionPreviewText'),
            actionFormulaPreviewText: document.getElementById('actionFormulaPreviewText'),
            actionFormulaReadableText: document.getElementById('actionFormulaReadableText'),
            addRootConditionBtn: document.getElementById('addRootConditionBtn'),
            addRootGroupBtn: document.getElementById('addRootGroupBtn'),
            btnSaveRule: document.getElementById('btnSaveRule'),
            btnSaveDraft: document.getElementById('btnSaveDraft'),
            btnSubmitDraft: document.getElementById('btnSubmitDraft'),
            btnRunSim: document.getElementById('btnRunSim'),
            simSyntaxText: document.getElementById('simSyntaxText'),
            simMetaInfo: document.getElementById('simMetaInfo'),
            matchCountEl: document.getElementById('matchCount'),
            actionCountEl: document.getElementById('actionCount'),
            ruleBuilderMode: document.getElementById('ruleBuilderMode'),
            ruleTemplateSelect: document.getElementById('ruleTemplateSelect'),
            applyRuleTemplateBtn: document.getElementById('applyRuleTemplateBtn'),
            targetContextGuidance: document.getElementById('targetContextGuidance'),
            conditionSemanticHint: document.getElementById('conditionSemanticHint'),
            inlineActionGuidance: document.getElementById('inlineActionGuidance'),
            semanticValidationBox: document.getElementById('semanticValidationBox'),
            semanticValidationList: document.getElementById('semanticValidationList'),
            confidenceCard: document.getElementById('ruleConfidenceCard'),
            confidenceText: document.getElementById('ruleConfidenceText'),
        };

        const state = {
            builderMode: 'BASIC',
            targetContext: guidance.resolveTargetContext('', ''),
            latestSemantic: null,
        };

        function initSelect2(scope) {
            if (!window.jQuery || typeof window.jQuery.fn.select2 !== 'function') {
                return;
            }

            const $scope = window.jQuery(scope || document);
            const $selects = $scope.is('select.select2') ? $scope : $scope.find('select.select2');

            $selects.each(function () {
                const $select = window.jQuery(this);
                if ($select.hasClass('select2-hidden-accessible')) {
                    return;
                }

                const minSearch = parseMinSearchValue($select.attr('data-minimum-results-for-search'));
                $select.select2({
                    width: '100%',
                    minimumResultsForSearch: minSearch,
                });
            });
        }

        function destroySelect2(selectElement) {
            if (!window.jQuery || typeof window.jQuery.fn.select2 !== 'function' || !selectElement) {
                return;
            }

            const $select = window.jQuery(selectElement);
            if ($select.hasClass('select2-hidden-accessible')) {
                $select.select2('destroy');
            }
        }

        function syncSelect2Value(selectElement) {
            if (!window.jQuery || typeof window.jQuery.fn.select2 !== 'function' || !selectElement) {
                return;
            }

            const $select = window.jQuery(selectElement);
            if ($select.hasClass('select2-hidden-accessible')) {
                $select.trigger('change.select2');
            }
        }

        function rebuildSelectWithGroups(selectElement, groups, selectedValue) {
            if (!selectElement) {
                return;
            }

            destroySelect2(selectElement);
            selectElement.innerHTML = '';

            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = '-- pilih variabel --';
            selectElement.appendChild(placeholder);

            groups.forEach((group) => {
                const optgroup = document.createElement('optgroup');
                optgroup.label = group.label;
                group.options.forEach((option) => {
                    const opt = document.createElement('option');
                    opt.value = option.value;
                    opt.textContent = option.label;
                    optgroup.appendChild(opt);
                });
                selectElement.appendChild(optgroup);
            });

            const fallbackValue = normalizeString(selectedValue);
            if (fallbackValue !== '') {
                selectElement.value = fallbackValue;
            } else {
                selectElement.value = '';
            }

            selectElement.classList.add('select2');
            selectElement.setAttribute('data-minimum-results-for-search', 'Infinity');
            initSelect2(selectElement);
        }

        function refreshBuilderModeState() {
            state.builderMode = normalizeString(refs.ruleBuilderMode?.value || 'BASIC').toUpperCase() === 'ADVANCED'
                ? 'ADVANCED'
                : 'BASIC';
        }

        function getSelectedComponentName() {
            if (!refs.actionCodeInput) {
                return '';
            }

            const selected = refs.actionCodeInput.options[refs.actionCodeInput.selectedIndex];
            return selected?.dataset?.componentName || '';
        }

        function refreshTargetContext() {
            const code = normalizeString(refs.actionCodeInput?.value || '');
            const componentName = getSelectedComponentName();
            state.targetContext = guidance.resolveTargetContext(code, componentName);

            if (refs.targetContextGuidance) {
                refs.targetContextGuidance.textContent = guidance.getInlineGuidance(
                    state.targetContext,
                    state.builderMode
                );
            }

            if (refs.inlineActionGuidance) {
                refs.inlineActionGuidance.textContent = guidance.getInlineGuidance(
                    state.targetContext,
                    state.builderMode
                );
            }
        }

        function buildConditionFieldGroups(selectedField) {
            return guidance.getConditionFieldGroups(state.targetContext, state.builderMode, selectedField);
        }

        function buildActionVariableGroups(selectedValue) {
            return guidance.getActionVariableGroups(state.targetContext, state.builderMode, selectedValue);
        }

        function syncApplyTemplateButtonState() {
            if (!refs.applyRuleTemplateBtn || !refs.ruleTemplateSelect) {
                return;
            }

            const hasTemplate = normalizeString(refs.ruleTemplateSelect.value) !== '';
            refs.applyRuleTemplateBtn.disabled = !hasTemplate;
            refs.applyRuleTemplateBtn.setAttribute('aria-disabled', hasTemplate ? 'false' : 'true');
            refs.applyRuleTemplateBtn.title = hasTemplate
                ? 'Terapkan template ke formulir aturan'
                : 'Pilih template dulu';
        }

        function renderTemplateDropdown() {
            if (!refs.ruleTemplateSelect) {
                return;
            }

            const selectedValue = normalizeString(refs.ruleTemplateSelect.value);
            const templates = guidance.getTemplateOptions(state.targetContext);

            destroySelect2(refs.ruleTemplateSelect);
            refs.ruleTemplateSelect.innerHTML = '<option value="">-- pilih template --</option>';

            templates.forEach((template) => {
                const option = document.createElement('option');
                option.value = template.id;
                option.textContent = template.profile === state.targetContext.id
                    ? `${template.label} (Rekomendasi)`
                    : template.label;
                refs.ruleTemplateSelect.appendChild(option);
            });

            refs.ruleTemplateSelect.value = selectedValue;
            refs.ruleTemplateSelect.classList.add('select2');
            initSelect2(refs.ruleTemplateSelect);
            syncApplyTemplateButtonState();
        }

        function createConditionRow() {
            const template = document.getElementById('conditionRowTemplate');
            return template.content.firstElementChild.cloneNode(true);
        }

        function createConditionGroup() {
            const template = document.getElementById('conditionGroupTemplate');
            return template.content.firstElementChild.cloneNode(true);
        }

        function populateConditionFieldSelect(selectElement, value) {
            const groups = buildConditionFieldGroups(value);
            rebuildSelectWithGroups(selectElement, groups, value);
        }

        function resolveConditionValueInputConfig(field) {
            const normalizedField = normalizeString(field);
            const configuredOptions = guidance.getConditionValueOptions?.(normalizedField) || [];
            const fallbackOptions = CONDITION_VALUE_FALLBACK_OPTIONS[normalizedField] || [];
            const optionSource = configuredOptions.length > 0 ? configuredOptions : fallbackOptions;
            const metadata = guidance.getVariableMetadata?.(normalizedField);

            if (optionSource.length > 0) {
                return {
                    type: 'select',
                    options: optionSource,
                    placeholder: '-- pilih nilai --',
                };
            }

            if (BOOLEAN_CONDITION_FIELDS.has(normalizedField)) {
                return {
                    type: 'select',
                    options: [
                        { value: 'true', label: 'Ya' },
                        { value: 'false', label: 'Tidak' },
                    ],
                    placeholder: '-- pilih nilai --',
                };
            }

            if (DATE_CONDITION_FIELDS.has(normalizedField) || metadata?.type === 'date') {
                return {
                    type: 'date',
                    placeholder: 'Pilih tanggal',
                };
            }

            if (
                NUMERIC_CONDITION_FIELDS.has(normalizedField) ||
                metadata?.type === 'numeric' ||
                normalizedField.startsWith('rates.') ||
                normalizedField.startsWith('components.')
            ) {
                return {
                    type: 'number',
                    placeholder: 'Isi angka',
                };
            }

            return {
                type: 'text',
                placeholder: 'Isi nilai',
            };
        }

        function getConditionFieldValue(row) {
            const fieldSelect = row?.querySelector('.field');
            if (!fieldSelect) {
                return '';
            }

            if (window.jQuery && typeof window.jQuery.fn.select2 === 'function') {
                return normalizeString(window.jQuery(fieldSelect).val());
            }

            return normalizeString(fieldSelect.value);
        }

        function buildConditionValueElement(config, value) {
            if (config.type === 'select') {
                const select = document.createElement('select');
                select.className = 'value custom-select select2 condition-value-select';
                select.setAttribute('data-minimum-results-for-search', config.options.length > 8 ? '0' : 'Infinity');

                const placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = config.placeholder || '-- pilih nilai --';
                select.appendChild(placeholder);

                config.options.forEach((option) => {
                    const item = document.createElement('option');
                    item.value = option.value;
                    item.textContent = option.label || option.value;
                    select.appendChild(item);
                });

                select.value = normalizeString(value);
                return select;
            }

            const input = document.createElement('input');
            input.className = 'value form-control';
            input.type = config.type === 'date' ? 'date' : (config.type === 'number' ? 'number' : 'text');
            input.placeholder = config.placeholder || 'Isi nilai';

            if (config.type === 'number') {
                input.step = 'any';
            }

            input.value = Array.isArray(value) ? value.join(', ') : (value ?? '');
            return input;
        }

        function bindConditionValueEvents(element) {
            element.addEventListener('input', updatePreview);
            element.addEventListener('change', updatePreview);
        }

        function renderConditionValueInput(row, value) {
            const field = getConditionFieldValue(row);
            const currentValue = value ?? row.querySelector('.value')?.value ?? '';
            const currentElement = row.querySelector('.value');
            const config = resolveConditionValueInputConfig(field);
            const nextElement = buildConditionValueElement(config, currentValue);
            nextElement.dataset.conditionField = field;

            if (currentElement) {
                if (currentElement.tagName === 'SELECT') {
                    destroySelect2(currentElement);
                }
                currentElement.replaceWith(nextElement);
            }

            bindConditionValueEvents(nextElement);
            if (nextElement.tagName === 'SELECT') {
                initSelect2(nextElement);
            }
        }

        function bindConditionRowEvents(row) {
            row.querySelector('.remove-condition')?.addEventListener('click', function () {
                row.remove();
                updatePreview();
            });

            const fieldSelect = row.querySelector('.field');
            const handleFieldChange = function () {
                window.setTimeout(() => {
                    renderConditionValueInput(row, '');
                    updatePreview();
                }, 0);
            };

            fieldSelect?.addEventListener('change', handleFieldChange);
            if (window.jQuery && fieldSelect) {
                window.jQuery(fieldSelect).on('select2:select', handleFieldChange);
            }

            fieldSelect?.addEventListener('input', function () {
                renderConditionValueInput(row, '');
                updatePreview();
            });

            row.querySelector('.operator')?.addEventListener('change', updatePreview);
        }

        function appendCondition(targetContainer, data) {
            const row = createConditionRow();
            targetContainer.appendChild(row);
            bindConditionRowEvents(row);

            const fieldSelect = row.querySelector('.field');
            const selectedField = data?.field || '';
            populateConditionFieldSelect(fieldSelect, selectedField);

            if (selectedField) {
                fieldSelect.value = selectedField;
            }

            row.querySelector('.operator').value = data?.operator || '==';
            renderConditionValueInput(row, data?.value);

            initSelect2(row);
            updatePreview();
        }

        function bindConditionGroupEvents(group) {
            const childrenContainer = group.querySelector('.group-children');
            const addGroupInsideButton = group.querySelector('.add-group-inside');

            group.querySelector('.add-condition-inside')?.addEventListener('click', function () {
                appendCondition(childrenContainer);
            });

            addGroupInsideButton?.addEventListener('click', function () {
                const appendedGroup = appendGroup(childrenContainer);
                if (!appendedGroup) {
                alert(`Maksimal ${MAX_CONDITION_GROUP_DEPTH} tingkat kelompok kondisi.`);
                }
            });

            group.querySelector('.remove-group')?.addEventListener('click', function () {
                group.remove();
                updatePreview();
            });

            group.querySelector('.group-type')?.addEventListener('change', updatePreview);
        }

        function resolveGroupDepthByContainer(targetContainer) {
            if (!targetContainer || !(targetContainer instanceof Element)) {
                return 1;
            }

            const parentGroup = targetContainer.closest('.condition-group');
            if (!parentGroup) {
                return 1;
            }

            const parentDepth = Number(parentGroup.dataset.groupDepth || 1);
            return Number.isFinite(parentDepth) ? parentDepth + 1 : 2;
        }

        function applyGroupDepthState(group, groupDepth) {
            if (!group) {
                return;
            }

            group.dataset.groupDepth = String(groupDepth);
            const addGroupInsideButton = group.querySelector('.add-group-inside');
            if (!addGroupInsideButton) {
                return;
            }

            const canAddNestedGroup = groupDepth < MAX_CONDITION_GROUP_DEPTH;
            addGroupInsideButton.disabled = !canAddNestedGroup;
            addGroupInsideButton.setAttribute('aria-disabled', canAddNestedGroup ? 'false' : 'true');
            addGroupInsideButton.title = canAddNestedGroup
                ? 'Tambah group di dalam group ini'
                : `Maksimal ${MAX_CONDITION_GROUP_DEPTH} tingkat kelompok`;
        }

        function appendGroup(targetContainer, data) {
            const groupDepth = resolveGroupDepthByContainer(targetContainer);
            if (groupDepth > MAX_CONDITION_GROUP_DEPTH) {
                return null;
            }

            const group = createConditionGroup();
            targetContainer.appendChild(group);
            applyGroupDepthState(group, groupDepth);
            bindConditionGroupEvents(group);

            if (data) {
                group.querySelector('.group-type').value = data.type || 'AND';
                const children = group.querySelector('.group-children');
                (data.rules || []).forEach((node) => hydrateConditionNode(children, node));
            }

            initSelect2(group);
            updatePreview();
            return group;
        }

        function hydrateConditionNode(targetContainer, node) {
            if (node && Array.isArray(node.rules)) {
                appendGroup(targetContainer, node);
                return;
            }

            appendCondition(targetContainer, node);
        }

        function refreshAllConditionFieldOptions() {
            const fieldSelects = refs.conditionsRoot?.querySelectorAll('.condition-row .field') || [];
            fieldSelects.forEach((selectElement) => {
                const currentValue = normalizeString(selectElement.value);
                populateConditionFieldSelect(selectElement, currentValue);
                if (currentValue) {
                    selectElement.value = currentValue;
                }
                renderConditionValueInput(selectElement.closest('.condition-row'));
            });
        }

        function createActionComponentRow() {
            const template = document.getElementById('actionComponentTemplate');
            return template.content.firstElementChild.cloneNode(true);
        }

        function syncActionTypeMenuSelection(row, selectedType) {
            if (!row) {
                return;
            }

            const normalizedType = normalizeString(selectedType);
            row.querySelectorAll('.action-type-item').forEach((item) => {
                const isSelected = normalizeString(item.dataset.actionType) === normalizedType;
                item.classList.toggle('is-selected', isSelected);
                item.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            });
        }

        function syncActionValueMenuSelection(menuElement, selectedValue) {
            if (!menuElement) {
                return;
            }

            const normalizedValue = normalizeString(selectedValue);
            menuElement.querySelectorAll('.action-value-item').forEach((item) => {
                const isSelected = normalizeString(item.dataset.actionValue) === normalizedValue;
                item.classList.toggle('is-selected', isSelected);
                item.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            });
        }

        function renderActionValueMenu(row, type, selectedValue) {
            const menuElement = row.querySelector('.action-value-menu');
            const valueToggleElement = row.querySelector('.action-value-toggle');
            const valueDropdownElement = row.querySelector('.action-value-dropdown');
            const numberElement = row.querySelector('.action-piece-number');
            const rawElement = row.querySelector('.action-piece-raw');
            const fixedElement = row.querySelector('.action-piece-fixed');

            [valueDropdownElement, numberElement, rawElement, fixedElement].forEach((element) => {
                element.classList.add('d-none');
            });

            if (type === 'NUMBER') {
                numberElement.classList.remove('d-none');
                numberElement.value = selectedValue !== undefined ? selectedValue : '';
                row.dataset.value = normalizeString(numberElement.value);
                return;
            }

            if (type === 'RAW_TEXT') {
                rawElement.classList.remove('d-none');
                rawElement.value = selectedValue !== undefined ? selectedValue : '';
                row.dataset.value = normalizeString(rawElement.value);
                return;
            }

            if (type === 'OPEN_PAREN' || type === 'CLOSE_PAREN') {
                const fixedValue = type === 'OPEN_PAREN' ? '(' : ')';
                fixedElement.textContent = `Nilai tetap: ${fixedValue}`;
                fixedElement.classList.remove('d-none');
                row.dataset.value = fixedValue;
                return;
            }

            valueDropdownElement.classList.remove('d-none');
            menuElement.innerHTML = '';

            if (type === 'VARIABLE') {
                const groups = buildActionVariableGroups(selectedValue);
                groups.forEach((group) => {
                    const header = document.createElement('h6');
                    header.className = 'dropdown-header';
                    header.textContent = group.label;
                    menuElement.appendChild(header);

                    group.options.forEach((option) => {
                        const item = document.createElement('button');
                        item.type = 'button';
                        item.className = `dropdown-item action-value-item${option.discouraged ? ' is-discouraged' : ''}`;
                        item.dataset.actionValue = option.value;
                        item.textContent = option.label;
                        menuElement.appendChild(item);
                    });
                });
            } else {
                const options = STATIC_ACTION_VALUE_OPTIONS[type] || [];
                options.forEach((option) => {
                    const item = document.createElement('button');
                    item.type = 'button';
                    item.className = 'dropdown-item action-value-item';
                    item.dataset.actionValue = option.value;
                    item.textContent = option.label;
                    menuElement.appendChild(item);
                });
            }

            const options = Array.from(menuElement.querySelectorAll('.action-value-item'));
            const fallbackValue = options[0]?.dataset.actionValue || '';
            const finalValue = normalizeString(selectedValue) || fallbackValue;
            row.dataset.value = finalValue;
            valueToggleElement.textContent = finalValue
                ? `Nilai: ${type === 'VARIABLE' ? guidance.getVariableLabel(finalValue) : finalValue}`
                : 'Pilih Nilai';
            syncActionValueMenuSelection(menuElement, finalValue);
        }

        function applyActionRowType(row, type, value) {
            row.dataset.type = type;
            const typeLabel = ACTION_TYPE_LABEL[type] || type;
            row.querySelector('.action-type-toggle').textContent = `Tipe: ${typeLabel}`;
            syncActionTypeMenuSelection(row, type);
            renderActionValueMenu(row, type, value);
        }

        function getActionTokenFromRow(row) {
            const type = row.dataset.type || 'VARIABLE';

            if (type === 'NUMBER') {
                return normalizeString(row.querySelector('.action-piece-number').value);
            }
            if (type === 'RAW_TEXT') {
                return normalizeString(row.querySelector('.action-piece-raw').value);
            }

            return normalizeString(row.dataset.value);
        }

        // Menyusun token formula dari form aksi menjadi string formula yang dikirim ke backend.
        function composeActionFormula() {
            const rows = Array.from(refs.actionComponentsRoot?.querySelectorAll('.action-component-row') || []);
            const tokens = rows
                .map((row) => getActionTokenFromRow(row))
                .filter((token) => token !== '');

            return tokens
                .join(' ')
                .replace(/\(\s+/g, '(')
                .replace(/\s+\)/g, ')')
                .trim();
        }

        function bindActionComponentEvents(row) {
            row.querySelectorAll('.action-type-item').forEach((item) => {
                item.addEventListener('click', function () {
                    const selectedType = item.dataset.actionType || 'VARIABLE';
                    applyActionRowType(row, selectedType, '');
                    updatePreview();
                });
            });

            row.querySelector('.action-value-dropdown')?.addEventListener('show.bs.dropdown', function () {
                const menuElement = row.querySelector('.action-value-menu');
                if (menuElement) {
                    menuElement.scrollTop = 0;
                }
            });

            row.querySelector('.action-value-menu')?.addEventListener('click', function (event) {
                const target = event.target.closest('.action-value-item');
                if (!target) {
                    return;
                }

                const value = normalizeString(target.dataset.actionValue);
                row.dataset.value = value;
                row.querySelector('.action-value-toggle').textContent =
                    value ? `Nilai: ${guidance.getVariableLabel(value)}` : 'Pilih Nilai';
                syncActionValueMenuSelection(row.querySelector('.action-value-menu'), value);
                updatePreview();
            });

            row.querySelectorAll('.action-piece-number, .action-piece-raw').forEach((element) => {
                element.addEventListener('input', updatePreview);
                element.addEventListener('change', updatePreview);
            });

            row.querySelector('.remove-action-component')?.addEventListener('click', function () {
                row.remove();
                updatePreview();
            });
        }

        function appendActionComponent(initial) {
            const row = createActionComponentRow();
            refs.actionComponentsRoot.appendChild(row);
            bindActionComponentEvents(row);

            const type = initial?.type || 'VARIABLE';
            const value = initial?.value || '';
            applyActionRowType(row, type, value);
            updatePreview();
        }

        function refreshAllActionVariableMenus() {
            const rows = refs.actionComponentsRoot?.querySelectorAll('.action-component-row') || [];
            rows.forEach((row) => {
                const type = row.dataset.type || 'VARIABLE';
                if (type !== 'VARIABLE') {
                    return;
                }

                const currentValue = normalizeString(row.dataset.value);
                renderActionValueMenu(row, 'VARIABLE', currentValue);
            });
        }

        // Mengubah baris/group kondisi di UI menjadi struktur JSON definition.conditions.
        function serializeConditionContainer(container, type) {
            const children = Array.from(container.children);
            const rules = [];

            children.forEach((child) => {
                if (child.classList.contains('condition-row')) {
                    const field = normalizeString(child.querySelector('.field').value);
                    const operator = normalizeString(child.querySelector('.operator').value);
                    const valueRaw = child.querySelector('.value').value;

                    rules.push({
                        field,
                        operator,
                        value: parseValue(valueRaw, operator, field),
                    });
                    return;
                }

                if (child.classList.contains('condition-group')) {
                    const groupType = normalizeString(child.querySelector('.group-type').value || 'AND').toUpperCase();
                    const groupChildren = child.querySelector('.group-children');
                    rules.push({
                        type: groupType,
                        rules: serializeConditionContainer(groupChildren, groupType).rules,
                    });
                }
            });

            return {
                type,
                rules,
            };
        }

        function buildRulePayload() {
            refreshBuilderModeState();
            refreshTargetContext();

            return {
                name: normalizeString(refs.ruleNameInput?.value),
                description: normalizeString(refs.ruleDescriptionInput?.value),
                definition: {
                    conditions: serializeConditionContainer(refs.conditionsRoot, 'AND'),
                    meta: {
                        description: normalizeString(refs.ruleDescriptionInput?.value),
                        priority: normalizeString(refs.rulePriorityInput?.value || 'NORMAL').toUpperCase(),
                        effective_date: normalizeString(refs.effectiveDateInput?.value) || null,
                        end_date: normalizeString(refs.endDateModeInput?.value) === 'DATE'
                            ? (normalizeString(refs.endDateInput?.value) || null)
                            : null,
                        builder_mode: state.builderMode,
                    },
                    action: {
                        type: normalizeString(refs.actionTypeInput?.value).toUpperCase(),
                        code: normalizeString(refs.actionCodeInput?.value).toUpperCase(),
                        formula: composeActionFormula(),
                    },
                },
            };
        }

        // Memvalidasi payload dasar di browser sebelum request simpan/simulasi dikirim.
        function validatePayload(payload) {
            if (!payload.name) {
                return 'Nama aturan wajib diisi.';
            }
            const effectiveDate = normalizeString(payload.definition.meta?.effective_date);
            const endDate = normalizeString(payload.definition.meta?.end_date);
            const wantsEndDate = normalizeString(refs.endDateModeInput?.value) === 'DATE';

            if (effectiveDate && Number.isNaN(Date.parse(effectiveDate))) {
                return 'Tanggal berlaku tidak valid.';
            }
            if (wantsEndDate && !endDate) {
                return 'Tanggal berakhir wajib diisi saat memilih batas akhir.';
            }
            if (endDate && Number.isNaN(Date.parse(endDate))) {
                return 'Tanggal berakhir tidak valid.';
            }
            if (effectiveDate && endDate && endDate < effectiveDate) {
                return 'Tanggal berakhir tidak boleh sebelum tanggal berlaku.';
            }
            if (!payload.definition.action.code) {
                return 'Komponen target wajib dipilih.';
            }
            if (!payload.definition.action.type) {
                return 'Tipe aksi wajib dipilih.';
            }
            if (!payload.definition.action.formula) {
                return 'Rumus wajib diisi.';
            }

            const validRuleCount = countValidLeafRules(payload.definition.conditions);
            if (validRuleCount < 1) {
                return 'Minimal harus ada 1 kondisi yang valid.';
            }

            const maxGroupDepth = getMaxConditionGroupDepth(payload.definition.conditions, 0);
            if (maxGroupDepth > MAX_CONDITION_GROUP_DEPTH) {
                return `Maksimal ${MAX_CONDITION_GROUP_DEPTH} tingkat kelompok kondisi.`;
            }

            return null;
        }

        function renderConfidence(confidence) {
            if (!refs.confidenceCard || !refs.confidenceText || !confidence) {
                return;
            }

            refs.confidenceCard.classList.remove(
                'confidence-neutral',
                'confidence-high',
                'confidence-medium',
                'confidence-low'
            );

            if (confidence.level === 'GREEN') {
                refs.confidenceCard.classList.add('confidence-high');
            } else if (confidence.level === 'YELLOW') {
                refs.confidenceCard.classList.add('confidence-medium');
            } else {
                refs.confidenceCard.classList.add('confidence-low');
            }

            refs.confidenceText.textContent = `${confidence.label} (${confidence.score}/100)`;
        }

        function renderSemanticWarnings(semantic) {
            state.latestSemantic = semantic;

            if (!refs.semanticValidationBox || !refs.semanticValidationList) {
                return;
            }

            const warnings = semantic?.warnings || [];
            refs.semanticValidationList.innerHTML = '';

            if (warnings.length === 0) {
                refs.semanticValidationBox.classList.add('d-none');
                if (refs.conditionSemanticHint) {
                    refs.conditionSemanticHint.textContent = 'Kondisi sudah selaras dengan komponen target.';
                }
                return;
            }

            refs.semanticValidationBox.classList.remove('d-none');
            warnings.forEach((warning) => {
                const item = document.createElement('li');
                const levelClass = warning.level === 'HIGH'
                    ? 'semantic-warning-high'
                    : (warning.level === 'MEDIUM' ? 'semantic-warning-medium' : 'semantic-warning-low');
                item.className = levelClass;
                item.textContent = warning.message;
                refs.semanticValidationList.appendChild(item);
            });

            const conditionWarnings = warnings.filter((item) => item.field === 'conditions');
            if (refs.conditionSemanticHint) {
                refs.conditionSemanticHint.textContent = conditionWarnings.length > 0
                    ? conditionWarnings[0].message
                    : 'Kondisi sudah cukup relevan untuk konteks target.';
            }
        }

        function updatePreview() {
            const payload = buildRulePayload();
            const formula = payload.definition.action.formula;
            const readableFormula = guidance.humanizeFormula(formula);
            const readableCondition = guidance.buildHumanReadableCondition(payload.definition.conditions);
            const readableRule = guidance.buildHumanReadableRule(payload, {
                targetName: getSelectedComponentName(),
            });
            if (refs.definitionInput) {
                refs.definitionInput.value = JSON.stringify(payload.definition);
            }
            if (refs.actionValueInput) {
                refs.actionValueInput.value = formula;
            }
            if (refs.actionConditionPreviewText) {
                refs.actionConditionPreviewText.textContent = readableCondition || 'Kondisi aturan belum lengkap.';
            }
            if (refs.actionFormulaPreviewText) {
                refs.actionFormulaPreviewText.textContent = formula || '-';
            }
            if (refs.actionFormulaReadableText) {
                refs.actionFormulaReadableText.textContent = readableRule || readableFormula || '-';
            }

            const conditionCount = countValidLeafRules(payload.definition.conditions);
            if (refs.matchCountEl) {
                refs.matchCountEl.textContent = String(conditionCount);
            }
            if (refs.actionCountEl) {
                refs.actionCountEl.textContent = formula ? '1' : '0';
            }

            const semantic = guidance.evaluateSemantic(payload, {
                targetContext: state.targetContext,
                mode: state.builderMode,
            });
            renderSemanticWarnings(semantic);
            renderConfidence(semantic.confidence);

            document.dispatchEvent(new CustomEvent('payroll-rule-builder:preview', {
                detail: {
                    payload,
                    readableFormula,
                    semantic,
                },
            }));
        }

        function toggleEndDateInput() {
            const shouldShow = normalizeString(refs.endDateModeInput?.value) === 'DATE';
            if (!refs.endDateInput) {
                return;
            }

            refs.endDateInput.classList.toggle('d-none', !shouldShow);
            refs.endDateInput.disabled = !shouldShow;

            if (!shouldShow) {
                refs.endDateInput.value = '';
            }

            syncPeriodDateConstraints();
        }

        function syncPeriodDateConstraints() {
            if (!refs.endDateInput) {
                return;
            }

            const effectiveDate = normalizeString(refs.effectiveDateInput?.value);
            if (effectiveDate) {
                refs.endDateInput.min = effectiveDate;
            } else {
                refs.endDateInput.removeAttribute('min');
            }
        }

        function bindEndDateModeEvents() {
            if (!refs.endDateModeInput) {
                return;
            }

            if (window.jQuery) {
                window.jQuery(refs.endDateModeInput).on('change.select2 select2:select', function () {
                    toggleEndDateInput();
                    updatePreview();
                });
            }
        }

        function pickTemplateTargetCode(template) {
            if (!template || !Array.isArray(template.recommendedTargetCodes)) {
                return '';
            }

            const availableCodes = Array.from(refs.actionCodeInput?.options || []).map((option) => option.value);
            return template.recommendedTargetCodes.find((code) => availableCodes.includes(code)) || '';
        }

        function applyTemplate() {
            const templateId = normalizeString(refs.ruleTemplateSelect?.value);
            if (!templateId) {
                return;
            }

            const template = guidance.getTemplateById(templateId);
            if (!template) {
                alert('Template tidak ditemukan.');
                return;
            }

            const targetCode = pickTemplateTargetCode(template);
            if (targetCode) {
                refs.actionCodeInput.value = targetCode;
                syncSelect2Value(refs.actionCodeInput);
            }

            if (refs.ruleNameInput) {
                refs.ruleNameInput.value = template.name || refs.ruleNameInput.value;
            }
            if (refs.ruleDescriptionInput) {
                refs.ruleDescriptionInput.value = template.description || refs.ruleDescriptionInput.value;
            }
            if (refs.actionTypeInput) {
                refs.actionTypeInput.value = template.actionType || 'SET_COMPONENT';
                syncSelect2Value(refs.actionTypeInput);
            }

            refs.conditionsRoot.innerHTML = '';
            (template.conditions?.rules || []).forEach((node) => hydrateConditionNode(refs.conditionsRoot, node));
            if ((template.conditions?.rules || []).length === 0) {
                appendCondition(refs.conditionsRoot);
            }

            refs.actionComponentsRoot.innerHTML = '';
            const tokens = tokenizeActionFormula(template.formula);
            if (tokens.length === 0) {
                appendActionComponent({ type: 'VARIABLE' });
            } else {
                tokens.forEach((token) => appendActionComponent(token));
            }

            refreshTargetContext();
            refreshAllConditionFieldOptions();
            refreshAllActionVariableMenus();
            updatePreview();
        }

        function hydrateInitialForm() {
            if (mode === 'create') {
                appendCondition(refs.conditionsRoot);
                appendActionComponent({ type: 'VARIABLE' });
                return;
            }

            const definition = initialRule.definition || {};
            const meta = definition.meta || {};
            const action = definition.action || {};

            if (refs.ruleNameInput) {
                refs.ruleNameInput.value = initialRule.name || '';
            }
            if (refs.ruleDescriptionInput) {
                refs.ruleDescriptionInput.value = meta.description || initialRule.description || '';
            }
            if (refs.rulePriorityInput) {
                refs.rulePriorityInput.value = meta.priority || 'NORMAL';
                syncSelect2Value(refs.rulePriorityInput);
            }
            if (refs.effectiveDateInput) {
                refs.effectiveDateInput.value = meta.effective_date || '';
            }
            if (refs.endDateModeInput) {
                refs.endDateModeInput.value = meta.end_date ? 'DATE' : 'NONE';
                syncSelect2Value(refs.endDateModeInput);
            }
            if (refs.endDateInput) {
                refs.endDateInput.value = meta.end_date || '';
            }
            if (refs.actionCodeInput) {
                refs.actionCodeInput.value = action.code || '';
                syncSelect2Value(refs.actionCodeInput);
            }
            if (refs.actionTypeInput) {
                refs.actionTypeInput.value = action.type || 'SET_COMPONENT';
                syncSelect2Value(refs.actionTypeInput);
            }
            if (refs.ruleBuilderMode) {
                refs.ruleBuilderMode.value = normalizeString(meta.builder_mode).toUpperCase() === 'ADVANCED'
                    ? 'ADVANCED'
                    : 'BASIC';
                syncSelect2Value(refs.ruleBuilderMode);
            }

            toggleEndDateInput();
            refreshBuilderModeState();
            refreshTargetContext();

            refs.conditionsRoot.innerHTML = '';
            const rootConditions = definition.conditions;
            if (rootConditions && Array.isArray(rootConditions.rules) && rootConditions.rules.length > 0) {
                rootConditions.rules.forEach((node) => hydrateConditionNode(refs.conditionsRoot, node));
            } else if (Array.isArray(rootConditions) && rootConditions.length > 0) {
                rootConditions.forEach((node) => hydrateConditionNode(refs.conditionsRoot, node));
            } else {
                appendCondition(refs.conditionsRoot);
            }

            refs.actionComponentsRoot.innerHTML = '';
            const actionTokens = tokenizeActionFormula(action.formula || '');
            if (actionTokens.length > 0) {
                actionTokens.forEach((token) => appendActionComponent(token));
            } else {
                appendActionComponent({ type: 'VARIABLE' });
            }

            fillExistingValue('existingRuleName', initialRule.name || '-');
            fillExistingValue('existingRuleDescription', meta.description || initialRule.description || '-');
            fillExistingValue('existingRulePriority', meta.priority || 'NORMAL');
            fillExistingValue('existingEffectiveDate', meta.effective_date || '-');
            fillExistingValue('existingEndDate', meta.end_date || 'Tidak ada batas');
            fillExistingValue('existingActionCode', action.code || '-');
            fillExistingValue('existingActionType', action.type || '-');
            fillExistingValue('existingActionFormula', action.formula || '-');
            fillExistingValue('existingConditionSummary', guidance.buildHumanReadableRule({
                definition: {
                    conditions: definition.conditions || { type: 'AND', rules: [] },
                    action: {
                        type: action.type || '-',
                        code: action.code || '-',
                        formula: action.formula || '-',
                    },
                },
            }));
        }

        function formatStoredValue(value) {
            if (Array.isArray(value)) {
                return value.join(', ');
            }
            if (value === null || value === undefined || value === '') {
                return '-';
            }
            return String(value);
        }

        function fillExistingValue(id, value) {
            const element = document.getElementById(id);
            if (element) {
                element.textContent = formatStoredValue(value);
            }
        }

        function shouldProceedOnLowConfidence() {
            const semantic = state.latestSemantic;
            if (!semantic || semantic.confidence.level !== 'RED') {
                return true;
            }

            return window.confirm(
                'Aturan ini terdeteksi berpotensi tidak valid secara bisnis penggajian.\n\nTetap lanjutkan simpan?'
            );
        }

        function setSimulationLoadingState(isLoading) {
            if (!refs.btnRunSim) {
                return;
            }

            if (!refs.btnRunSim.dataset.defaultHtml) {
                refs.btnRunSim.dataset.defaultHtml = refs.btnRunSim.innerHTML;
            }

            refs.btnRunSim.disabled = isLoading;
            refs.btnRunSim.classList.toggle('is-loading', isLoading);
            refs.btnRunSim.setAttribute('aria-busy', isLoading ? 'true' : 'false');
            refs.btnRunSim.innerHTML = isLoading
                ? '<i class="fas fa-spinner fa-spin"></i> Memproses Simulasi...'
                : refs.btnRunSim.dataset.defaultHtml;

            if (isLoading) {
                if (refs.simSyntaxText) {
                    refs.simSyntaxText.textContent = 'Simulasi sedang diproses...';
                }
                if (refs.simMetaInfo) {
                    refs.simMetaInfo.textContent = 'Memuat data contoh dan menjalankan aturan. Mohon tunggu...';
                }
            }
        }

        async function submitCreate() {
            const payload = buildRulePayload();
            const error = validatePayload(payload);

            if (error) {
                alert(error);
                return;
            }

            if (!shouldProceedOnLowConfidence()) {
                return;
            }

            refs.btnSaveRule.disabled = true;

            try {
                const response = await fetch(config.api.storeUrl, {
                    method: 'POST',
                    headers: jsonRequestHeaders(),
                    credentials: 'same-origin',
                    body: JSON.stringify(payload),
                });

                const result = await readJsonResponse(response);
                if (!response.ok) {
                    if (handleSessionFailure(response)) {
                        return;
                    }

                    const message = extractApiErrorMessage(result, 'Gagal menyimpan aturan');
                    const duplicateRule = result?.duplicate_rule;

                    if (response.status === 422 && duplicateRule?.recommended_url) {
                        const duplicateName = duplicateRule.rule_name || '-';
                        const duplicateVersion = duplicateRule.version || '-';
                        const confirmMessage =
                            `${message}\n\n` +
                            `Aturan yang sudah ada: ${duplicateName} (versi ${duplicateVersion}).\n` +
                            'Buka aturan yang sudah ada sekarang untuk proses pembuatan versi?';

                        if (window.confirm(confirmMessage)) {
                            window.location.href = duplicateRule.recommended_url;
                            return;
                        }
                    }

                    alert(message);
                    return;
                }

                alert(result.message || 'Aturan berhasil disimpan dan diajukan untuk persetujuan');
                window.location.href = config.redirect.rulesIndexUrl;
            } catch (errorObject) {
                console.error(errorObject);
                alert('Terjadi kesalahan saat menyimpan aturan');
            } finally {
                refs.btnSaveRule.disabled = false;
            }
        }

        async function submitEdit(submitAfterSave) {
            const payload = buildRulePayload();
            const error = validatePayload(payload);

            if (error) {
                alert(error);
                return;
            }

            if (!shouldProceedOnLowConfidence()) {
                return;
            }

            const activeButton = submitAfterSave ? refs.btnSubmitDraft : refs.btnSaveDraft;
            refs.btnSaveDraft.disabled = true;
            refs.btnSubmitDraft.disabled = true;

            try {
                const response = await fetch(config.api.updateUrl, {
                    method: 'PUT',
                    headers: jsonRequestHeaders(),
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        ...payload,
                        submit_after_save: submitAfterSave,
                    }),
                });

                const result = await readJsonResponse(response);
                if (!response.ok) {
                    if (handleSessionFailure(response)) {
                        return;
                    }

                    alert(extractApiErrorMessage(result, 'Gagal menyimpan draft aturan'));
                    return;
                }

                alert(result.message || 'Draft berhasil disimpan');
                window.location.href = result.redirect_url || config.redirect.showUrl;
            } catch (errorObject) {
                console.error(errorObject);
                alert('Terjadi kesalahan saat menyimpan draft');
            } finally {
                activeButton.disabled = false;
                refs.btnSaveDraft.disabled = false;
                refs.btnSubmitDraft.disabled = false;
            }
        }

        // untuk menjalankan simulasi
        async function runSimulation() {
            const payload = buildRulePayload();
            const error = validatePayload(payload);
            if (error) {
                alert(error);
                return;
            }

            setSimulationLoadingState(true);

            try {
                const response = await fetch(config.api.simulateUrl, {
                    method: 'POST',
                    headers: jsonRequestHeaders(),
                    credentials: 'same-origin',
                    body: JSON.stringify({ definition: payload.definition }),
                });

                const result = await readJsonResponse(response);
                if (!response.ok) {
                    if (handleSessionFailure(response)) {
                        return;
                    }

                    throw new Error(result.message || 'Simulasi gagal dijalankan');
                }

                const totalSamples = Number(result?.simulation?.total_samples || 0);
                const matchCount = Number(result?.simulation?.matched_samples || 0);
                const notMatchedCount = Number(result?.simulation?.not_matched_samples || 0);
                const actionCount = Number(result?.simulation?.action_count || 0);
                const targetCode = result?.simulation?.target_code || '-';
                const engineMode = result?.simulation?.engine_mode || '-';

                if (refs.simSyntaxText) {
                    refs.simSyntaxText.textContent = 'Simulasi berhasil dijalankan tanpa kesalahan.';
                }
                if (refs.matchCountEl) {
                    refs.matchCountEl.textContent = String(matchCount);
                }
                if (refs.actionCountEl) {
                    refs.actionCountEl.textContent = String(actionCount);
                }
                if (refs.simMetaInfo) {
                    refs.simMetaInfo.textContent =
                        `Status simulasi: ${matchCount}/${totalSamples} contoh memenuhi aturan, ` +
                        `${notMatchedCount} tidak memenuhi - Target ${targetCode} - Mode ${engineMode}`;
                }

                document.dispatchEvent(new CustomEvent('payroll-rule-builder:simulation', {
                    detail: {
                        payload,
                        result,
                    },
                }));
            } catch (errorObject) {
                if (refs.simSyntaxText) {
                    refs.simSyntaxText.textContent = 'Simulasi gagal dijalankan.';
                }
                if (refs.simMetaInfo) {
                    refs.simMetaInfo.textContent = `Kesalahan: ${errorObject.message}`;
                }
                alert(errorObject.message);
            } finally {
                setSimulationLoadingState(false);
            }
        }

        function bindEvents() {
            refs.addRootConditionBtn?.addEventListener('click', function () {
                appendCondition(refs.conditionsRoot);
            });

            refs.addRootGroupBtn?.addEventListener('click', function () {
                appendGroup(refs.conditionsRoot);
            });

            refs.addActionComponentMenu?.addEventListener('click', function (event) {
                const target = event.target.closest('.add-action-component-item');
                if (!target) {
                    return;
                }

                const selectedType = target.dataset.actionType || 'VARIABLE';
                appendActionComponent({ type: selectedType });
            });

            [
                refs.ruleNameInput,
                refs.ruleDescriptionInput,
                refs.rulePriorityInput,
                refs.effectiveDateInput,
                refs.endDateModeInput,
                refs.endDateInput,
                refs.actionCodeInput,
                refs.actionTypeInput,
            ].forEach((element) => {
                element?.addEventListener('input', updatePreview);
                element?.addEventListener('change', function () {
                    if (element === refs.effectiveDateInput) {
                        syncPeriodDateConstraints();
                    }
                    if (element === refs.endDateModeInput) {
                        toggleEndDateInput();
                    }
                    if (element === refs.actionCodeInput) {
                        refreshTargetContext();
                        renderTemplateDropdown();
                        refreshAllConditionFieldOptions();
                        refreshAllActionVariableMenus();
                    }
                    updatePreview();
                });
            });

            refs.ruleBuilderMode?.addEventListener('change', function () {
                refreshBuilderModeState();
                refreshTargetContext();
                renderTemplateDropdown();
                refreshAllConditionFieldOptions();
                refreshAllActionVariableMenus();
                updatePreview();
            });

            refs.ruleTemplateSelect?.addEventListener('change', syncApplyTemplateButtonState);
            refs.applyRuleTemplateBtn?.addEventListener('click', applyTemplate);
            refs.btnRunSim?.addEventListener('click', runSimulation);
            bindEndDateModeEvents();

            if (mode === 'create') {
                refs.btnSaveRule?.addEventListener('click', submitCreate);
            } else {
                refs.btnSaveDraft?.addEventListener('click', function () {
                    submitEdit(false);
                });
                refs.btnSubmitDraft?.addEventListener('click', function () {
                    submitEdit(true);
                });
            }
        }

        function init() {
            initSelect2(document);
            refreshBuilderModeState();
            refreshTargetContext();
            renderTemplateDropdown();
            hydrateInitialForm();
            toggleEndDateInput();
            refreshAllConditionFieldOptions();
            refreshAllActionVariableMenus();
            bindEvents();
            updatePreview();
        }

        return {
            init,
        };
    }

    window.createPayrollRuleBuilder = createPayrollRuleBuilder;
})(window, document);
