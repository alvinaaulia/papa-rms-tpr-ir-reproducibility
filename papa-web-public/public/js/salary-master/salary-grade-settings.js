class SalaryGradeManager {
    constructor() {
        this.API_BASE_URL = "/api/salary-grades";
        this.currentDeleteId = null;
        this.currentDetailData = null;
        this.gradeData = [];
        this.filteredGradeData = [];

        if (document.readyState === "loading") {
            document.addEventListener("DOMContentLoaded", () => this.init());
        } else {
            this.init();
        }
    }

    init() {
        this.bindEvents();
        this.bindDetailActionButtons();
        this.initFilterSelect2();
        this.initAddFormEnhancements();
        this.loadGrades();
    }

    initFilterSelect2() {
        if (!window.jQuery || typeof window.jQuery.fn.select2 !== "function") {
            return;
        }

        ["gradeStatusFilter", "gradeCategoryFilter"].forEach((id) => {
            const select = document.getElementById(id);
            if (!select) return;

            const $select = window.jQuery(select);
            if ($select.hasClass("select2-hidden-accessible")) {
                $select.select2("destroy");
            }

            $select.select2({
                width: "100%",
                minimumResultsForSearch: Infinity,
            });
        });
    }

    initAddFormEnhancements() {
        this.setupGradeCodeFormatter();
        this.setupScoreRangeValidation();
        this.setupBaseSalaryFormatter("add_base_salary", "add_base_salary_preview");
        this.setupBaseSalaryFormatter("edit_base_salary", "edit_base_salary_preview");
        this.bindAddModalSelect2Lifecycle();
        this.bindAddModalReset();
    }

    bindAddModalSelect2Lifecycle() {
        if (!window.jQuery || typeof window.jQuery.fn.select2 !== "function") {
            return;
        }

        const $modal = window.jQuery("#addGradeModal");
        if (!$modal.length) return;

        $modal.on("shown.bs.modal", () => {
            this.mountAddModalSelect2();
        });
    }

    mountAddModalSelect2() {
        if (!window.jQuery || typeof window.jQuery.fn.select2 !== "function") {
            return;
        }

        const $modal = window.jQuery("#addGradeModal");
        ["#add_employment_category", "#add_status"].forEach((selector) => {
            const $select = window.jQuery(selector);
            if (!$select.length) return;

            if ($select.hasClass("select2-hidden-accessible")) {
                $select.select2("destroy");
            }

            $select.select2({
                width: "100%",
                minimumResultsForSearch: Infinity,
                dropdownParent: $modal,
            });
        });
    }

    destroyAddModalSelect2() {
        if (!window.jQuery || typeof window.jQuery.fn.select2 !== "function") {
            return;
        }

        ["#add_employment_category", "#add_status"].forEach((selector) => {
            const $select = window.jQuery(selector);
            if ($select.hasClass("select2-hidden-accessible")) {
                $select.select2("destroy");
            }
        });
    }

    syncAddModalSelectValues() {
        const categorySelect = document.getElementById("add_employment_category");
        const statusSelect = document.getElementById("add_status");

        if (categorySelect && categorySelect.options.length > 0) {
            categorySelect.value = categorySelect.options[0].value;
        }
        if (statusSelect && statusSelect.options.length > 0) {
            statusSelect.value = statusSelect.options[0].value;
        }

        if (window.jQuery && typeof window.jQuery.fn.select2 === "function") {
            window.jQuery(categorySelect).trigger("change.select2");
            window.jQuery(statusSelect).trigger("change.select2");
        }
    }

    bindAddModalReset() {
        if (!window.jQuery) return;

        window.jQuery("#addGradeModal").on("hidden.bs.modal", () => {
            const form = document.getElementById("addGradeForm");
            if (form) {
                form.reset();
            }
            this.syncAddModalSelectValues();
            this.destroyAddModalSelect2();
            this.resetFormErrors("add");
            this.resetAddFormVisualState();
        });
    }

    setupGradeCodeFormatter() {
        const input = document.getElementById("add_grade_code");
        if (!input) return;

        input.addEventListener("input", () => {
            const sanitized = String(input.value || "")
                .toUpperCase()
                .replace(/[^A-Z0-9-]/g, "")
                .replace(/-{2,}/g, "-");

            if (sanitized !== input.value) {
                input.value = sanitized;
            }
        });
    }

    setupScoreRangeValidation() {
        const minInput = document.getElementById("add_min_score");
        const maxInput = document.getElementById("add_max_score");
        const hint = document.getElementById("add_score_hint");
        if (!minInput || !maxInput) return;

        const validate = () => {
            const minScore = Number(minInput.value);
            const maxScore = Number(maxInput.value);
            const hasBothValues = minInput.value !== "" && maxInput.value !== "";

            maxInput.setCustomValidity("");
            if (hint) {
                hint.classList.remove("is-invalid-range");
                hint.textContent = "Rentang skor valid: 0 sampai 100.";
            }

            if (hasBothValues && minScore > maxScore) {
                maxInput.setCustomValidity("Skor maksimum harus lebih besar atau sama dengan skor minimum.");
                if (hint) {
                    hint.classList.add("is-invalid-range");
                    hint.textContent = "Skor maksimum harus lebih besar atau sama dengan skor minimum.";
                }
                return;
            }

            if (hasBothValues && hint) {
                hint.textContent = `Rentang skor yang dipilih: ${minScore} - ${maxScore}.`;
            }
        };

        minInput.addEventListener("input", validate);
        maxInput.addEventListener("input", validate);
    }

    setupBaseSalaryFormatter(inputId, previewId = null) {
        const input = document.getElementById(inputId);
        const preview = previewId ? document.getElementById(previewId) : null;
        if (!input) return;

        const update = () => {
            const numericValue = this.normalizeIntegerCurrency(input.value);
            input.value =
                numericValue === "0"
                    ? ""
                    : this.formatThousandsFromDigits(numericValue);
            if (preview) {
                preview.textContent = `Nilai tersimpan: ${this.formatRupiah(numericValue)}`;
            }
        };

        input.addEventListener("focus", () => {
            input.value = this.normalizeIntegerCurrency(input.value);
            if (input.value === "0") input.value = "";
        });

        input.addEventListener("input", () => {
            const numericValue = this.normalizeIntegerCurrency(input.value);
            input.value =
                numericValue === "0"
                    ? ""
                    : this.formatThousandsFromDigits(numericValue);
            if (preview) {
                preview.textContent = `Nilai tersimpan: ${this.formatRupiah(numericValue)}`;
            }
        });

        input.addEventListener("blur", update);
    }

    formatThousandsFromDigits(value) {
        const digits = this.normalizeIntegerCurrency(value);
        if (digits === "0") {
            return "0";
        }

        return digits.replace(/\B(?=(\d{3})+(?!\d))/g, ".");
    }

    normalizeIntegerCurrency(value) {
        if (value === null || value === undefined || value === "") {
            return "0";
        }

        if (typeof value === "number" && Number.isFinite(value)) {
            return String(Math.max(0, Math.round(value)));
        }

        let raw = String(value).trim();
        if (raw === "") {
            return "0";
        }

        raw = raw.replace(/^rp\.?\s*/i, "");
        raw = raw.replace(/\s+/g, "");

        // Plain integer value.
        if (/^\d+$/.test(raw)) {
            return String(parseInt(raw, 10));
        }

        // Decimal without thousands separators (e.g. 7500000.50 / 7500000,50).
        if (/^\d+[.,]\d{1,2}$/.test(raw)) {
            const decimalValue = Number(raw.replace(",", "."));
            if (Number.isFinite(decimalValue)) {
                return String(Math.max(0, Math.round(decimalValue)));
            }
        }

        // Thousands separator formats (ID and EN variants).
        if (
            /^\d{1,3}([.]\d{3})+(,\d{1,2})?$/.test(raw) ||
            /^\d{1,3}([,]\d{3})+(\.\d{1,2})?$/.test(raw)
        ) {
            const normalizedNumber = raw
                .replace(/\./g, "")
                .replace(/,/g, ".");
            const numeric = Number(normalizedNumber);

            if (Number.isFinite(numeric)) {
                return String(Math.max(0, Math.round(numeric)));
            }
        }

        const digitsOnly = raw.replace(/[^\d]/g, "");
        return digitsOnly ? String(parseInt(digitsOnly, 10)) : "0";
    }

    resetAddFormVisualState() {
        const scoreHint = document.getElementById("add_score_hint");
        if (scoreHint) {
            scoreHint.classList.remove("is-invalid-range");
            scoreHint.textContent = "Rentang skor valid: 0 sampai 100.";
        }

        const salaryPreview = document.getElementById("add_base_salary_preview");
        if (salaryPreview) {
            salaryPreview.textContent = "Nilai tersimpan: Rp0";
        }

        const maxScore = document.getElementById("add_max_score");
        if (maxScore) {
            maxScore.setCustomValidity("");
        }
    }

    bindEvents() {
        document.getElementById("gradeSearchInput")?.addEventListener("input", () => {
            this.applyFilters();
        });

        document.getElementById("gradeStatusFilter")?.addEventListener("change", () => {
            this.applyFilters();
        });

        document.getElementById("gradeCategoryFilter")?.addEventListener("change", () => {
            this.applyFilters();
        });

        document.getElementById("addGradeForm")?.addEventListener("submit", (e) => {
            e.preventDefault();
            this.addGrade();
        });

        document.getElementById("editGradeForm")?.addEventListener("submit", (e) => {
            e.preventDefault();
            this.updateGrade();
        });

        document.getElementById("gradesTableBody")?.addEventListener("click", (e) => {
            const button = e.target.closest("button");
            if (!button) return;

            if (button.classList.contains("btn-detail")) {
                this.openDetailModal({
                    id: button.getAttribute("data-id"),
                    code: button.getAttribute("data-code"),
                    name: button.getAttribute("data-name"),
                    category: button.getAttribute("data-category"),
                    minScore: button.getAttribute("data-min-score"),
                    maxScore: button.getAttribute("data-max-score"),
                    baseSalary: button.getAttribute("data-base-salary"),
                    status: button.getAttribute("data-status"),
                    description: button.getAttribute("data-description") || "",
                    isUsed: this.parseBoolean(button.getAttribute("data-is-used")),
                    usageCount: Number(button.getAttribute("data-usage-count") || 0),
                    canEdit: this.parseBoolean(button.getAttribute("data-can-edit")),
                    canDelete: this.parseBoolean(button.getAttribute("data-can-delete")),
                    canDeactivate: this.parseBoolean(
                        button.getAttribute("data-can-deactivate")
                    ),
                });
            }

            if (button.classList.contains("btn-edit")) {
                this.openEditModal({
                    id: button.getAttribute("data-id"),
                    code: button.getAttribute("data-code"),
                    name: button.getAttribute("data-name"),
                    category: button.getAttribute("data-category"),
                    minScore: button.getAttribute("data-min-score"),
                    maxScore: button.getAttribute("data-max-score"),
                    baseSalary: button.getAttribute("data-base-salary"),
                    status: button.getAttribute("data-status"),
                    description: button.getAttribute("data-description") || "",
                });
            }

            if (button.classList.contains("btn-delete")) {
                this.openDeleteModal(
                    button.getAttribute("data-id"),
                    button.getAttribute("data-name")
                );
            }
        });
    }

    bindDetailActionButtons() {
        document.getElementById("detailEditButton")?.addEventListener("click", () => {
            if (!this.currentDetailData) return;
            if (!this.currentDetailData.canEdit) return;

            this.hideModal("gradeDetailModal");
            this.openEditModal({
                id: this.currentDetailData.id,
                code: this.currentDetailData.code,
                name: this.currentDetailData.name,
                category: this.currentDetailData.category,
                minScore: this.currentDetailData.minScore,
                maxScore: this.currentDetailData.maxScore,
                baseSalary: this.currentDetailData.baseSalary,
                status: this.currentDetailData.status,
                description: this.currentDetailData.description || "",
            });
        });

        document.getElementById("detailDeleteButton")?.addEventListener("click", () => {
            if (!this.currentDetailData) return;
            if (!this.currentDetailData.canDelete) return;

            this.hideModal("gradeDetailModal");
            this.openDeleteModal(this.currentDetailData.id, this.currentDetailData.name);
        });

        document
            .getElementById("detailDeactivateButton")
            ?.addEventListener("click", async () => {
                if (!this.currentDetailData) return;
                await this.deactivateGrade(this.currentDetailData.id);
            });
    }

    getCategoryLabel(category) {
        return category === "freelancer" ? "Freelancer" : "Karyawan Tetap";
    }

    getStatusLabel(status) {
        return status === "active" ? "Aktif" : "Non Aktif";
    }

    parseBoolean(value) {
        return String(value).toLowerCase() === "true" || value === "1";
    }

    getCsrfToken() {
        return (
            document
                .querySelector('meta[name="csrf-token"]')
                ?.getAttribute("content") || ""
        );
    }

    getMutationHeaders() {
        const headers = {
            Accept: "application/json",
            "X-Requested-With": "XMLHttpRequest",
        };

        const csrfToken = this.getCsrfToken();
        if (csrfToken) {
            headers["X-CSRF-TOKEN"] = csrfToken;
        }

        return headers;
    }

    async loadGrades() {
        this.showLoading();
        this.hideError();

        try {
            const response = await fetch(`${this.API_BASE_URL}?_t=${Date.now()}`, {
                headers: {
                    Accept: "application/json",
                },
                cache: "no-store",
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || "Gagal memuat data tier/grade");
            }

            this.gradeData = result.data || [];
            this.applyFilters();
        } catch (error) {
            this.showError(error.message || "Terjadi kesalahan saat memuat data");
            this.gradeData = [];
            this.filteredGradeData = [];
            this.renderTable([]);
            this.showEmptyState();
            this.updateSummaryCards([], []);
        } finally {
            this.hideLoading();
        }
    }

    applyFilters() {
        const search = (document.getElementById("gradeSearchInput")?.value || "")
            .toLowerCase()
            .trim();
        const status = document.getElementById("gradeStatusFilter")?.value || "all";
        const category = document.getElementById("gradeCategoryFilter")?.value || "all";

        this.filteredGradeData = this.gradeData.filter((grade) => {
            const code = (grade.grade_code || "").toLowerCase();
            const name = (grade.grade_name || "").toLowerCase();
            const employmentCategory = grade.employment_category || "karyawan_tetap";
            const searchMatch = !search || `${code} ${name}`.includes(search);
            const statusMatch = status === "all" || grade.status === status;
            const categoryMatch = category === "all" || employmentCategory === category;
            return searchMatch && statusMatch && categoryMatch;
        });

        this.renderTable(this.filteredGradeData);
        this.updateSummaryCards(this.gradeData, this.filteredGradeData);

        if (this.filteredGradeData.length === 0) {
            this.showEmptyState();
        } else {
            this.hideEmptyState();
        }
    }

    updateSummaryCards(allData, filteredData) {
        const totalCount = allData.length;
        const activeCount = allData.filter((grade) => grade.status === "active").length;

        const activeGrades = allData.filter((grade) => grade.status === "active");
        const minScore = activeGrades.length
            ? Math.min(...activeGrades.map((grade) => Number(grade.min_score || 0)))
            : null;
        const maxScore = activeGrades.length
            ? Math.max(...activeGrades.map((grade) => Number(grade.max_score || 0)))
            : null;

        const averageSalary = filteredData.length
            ? filteredData.reduce((sum, grade) => sum + Number(grade.base_salary || 0), 0) /
              filteredData.length
            : 0;

        document.getElementById("gradeTotalCount").textContent = String(totalCount);
        document.getElementById("gradeActiveCount").textContent = String(activeCount);
        document.getElementById("gradeCoverage").textContent =
            minScore === null || maxScore === null ? "-" : `${minScore} - ${maxScore}`;
        document.getElementById("gradeAverageSalary").textContent =
            filteredData.length === 0 ? "-" : this.formatRupiah(averageSalary);
        const meta = document.getElementById("gradeTableMeta");
        if (meta) {
            meta.textContent = `Menampilkan ${filteredData.length} dari ${totalCount} tier/grade`;
        }
    }

    renderTable(data) {
        const tbody = document.getElementById("gradesTableBody");
        if (!tbody) return;

        if (!Array.isArray(data) || data.length === 0) {
            tbody.innerHTML = "";
            return;
        }

        tbody.innerHTML = data
            .map((grade, index) => {
                const statusBadge =
                    grade.status === "active"
                        ? '<span class="badge-status badge-aktif"><i class="fas fa-circle" style="font-size:8px;"></i> Aktif</span>'
                        : '<span class="badge-status badge-nonaktif"><i class="fas fa-circle" style="font-size:8px;"></i> Non Aktif</span>';

                const description = grade.description || "";
                const gradeCode = this.escapeHtml(grade.grade_code);
                const gradeName = this.escapeHtml(grade.grade_name);
                const scoreRange = `${grade.min_score} - ${grade.max_score}`;
                const category = grade.employment_category || "karyawan_tetap";

                return `
                    <tr>
                        <td>${index + 1}</td>
                        <td>
                            <div class="grade-name">${gradeCode}</div>
                        </td>
                        <td>
                            <div class="grade-name">${gradeName}</div>
                            <div class="grade-sub">${this.escapeHtml(description || "Belum ada deskripsi grade.")}</div>
                        </td>
                        <td><span class="badge-category">${this.getCategoryLabel(category)}</span></td>
                        <td>${scoreRange}</td>
                        <td>${this.formatRupiah(grade.base_salary)}</td>
                        <td>${statusBadge}</td>
                        <td>
                            <div class="d-flex flex-wrap" style="gap: .5rem;">
                                <button type="button"
                                    class="btn btn-outline-info btn-sm btn-detail"
                                    data-id="${grade.id_salary_grade}"
                                    data-code="${this.escapeAttribute(grade.grade_code)}"
                                    data-name="${this.escapeAttribute(grade.grade_name)}"
                                    data-category="${this.escapeAttribute(category)}"
                                    data-min-score="${grade.min_score}"
                                    data-max-score="${grade.max_score}"
                                    data-base-salary="${grade.base_salary}"
                                    data-status="${grade.status}"
                                    data-description="${this.escapeAttribute(description)}"
                                    data-is-used="${Boolean(grade.is_used_in_master_salary)}"
                                    data-usage-count="${Number(grade.master_salary_usage_count || 0)}"
                                    data-can-edit="${Boolean(grade.can_edit)}"
                                    data-can-delete="${Boolean(grade.can_delete)}"
                                    data-can-deactivate="${Boolean(grade.can_deactivate)}"
                                    title="Detail & Aksi">
                                    <i class="fas fa-info-circle"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            })
            .join("");
    }

    openDetailModal(data) {
        this.currentDetailData = {
            ...data,
            canEdit: Boolean(data.canEdit),
            canDelete: Boolean(data.canDelete),
            canDeactivate: Boolean(data.canDeactivate),
        };

        const setText = (id, value) => {
            const element = document.getElementById(id);
            if (!element) return;
            element.textContent = value;
        };

        setText("detailGradeCode", data.code || "-");
        setText("detailGradeName", data.name || "-");
        setText("detailGradeCategory", this.getCategoryLabel(data.category));
        setText("detailGradeScore", `${data.minScore} - ${data.maxScore}`);
        setText("detailGradeSalary", this.formatRupiah(data.baseSalary || 0));
        setText("detailGradeStatus", this.getStatusLabel(data.status));
        setText(
            "detailGradeUsage",
            data.isUsed
                ? `Sudah digunakan (${data.usageCount || 0} data master gaji)`
                : "Belum pernah digunakan"
        );
        setText("detailGradeDescription", data.description || "Belum ada deskripsi grade.");

        const infoBox = document.getElementById("detailGradeRuleInfo");
        if (infoBox) {
            if (data.isUsed) {
                infoBox.style.display = "block";
                infoBox.textContent =
                    "Tier/grade ini sudah dipakai pada master gaji karyawan. Sesuai aturan, data hanya bisa dinonaktifkan.";
            } else {
                infoBox.style.display = "none";
                infoBox.textContent = "";
            }
        }

        const editButton = document.getElementById("detailEditButton");
        const deleteButton = document.getElementById("detailDeleteButton");
        const deactivateButton = document.getElementById("detailDeactivateButton");

        if (editButton) {
            editButton.style.display = data.canEdit ? "inline-block" : "none";
        }

        if (deleteButton) {
            deleteButton.style.display = data.canDelete ? "inline-block" : "none";
        }

        if (deactivateButton) {
            const showDeactivateButton = data.isUsed;
            deactivateButton.style.display = showDeactivateButton ? "inline-block" : "none";
            deactivateButton.disabled = !data.canDeactivate;
            deactivateButton.textContent = data.canDeactivate
                ? "Nonaktifkan"
                : "Sudah Non Aktif";
        }

        this.showModal("gradeDetailModal");
    }

    async addGrade() {
        this.resetFormErrors("add");
        const form = document.getElementById("addGradeForm");
        const submitButton = document.getElementById("addSubmitButton");
        if (!form) return;

        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }

        const formData = new FormData(form);
        formData.set(
            "base_salary",
            this.normalizeIntegerCurrency(formData.get("base_salary"))
        );

        try {
            submitButton.disabled = true;
            submitButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan...';

            const response = await fetch(this.API_BASE_URL, {
                method: "POST",
                headers: this.getMutationHeaders(),
                credentials: "same-origin",
                body: formData,
            });

            const result = await response.json();

            if (!response.ok) {
                if (response.status === 422 && result.errors) {
                    this.displayFormErrors(result.errors, "add");
                    throw new Error("Validasi gagal");
                }
                throw new Error(result.message || "Gagal menyimpan tier/grade");
            }

            this.hideModal("addGradeModal");
            this.showSuccess(result.message || "Tier/grade berhasil ditambahkan");
            form.reset();
            this.syncAddModalSelectValues();
            this.resetAddFormVisualState();
            this.loadGrades();
        } catch (error) {
            if (!error.message.includes("Validasi gagal")) {
                this.showError(error.message || "Gagal menyimpan tier/grade");
            }
        } finally {
            submitButton.disabled = false;
            submitButton.innerHTML = "Simpan";
        }
    }

    openEditModal(data) {
        document.getElementById("edit_grade_id").value = data.id;
        document.getElementById("edit_grade_code").value = data.code;
        document.getElementById("edit_grade_name").value = data.name;
        document.getElementById("edit_employment_category").value = data.category || "karyawan_tetap";
        document.getElementById("edit_min_score").value = data.minScore;
        document.getElementById("edit_max_score").value = data.maxScore;

        const baseSalaryInput = document.getElementById("edit_base_salary");
        const baseSalaryPreview = document.getElementById("edit_base_salary_preview");
        const normalizedBaseSalary = this.normalizeIntegerCurrency(data.baseSalary);
        if (baseSalaryInput) {
            baseSalaryInput.value =
                normalizedBaseSalary === "0"
                    ? ""
                    : this.formatThousandsFromDigits(normalizedBaseSalary);
        }
        if (baseSalaryPreview) {
            baseSalaryPreview.textContent = `Nilai tersimpan: ${this.formatRupiah(normalizedBaseSalary)}`;
        }

        document.getElementById("edit_status").value = data.status || "active";
        document.getElementById("edit_description").value = data.description || "";

        this.resetFormErrors("edit");
        this.showModal("editGradeModal");
    }

    async updateGrade() {
        this.resetFormErrors("edit");

        const form = document.getElementById("editGradeForm");
        const submitButton = document.getElementById("editSubmitButton");
        const id = document.getElementById("edit_grade_id").value;

        if (!form) return;
        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }

        const formData = new FormData(form);
        formData.set(
            "base_salary",
            this.normalizeIntegerCurrency(formData.get("base_salary"))
        );

        try {
            submitButton.disabled = true;
            submitButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan...';

            const response = await fetch(`${this.API_BASE_URL}/${id}`, {
                method: "POST",
                headers: this.getMutationHeaders(),
                credentials: "same-origin",
                body: formData,
            });

            const result = await response.json();

            if (!response.ok) {
                if (response.status === 422 && result.errors) {
                    this.displayFormErrors(result.errors, "edit");
                    throw new Error("Validasi gagal");
                }
                throw new Error(result.message || "Gagal memperbarui tier/grade");
            }

            this.hideModal("editGradeModal");
            this.showSuccess(result.message || "Tier/grade berhasil diperbarui");
            this.loadGrades();
        } catch (error) {
            if (!error.message.includes("Validasi gagal")) {
                this.showError(error.message || "Gagal memperbarui tier/grade");
            }
        } finally {
            submitButton.disabled = false;
            submitButton.innerHTML = "Simpan Perubahan";
        }
    }

    openDeleteModal(id, gradeName) {
        this.currentDeleteId = id;
        document.getElementById("deleteGradeName").textContent = gradeName || "grade";
        this.showModal("deleteModal");
    }

    closeDeleteModal() {
        this.currentDeleteId = null;
        this.hideModal("deleteModal");
    }

    confirmDelete() {
        if (!this.currentDeleteId) return;

        const id = this.currentDeleteId;
        this.closeDeleteModal();
        this.deleteGrade(id);
    }

    async deleteGrade(id) {
        try {
            this.showLoading();

            const response = await fetch(`${this.API_BASE_URL}/${id}`, {
                method: "DELETE",
                headers: this.getMutationHeaders(),
                credentials: "same-origin",
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || "Gagal menghapus tier/grade");
            }

            this.showSuccess(result.message || "Tier/grade berhasil dihapus");
            this.loadGrades();
        } catch (error) {
            this.showError(error.message || "Gagal menghapus tier/grade");
        } finally {
            this.hideLoading();
        }
    }

    async deactivateGrade(id) {
        try {
            const actionButton = document.getElementById("detailDeactivateButton");
            if (actionButton) {
                actionButton.disabled = true;
                actionButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memproses...';
            }

            const response = await fetch(`${this.API_BASE_URL}/${id}/deactivate`, {
                method: "POST",
                headers: this.getMutationHeaders(),
                credentials: "same-origin",
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || "Gagal menonaktifkan tier/grade");
            }

            this.hideModal("gradeDetailModal");
            this.showSuccess(result.message || "Tier/grade berhasil dinonaktifkan");
            await this.loadGrades();
        } catch (error) {
            this.showError(error.message || "Gagal menonaktifkan tier/grade");
        } finally {
            const actionButton = document.getElementById("detailDeactivateButton");
            if (actionButton) {
                actionButton.disabled = false;
                actionButton.textContent = "Nonaktifkan";
            }
        }
    }

    displayFormErrors(errors, type) {
        Object.keys(errors).forEach((field) => {
            const errorElement = document.getElementById(`${type}_${field}_error`);
            const inputElement = document.querySelector(`#${type}GradeForm [name='${field}']`);

            if (errorElement) {
                errorElement.textContent = errors[field][0];
                errorElement.style.display = "block";
            }

            if (inputElement) {
                inputElement.classList.add("is-invalid");
            }
        });
    }

    resetFormErrors(type) {
        document
            .querySelectorAll(`#${type}GradeForm .invalid-feedback`)
            .forEach((element) => {
                element.style.display = "none";
                element.textContent = "";
            });

        document
            .querySelectorAll(`#${type}GradeForm .is-invalid`)
            .forEach((element) => element.classList.remove("is-invalid"));
    }

    showModal(modalId) {
        const modal = document.getElementById(modalId);
        if (!modal) return;

        modal.classList.add("show");
        modal.style.display = "block";

        const backdrop = document.createElement("div");
        backdrop.className = "modal-backdrop fade show";
        backdrop.setAttribute("data-modal-backdrop", modalId);
        document.body.appendChild(backdrop);
        document.body.classList.add("modal-open");

        modal.querySelectorAll('[data-dismiss="modal"]').forEach((button) => {
            button.onclick = () => this.hideModal(modalId);
        });

        modal.onclick = (e) => {
            if (e.target === modal) {
                this.hideModal(modalId);
            }
        };
    }

    hideModal(modalId) {
        const modal = document.getElementById(modalId);
        if (!modal) return;

        modal.classList.remove("show");
        modal.style.display = "none";

        document
            .querySelectorAll(`.modal-backdrop[data-modal-backdrop='${modalId}']`)
            .forEach((backdrop) => backdrop.remove());

        if (!document.querySelector(".modal.show")) {
            document.body.classList.remove("modal-open");
            document.body.style.overflow = "";
            document.body.style.paddingRight = "";
        }
    }

    formatRupiah(amount) {
        return new Intl.NumberFormat("id-ID", {
            style: "currency",
            currency: "IDR",
            minimumFractionDigits: 0,
            maximumFractionDigits: 0,
        }).format(Number(amount || 0));
    }

    escapeHtml(text) {
        if (text === null || text === undefined) return "-";
        const div = document.createElement("div");
        div.textContent = String(text);
        return div.innerHTML;
    }

    escapeAttribute(value) {
        if (value === null || value === undefined) return "";
        return String(value)
            .replace(/&/g, "&amp;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;");
    }

    showLoading() {
        document.getElementById("loadingIndicator")?.style.setProperty("display", "block");
    }

    hideLoading() {
        document.getElementById("loadingIndicator")?.style.setProperty("display", "none");
    }

    showEmptyState() {
        document.getElementById("emptyState")?.style.setProperty("display", "block");
    }

    hideEmptyState() {
        document.getElementById("emptyState")?.style.setProperty("display", "none");
    }

    showSuccess(message) {
        const success = document.getElementById("successMessage");
        const successText = document.getElementById("successText");
        const error = document.getElementById("errorMessage");

        if (error) error.style.display = "none";

        if (success && successText) {
            successText.textContent = message;
            success.style.display = "block";
            setTimeout(() => this.hideSuccess(), 3500);
        }
    }

    hideSuccess() {
        document.getElementById("successMessage")?.style.setProperty("display", "none");
    }

    showError(message) {
        const error = document.getElementById("errorMessage");
        const errorText = document.getElementById("errorText");
        const success = document.getElementById("successMessage");

        if (success) success.style.display = "none";

        if (error && errorText) {
            errorText.textContent = message;
            error.style.display = "block";
            setTimeout(() => this.hideError(), 5000);
        }
    }

    hideError() {
        document.getElementById("errorMessage")?.style.setProperty("display", "none");
    }
}

let salaryGradeManager;

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => {
        salaryGradeManager = new SalaryGradeManager();
        window.salaryGradeManager = salaryGradeManager;
    });
} else {
    salaryGradeManager = new SalaryGradeManager();
    window.salaryGradeManager = salaryGradeManager;
}
