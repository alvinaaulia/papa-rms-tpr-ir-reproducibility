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

(function initAddComponentForm() {
    const config = readJsonConfig("payroll-add-component-config");
    const form = document.getElementById("componentForm");
    if (!form) return;

    const existingComponentCodes = new Set(
        (config.existingCodes || []).map((code) => String(code || "").trim().toUpperCase())
    );

    const inputName = document.getElementById("component_name");
    const inputCode = document.getElementById("component_code");
    const inputType = document.getElementById("component_type");
    const inputDescription = document.getElementById("description");
    const buttonSubmit = document.getElementById("btnSubmit");
    const codeSuggestionText = document.getElementById("component_code_suggestion");
    const duplicateWarning = document.getElementById("duplicate_code_warning");
    const toggleCodeModeButton = document.getElementById("toggle_code_mode");
    const applySuggestionButton = document.getElementById("apply_code_suggestion");
    const taxHint = document.getElementById("tax_hint");
    const descCounter = document.getElementById("description_counter");

    const previewName = document.getElementById("preview_name");
    const previewCode = document.getElementById("preview_code");
    const previewType = document.getElementById("preview_type");
    const previewTax = document.getElementById("preview_tax");
    const previewImpactList = document.getElementById("preview_impact_list");

    const typeButtons = Array.from(document.querySelectorAll("#typeControl .segment-btn"));
    const taxRadios = Array.from(document.querySelectorAll('input[name="tax_option"]'));

    let lastSuggestedCode = "";
    let isCodeManual = false;

    function generateComponentCodeSuggestion(name) {
        const normalized = String(name || "")
            .normalize("NFD")
            .replace(/[\u0300-\u036f]/g, "")
            .toUpperCase()
            .replace(/[^A-Z0-9]+/g, "_")
            .replace(/^_+|_+$/g, "");

        const base = normalized || "KOMPONEN";
        return `CMP_${base.slice(0, 20)}`;
    }

    function normalizeCodeInput() {
        inputCode.value = String(inputCode.value || "")
            .toUpperCase()
            .replace(/\s+/g, "_")
            .replace(/[^A-Z0-9_]/g, "");
    }

    function isDuplicateCode(value) {
        const normalized = String(value || "").trim().toUpperCase();
        return normalized !== "" && existingComponentCodes.has(normalized);
    }

    function toggleDuplicateWarning(value) {
        duplicateWarning.classList.toggle("show", isDuplicateCode(value));
    }

    function updateCodeSuggestion() {
        const suggestedCode = generateComponentCodeSuggestion(inputName.value);
        const previousSuggestedCode = lastSuggestedCode;
        lastSuggestedCode = suggestedCode;

        if (!suggestedCode) {
            codeSuggestionText.innerText = "Kode akan dibuat otomatis dari nama komponen.";
        } else {
            codeSuggestionText.innerText = `Saran kode: ${suggestedCode} (tetap bisa diubah manual).`;
        }

        const currentCodeValue = String(inputCode.value || "").trim().toUpperCase();
        const shouldAutofill =
            !isCodeManual || currentCodeValue === "" || currentCodeValue === previousSuggestedCode;

        if (shouldAutofill) {
            inputCode.value = suggestedCode;
            isCodeManual = false;
            updateCodeModeButton();
        }

        toggleDuplicateWarning(inputCode.value);
        updatePreview();
    }

    function getTaxableValue() {
        const selectedRadio = taxRadios.find((radio) => radio.checked);
        return selectedRadio ? selectedRadio.value === "1" : true;
    }

    function setTaxHint() {
        const isDeduction = inputType.value === "DEDUCTION";
        const isTaxable = getTaxableValue();
        if (isDeduction && isTaxable) {
            taxHint.textContent =
                "Catatan: deduction umumnya non taxable. Pastikan kebijakan ini sudah sesuai.";
            taxHint.classList.add("text-warning");
        } else {
            taxHint.textContent = "Pilih sesuai kebijakan perpajakan komponen ini.";
            taxHint.classList.remove("text-warning");
        }
    }

    function updateCodeModeButton() {
        toggleCodeModeButton.textContent = isCodeManual ? "Kunci otomatis" : "Edit manual";
    }

    function setTypeValue(typeValue) {
        inputType.value = typeValue;
        typeButtons.forEach((button) => {
            button.classList.toggle("is-active", button.dataset.type === typeValue);
        });
        setTaxHint();
        updatePreview();
        validateAndShowField("component_type");
    }

    function updateDescriptionCounter() {
        const length = String(inputDescription.value || "").length;
        descCounter.textContent = `${length}/300`;
    }

    function updatePreview() {
        const isTaxable = getTaxableValue();
        const typeLabel = inputType.value === "DEDUCTION" ? "Deduction" : "Earning";
        const taxLabel = isTaxable ? "Kena Pajak" : "Tidak Kena Pajak";

        previewName.textContent = String(inputName.value || "").trim() || "-";
        previewCode.textContent = String(inputCode.value || "").trim().toUpperCase() || "-";
        previewType.textContent = typeLabel;
        previewTax.textContent = taxLabel;

        const impacts = [];
        impacts.push(
            inputType.value === "DEDUCTION"
                ? "Komponen ini mengurangi take-home pay."
                : "Komponen ini menambah penghasilan bruto."
        );
        impacts.push(
            isTaxable
                ? "Nilai komponen masuk perhitungan pajak."
                : "Nilai komponen tidak menambah objek pajak."
        );

        previewImpactList.innerHTML = impacts.map((item) => `<li>${item}</li>`).join("");
    }

    function validateClient() {
        const errors = {};
        const name = String(inputName.value || "").trim();
        const code = String(inputCode.value || "").trim().toUpperCase();
        const description = String(inputDescription.value || "").trim();
        const isTaxOptionSelected = taxRadios.some((radio) => radio.checked);

        if (name.length < 3) {
            errors.component_name = "Nama komponen minimal 3 karakter.";
        }

        if (!/^[A-Z][A-Z0-9_]{2,49}$/.test(code)) {
            errors.component_code = "Format kode tidak valid. Gunakan huruf besar, angka, dan underscore.";
        } else if (isDuplicateCode(code)) {
            errors.component_code = "Kode komponen sudah terdaftar.";
        }

        if (!["EARNING", "DEDUCTION"].includes(inputType.value)) {
            errors.component_type = "Pilih tipe komponen.";
        }

        if (!isTaxOptionSelected) {
            errors.tax_option = "Pilih perlakuan pajak komponen.";
        }

        if (description.length > 300) {
            errors.description = "Deskripsi maksimal 300 karakter.";
        }

        return errors;
    }

    function setFieldError(fieldName, message) {
        const input = form.querySelector(`[name="${fieldName}"]`);
        const errorEl = document.getElementById(`error_${fieldName}`);

        if (input && input.classList.contains("form-control")) {
            input.classList.toggle("is-invalid", Boolean(message));
        }

        if (errorEl) {
            errorEl.textContent = message || "";
        }
    }

    function clearErrors() {
        form.querySelectorAll(".form-control").forEach((el) => {
            el.classList.remove("is-invalid");
        });
        form.querySelectorAll(".invalid-feedback").forEach((el) => {
            el.textContent = "";
        });
        duplicateWarning.classList.remove("show");
    }

    function showValidationErrors(errors) {
        Object.keys(errors || {}).forEach((fieldName) => {
            const message = Array.isArray(errors[fieldName]) ? errors[fieldName][0] : errors[fieldName];
            setFieldError(fieldName, message);
        });
        if (errors.component_code) {
            duplicateWarning.classList.add("show");
        }
    }

    function validateAndShowField(fieldName) {
        const errors = validateClient();
        setFieldError(fieldName, errors[fieldName] || "");
    }

    typeButtons.forEach((button) => {
        button.addEventListener("click", function () {
            setTypeValue(button.dataset.type || "EARNING");
        });
    });

    taxRadios.forEach((radio) => {
        radio.addEventListener("change", function () {
            setTaxHint();
            updatePreview();
            validateAndShowField("tax_option");
        });
    });

    inputName.addEventListener("input", function () {
        updateCodeSuggestion();
        validateAndShowField("component_name");
    });

    inputName.addEventListener("blur", function () {
        validateAndShowField("component_name");
    });

    inputCode.addEventListener("input", function () {
        normalizeCodeInput();
        const currentCodeValue = String(inputCode.value || "").trim().toUpperCase();
        isCodeManual = currentCodeValue !== "" && currentCodeValue !== lastSuggestedCode;
        updateCodeModeButton();
        toggleDuplicateWarning(currentCodeValue);
        validateAndShowField("component_code");
        updatePreview();
    });

    inputCode.addEventListener("blur", function () {
        validateAndShowField("component_code");
    });

    inputDescription.addEventListener("input", function () {
        updateDescriptionCounter();
        validateAndShowField("description");
    });

    inputDescription.addEventListener("blur", function () {
        validateAndShowField("description");
    });

    toggleCodeModeButton.addEventListener("click", function () {
        isCodeManual = !isCodeManual;
        if (!isCodeManual) {
            inputCode.value = lastSuggestedCode || generateComponentCodeSuggestion(inputName.value);
        }
        updateCodeModeButton();
        toggleDuplicateWarning(inputCode.value);
        validateAndShowField("component_code");
        updatePreview();
    });

    applySuggestionButton.addEventListener("click", function () {
        inputCode.value = lastSuggestedCode || generateComponentCodeSuggestion(inputName.value);
        isCodeManual = false;
        updateCodeModeButton();
        toggleDuplicateWarning(inputCode.value);
        validateAndShowField("component_code");
        updatePreview();
    });

    form.addEventListener("submit", async function (event) {
        event.preventDefault();
        clearErrors();

        const clientErrors = validateClient();
        if (Object.keys(clientErrors).length > 0) {
            showValidationErrors(clientErrors);
            return;
        }

        buttonSubmit.disabled = true;

        const payload = {
            component_code: String(inputCode.value || "").trim().toUpperCase(),
            component_name: String(inputName.value || "").trim(),
            component_type: inputType.value,
            description: String(inputDescription.value || "").trim(),
            is_taxable: getTaxableValue(),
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
                if (response.status === 422) {
                    showValidationErrors(result.errors || {});
                } else {
                    alert(result.message || "Terjadi kesalahan.");
                }
                buttonSubmit.disabled = false;
                return;
            }

            alert("Komponen berhasil dibuat.");
            window.location.href = config.indexUrl;
        } catch (error) {
            console.error(error);
            alert("Terjadi kesalahan sistem.");
            buttonSubmit.disabled = false;
        }
    });

    updateCodeModeButton();
    setTypeValue("EARNING");
    setTaxHint();
    updateCodeSuggestion();
    updateDescriptionCounter();
    updatePreview();
})();
