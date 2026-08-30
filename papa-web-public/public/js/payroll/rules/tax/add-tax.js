function readJsonConfig(elementId) {
    const el = document.getElementById(elementId);
    if (!el) {
        return {};
    }

    try {
        return JSON.parse(el.textContent || '{}');
    } catch (error) {
        console.error('Invalid JSON config:', elementId, error);
        return {};
    }
}

const addTaxConfig = readJsonConfig('payroll-add-tax-config');

function getCsrfToken(form) {
    const metaToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const formToken = form?.querySelector('input[name="_token"]')?.value || '';

    return metaToken || formToken;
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

(function initTaxCodeSuggestion() {
    const form = document.getElementById('taxForm');
    if (!form) {
        return;
    }

    const inputCode = document.getElementById('tax_code');
    const inputName = document.getElementById('tax_name');
    const suggestionText = document.getElementById('tax_code_suggestion');
    const validationWarning = document.getElementById('tax_code_validation_warning');
    const toggleCodeModeButton = document.getElementById('toggle_tax_code_mode');
    const applySuggestionButton = document.getElementById('apply_tax_code_suggestion');
    const maxLength = 50;

    if (!inputCode || !inputName || !suggestionText || !validationWarning) {
        return;
    }

    const existingTaxCodes = new Set(
        (addTaxConfig.existingTaxCodes || [])
            .map((code) => normalizeTaxCodeInput(code))
            .filter(Boolean)
    );

    let lastSuggestedCode = '';
    let isCodeManual = String(inputCode.value || '').trim() !== '';

    function normalizeTaxCodeInput(value) {
        return String(value || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toUpperCase()
            .replace(/[\s./]+/g, '-')
            .replace(/[^A-Z0-9_-]/g, '')
            .replace(/[-_]{2,}/g, '-')
            .replace(/^[-_]+|[-_]+$/g, '');
    }

    function trimToMaxLength(value) {
        return String(value || '').slice(0, maxLength).replace(/[-_]+$/g, '');
    }

    function makeAllowedBase() {
        const taxName = normalizeTaxCodeInput(inputName.value);
        let base = taxName;

        if (base === '') {
            return '';
        }

        if (!/^[A-Z0-9]/.test(base)) {
            base = `TAX-${base}`;
        }

        base = trimToMaxLength(base);
        return base;
    }

    function makeUniqueTaxCode(base) {
        const cleanBase = trimToMaxLength(base || makeAllowedBase());
        if (cleanBase === '') {
            return {
                value: '',
                changed: false,
                empty: true,
            };
        }

        if (!existingTaxCodes.has(cleanBase)) {
            return {
                value: cleanBase,
                changed: false,
            };
        }

        for (let index = 2; index < 10000; index++) {
            const suffix = `-${index}`;
            const root = trimToMaxLength(cleanBase.slice(0, maxLength - suffix.length)) || 'TAX';
            const candidate = `${root}${suffix}`;
            if (!existingTaxCodes.has(candidate)) {
                return {
                    value: candidate,
                    changed: true,
                };
            }
        }

        return {
            value: cleanBase,
            changed: true,
        };
    }

    function generateSuggestion() {
        return makeUniqueTaxCode(makeAllowedBase());
    }

    function updateCodeModeButton() {
        if (toggleCodeModeButton) {
            toggleCodeModeButton.textContent = isCodeManual ? 'Kunci otomatis' : 'Edit manual';
        }
    }

    function showValidationMessage(message) {
        validationWarning.textContent = message || '';
        validationWarning.classList.toggle('show', Boolean(message));
        suggestionText.classList.toggle('is-warning', Boolean(message));
    }

    function validateTaxCodeInput() {
        const value = normalizeTaxCodeInput(inputCode.value);
        let message = '';

        if (value === '') {
            inputCode.setCustomValidity('');
            showValidationMessage('');
            return;
        } else if (!/^[A-Z0-9][A-Z0-9_-]{1,49}$/.test(value)) {
            message = 'Kode pajak hanya boleh huruf, angka, tanda hubung, atau underscore, maksimal 50 karakter.';
        } else if (existingTaxCodes.has(value)) {
            message = 'Kode pajak sudah terdaftar. Gunakan kode lain.';
        }

        inputCode.setCustomValidity(message);
        showValidationMessage(message);
    }

    function applySuggestedCode(suggestedCode) {
        inputCode.value = suggestedCode;
        isCodeManual = false;
        updateCodeModeButton();
        validateTaxCodeInput();
    }

    function updateSuggestion() {
        const previousSuggestedCode = lastSuggestedCode;
        const suggestion = generateSuggestion();
        lastSuggestedCode = suggestion.value;

        if (suggestion.empty) {
            suggestionText.textContent = 'Isi nama pajak untuk membuat saran kode.';
            if (!isCodeManual || normalizeTaxCodeInput(inputCode.value) === previousSuggestedCode) {
                inputCode.value = '';
            }
            updateCodeModeButton();
            validateTaxCodeInput();
            return;
        }

        suggestionText.textContent = suggestion.changed
            ? `Saran kode: ${suggestion.value} (kode awal sudah ada, saran dibuat unik).`
            : `Saran kode: ${suggestion.value} (tetap bisa diubah manual).`;

        const currentValue = normalizeTaxCodeInput(inputCode.value);
        const shouldAutofill =
            !isCodeManual || currentValue === '' || currentValue === previousSuggestedCode;

        if (shouldAutofill) {
            applySuggestedCode(suggestion.value);
            return;
        }

        updateCodeModeButton();
        validateTaxCodeInput();
    }

    inputName.addEventListener('input', updateSuggestion);
    inputCode.addEventListener('input', function() {
        inputCode.value = trimToMaxLength(normalizeTaxCodeInput(inputCode.value));
        isCodeManual = inputCode.value !== lastSuggestedCode;
        updateCodeModeButton();
        validateTaxCodeInput();
    });

    if (toggleCodeModeButton) {
        toggleCodeModeButton.addEventListener('click', function() {
            isCodeManual = !isCodeManual;
            if (!isCodeManual) {
                const suggestion = generateSuggestion();
                if (!suggestion.empty) {
                    applySuggestedCode(suggestion.value);
                } else {
                    inputCode.value = '';
                    updateSuggestion();
                }
                return;
            }

            updateCodeModeButton();
            validateTaxCodeInput();
        });
    }

    if (applySuggestionButton) {
        applySuggestionButton.addEventListener('click', function() {
            const suggestion = generateSuggestion();
            if (!suggestion.empty) {
                applySuggestedCode(suggestion.value);
            } else {
                updateSuggestion();
            }
        });
    }

    updateSuggestion();
})();

window.addEventListener('load', function() {
            if (!window.jQuery) return;

            const $ = window.jQuery;
            const taxTypeData = [{
                    id: 'PPH21',
                    text: 'PPH21'
                },
                {
                    id: 'OTHER',
                    text: 'OTHER'
                }
            ];
            const calcMethodData = [{
                    id: 'PERCENTAGE',
                    text: 'PERCENTAGE'
                },
                {
                    id: 'FIXED',
                    text: 'FIXED'
                },
                {
                    id: 'PROGRESSIVE',
                    text: 'PROGRESSIVE'
                }
            ];

            function forceSelect2(selector, data) {
                const $el = $(selector);
                if ($el.length === 0) return;

                $el.empty();
                data.forEach((item) => {
                    $el.append(new Option(item.text, item.id, false, false));
                });

                if (typeof $.fn.select2 === 'function') {
                    if ($el.data('select2')) {
                        $el.select2('destroy');
                    }

                    $el.select2({
                        width: '100%',
                        minimumResultsForSearch: Infinity,
                        data: data
                    });
                }

                if (data.length > 0) {
                    $el.val(data[0].id).trigger('change');
                }
            }

            function activateSelect2(selector) {
                const $el = $(selector);
                if ($el.length === 0 || typeof $.fn.select2 !== 'function') return;

                if ($el.data('select2')) {
                    $el.select2('destroy');
                }

                $el.select2({
                    width: '100%',
                    minimumResultsForSearch: Infinity
                });
            }

            forceSelect2('#tax_type', taxTypeData);
            forceSelect2('#calculation_method', calcMethodData);
            activateSelect2('#employment_scope');
            activateSelect2('#npwp_scope');
            activateSelect2('#ptkp_scope');

            $('#taxForm').on(
                'change',
                'select[name="tax_type"], select[name="calculation_method"], select[name="employment_scope"], select[name="npwp_scope"], select[name="ptkp_scope"]',
                function() {
                this.classList.remove('is-invalid');
                const errorDiv = document.getElementById(`error_${this.name}`);
                if (errorDiv) {
                    errorDiv.innerText = '';
                }
                }
            );
        });

        document.getElementById('taxForm').addEventListener('submit', async function(e) {
            e.preventDefault();

            const form = e.target;
            const btn = document.getElementById('btnSubmit');

            clearErrors();
            if (!form.reportValidity()) {
                return;
            }

            btn.disabled = true;

            const isActiveField = form.querySelector('[name="is_active"]');
            const isActiveValue = isActiveField
                ? (isActiveField.type === 'checkbox' ? isActiveField.checked : Boolean(isActiveField.value))
                : true;

            const payload = {
                tax_code: form.tax_code.value.trim(),
                tax_name: form.tax_name.value.trim(),
                tax_type: form.tax_type.value,
                employment_scope: form.employment_scope.value,
                npwp_scope: form.npwp_scope.value,
                ptkp_scope: form.ptkp_scope.value,
                calculation_method: form.calculation_method.value,
                tax_rate: form.tax_rate.value || null,
                income_min: window.TaxMoneyInput.rawValue(form.income_min.value) || null,
                income_max: window.TaxMoneyInput.rawValue(form.income_max.value) || null,
                effective_date: form.effective_date.value || null,
                end_date: form.end_date.value || null,
                description: form.description.value.trim(),
                is_active: isActiveValue
            };

            try {
                const response = await fetch(addTaxConfig.storeUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': getCsrfToken(form)
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify(payload)
                });

                const result = await readJsonResponse(response);

                if (!response.ok) {
                    if (response.status === 422) {
                        showValidationErrors(result.errors);
                    } else if (response.status === 401) {
                        alert('Sesi login sudah berakhir. Silakan login kembali.');
                        window.location.href = '/login';
                        return;
                    } else if (response.status === 419) {
                        alert('Sesi keamanan halaman sudah kedaluwarsa. Halaman akan dimuat ulang, lalu coba simpan kembali.');
                        window.location.reload();
                        return;
                    } else {
                        alert(result.message ?? 'Terjadi kesalahan');
                    }

                    btn.disabled = false;
                    return;
                }

                alert(result.message || 'Data pajak berhasil dibuat');
                window.location.href = result.redirect_url || addTaxConfig.indexUrl;
            } catch (error) {
                console.error(error);
                alert('Terjadi kesalahan sistem');
                btn.disabled = false;
            }
        });

        function showValidationErrors(errors) {
            if (!errors || typeof errors !== 'object') {
                alert('Data belum valid. Periksa kembali isian form.');
                return;
            }

            Object.keys(errors).forEach(field => {
                const input = document.querySelector(`[name="${field}"]`);
                const errorDiv = document.getElementById(`error_${field}`);

                if (input) {
                    input.classList.add('is-invalid');
                }

                if (errorDiv) {
                    errorDiv.innerText = errors[field][0];
                }
            });
        }

        function clearErrors() {
            document.querySelectorAll('.form-control').forEach(el => el.classList.remove('is-invalid'));
            document.querySelectorAll('.invalid-feedback').forEach(el => el.innerText = '');
        }
