class MasterSalaryRaiseConfirmation {
    constructor() {
        this.API_BASE_URL = "/api/master-salary";
        this.STORAGE_KEY = "pendingMasterSalaryRaiseAssessment";
        this.payload = null;

        if (document.readyState === "loading") {
            document.addEventListener("DOMContentLoaded", () => this.init());
        } else {
            this.init();
        }
    }

    init() {
        this.payload = this.readPayload();
        this.bindEvents();

        if (!this.payload) {
            this.showError("Data assessment kenaikan gaji tidak ditemukan. Silakan isi form kembali.");
            this.setSubmitButtonsLoading(false, true);
            return;
        }

        this.renderSummary();
        this.initializePeriodInputs();
    }

    bindEvents() {
        this.getSubmitButtons().forEach((button) => {
            if (!button.dataset.defaultHtml) {
                button.dataset.defaultHtml = button.innerHTML;
            }

            button.addEventListener("click", (e) => {
                e.preventDefault();
                this.submitMasterSalary();
            });
        });
    }

    getCategoryLabel(category) {
        return category === "freelancer" ? "Freelancer" : category === "karyawan_tetap" ? "Karyawan Tetap" : "-";
    }

    readPayload() {
        try {
            const raw = sessionStorage.getItem(this.STORAGE_KEY);
            if (!raw) return null;
            return JSON.parse(raw);
        } catch (error) {
            console.error("Failed to parse payload", error);
            return null;
        }
    }

    renderSummary() {
        const profile = this.payload.performance_profile || {};
        const breakdown = this.payload.score_breakdown || {};

        this.setText("summaryEmployee", this.payload.employee_name || "-");
        this.setText("summaryEmployeeCategory", this.payload.employee_category_label || this.getCategoryLabel(this.payload.employee_category));
        this.setText("summaryCurrentPosition", profile.current_position || "-");
        this.setText("summaryAssessmentPeriod", profile.assessment_period_label || this.formatAssessmentPeriod(profile.assessment_period));
        this.setText("summaryScore", `${this.payload.score} / 100`);
        this.setText("summaryAverageScore", breakdown.average_score !== undefined ? `${breakdown.average_score}` : "-");
        this.setText("summaryGrade", `${this.payload.grade.grade_code} - ${this.payload.grade.grade_name}`);
        this.setText("summaryBaseSalary", this.formatRupiah(this.payload.grade.base_salary));

        const criteriaBody = document.getElementById("criteriaSummaryBody");
        if (criteriaBody) {
            criteriaBody.innerHTML = Object.values(this.payload.criteria || {})
                .map((criteria) => {
                    const weightPercent = Math.round(Number(criteria.weight || 0) * 100);
                    return `
                        <tr>
                            <td>${criteria.label}</td>
                            <td class="text-center">${criteria.value}</td>
                            <td class="text-center">${weightPercent}%</td>
                        </tr>
                    `;
                })
                .join("");
        }

        const summaryPerformanceText = profile.performance_summary?.trim()
            ? profile.performance_summary.trim()
            : "Tidak ada ringkasan kinerja tambahan.";
        this.setText("summaryPerformanceSummary", summaryPerformanceText);

        const note = this.payload.assessment_note || "";
        if (note.trim()) {
            this.setText("summaryNote", note);
            const wrapper = document.getElementById("summaryNoteWrapper");
            if (wrapper) {
                wrapper.style.display = "block";
            }
        }
    }

    setText(id, value) {
        const element = document.getElementById(id);
        if (!element) return;
        element.textContent = value;
    }

    initializePeriodInputs() {
        const periodStartInput = document.getElementById("period_start");
        const periodEndInput = document.getElementById("period_end");

        if (!periodStartInput && !periodEndInput) {
            return;
        }

        const { periodStart, periodEnd } = this.resolvePeriodRange(
            this.payload?.performance_profile?.assessment_period
        );

        if (periodStartInput && !periodStartInput.value) {
            periodStartInput.value = periodStart;
        }

        if (periodEndInput && !periodEndInput.value) {
            periodEndInput.value = periodEnd;
        }
    }

