class MasterSalaryRaiseAssessment {
    constructor() {
        this.USERS_API_URL = "/api/employees";
        this.USER_DETAIL_API_BASE_URL = "/api/employees/show-employees";
        this.MASTER_SALARY_API_URL = "/api/master-salary";
        this.GRADES_API_URL = "/api/salary-grades?status=active";
        this.STORAGE_KEY = "pendingMasterSalaryRaiseAssessment";
        this.employeeDirectory = new Map();
        this.categoryHydrationInFlight = new Set();
        this.criteriaConfig = [
            { id: "score_skill", label: "Penguasaan Skill/Teknis Pekerjaan", weight: 0.1 },
            { id: "score_work_quality", label: "Kualitas Hasil Kerja", weight: 0.1 },
            { id: "score_productivity", label: "Produktivitas Kerja", weight: 0.1 },
            { id: "score_discipline", label: "Kedisiplinan", weight: 0.1 },
            { id: "score_honesty", label: "Kejujuran", weight: 0.1 },
            { id: "score_integrity", label: "Integritas", weight: 0.1 },
            { id: "score_responsibility", label: "Tanggung Jawab", weight: 0.1 },
            { id: "score_teamwork", label: "Kerja Sama Tim", weight: 0.1 },
            { id: "score_communication", label: "Komunikasi", weight: 0.1 },
            { id: "score_initiative", label: "Inisiatif & Problem Solving", weight: 0.1 },
        ];

        this.gradeOptions = [];
    }

    async init() {
        this.bindEvents();
        this.resetEmployeeCategoryField();
        this.initSelect2();
        await Promise.all([this.loadEmployees(), this.loadGrades()]);
        this.setDefaultAssessmentPeriod();
        this.updatePreview();
    }

    bindEvents() {
        const form = document.getElementById("salaryRaiseAssessmentForm");
        if (form) {
            form.addEventListener("change", () => this.updatePreview());
            form.addEventListener("input", () => this.updatePreview());
        }

        document.getElementById("id_user")?.addEventListener("change", () => {
            this.syncEmployeeCategoryFromSelection();
            this.updatePreview();
        });

        document.getElementById("salaryRaiseAssessmentForm")?.addEventListener("submit", (e) => {
            e.preventDefault();
            this.handleSubmit();
        });
    }

    setDefaultAssessmentPeriod() {
        const periodInput = document.getElementById("assessment_period");
        if (!periodInput || periodInput.value) return;

        const now = new Date();
        const month = String(now.getMonth() + 1).padStart(2, "0");
        periodInput.value = `${now.getFullYear()}-${month}`;
    }

    getCategoryLabel(category) {
        return category === "freelancer" ? "Freelancer" : category === "karyawan_tetap" ? "Karyawan Tetap" : "-";
    }

    async loadEmployees() {
        try {
            const response = await fetch(`${this.USERS_API_URL}?_t=${Date.now()}`, {
                headers: {
                    Accept: "application/json",
                },
                cache: "no-store",
            });

            const result = await response.json();
            if (!response.ok || result.status !== "success") {
                throw new Error(result.message || "Gagal memuat data karyawan");
            }

            let users = this.normalizeEmployees(result.data || []);
            if (!users.length) {
                users = await this.loadPreviousMasterSalaryUsers();
            }
            this.populateEmployeeDropdown(users);
        } catch (error) {
            const fallbackUsers = await this.loadPreviousMasterSalaryUsers();
            this.populateEmployeeDropdown(fallbackUsers);
            if (fallbackUsers.length) {
                this.showInfo("Data karyawan aktif tidak tersedia. Menampilkan opsi karyawan dari data master gaji sebelumnya.");
            } else {
                this.showError(error.message || "Gagal memuat data karyawan");
            }
        }
    }

