function readJsonConfig(elementId) {
    const el = document.getElementById(elementId);
    if (!el) {
        return {};
    }

    try {
        return JSON.parse(el.textContent || "{}");
    } catch (error) {
        console.error("Invalid JSON config:", elementId, error);
        return {};
    }
}

(function initAddRateSettingForm() {
    const config = readJsonConfig("payroll-add-rate-setting-config");
    const form = document.getElementById("rateSettingForm");
    if (!form) {
        return;
    }

    const inputName = document.getElementById("rate_name");
    const inputKey = document.getElementById("rate_key");
    const inputType = document.getElementById("rate_type");
    const inputTypeDisplay = document.getElementById("rate_type_display");
    const inputUnit = document.getElementById("unit");
    const inputUnitDisplay = document.getElementById("unit_display");
    const inputRateValue = document.getElementById("rate_value");
    const inputRateValueDisplay = document.getElementById("rate_value_display");
    const buttonSubmit = document.getElementById("btnSubmitRateSetting");
    const supportedUnits = Array.isArray(config.supportedUnits) ? config.supportedUnits : [];
    const supportedRateTypes = Array.isArray(config.supportedRateTypes) ? config.supportedRateTypes : [];
    const supportedRateKeys = Array.isArray(config.supportedRateKeys) ? config.supportedRateKeys : [];
    const rateOptionUnits = config.rateOptionUnits && typeof config.rateOptionUnits === "object"
        ? config.rateOptionUnits
        : {};
    const rateOptionTypes = config.rateOptionTypes && typeof config.rateOptionTypes === "object"
        ? config.rateOptionTypes
        : {};
    const rateOptionLabels = config.rateOptionLabels && typeof config.rateOptionLabels === "object"
        ? config.rateOptionLabels
        : {};
    const unitLabels = config.unitLabels && typeof config.unitLabels === "object"
        ? config.unitLabels
        : {};
    const rateTypeLabels = config.rateTypeLabels && typeof config.rateTypeLabels === "object"
        ? config.rateTypeLabels
        : {};

    function splitLocalizedNumber(value) {
        const cleaned = String(value || "")
            .replace(/[^\d,.]/g, "")
            .replace(/\./g, "");
        const parts = cleaned.split(",");
        const integerPart = parts.shift() || "";
        const decimalPart = parts.length > 0 ? parts.join("").slice(0, 4) : "";

        return {
            integerPart,
            decimalPart,
            hasDecimal: cleaned.includes(","),
        };
    }

    function formatIntegerWithDots(value) {
        const digits = String(value || "").replace(/\D/g, "");
        return digits.replace(/\B(?=(\d{3})+(?!\d))/g, ".");
    }

    function formatRateValueDisplay(value) {
        const parts = splitLocalizedNumber(value);
        const integerDisplay = formatIntegerWithDots(parts.integerPart);
        if (parts.hasDecimal) {
            return `${integerDisplay || "0"},${parts.decimalPart}`;
        }

        return integerDisplay;
    }

    function formatRawRateValue(value) {
        const raw = String(value || "").trim();
        if (raw === "") {
            return "";
        }

        const [integerRaw, decimalRaw = ""] = raw.split(".");
        const integerDisplay = formatIntegerWithDots(integerRaw);
        const decimalDisplay = decimalRaw.replace(/\D/g, "").slice(0, 4).replace(/0+$/g, "");

        return decimalDisplay !== ""
            ? `${integerDisplay || "0"},${decimalDisplay}`
            : integerDisplay;
    }

    function getRawRateValue() {
        if (!inputRateValueDisplay) {
            return inputRateValue ? String(inputRateValue.value || "").trim() : "";
        }

        const parts = splitLocalizedNumber(inputRateValueDisplay.value);
        const integerPart = parts.integerPart.replace(/^0+(?=\d)/, "");
        if (integerPart === "" && parts.decimalPart === "") {
            return "";
        }

        return parts.hasDecimal
            ? `${integerPart || "0"}.${parts.decimalPart}`
            : (integerPart || "0");
    }

    function syncRateValueInput() {
        if (!inputRateValue || !inputRateValueDisplay) {
            return;
        }

        inputRateValue.value = getRawRateValue();
    }

    function formatRateValueInput() {
        if (!inputRateValueDisplay) {
            return;
        }

        inputRateValueDisplay.value = formatRateValueDisplay(inputRateValueDisplay.value);
        syncRateValueInput();
    }

    function setFieldError(fieldName, message) {
        const input = form.querySelector(`[name="${fieldName}"]`);
        const visibleInput = fieldName === "rate_type"
            ? inputTypeDisplay
            : fieldName === "unit"
                ? inputUnitDisplay
                : fieldName === "rate_value"
                    ? inputRateValueDisplay
                    : input;
        const errorEl = document.getElementById(`error_${fieldName}`);

        if (visibleInput && visibleInput.classList.contains("form-control")) {
            visibleInput.classList.toggle("is-invalid", Boolean(message));
        }

        if (input && input.classList.contains("select2-hidden-accessible")) {
            const selection = input.nextElementSibling?.querySelector(".select2-selection--single");
            if (selection) {
                selection.classList.toggle("is-invalid", Boolean(message));
            }
        }

        if (errorEl) {
            errorEl.textContent = message || "";
        }
    }

    function clearErrors() {
        form.querySelectorAll(".form-control").forEach((el) => {
            el.classList.remove("is-invalid");
        });
        form.querySelectorAll(".select2-selection--single").forEach((el) => {
            el.classList.remove("is-invalid");
        });
        form.querySelectorAll(".invalid-feedback").forEach((el) => {
            el.textContent = "";
        });
    }

    function showValidationErrors(errors) {
        Object.keys(errors || {}).forEach((fieldName) => {
            const message = Array.isArray(errors[fieldName]) ? errors[fieldName][0] : errors[fieldName];
            setFieldError(fieldName, message);
        });
    }

    function applyPresetByKey() {
        const rateKey = String(inputKey ? inputKey.value : "").trim().toLowerCase();
        if (!rateKey) {
            if (inputType) {
                inputType.value = "";
            }
            if (inputTypeDisplay) {
                inputTypeDisplay.value = "";
            }
            if (inputUnit) {
                inputUnit.value = "";
            }
            if (inputUnitDisplay) {
                inputUnitDisplay.value = "";
            }
            return;
        }

        const selectedOption = inputKey?.options[inputKey.selectedIndex] || null;
        const suggestedName = String(rateOptionLabels[rateKey] || "").trim();
        if (suggestedName && String(inputName ? inputName.value : "").trim() === "") {
            inputName.value = suggestedName;
        }

        const suggestedUnit = String(
            selectedOption?.dataset.unit || rateOptionUnits[rateKey] || ""
        ).trim();
        if (inputUnit) {
            inputUnit.value = suggestedUnit && supportedUnits.includes(suggestedUnit)
                ? suggestedUnit
                : "";
        }
        if (inputUnitDisplay) {
            inputUnitDisplay.value = inputUnit?.value
                ? String(unitLabels[inputUnit.value] || inputUnit.value)
                : "";
        }

        const suggestedType = String(
            selectedOption?.dataset.rateType || rateOptionTypes[rateKey] || ""
        ).trim().toUpperCase();
        if (inputType) {
            inputType.value = suggestedType && supportedRateTypes.includes(suggestedType)
                ? suggestedType
                : "";
        }
        if (inputTypeDisplay) {
            inputTypeDisplay.value = inputType?.value
                ? String(rateTypeLabels[inputType.value] || inputType.value)
                : "";
        }
    }

    function validateClient() {
        const errors = {};
        const rateName = String(inputName ? inputName.value : "").trim();
        const rateKey = String(inputKey ? inputKey.value : "").trim().toLowerCase();
        const rateType = String(inputType ? inputType.value : "").trim().toUpperCase();
        const rateUnit = String(inputUnit ? inputUnit.value : "").trim();
        const rateValue = getRawRateValue();

        if (rateName.length < 3) {
            errors.rate_name = "Nama tarif minimal 3 karakter.";
        }

        if (!/^[a-z][a-z0-9_]{1,79}$/.test(rateKey)) {
            errors.rate_key = "Kunci tarif wajib dipilih dari daftar.";
        } else if (supportedRateKeys.length > 0 && !supportedRateKeys.includes(rateKey)) {
            errors.rate_key = "Kunci tarif tidak didukung sistem.";
        }

        if (!rateType) {
            errors.rate_type = "Status earning/deduction wajib dipilih.";
        } else if (supportedRateTypes.length > 0 && !supportedRateTypes.includes(rateType)) {
            errors.rate_type = "Status tarif tidak didukung sistem.";
        }

        if (!rateUnit) {
            errors.unit = "Satuan tarif wajib dipilih.";
        } else if (supportedUnits.length > 0 && !supportedUnits.includes(rateUnit)) {
            errors.unit = "Satuan tarif tidak didukung sistem.";
        }

        if (rateValue === "") {
            errors.rate_value = "Nilai tarif wajib diisi.";
        } else if (!/^\d+(\.\d{1,4})?$/.test(rateValue) || Number(rateValue) < 0) {
            errors.rate_value = "Nilai tarif harus berupa angka valid.";
        }

        return errors;
    }

    function validateAndShowField(fieldName) {
        const errors = validateClient();
        setFieldError(fieldName, errors[fieldName] || "");
    }

    if (inputName) {
        inputName.addEventListener("input", function() {
            validateAndShowField("rate_name");
        });

        inputName.addEventListener("blur", function() {
            validateAndShowField("rate_name");
        });
    }

    function handleRateKeyChange() {
        applyPresetByKey();
        validateAndShowField("rate_key");
        validateAndShowField("rate_type");
        validateAndShowField("unit");
    }

    if (inputKey) {
        if (window.jQuery) {
            window.jQuery(inputKey)
                .off("change.addRateSetting")
                .on("change.addRateSetting", handleRateKeyChange);
        } else {
            inputKey.addEventListener("change", handleRateKeyChange);
        }

        inputKey.addEventListener("blur", function() {
            validateAndShowField("rate_key");
        });
    }

    if (inputRateValueDisplay) {
        inputRateValueDisplay.addEventListener("input", function() {
            formatRateValueInput();
            validateAndShowField("rate_value");
        });

        inputRateValueDisplay.addEventListener("blur", function() {
            formatRateValueInput();
            validateAndShowField("rate_value");
        });

        const initialRawValue = String(inputRateValue?.value || inputRateValueDisplay.dataset.rawValue || "").trim();
        inputRateValueDisplay.value = initialRawValue !== ""
            ? formatRawRateValue(initialRawValue)
            : formatRateValueDisplay(inputRateValueDisplay.value);
        syncRateValueInput();
    }

    form.addEventListener("submit", async function(e) {
        e.preventDefault();
        clearErrors();
        syncRateValueInput();

        const clientErrors = validateClient();
        if (Object.keys(clientErrors).length > 0) {
            showValidationErrors(clientErrors);
            return;
        }

        if (buttonSubmit) {
            buttonSubmit.disabled = true;
        }

        const payload = {
            rate_key: String(inputKey.value || "").trim().toLowerCase(),
            rate_name: String(inputName.value || "").trim(),
            rate_value: inputRateValue && inputRateValue.value !== "" ? inputRateValue.value : null,
            rate_type: String(form.rate_type.value || "").trim().toUpperCase() || null,
            unit: String(form.unit.value || "").trim() || null,
            effective_date: form.effective_date.value || null,
            end_date: form.end_date.value || null,
            description: String(form.description.value || "").trim() || null,
            source_rate_setting_id: form.source_rate_setting_id
                ? Number(form.source_rate_setting_id.value)
                : null,
        };

        try {
            const response = await fetch(config.storeUrl, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content,
                },
                credentials: "same-origin",
                body: JSON.stringify(payload),
            });

            const result = await response.json();

            if (!response.ok) {
                if (response.status === 401) {
                    alert("Sesi login telah berakhir. Silakan login kembali.");
                    window.location.href = "/login";
                    return;
                } else if (response.status === 422) {
                    showValidationErrors(result.errors || {});
                } else {
                    alert(result.message || "Terjadi kesalahan saat membuat dan mengajukan master tarif.");
                }

                if (buttonSubmit) {
                    buttonSubmit.disabled = false;
                }
                return;
            }

            alert(result.message || "Master tarif berhasil disimpan sebagai draft.");
            window.location.href = result.redirect_url || config.indexUrl;
        } catch (error) {
            console.error(error);
            alert("Terjadi kesalahan sistem.");
            if (buttonSubmit) {
                buttonSubmit.disabled = false;
            }
        }
    });

    applyPresetByKey();
})();