    resolvePeriodRange(period) {
        const periodPattern = /^\d{4}-\d{2}$/;
        let year;
        let month;

        if (periodPattern.test(String(period || ""))) {
            const [periodYear, periodMonth] = period.split("-");
            year = Number(periodYear);
            month = Number(periodMonth);
        } else {
            const now = new Date();
            year = now.getFullYear();
            month = now.getMonth() + 1;
        }

        const firstDay = new Date(year, month - 1, 1);
        const lastDay = new Date(year, month, 0);

        return {
            periodStart: this.toDateInputValue(firstDay),
            periodEnd: this.toDateInputValue(lastDay),
        };
    }

    toDateInputValue(date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, "0");
        const day = String(date.getDate()).padStart(2, "0");
        return `${year}-${month}-${day}`;
    }

    async submitMasterSalary() {
        this.hideMessages();
        this.clearFieldError("period_start");
        this.clearFieldError("period_end");

        if (!this.payload) {
            this.showError("Data assessment kenaikan gaji tidak tersedia.");
            return;
        }

        const userId = this.payload?.id_user || "";
        const salaryAmount = Number(this.payload?.grade?.base_salary || 0);
        const fallbackRange = this.resolvePeriodRange(
            this.payload?.performance_profile?.assessment_period
        );
        const periodStart = document.getElementById("period_start")?.value || fallbackRange.periodStart;
        const periodEnd = document.getElementById("period_end")?.value || fallbackRange.periodEnd;

        if (!userId) {
            this.showError("Data karyawan tidak ditemukan dari hasil penilaian. Silakan kembali ke form assessment.");
            return;
        }

        if (!salaryAmount || salaryAmount <= 0) {
            this.showError("Nominal gaji tidak valid.");
            return;
        }

        if (!periodStart || !periodEnd) {
            if (!periodStart) {
                this.setFieldError("period_start", "Periode mulai wajib diisi.");
            }

            if (!periodEnd) {
                this.setFieldError("period_end", "Periode selesai wajib diisi.");
            }

            this.showError("Periode mulai dan periode selesai wajib diisi.");
            return;
        }

        if (new Date(periodEnd) < new Date(periodStart)) {
            this.setFieldError("period_start", "Periode mulai harus sebelum atau sama dengan periode selesai.");
            this.setFieldError("period_end", "Periode selesai tidak boleh lebih awal dari periode mulai.");
            this.showError("Periode selesai tidak boleh lebih awal dari periode mulai.");
            return;
        }

        this.setSubmitButtonsLoading(true);

        try {
            const formData = new FormData();
            formData.append("id_user", userId);
            formData.append("employee_category", this.payload.employee_category);
            formData.append("salary_amount", salaryAmount.toString());
            formData.append("status", "active");
            formData.append("tier_grade", this.payload.grade.grade_code);
            formData.append("evaluation_score", String(this.payload.score));
            formData.append("period_start", periodStart);
            formData.append("period_end", periodEnd);
            formData.append("assessment_notes", this.buildAssessmentNotes());

            const response = await fetch(this.API_BASE_URL, {
                method: "POST",
                headers: {
                    Accept: "application/json",
                    "X-CSRF-TOKEN": this.getCsrfToken(),
                    "X-Requested-With": "XMLHttpRequest",
                },
                body: formData,
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                const errorMessage = result.message || "Gagal menyimpan data master gaji";
                throw new Error(errorMessage);
            }

            sessionStorage.removeItem(this.STORAGE_KEY);
            localStorage.setItem(
                "masterSalaryFlash",
                JSON.stringify({
                    type: "success",
                    message: "Master gaji skema kenaikan berhasil dibuat berdasarkan assessment kinerja.",
                })
            );

            this.showSuccess("Data berhasil disimpan. Mengalihkan ke halaman master gaji...");
            setTimeout(() => {
                window.location.href = "/director/data-master-payslip";
            }, 1200);
        } catch (error) {
            this.showError(error.message || "Gagal menyimpan data");
        } finally {
            this.setSubmitButtonsLoading(false);
        }
    }

    getCsrfToken() {
        const metaToken = document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute("content")
            ?.trim();

        if (metaToken) {
            return metaToken;
        }

        const xsrfCookie = document.cookie
            .split(";")
            .map((item) => item.trim())
            .find((item) => item.startsWith("XSRF-TOKEN="));

        if (!xsrfCookie) {
            return "";
        }

        const encoded = xsrfCookie.substring("XSRF-TOKEN=".length);
        try {
            return decodeURIComponent(encoded);
        } catch (error) {
            return encoded;
        }
    }

    getSubmitButtons() {
        return Array.from(
            document.querySelectorAll(".js-save-master-salary-trigger")
        );
    }

    setSubmitButtonsLoading(isLoading, forceDisabled = false) {
        this.getSubmitButtons().forEach((button) => {
            if (!button.dataset.defaultHtml) {
                button.dataset.defaultHtml = button.innerHTML;
            }

            button.disabled = forceDisabled || isLoading;

            if (isLoading) {
                button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan...';
            } else {
                button.innerHTML = button.dataset.defaultHtml;
            }
        });
    }

    buildAssessmentNotes() {
        const criteriaText = Object.values(this.payload.criteria || {})
            .map((criteria) => `${criteria.label}: ${criteria.value} (bobot ${Math.round(Number(criteria.weight || 0) * 100)}%)`)
            .join("; ");

        const profile = this.payload.performance_profile || {};
        const breakdown = this.payload.score_breakdown || {};

        const profileSummary = [
            `Kategori Karyawan: ${this.payload.employee_category_label || this.getCategoryLabel(this.payload.employee_category)}`,
            `Jabatan: ${profile.current_position || "-"}`,
            `Periode Assessment: ${profile.assessment_period_label || this.formatAssessmentPeriod(profile.assessment_period)}`,
            `Ringkasan Kinerja: ${profile.performance_summary || "-"}`,
        ].join(" | ");

        const scoreSummary = `Skor Akhir ${this.payload.score}/100 (Total Nilai ${breakdown.total_point ?? 0}, Rata-rata ${breakdown.average_score ?? 0})`;
        const extraNote = this.payload.assessment_note?.trim();
        const base = `[Penilaian Kenaikan Gaji] ${scoreSummary}. ${profileSummary}. Detail Kriteria: ${criteriaText}`;

        return extraNote ? `${base}. Catatan Tambahan: ${extraNote}` : base;
    }

    formatAssessmentPeriod(value) {
        if (!value) return "-";

        const date = new Date(`${value}-01T00:00:00`);
        if (Number.isNaN(date.getTime())) {
            return value;
        }

        return date.toLocaleDateString("id-ID", { month: "long", year: "numeric" });
    }

    formatRupiah(value) {
        return new Intl.NumberFormat("id-ID", {
            style: "currency",
            currency: "IDR",
            minimumFractionDigits: 0,
            maximumFractionDigits: 0,
        }).format(Number(value || 0));
    }

    setFieldError(field, message) {
        const input = document.getElementById(field);
        const error = document.getElementById(`${field}_error`);

        if (input) {
            input.classList.add("is-invalid");
        }

        if (error) {
            error.textContent = message;
            error.style.display = "block";
        }
    }

    clearFieldError(field) {
        const input = document.getElementById(field);
        const error = document.getElementById(`${field}_error`);

        if (input) {
            input.classList.remove("is-invalid");
        }

        if (error) {
            error.textContent = "";
            error.style.display = "none";
        }
    }

    showError(message) {
        const element = document.getElementById("confirmationError");
        if (!element) return;
        element.textContent = message;
        element.style.display = "block";
    }

    showSuccess(message) {
        const element = document.getElementById("confirmationSuccess");
        if (!element) return;
        element.textContent = message;
        element.style.display = "block";
    }

    hideMessages() {
        const errorElement = document.getElementById("confirmationError");
        const successElement = document.getElementById("confirmationSuccess");

        if (errorElement) {
            errorElement.style.display = "none";
            errorElement.textContent = "";
        }

        if (successElement) {
            successElement.style.display = "none";
            successElement.textContent = "";
        }
    }
}

let masterSalaryRaiseConfirmation;

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => {
        masterSalaryRaiseConfirmation = new MasterSalaryRaiseConfirmation();
        window.masterSalaryRaiseConfirmation = masterSalaryRaiseConfirmation;
    });
} else {
    masterSalaryRaiseConfirmation = new MasterSalaryRaiseConfirmation();
    window.masterSalaryRaiseConfirmation = masterSalaryRaiseConfirmation;
}
