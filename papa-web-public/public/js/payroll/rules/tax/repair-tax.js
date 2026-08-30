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

const repairTaxConfig = readJsonConfig('payroll-repair-tax-config');

document.getElementById('repairTaxForm').addEventListener('submit', async function(e) {
            e.preventDefault();

            const form = e.target;
            const btn = document.getElementById('btnRepairSubmit');
            btn.disabled = true;
            clearErrors();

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
            };

            try {
                const response = await fetch(repairTaxConfig.updateUrl, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify(payload),
                });

                const result = await response.json();

                if (!response.ok) {
                    if (response.status === 422 && result.errors) {
                        showValidationErrors(result.errors);
                    } else {
                        alert(
                            result.message
                            ?? (repairTaxConfig.isEditMode
                                ? 'Terjadi kesalahan saat menyimpan perubahan pajak.'
                                : 'Terjadi kesalahan saat menyimpan perbaikan pajak.')
                        );
                    }

                    btn.disabled = false;
                    return;
                }

                alert(
                    result.message
                    || (repairTaxConfig.isEditMode
                        ? 'Perubahan pajak berhasil disimpan.'
                        : 'Perbaikan pajak berhasil disimpan.')
                );
                window.location.href = repairTaxConfig.detailUrl;
            } catch (error) {
                console.error(error);
                alert('Terjadi kesalahan sistem');
                btn.disabled = false;
            }
        });

        function showValidationErrors(errors) {
            Object.keys(errors).forEach(function(field) {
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
            document.querySelectorAll('.form-control').forEach(function(el) {
                el.classList.remove('is-invalid');
            });
            document.querySelectorAll('.invalid-feedback').forEach(function(el) {
                el.innerText = '';
            });
        }
