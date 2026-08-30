(function (window) {
    'use strict';

    const CATEGORY_META = {
        EMPLOYMENT: { label: 'Data Karyawan', order: 1 },
        ATTENDANCE: { label: 'Kehadiran', order: 2 },
        PAYROLL: { label: 'Gaji', order: 3 },
        RATE: { label: 'Tarif', order: 4 },
        DEDUCTION: { label: 'Potongan', order: 5 },
        TAX: { label: 'Pajak', order: 6 },
        ALLOWANCE: { label: 'Tunjangan', order: 7 },
    };

    const VARIABLE_REGISTRY = [
        {
            key: 'employee.status',
            label: 'Status Karyawan',
            category: 'EMPLOYMENT',
            targets: ['GENERAL', 'THR', 'ALLOWANCE', 'TAX'],
        },
        {
            key: 'employee.contract_type',
            label: 'Tipe Kontrak',
            category: 'EMPLOYMENT',
            targets: ['GENERAL', 'THR', 'ALLOWANCE'],
        },
        {
            key: 'employee.grade',
            label: 'Grade Karyawan',
            category: 'EMPLOYMENT',
            targets: ['GENERAL', 'ALLOWANCE', 'TAX'],
        },
        {
            key: 'employee.join_date',
            label: 'Tanggal Bergabung',
            category: 'EMPLOYMENT',
            targets: ['GENERAL', 'THR'],
        },
        {
            key: 'employee.years_of_service',
            label: 'Masa Kerja (Tahun)',
            category: 'EMPLOYMENT',
            targets: ['GENERAL', 'THR', 'ALLOWANCE'],
        },
        {
            key: 'employee.basic_salary',
            label: 'Gaji Pokok Karyawan',
            category: 'PAYROLL',
            targets: ['GENERAL', 'THR', 'ALLOWANCE', 'TAX'],
        },
        {
            key: 'attendance.days_present',
            label: 'Jumlah Hari Hadir',
            category: 'ATTENDANCE',
            targets: ['GENERAL', 'OVERTIME', 'ABSENCE_DEDUCTION', 'ALLOWANCE'],
        },
        {
            key: 'attendance.work_hours',
            label: 'Jumlah Jam Hadir',
            category: 'ATTENDANCE',
            targets: ['GENERAL', 'OVERTIME', 'ALLOWANCE'],
        },
        {
            key: 'attendance.days_absent',
            label: 'Jumlah Hari Absen',
            category: 'ATTENDANCE',
            targets: ['GENERAL', 'ABSENCE_DEDUCTION'],
        },
        {
            key: 'attendance.late_minutes',
            label: 'Total Menit Terlambat',
            category: 'ATTENDANCE',
            targets: ['GENERAL', 'ABSENCE_DEDUCTION'],
        },
        {
            key: 'attendance.overtime_hours',
            label: 'Jumlah Jam Lembur',
            category: 'ATTENDANCE',
            targets: ['GENERAL', 'OVERTIME'],
        },
        {
            key: 'attendance.overtime_minutes',
            label: 'Jumlah Menit Lembur',
            category: 'ATTENDANCE',
            targets: ['GENERAL', 'OVERTIME'],
        },
        {
            key: 'attendance.unpaid_leave_days',
            label: 'Hari Cuti Tanpa Bayar',
            category: 'DEDUCTION',
            targets: ['GENERAL', 'ABSENCE_DEDUCTION'],
        },
        {
            key: 'components.BASIC_SALARY',
            label: 'Gaji Pokok Karyawan',
            category: 'PAYROLL',
            targets: ['GENERAL', 'THR', 'ALLOWANCE', 'TAX'],
            hideFromBuilder: true,
        },
        {
            key: 'components.OVERTIME_PAY',
            label: 'Nilai Upah Lembur',
            category: 'ALLOWANCE',
            targets: ['GENERAL', 'OVERTIME', 'TAX'],
        },
        {
            key: 'components.TH_R',
            label: 'Nilai THR',
            category: 'ALLOWANCE',
            targets: ['GENERAL', 'THR', 'TAX'],
            hideFromBuilder: true,
        },
        {
            key: 'components.THR',
            label: 'Nilai THR',
            category: 'ALLOWANCE',
            targets: ['GENERAL', 'THR', 'TAX'],
        },
        {
            key: 'rates.overtime_per_hour',
            label: 'Tarif Lembur per Jam',
            category: 'RATE',
            targets: ['GENERAL', 'OVERTIME'],
        },
        {
            key: 'rates.overtime_per_minute',
            label: 'Tarif Lembur per Menit',
            category: 'RATE',
            targets: ['GENERAL', 'OVERTIME'],
        },
        {
            key: 'rates.late_deduction_per_minute',
            label: 'Potongan Telat per Menit',
            category: 'RATE',
            targets: ['GENERAL', 'ABSENCE_DEDUCTION'],
        },
        {
            key: 'rates.unpaid_leave_per_day',
            label: 'Potongan Cuti Tanpa Bayar per Hari',
            category: 'RATE',
            targets: ['GENERAL', 'ABSENCE_DEDUCTION'],
        },
        {
            key: 'rates.tax_flat_amount',
            label: 'Nominal Pajak Flat',
            category: 'RATE',
            targets: ['GENERAL', 'TAX'],
        },
    ];

    const TARGET_PROFILE_REGISTRY = {
        OVERTIME: {
            id: 'OVERTIME',
            label: 'Upah Lembur',
            keywords: ['overtime', 'lembur', 'ovt'],
            allowedCategories: ['ATTENDANCE', 'PAYROLL', 'ALLOWANCE'],
            discouragedCategories: ['DEDUCTION', 'TAX'],
            requiredAny: [
                'attendance.overtime_hours',
                'attendance.overtime_minutes',
                'rates.overtime_per_hour',
                'rates.overtime_per_minute',
            ],
            invalidPairs: [
                ['attendance.days_present', 'attendance.unpaid_leave_days'],
                ['attendance.late_minutes', 'rates.unpaid_leave_per_day'],
            ],
            guidance:
                'Komponen lembur biasanya memakai jam/menit lembur dan tarif lembur. Hindari variabel cuti tanpa bayar untuk rumus lembur.',
        },
        THR: {
            id: 'THR',
            label: 'THR',
            keywords: ['thr', 'th_r', 'hari raya', 'bonus religi'],
            allowedCategories: ['EMPLOYMENT', 'PAYROLL', 'ALLOWANCE'],
            discouragedCategories: ['ATTENDANCE', 'DEDUCTION', 'TAX'],
            requiredAny: ['employee.basic_salary', 'employee.status', 'employee.years_of_service'],
            invalidPairs: [
                ['attendance.days_absent', 'rates.overtime_per_hour'],
                ['attendance.unpaid_leave_days', 'attendance.overtime_hours'],
            ],
            guidance:
                'Komponen THR umumnya dihitung dari gaji pokok, status, dan masa kerja. Variabel kehadiran harian biasanya tidak dominan.',
        },
        ABSENCE_DEDUCTION: {
            id: 'ABSENCE_DEDUCTION',
            label: 'Potongan Kehadiran',
            keywords: ['potong', 'potongan', 'absen', 'deduction', 'late', 'terlambat'],
            allowedCategories: ['ATTENDANCE', 'DEDUCTION', 'PAYROLL'],
            discouragedCategories: ['ALLOWANCE', 'TAX'],
            requiredAny: [
                'attendance.days_absent',
                'attendance.late_minutes',
                'attendance.unpaid_leave_days',
                'rates.late_deduction_per_minute',
                'rates.unpaid_leave_per_day',
            ],
            invalidPairs: [['components.TH_R', 'attendance.days_absent']],
            guidance:
                'Potongan kehadiran biasanya menggunakan data absen, terlambat, atau cuti tanpa bayar beserta tarif potongan.',
        },
        TAX: {
            id: 'TAX',
            label: 'Pajak',
            keywords: ['tax', 'pph', 'pajak'],
            allowedCategories: ['PAYROLL', 'TAX', 'EMPLOYMENT', 'ALLOWANCE'],
            discouragedCategories: ['ATTENDANCE', 'DEDUCTION'],
            requiredAny: ['rates.tax_flat_amount', 'employee.basic_salary', 'components.BASIC_SALARY'],
            invalidPairs: [['attendance.overtime_hours', 'rates.tax_flat_amount']],
            guidance:
                'Komponen pajak umumnya mengacu pada penghasilan kena pajak atau tarif pajak, bukan metrik absensi harian.',
        },
        ALLOWANCE: {
            id: 'ALLOWANCE',
            label: 'Tunjangan',
            keywords: ['tunjangan', 'allowance', 'benefit'],
            allowedCategories: ['EMPLOYMENT', 'PAYROLL', 'ALLOWANCE', 'ATTENDANCE'],
            discouragedCategories: ['DEDUCTION', 'TAX'],
            requiredAny: ['employee.basic_salary', 'employee.grade', 'attendance.days_present'],
            invalidPairs: [['attendance.unpaid_leave_days', 'components.TH_R']],
            guidance:
                'Tunjangan biasanya memakai grade, masa kerja, gaji pokok, atau kehadiran sesuai kebijakan perusahaan.',
        },
        GENERAL: {
            id: 'GENERAL',
            label: 'Umum',
            keywords: [],
            allowedCategories: Object.keys(CATEGORY_META),
            discouragedCategories: [],
            requiredAny: [],
            invalidPairs: [],
            guidance:
                'Belum ada konteks spesifik komponen target. Pilih komponen target agar sistem memberi rekomendasi lebih tepat.',
        },
    };

    const RULE_TEMPLATES = [
        {
            id: 'OVERTIME_WORKDAY',
            label: 'Lembur Hari Kerja',
            profile: 'OVERTIME',
            recommendedTargetCodes: ['OVERTIME_PAY'],
            name: 'Upah Lembur Hari Kerja',
            description: 'Hitung upah lembur dari jam lembur x tarif lembur.',
            actionType: 'SET_COMPONENT',
            formula: 'attendance.overtime_hours * rates.overtime_per_hour',
            conditions: {
                type: 'AND',
                rules: [
                    { field: 'attendance.overtime_hours', operator: '>', value: 0 },
                    { field: 'employee.status', operator: '!=', value: 'nonaktif' },
                ],
            },
        },
        {
            id: 'OVERTIME_HOLIDAY',
            label: 'Lembur Hari Libur',
            profile: 'OVERTIME',
            recommendedTargetCodes: ['OVERTIME_PAY'],
            name: 'Upah Lembur Hari Libur',
            description: 'Lembur hari libur menggunakan faktor pengali 2x.',
            actionType: 'SET_COMPONENT',
            formula: 'attendance.overtime_hours * rates.overtime_per_hour * 2',
            conditions: {
                type: 'AND',
                rules: [{ field: 'attendance.overtime_hours', operator: '>', value: 0 }],
            },
        },
        {
            id: 'THR_PERMANENT',
            label: 'THR Karyawan Tetap',
            profile: 'THR',
            recommendedTargetCodes: ['TH_R', 'THR'],
            name: 'THR Karyawan Tetap',
            description: 'THR karyawan tetap setara gaji pokok.',
            actionType: 'SET_COMPONENT',
            formula: 'employee.basic_salary',
            conditions: {
                type: 'AND',
                rules: [{ field: 'employee.status', operator: '==', value: 'tetap' }],
            },
        },
        {
            id: 'ABSENCE_DEDUCTION_ALPHA',
            label: 'Potongan Alpha',
            profile: 'ABSENCE_DEDUCTION',
            recommendedTargetCodes: [],
            name: 'Potongan Alpha',
            description: 'Potongan berdasarkan jumlah hari absen.',
            actionType: 'SET_COMPONENT',
            formula: 'attendance.days_absent * rates.unpaid_leave_per_day',
            conditions: {
                type: 'AND',
                rules: [{ field: 'attendance.days_absent', operator: '>', value: 0 }],
            },
        },
    ];

    const builderRuntimeConfig = readBuilderRuntimeConfig();

    resolveAvailableRateOptions(builderRuntimeConfig).forEach((rateOption) => {
        const existingVariable = VARIABLE_REGISTRY.find((item) => item.key === rateOption.value);
        if (existingVariable) {
            existingVariable.label = rateOption.label;
            existingVariable.category = 'RATE';
            return;
        }

        VARIABLE_REGISTRY.push({
            key: rateOption.value,
            label: rateOption.label,
            category: 'RATE',
            targets: ['GENERAL'],
            rateKey: rateOption.rateKey,
            unit: rateOption.unit,
            rateType: rateOption.rateType,
            source: rateOption.source,
        });
    });

    const VARIABLE_MAP = VARIABLE_REGISTRY.reduce((carry, item) => {
        carry[item.key] = item;
        return carry;
    }, {});

    const OPERATOR_TEXT = {
        '==': 'adalah',
        '!=': 'bukan',
        '>': 'lebih besar dari',
        '<': 'lebih kecil dari',
        '>=': 'lebih besar atau sama dengan',
        '<=': 'lebih kecil atau sama dengan',
        IN: 'termasuk',
        NOT_IN: 'tidak termasuk',
        CONTAINS: 'mengandung',
    };

    const FORMULA_OPERATOR_TEXT = {
        '+': '+',
        '-': '-',
        '*': 'x',
        '/': '/',
    };

    const DEFAULT_USABLE_RATE_KEYS = [];

    function readBuilderRuntimeConfig() {
        const scriptIds = ['payroll-add-rule-config', 'payroll-edit-rule-config'];

        for (let index = 0; index < scriptIds.length; index += 1) {
            const scriptId = scriptIds[index];
            const element = document.getElementById(scriptId);
            if (!element) {
                continue;
            }

            try {
                const parsed = JSON.parse(element.textContent || '{}');
                if (parsed && typeof parsed === 'object') {
                    return parsed;
                }
            } catch (errorObject) {
                console.error('Invalid payroll rule runtime config:', scriptId, errorObject);
            }
        }

        return {};
    }

    function normalizeRateKey(rawValue) {
        return String(rawValue || '')
            .trim()
            .toLowerCase()
            .replace(/[\s\-]+/g, '_')
            .replace(/[^a-z0-9_]/g, '')
            .replace(/_+/g, '_')
            .replace(/^_+|_+$/g, '');
    }

    function resolveAvailableRateKeys(config) {
        const hasConfigKey = config && Object.prototype.hasOwnProperty.call(config, 'availableRateKeys');
        const sourceKeys = hasConfigKey
            ? (Array.isArray(config.availableRateKeys) ? config.availableRateKeys : [])
            : DEFAULT_USABLE_RATE_KEYS;
        const optionKeys = resolveAvailableRateOptions(config).map((item) => item.rateKey);
        const normalized = [...sourceKeys, ...optionKeys]
            .map((item) => normalizeRateKey(item))
            .filter((item) => item !== '');

        return Array.from(new Set(normalized));
    }

    function resolveAvailableRateOptions(config) {
        const sourceOptions = Array.isArray(config?.availableRateOptions)
            ? config.availableRateOptions
            : [];

        const resolved = [];
        const seen = new Set();

        sourceOptions.forEach((item) => {
            const rawRateKey = item?.rateKey ?? item?.rate_key ?? '';
            const rateKey = normalizeRateKey(rawRateKey);
            if (!rateKey || seen.has(rateKey)) {
                return;
            }

            const label = String(item?.label || '').trim()
                || rateKey.replaceAll('_', ' ').replace(/\b\w/g, (character) => character.toUpperCase());

            seen.add(rateKey);
            resolved.push({
                value: `rates.${rateKey}`,
                rateKey,
                label,
                unit: String(item?.unit || '').trim(),
                rateType: String(item?.rateType ?? item?.rate_type ?? '').trim().toUpperCase(),
                source: String(item?.source || 'CUSTOM').trim().toUpperCase(),
            });
        });

        return resolved;
    }

    // Menyiapkan pilihan value kondisi sesuai field yang dipilih user di rule builder.
    function resolveConditionValueOptions(config) {
        const rawOptions = config?.conditionValueOptions;
        if (!rawOptions || typeof rawOptions !== 'object') {
            return {};
        }

        return Object.entries(rawOptions).reduce((carry, [field, options]) => {
            if (!Array.isArray(options)) {
                return carry;
            }

            carry[field] = options
                .map((option) => ({
                    value: String(option?.value ?? '').trim(),
                    label: String(option?.label ?? option?.value ?? '').trim(),
                }))
                .filter((option) => option.value !== '');

            return carry;
        }, {});
    }

    const availableRateKeySet = new Set(resolveAvailableRateKeys(builderRuntimeConfig));
    const conditionValueOptions = resolveConditionValueOptions(builderRuntimeConfig);

    // Mengecek apakah variable rates.* tersedia pada konfigurasi tarif aktif.
    function isRateVariableAllowed(variableKey) {
        const normalizedKey = String(variableKey || '').trim();
        if (!normalizedKey.startsWith('rates.')) {
            return true;
        }

        const rateKey = normalizeRateKey(normalizedKey.slice(6));
        if (!rateKey) {
            return false;
        }

        return availableRateKeySet.has(rateKey);
    }

    function normalizeText(value) {
        return String(value || '').trim().toLowerCase();
    }

    function getCategoryMeta(category) {
        return CATEGORY_META[category] || { label: category, order: 999 };
    }

    function resolveTargetContext(actionCode, actionName) {
        const normalized = `${normalizeText(actionCode)} ${normalizeText(actionName)}`;
        const profile = Object.values(TARGET_PROFILE_REGISTRY).find((item) =>
            item.id !== 'GENERAL' && item.keywords.some((keyword) => normalized.includes(keyword))
        );

        return profile || TARGET_PROFILE_REGISTRY.GENERAL;
    }

    function isVariableRelevantForProfile(variable, profile) {
        if (!variable || !profile) {
            return false;
        }

        if (variable.targets.includes('GENERAL') || variable.targets.includes(profile.id)) {
            return true;
        }

        return profile.allowedCategories.includes(variable.category);
    }

    function isVariableDiscouragedForProfile(variable, profile) {
        if (!variable || !profile) {
            return false;
        }

        return profile.discouragedCategories.includes(variable.category);
    }

    function filterVariables(profile, mode) {
        const scopedVariables = mode === 'ADVANCED'
            ? [...VARIABLE_REGISTRY]
            : VARIABLE_REGISTRY.filter((item) => isVariableRelevantForProfile(item, profile));

        return scopedVariables.filter((item) => !item.hideFromBuilder && isRateVariableAllowed(item.key));
    }

    function groupVariables(variables) {
        const grouped = {};

        variables.forEach((item) => {
            const meta = getCategoryMeta(item.category);
            if (!grouped[item.category]) {
                grouped[item.category] = {
                    key: item.category,
                    label: meta.label,
                    order: meta.order,
                    options: [],
                };
            }

            grouped[item.category].options.push(item);
        });

        return Object.values(grouped)
            .sort((left, right) => left.order - right.order)
            .map((group) => ({
                label: group.label,
                options: group.options
                    .sort((left, right) => left.label.localeCompare(right.label))
                    .map((item) => ({
                        value: item.key,
                        label: item.label,
                        category: item.category,
                    })),
            }));
    }

    function ensureSelectedValue(groups, selectedValue) {
        const normalized = String(selectedValue || '').trim();
        if (!normalized) {
            return groups;
        }

        const exists = groups.some((group) => group.options.some((option) => option.value === normalized));
        if (exists) {
            return groups;
        }

        return [
            {
                label: 'Nilai Tersimpan',
                options: [{ value: normalized, label: normalized, category: 'UNKNOWN' }],
            },
            ...groups,
        ];
    }

    function getConditionFieldGroups(targetContext, mode, selectedField) {
        const filtered = filterVariables(targetContext, mode);
        const groups = groupVariables(filtered);
        return ensureSelectedValue(groups, selectedField);
    }

    function getActionVariableGroups(targetContext, mode, selectedValue) {
        const filtered = filterVariables(targetContext, mode);
        const withFlag = filtered.map((item) => ({
            ...item,
            discouraged: isVariableDiscouragedForProfile(item, targetContext),
        }));

        const grouped = {};
        withFlag.forEach((item) => {
            const meta = getCategoryMeta(item.category);
            if (!grouped[item.category]) {
                grouped[item.category] = {
                    label: meta.label,
                    order: meta.order,
                    options: [],
                };
            }

            grouped[item.category].options.push({
                value: item.key,
                label: item.label,
                discouraged: item.discouraged,
            });
        });

        const groups = Object.values(grouped)
            .sort((left, right) => left.order - right.order)
            .map((group) => ({
                label: group.label,
                options: group.options.sort((left, right) => left.label.localeCompare(right.label)),
            }));

        return ensureSelectedValue(groups, selectedValue);
    }

    // Memecah rumus menjadi token agar variable dan operator bisa dianalisis.
    function tokenizeFormula(formula) {
        const source = String(formula || '').trim();
        if (!source) {
            return [];
        }

        const matches = source.match(/[A-Za-z_][A-Za-z0-9_.]*|\d+(?:\.\d+)?|[()+\-*/]/g);
        return Array.isArray(matches) ? matches : [source];
    }

    // Mengambil hanya token variable dari formula untuk validasi semantik.
    function extractFormulaVariableTokens(formula) {
        return tokenizeFormula(formula)
            .filter((token) => /^[A-Za-z_][A-Za-z0-9_.]*$/.test(token))
            .filter((token) => token.includes('.'));
    }

    function humanizeToken(token) {
        if (FORMULA_OPERATOR_TEXT[token]) {
            return FORMULA_OPERATOR_TEXT[token];
        }

        const variable = VARIABLE_MAP[token];
        if (variable) {
            return variable.label;
        }

        return token;
    }

    // Mengubah formula teknis menjadi teks yang lebih mudah dibaca user.
    function humanizeFormula(formula) {
        const tokens = tokenizeFormula(formula);
        if (tokens.length === 0) {
            return '-';
        }

        return tokens.map((token) => humanizeToken(token)).join(' ');
    }

    function humanizeConditionValue(value) {
        if (Array.isArray(value)) {
            return value.join(', ');
        }

        if (value === null || value === undefined || String(value).trim() === '') {
            return '-';
        }

        return String(value);
    }

    function humanizeConditionNode(node) {
        if (!node) {
            return '';
        }

        if (Array.isArray(node.rules)) {
            const connector = String(node.type || 'AND').toUpperCase() === 'OR' ? 'atau' : 'dan';
            const parts = node.rules
                .map((child) => {
                    const sentence = humanizeConditionNode(child);
                    return sentence ? sentence : null;
                })
                .filter(Boolean);

            return parts.length > 1 ? `(${parts.join(` ${connector} `)})` : (parts[0] || '');
        }

        const label = VARIABLE_MAP[node.field]?.label || node.field || '-';
        const operator = OPERATOR_TEXT[node.operator] || node.operator || '-';
        const value = humanizeConditionValue(node.value);
        return `${label} ${operator} ${value}`;
    }

    function buildHumanReadableRule(payload, options = {}) {
        const conditionSentence = humanizeConditionNode(payload?.definition?.conditions);
        const formulaSentence = humanizeFormula(payload?.definition?.action?.formula || '');
        const actionTypeMap = {
            SET_COMPONENT: 'tetapkan nilai',
            ADD_COMPONENT: 'tambahkan nilai ke',
            MULTIPLY_COMPONENT: 'kalikan nilai',
            SUBTRACT_COMPONENT: 'kurangi nilai dari',
        };
        const rawActionType = String(payload?.definition?.action?.type || '').toUpperCase();
        const actionType = actionTypeMap[rawActionType] || rawActionType.replaceAll('_', ' ').toLowerCase();
        const targetCode = payload?.definition?.action?.code || '-';
        const targetName = String(options?.targetName || options?.targetLabel || '').trim();
        const targetLabel = targetName || `komponen ${targetCode}`;
        const thenText = `${actionType} ${targetLabel} dengan rumus ${formulaSentence}`;

        if (!conditionSentence) {
            return `Maka ${thenText}`;
        }

        return `Jika ${conditionSentence} maka ${thenText}`;
    }

    function buildHumanReadableCondition(conditions) {
        return humanizeConditionNode(conditions) || 'Kondisi aturan belum lengkap.';
    }

    // Mengumpulkan semua field kondisi agar relevansinya bisa dicek terhadap komponen target.
    function collectConditionFields(node, carry = []) {
        if (!node) {
            return carry;
        }

        if (Array.isArray(node.rules)) {
            node.rules.forEach((child) => collectConditionFields(child, carry));
            return carry;
        }

        if (node.field) {
            carry.push(String(node.field));
        }

        return carry;
    }

    // Memberi peringatan awal jika formula/kondisi kurang sesuai sebelum payload dikirim.
    function evaluateSemantic(payload, options) {
        const targetContext = options?.targetContext || TARGET_PROFILE_REGISTRY.GENERAL;
        const mode = options?.mode || 'BASIC';
        const formula = String(payload?.definition?.action?.formula || '').trim();
        const warnings = [];
        const usedVariables = extractFormulaVariableTokens(formula);
        const uniqueVariables = Array.from(new Set(usedVariables));

        if (!formula) {
            warnings.push({
                level: 'HIGH',
                field: 'formula',
                    message: 'Rumus belum diisi.',
            });
        }

        uniqueVariables.forEach((variableKey) => {
            if (!isRateVariableAllowed(variableKey)) {
                warnings.push({
                    level: 'HIGH',
                    field: 'formula',
                    message: `Tarif "${variableKey}" tidak aktif/tersedia pada konfigurasi tarif saat ini.`,
                });
                return;
            }

            const metadata = VARIABLE_MAP[variableKey];
            if (!metadata) {
                warnings.push({
                    level: 'MEDIUM',
                    field: 'formula',
                    message: `Variabel "${variableKey}" tidak dikenali oleh daftar variabel penggajian.`,
                });
                return;
            }

            const relevant = isVariableRelevantForProfile(metadata, targetContext);
            const discouraged = isVariableDiscouragedForProfile(metadata, targetContext);

            if (!relevant) {
                warnings.push({
                    level: mode === 'BASIC' ? 'HIGH' : 'MEDIUM',
                    field: 'formula',
                    message: `Variabel "${metadata.label}" tidak umum untuk komponen ${targetContext.label}.`,
                });
                return;
            }

            if (discouraged) {
                warnings.push({
                    level: 'MEDIUM',
                    field: 'formula',
                    message: `Variabel "${metadata.label}" kurang direkomendasikan untuk komponen ${targetContext.label}.`,
                });
            }
        });

        const requiredAny = Array.isArray(targetContext.requiredAny) ? targetContext.requiredAny : [];
        const usesOnlyConfiguredRates = uniqueVariables.length > 0
            && uniqueVariables.every((variableKey) => variableKey.startsWith('rates.') && isRateVariableAllowed(variableKey));
        if (requiredAny.length > 0 && !usesOnlyConfiguredRates) {
            const hasRecommendedVariable = requiredAny.some((requiredKey) => uniqueVariables.includes(requiredKey));
            if (!hasRecommendedVariable) {
                warnings.push({
                    level: 'MEDIUM',
                    field: 'formula',
                    message: `Rumus belum memakai variabel utama untuk konteks ${targetContext.label}.`,
                });
            }
        }

        const invalidPairs = Array.isArray(targetContext.invalidPairs) ? targetContext.invalidPairs : [];
        invalidPairs.forEach((pair) => {
            const first = pair?.[0];
            const second = pair?.[1];
            if (!first || !second) {
                return;
            }

            if (uniqueVariables.includes(first) && uniqueVariables.includes(second)) {
                const firstLabel = VARIABLE_MAP[first]?.label || first;
                const secondLabel = VARIABLE_MAP[second]?.label || second;
                warnings.push({
                    level: 'HIGH',
                    field: 'formula',
                    message: `Kombinasi "${firstLabel}" dan "${secondLabel}" berpotensi tidak valid untuk penggajian.`,
                });
            }
        });

        const conditionFields = Array.from(new Set(collectConditionFields(payload?.definition?.conditions)));
        conditionFields.forEach((fieldKey) => {
            const metadata = VARIABLE_MAP[fieldKey];
            if (!metadata) {
                return;
            }

            if (!isVariableRelevantForProfile(metadata, targetContext)) {
                warnings.push({
                    level: 'LOW',
                    field: 'conditions',
                    message: `Pilihan kondisi "${metadata.label}" kurang relevan dengan target ${targetContext.label}.`,
                });
            }
        });

        let score = 85;
        warnings.forEach((warning) => {
            if (warning.level === 'HIGH') {
                score -= 25;
                return;
            }

            if (warning.level === 'MEDIUM') {
                score -= 12;
                return;
            }

            score -= 6;
        });

        if (requiredAny.length > 0 && requiredAny.some((key) => uniqueVariables.includes(key))) {
            score += 8;
        }

        score = Math.max(0, Math.min(100, score));

        let level = 'GREEN';
        let label = 'Umum digunakan';
        if (score < 45) {
            level = 'RED';
            label = 'Berpotensi tidak valid';
        } else if (score < 75) {
            level = 'YELLOW';
            label = 'Tidak biasa';
        }

        return {
            warnings,
            usedVariables: uniqueVariables,
            confidence: {
                score,
                level,
                label,
            },
        };
    }

    function getTemplateOptions(targetContext) {
        return [...RULE_TEMPLATES].sort((left, right) => {
            const leftMatch = left.profile === targetContext.id ? 0 : 1;
            const rightMatch = right.profile === targetContext.id ? 0 : 1;
            if (leftMatch !== rightMatch) {
                return leftMatch - rightMatch;
            }

            return left.label.localeCompare(right.label);
        });
    }

    function getTemplateById(id) {
        return RULE_TEMPLATES.find((template) => template.id === id) || null;
    }

    function getInlineGuidance(targetContext, mode) {
        const modeText = mode === 'ADVANCED'
            ? 'Advanced Mode aktif: semua variabel ditampilkan, tetap perhatikan validasi bisnis.'
            : 'Basic Mode aktif: variabel difilter sesuai konteks komponen agar lebih aman untuk user non-IT.';

        return `${targetContext.guidance} ${modeText}`;
    }

    window.PayrollRuleGuidance = {
        CATEGORY_META,
        VARIABLE_REGISTRY,
        TARGET_PROFILE_REGISTRY,
        RULE_TEMPLATES,
        resolveTargetContext,
        getConditionFieldGroups,
        getActionVariableGroups,
        getTemplateOptions,
        getTemplateById,
        tokenizeFormula,
        extractFormulaVariableTokens,
        buildHumanReadableRule,
        buildHumanReadableCondition,
        humanizeFormula,
        evaluateSemantic,
        getInlineGuidance,
        getVariableLabel(key) {
            return VARIABLE_MAP[key]?.label || key;
        },
        getVariableMetadata(key) {
            return VARIABLE_MAP[key] || null;
        },
        getConditionValueOptions(key) {
            return conditionValueOptions[key] || [];
        },
        isVariableRelevant(key, targetContext) {
            const metadata = VARIABLE_MAP[key];
            return isVariableRelevantForProfile(metadata, targetContext);
        },
    };
})(window);