    async loadPreviousMasterSalaryUsers() {
        try {
            const response = await fetch(`${this.MASTER_SALARY_API_URL}?_t=${Date.now()}`, {
                headers: {
                    Accept: "application/json",
                },
                cache: "no-store",
            });

            const result = await response.json();
            if (!response.ok || !result.success || !Array.isArray(result.data)) {
                return [];
            }

            const uniqueUsers = new Map();
            result.data.forEach((item) => {
                const id = item?.user?.id || item?.id_user;
                const name = item?.user?.name;
                if (!id || !name || uniqueUsers.has(id)) return;
                uniqueUsers.set(id, {
                    id,
                    name,
                    employee_category: this.normalizeEmployeeCategory(item?.employee_category || ""),
                });
            });

            return Array.from(uniqueUsers.values());
        } catch (error) {
            return [];
        }
    }

    async loadGrades() {
        try {
            const response = await fetch(this.GRADES_API_URL, {
                headers: {
                    Accept: "application/json",
                },
                cache: "no-store",
            });

            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || "Gagal memuat tier/grade");
            }

            this.gradeOptions = result.data || [];

            if (this.gradeOptions.length === 0) {
                this.showInfo(
                    "Belum ada tier/grade aktif. Silakan atur terlebih dahulu di halaman Tier/Grade Gaji."
                );
            }
        } catch (error) {
            this.showError(error.message || "Gagal memuat tier/grade");
            this.gradeOptions = [];
        }
    }

    populateEmployeeDropdown(users) {
        const select = document.getElementById("id_user");
        if (!select) return;
        const previousValue = select.value || "";
        this.employeeDirectory = new Map();

        select.innerHTML = '<option value="">Pilih karyawan</option>';

        users.forEach((user) => {
            const option = document.createElement("option");
            option.value = user.id;
            option.textContent = user.name;
            option.dataset.employeeCategory = user.employee_category || "";
            select.appendChild(option);
            this.employeeDirectory.set(String(user.id), {
                id: String(user.id),
                name: user.name,
                employee_category: user.employee_category || "",
            });
        });

        const hasPreviousValue = Array.from(select.options).some(
            (option) => option.value === previousValue
        );
        if (hasPreviousValue) {
            select.value = previousValue;
        }

        this.reinitializeSelect2For("id_user");
        this.syncEmployeeCategoryFromSelection();
    }

    initSelect2() {
        if (!window.jQuery || typeof window.jQuery.fn.select2 !== "function") {
            return;
        }

        const $ = window.jQuery;
        const $form = $("#salaryRaiseAssessmentForm");
        if (!$form.length) {
            return;
        }

        $form.find("select.form-control").each((_, element) => {
            this.reinitializeSelect2For(element.id || "", element);
        });
    }

    reinitializeSelect2For(selectId, selectElement = null) {
        if (!window.jQuery || typeof window.jQuery.fn.select2 !== "function") {
            return;
        }

        const $ = window.jQuery;
        const $select = selectElement ? $(selectElement) : $("#" + selectId);
        const $dropdownParent = $(".assessment-page").first();

        if (!$select.length) {
            return;
        }

        const resolvedSelectId = selectId || $select.attr("id") || "";
        const isEmployeeSelect = resolvedSelectId === "id_user";

        try {
            if ($select.data("select2") || $select.hasClass("select2-hidden-accessible")) {
                $select.select2("destroy");
            }
        } catch (error) {
            // Ignore stale Select2 state and continue with clean re-initialization.
        }

        $select.select2({
            width: "100%",
            minimumResultsForSearch: isEmployeeSelect ? 0 : Infinity,
            dropdownParent: $dropdownParent.length ? $dropdownParent : undefined,
        });

        $select.off(".previewUpdate");
        $select.on("select2:select.previewUpdate select2:clear.previewUpdate", () => {
            this.updatePreview();
        });
    }

    resetEmployeeCategoryField() {
        const hiddenField = document.getElementById("employee_category");
        const displayField = document.getElementById("employee_category_display");

        if (hiddenField) {
            hiddenField.value = "";
        }
        if (displayField) {
            displayField.value = "";
        }
    }

    normalizeEmployeeCategory(value) {
        const normalized = String(value || "")
            .trim()
            .toLowerCase()
            .replace(/\s+/g, "_");

        if (["karyawan_tetap", "tetap", "pegawai_tetap", "permanent"].includes(normalized)) {
            return "karyawan_tetap";
        }

        if (["freelancer", "freelance", "kontrak", "contract"].includes(normalized)) {
            return "freelancer";
        }

        return "";
    }

    resolveEmployeeCategory(employee) {
        const profileData = employee?.profiles;
        const profile = Array.isArray(profileData) ? profileData[0] : profileData;

        const candidates = [
            employee?.employee_category,
            employee?.employee?.employee_category,
            employee?.employee?.type,
            profile?.employment_status,
            profile?.type_of_employment,
            employee?.employment_status,
            employee?.type_of_employment,
            employee?.type,
        ];

        for (const candidate of candidates) {
            const normalizedCategory = this.normalizeEmployeeCategory(candidate);
            if (normalizedCategory) {
                return normalizedCategory;
            }
        }

        return "";
    }

    normalizeEmployees(rawEmployees) {
        if (!Array.isArray(rawEmployees)) {
            return [];
        }

        return rawEmployees
            .map((employee) => {
                const id = employee?.id;
                const name = employee?.name;
                if (!id || !name) {
                    return null;
                }

                return {
                    id,
                    name,
                    employee_category: this.resolveEmployeeCategory(employee),
                };
            })
            .filter(Boolean);
    }

    setEmployeeCategoryField(category) {
        const hiddenField = document.getElementById("employee_category");
        const displayField = document.getElementById("employee_category_display");
        const normalizedCategory = this.normalizeEmployeeCategory(category);
        const label = normalizedCategory ? this.getCategoryLabel(normalizedCategory) : "";

        if (hiddenField) {
            hiddenField.value = normalizedCategory;
        }
        if (displayField) {
            displayField.value = label;
        }
    }

    syncEmployeeCategoryFromSelection() {
        const employeeSelect = document.getElementById("id_user");
        if (!employeeSelect) return;

        const selectedUserId = String(employeeSelect.value || "").trim();
        if (!selectedUserId) {
            this.resetEmployeeCategoryField();
            return;
        }

        const optionCategory = this.normalizeEmployeeCategory(
            employeeSelect.options[employeeSelect.selectedIndex]?.dataset?.employeeCategory || ""
        );
        const mappedEmployee = this.employeeDirectory.get(selectedUserId);
        const mappedCategory = this.normalizeEmployeeCategory(mappedEmployee?.employee_category || "");

        const resolvedCategory = optionCategory || mappedCategory || "";
        this.setEmployeeCategoryField(resolvedCategory);

        if (!resolvedCategory) {
            this.hydrateEmployeeCategoryFromApi(selectedUserId);
        }
    }

    async hydrateEmployeeCategoryFromApi(userId) {
        const normalizedUserId = String(userId || "").trim();
        if (!normalizedUserId || this.categoryHydrationInFlight.has(normalizedUserId)) {
            return;
        }

        this.categoryHydrationInFlight.add(normalizedUserId);

        try {
            const response = await fetch(
                `${this.USER_DETAIL_API_BASE_URL}/${encodeURIComponent(normalizedUserId)}?_t=${Date.now()}`,
                {
                    headers: {
                        Accept: "application/json",
                    },
                    cache: "no-store",
                }
            );

            const result = await response.json();
            if (!response.ok || result.status !== "success" || !result.data) {
                return;
            }

            const hydratedCategory = this.resolveEmployeeCategory(result.data);
            if (!hydratedCategory) {
                return;
            }

            const previousRecord = this.employeeDirectory.get(normalizedUserId) || {};
            this.employeeDirectory.set(normalizedUserId, {
                id: normalizedUserId,
                name: result.data?.name || previousRecord.name || "",
                employee_category: hydratedCategory,
            });

            const employeeSelect = document.getElementById("id_user");
            if (employeeSelect && String(employeeSelect.value || "").trim() === normalizedUserId) {
                const selectedOption = employeeSelect.options[employeeSelect.selectedIndex];
                if (selectedOption) {
                    selectedOption.dataset.employeeCategory = hydratedCategory;
                }
                this.setEmployeeCategoryField(hydratedCategory);
                this.updatePreview();
            }
        } catch (error) {
            if (typeof console !== "undefined") {
                console.warn("[MasterSalaryRaiseAssessment] Failed to hydrate employee category", error);
            }
        } finally {
            this.categoryHydrationInFlight.delete(normalizedUserId);
        }
    }

    getSelectedCandidateName() {
        const employeeSelect = document.getElementById("id_user");
        return employeeSelect?.options[employeeSelect.selectedIndex]?.text?.trim() || "";
    }

    computeScore() {
        const criteriaValues = {};
        let totalPoint = 0;
        let allCriteriaFilled = true;

        this.criteriaConfig.forEach((criteria) => {
            const value = Number(document.getElementById(criteria.id)?.value || 0);
            if (!value) {
                allCriteriaFilled = false;
            }

            criteriaValues[criteria.id] = {
                label: criteria.label,
                value,
                weight: criteria.weight,
                weighted_point: Number((value * criteria.weight).toFixed(2)),
            };

            totalPoint += value;
        });

        const employeeCategory = document.getElementById("employee_category")?.value || "";
        const currentPosition = document.getElementById("current_position")?.value?.trim() || "";
        const assessmentPeriod = document.getElementById("assessment_period")?.value || "";

        const criteriaCount = this.criteriaConfig.length;
        const averageScore = criteriaCount ? Number((totalPoint / criteriaCount).toFixed(2)) : 0;
        const finalScore = criteriaCount ? Math.round((totalPoint / (criteriaCount * 5)) * 100) : 0;

        return {
            criteriaValues,
            totalPoint,
            averageScore,
            finalScore,
            allCriteriaFilled,
            allProfileFilled: Boolean(employeeCategory) && Boolean(currentPosition) && Boolean(assessmentPeriod),
            employeeCategory,
            currentPosition,
            assessmentPeriod,
        };
    }

    resolveGrade(score, employeeCategory) {
        return (this.gradeOptions || []).find((grade) => {
            return (
                (grade.employment_category || "karyawan_tetap") === employeeCategory &&
                Number(grade.min_score) <= score &&
                Number(grade.max_score) >= score
            );
        });
    }

    updatePreview() {
        this.syncEmployeeCategoryFromSelection();
        const scoreData = this.computeScore();
        const grade = this.resolveGrade(scoreData.finalScore, scoreData.employeeCategory);

        const canPreview = scoreData.allCriteriaFilled && scoreData.allProfileFilled;

        document.getElementById("previewCategory").textContent = scoreData.employeeCategory
            ? this.getCategoryLabel(scoreData.employeeCategory)
            : "-";

        document.getElementById("previewScore").textContent = canPreview
            ? `${scoreData.finalScore}`
            : "-";

        document.getElementById("previewGrade").textContent =
            canPreview && grade
                ? `${grade.grade_code} - ${grade.grade_name}`
                : "-";

        document.getElementById("previewSalary").textContent =
            canPreview && grade
                ? this.formatRupiah(grade.base_salary)
                : "-";

        const breakdown = document.getElementById("previewBreakdown");
        if (!breakdown) return;

        if (!canPreview) {
            breakdown.textContent = "-";
            return;
        }

        breakdown.innerHTML = `
            <div>Total Nilai 10 Pertanyaan: <b>${scoreData.totalPoint}</b></div>
            <div>Rata-rata Nilai: <b>${scoreData.averageScore}</b></div>
            <div>Skor Konversi: <b>${scoreData.finalScore}/100</b></div>
            <div>Periode Assessment: <b>${this.formatAssessmentPeriod(scoreData.assessmentPeriod)}</b></div>
        `;
    }

    validateForm() {
        const requiredInputs = ["employee_category", "current_position", "assessment_period"];
        const userId = document.getElementById("id_user")?.value || "";

        if (!userId) {
            return "Field karyawan wajib diisi.";
        }

        const employeeCategory = document.getElementById("employee_category")?.value || "";
        if (!employeeCategory) {
            return "Status karyawan tidak ditemukan pada profil. Lengkapi status karyawan terlebih dahulu.";
        }

        for (const id of requiredInputs) {
            const element = document.getElementById(id);
            if (!element || !String(element.value || "").trim()) {
                return `Field ${id.replaceAll("_", " ")} wajib diisi.`;
            }
        }

        for (const criteria of this.criteriaConfig) {
            const value = Number(document.getElementById(criteria.id)?.value || 0);
            if (!value) {
                return "Semua nilai assessment kinerja wajib diisi.";
            }
        }

        return null;
    }

    handleSubmit() {
        this.syncEmployeeCategoryFromSelection();
        this.hideMessages();

        const validationMessage = this.validateForm();
        if (validationMessage) {
            this.showError(validationMessage);
            return;
        }

        const employeeSelect = document.getElementById("id_user");
        const userId = employeeSelect?.value || "";
        const candidateName = this.getSelectedCandidateName();
        const scoreData = this.computeScore();
        const grade = this.resolveGrade(scoreData.finalScore, scoreData.employeeCategory);

        if (!grade) {
            this.showError(
                "Skor dan kategori karyawan tidak menemukan tier/grade aktif yang cocok. Periksa konfigurasi tier/grade terlebih dahulu."
            );
            return;
        }

        const payload = {
            assessment_scheme: "kenaikan_gaji",
            id_user: userId,
            employee_name: candidateName,
            employee_category: scoreData.employeeCategory,
            employee_category_label: this.getCategoryLabel(scoreData.employeeCategory),
            score: scoreData.finalScore,
            score_breakdown: {
                total_point: scoreData.totalPoint,
                average_score: scoreData.averageScore,
                criteria_count: this.criteriaConfig.length,
            },
            criteria: scoreData.criteriaValues,
            performance_profile: {
                current_position: scoreData.currentPosition,
                assessment_period: scoreData.assessmentPeriod,
                assessment_period_label: this.formatAssessmentPeriod(scoreData.assessmentPeriod),
                performance_summary: document.getElementById("performance_summary")?.value.trim() || "",
            },
            grade: {
                id_salary_grade: grade.id_salary_grade,
                grade_code: grade.grade_code,
                grade_name: grade.grade_name,
                employment_category: grade.employment_category,
                base_salary: Number(grade.base_salary || 0),
            },
            assessment_note: document.getElementById("assessment_note")?.value || "",
            generated_at: new Date().toISOString(),
        };

        sessionStorage.setItem(this.STORAGE_KEY, JSON.stringify(payload));
        window.location.href = "/director/data-master-payslip/confirmation-kenaikan";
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

    showError(message) {
        const element = document.getElementById("assessmentError");
        if (!element) return;
        element.textContent = message;
        element.style.display = "block";
    }

    showInfo(message) {
        const element = document.getElementById("assessmentInfo");
        if (!element) return;
        element.textContent = message;
        element.style.display = "block";
    }

    hideMessages() {
        const error = document.getElementById("assessmentError");
        const info = document.getElementById("assessmentInfo");

        if (error) {
            error.style.display = "none";
            error.textContent = "";
        }

        if (info) {
            info.style.display = "none";
            info.textContent = "";
        }
    }
}

let masterSalaryRaiseAssessment;

const bootMasterSalaryRaiseAssessment = () => {
    if (window.__masterSalaryRaiseAssessmentBooted) {
        return;
    }

    window.__masterSalaryRaiseAssessmentBooted = true;
    masterSalaryRaiseAssessment = new MasterSalaryRaiseAssessment();
    window.masterSalaryRaiseAssessment = masterSalaryRaiseAssessment;
    masterSalaryRaiseAssessment.init();
};

if (document.readyState === "complete") {
    bootMasterSalaryRaiseAssessment();
} else {
    window.addEventListener("load", bootMasterSalaryRaiseAssessment);
}
