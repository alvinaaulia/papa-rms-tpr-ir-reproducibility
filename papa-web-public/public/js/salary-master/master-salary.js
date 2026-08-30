class SalaryManager {
    constructor() {
        this.API_BASE_URL = "/api/master-salary";
        this.detailBaseUrl =
            window.masterSalaryListConfig?.detailBaseUrl || "/director/data-master-payslip";
        this.salaryData = [];
        this.filteredSalaryData = [];

        if (document.readyState === "loading") {
            document.addEventListener("DOMContentLoaded", () => this.init());
        } else {
            this.init();
        }
    }

    init() {
        this.bindEvents();
        this.initFilterSelect2();
        this.loadSalaries();
        this.showStoredFlash();
    }

    bindEvents() {
        document.getElementById("refreshButton")?.addEventListener("click", () => {
            this.loadSalaries();
        });

        document.getElementById("salarySearchInput")?.addEventListener("input", () => {
            this.applyFilters();
        });

        document.getElementById("salaryStatusFilter")?.addEventListener("change", () => {
            this.applyFilters();
        });

        document.getElementById("salaryCategoryFilter")?.addEventListener("change", () => {
            this.applyFilters();
        });
    }

    initFilterSelect2() {
        if (!window.jQuery || typeof window.jQuery.fn.select2 !== "function") {
            return;
        }

        ["salaryStatusFilter", "salaryCategoryFilter"].forEach((id) => {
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

    getCategoryLabel(category) {
        return category === "freelancer" ? "Freelancer" : "Karyawan Tetap";
    }

    showStoredFlash() {
        const flash = localStorage.getItem("masterSalaryFlash");
        if (!flash) return;

        try {
            const parsed = JSON.parse(flash);
            if (parsed.type === "success") {
                this.showSuccess(parsed.message || "Data berhasil disimpan");
            } else {
                this.showError(parsed.message || "Terjadi kesalahan");
            }
        } catch (error) {
            console.error("Failed to parse flash message", error);
        }

        localStorage.removeItem("masterSalaryFlash");
    }

    formatRupiah(amount) {
        const number = Number(amount || 0);
        return new Intl.NumberFormat("id-ID", {
            style: "currency",
            currency: "IDR",
            minimumFractionDigits: 0,
            maximumFractionDigits: 0,
        }).format(number);
    }

    escapeHtml(text) {
        if (text === null || text === undefined) return "-";
        const div = document.createElement("div");
        div.textContent = String(text);
        return div.innerHTML;
    }

    async loadSalaries() {
        this.showLoading();
        this.hideError();

        try {
            const timestamp = Date.now();
            const response = await fetch(`${this.API_BASE_URL}?_t=${timestamp}`, {
                headers: {
                    Accept: "application/json",
                },
                cache: "no-store",
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || "Gagal memuat data master gaji");
            }

            this.salaryData = result.data || [];
            this.updateSummaryCards(this.salaryData);
            this.applyFilters();
        } catch (error) {
            this.showError(error.message || "Terjadi kesalahan saat memuat data");
            this.salaryData = [];
            this.filteredSalaryData = [];
            this.renderTable([]);
            this.showEmptyState();
            this.updateSummaryCards([]);
        } finally {
            this.hideLoading();
        }
    }

    applyFilters() {
        const search = (document.getElementById("salarySearchInput")?.value || "")
            .toLowerCase()
            .trim();
        const statusFilter = document.getElementById("salaryStatusFilter")?.value || "all";
        const categoryFilter =
            document.getElementById("salaryCategoryFilter")?.value || "all";

        this.filteredSalaryData = this.salaryData.filter((item) => {
            const name = (item.user?.name || "").toLowerCase();
            const grade = (item.tier_grade || "").toLowerCase();
            const category = this.getCategoryLabel(
                item.employee_category || "karyawan_tetap"
            ).toLowerCase();
            const haystack = `${name} ${grade} ${category}`;

            const searchMatch = !search || haystack.includes(search);
            const statusMatch = statusFilter === "all" || item.status === statusFilter;
            const categoryMatch =
                categoryFilter === "all" ||
                (item.employee_category || "karyawan_tetap") === categoryFilter;

            return searchMatch && statusMatch && categoryMatch;
        });

        this.renderTable(this.filteredSalaryData);

        if (this.filteredSalaryData.length === 0) {
            this.showEmptyState();
        } else {
            this.hideEmptyState();
        }
    }

    updateSummaryCards(data) {
        const total = data.length;
        const active = data.filter((item) => item.status === "active").length;
        const inactive = total - active;

        const latestItem = [...data]
            .filter((item) => item.updated_at)
            .sort((a, b) => new Date(b.updated_at) - new Date(a.updated_at))[0];

        document.getElementById("salaryTotalCount").textContent = String(total);
        document.getElementById("salaryActiveCount").textContent = String(active);
        document.getElementById("salaryInactiveCount").textContent = String(inactive);
        document.getElementById("salaryLatestUpdate").textContent = latestItem
            ? this.formatDateTime(latestItem.updated_at)
            : "-";
    }

    updateTableMeta(count) {
        const meta = document.getElementById("salaryTableMeta");
        if (!meta) return;

        meta.textContent = `Menampilkan ${count} data master gaji`;
    }

    renderTable(data) {
        const tbody = document.getElementById("salariesTableBody");
        if (!tbody) return;

        if (!Array.isArray(data) || data.length === 0) {
            tbody.innerHTML = "";
            this.updateTableMeta(0);
            return;
        }

        tbody.innerHTML = data
            .map((item, index) => {
                const statusBadge =
                    item.status === "active"
                        ? '<span class="badge-status badge-aktif"><i class="fas fa-circle" style="font-size:8px;"></i> Aktif</span>'
                        : '<span class="badge-status badge-nonaktif"><i class="fas fa-circle" style="font-size:8px;"></i> Non Aktif</span>';

                const userName = this.escapeHtml(item.user?.name || "-");
                const employeeCategory = item.employee_category || "karyawan_tetap";
                const employeeCategoryLabel = this.getCategoryLabel(employeeCategory);
                const tierGrade = this.escapeHtml(item.tier_grade || "-");
                const period = this.formatPeriodRange(item.period_start, item.period_end);
                const updatedAt = item.updated_at
                    ? `Diperbarui ${this.formatDateTime(item.updated_at)}`
                    : "Belum ada update";
                const detailUrl = `${this.detailBaseUrl}/${encodeURIComponent(
                    item.id_master_salary
                )}`;

                return `
                    <tr>
                        <td>${index + 1}</td>
                        <td>
                            <div class="salary-name">${userName}</div>
                            <div class="salary-sub">${updatedAt}</div>
                        </td>
                        <td><span class="salary-category-pill">${employeeCategoryLabel}</span></td>
                        <td><span class="salary-grade-pill">${tierGrade}</span></td>
                        <td>
                            <span class="salary-amount">${this.formatRupiah(item.salary_amount)}</span>
                        </td>
                        <td>${period}</td>
                        <td>${statusBadge}</td>
                        <td>
                            <div class="salary-action-group">
                                <a href="${detailUrl}" class="btn btn-primary btn-sm salary-btn-detail">
                                    Detail
                                </a>
                            </div>
                        </td>
                    </tr>
                `;
            })
            .join("");

        this.updateTableMeta(data.length);
    }

    formatPeriodRange(start, end) {
        if (!start && !end) return "-";
        if (start && !end) return this.formatDate(start);
        if (!start && end) return this.formatDate(end);
        return `${this.formatDate(start)} s/d ${this.formatDate(end)}`;
    }

    formatDate(value) {
        if (!value) return "-";

        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return "-";

        return date.toLocaleDateString("id-ID", {
            day: "2-digit",
            month: "short",
            year: "numeric",
        });
    }

    formatDateTime(value) {
        if (!value) return "-";

        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return "-";

        return date.toLocaleDateString("id-ID", {
            day: "2-digit",
            month: "short",
            year: "numeric",
        });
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
        const successElement = document.getElementById("successMessage");
        const successText = document.getElementById("successText");
        const errorElement = document.getElementById("errorMessage");

        if (errorElement) errorElement.style.display = "none";

        if (successElement && successText) {
            successText.textContent = message;
            successElement.style.display = "block";

            setTimeout(() => this.hideSuccess(), 3500);
        }
    }

    hideSuccess() {
        const successElement = document.getElementById("successMessage");
        if (successElement) successElement.style.display = "none";
    }

    showError(message) {
        const errorElement = document.getElementById("errorMessage");
        const errorText = document.getElementById("errorText");
        const successElement = document.getElementById("successMessage");

        if (successElement) successElement.style.display = "none";

        if (errorElement && errorText) {
            errorText.textContent = message;
            errorElement.style.display = "block";

            setTimeout(() => this.hideError(), 5000);
        }
    }

    hideError() {
        const errorElement = document.getElementById("errorMessage");
        if (errorElement) errorElement.style.display = "none";
    }
}

let salaryManager;

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => {
        salaryManager = new SalaryManager();
        window.salaryManager = salaryManager;
    });
} else {
    salaryManager = new SalaryManager();
    window.salaryManager = salaryManager;
}

