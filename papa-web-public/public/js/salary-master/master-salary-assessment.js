class MasterSalaryAssessment {
    constructor() {
        this.DEBUG = false;
        this.USERS_API_URL = "/api/employees";
        this.USER_DETAIL_API_BASE_URL = "/api/employees/show-employees";
        this.MASTER_SALARY_API_URL = "/api/master-salary";
        this.GRADES_API_URL = "/api/salary-grades?status=active";
        this.STORAGE_KEY = "pendingMasterSalaryAssessment";
        this.employeeDirectory = new Map();
        this.categoryHydrationInFlight = new Set();
        this.DEFAULT_EDUCATION_LEVELS = [
            { value: "SMA/SMK", label: "SMA/SMK" },
            { value: "D3", label: "D3" },
            { value: "S1", label: "S1" },
            { value: "S2", label: "S2" },
            { value: "S3", label: "S3" },
        ];
        this.DEFAULT_SCORE_OPTIONS = [
            { value: "1", label: "1" },
            { value: "2", label: "2" },
            { value: "3", label: "3" },
            { value: "4", label: "4" },
            { value: "5", label: "5" },
        ];

        this.criteriaConfig = [
            {
                id: "score_skill_relevance",
                label: "Relevansi Skill dengan Posisi",
                weight: 0.25,
            },
            {
                id: "score_experience_relevance",
                label: "Relevansi Pengalaman Kerja dengan Posisi",
                weight: 0.25,
            },
            {
                id: "score_education_relevance",
                label: "Kecocokan Pendidikan dengan Posisi",
                weight: 0.15,
            },
            {
                id: "score_work_history_quality",
                label: "Kualitas Riwayat Pekerjaan",
                weight: 0.15,
            },
            {
                id: "score_certification",
                label: "Sertifikasi/Pelatihan Pendukung",
                weight: 0.1,
            },
            {
                id: "score_portfolio",
                label: "Kualitas Portofolio/Project Relevan",
                weight: 0.1,
            },
        ];

        this.gradeOptions = [];
    }

    async init() {
        this.bindEvents();
        this.ensureAssessmentSelectOptions();
        this.resetEmployeeCategoryField();
        this.initSelect2();
        await Promise.all([this.loadEmployees(), this.loadGrades()]);
        this.updatePreview();
    }

    bindEvents() {
        const form = document.getElementById("salaryAssessmentForm");
        if (form) {
            form.addEventListener("change", () => this.updatePreview());
            form.addEventListener("input", () => this.updatePreview());
        }

        document.getElementById("id_user")?.addEventListener("change", () => {
            this.syncEmployeeCategoryFromSelection();
            this.updatePreview();
        });

        document.getElementById("salaryAssessmentForm")?.addEventListener("submit", (e) => {
            e.preventDefault();
            this.handleSubmit();
        });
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
        const $form = $("#salaryAssessmentForm");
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

    ensureAssessmentSelectOptions() {
        this.ensureSelectOptions("education_level", "Pilih pendidikan terakhir", this.DEFAULT_EDUCATION_LEVELS);

        this.criteriaConfig.forEach((criteria) => {
            this.ensureSelectOptions(criteria.id, "Pilih nilai", this.DEFAULT_SCORE_OPTIONS);
        });
    }

    ensureSelectOptions(selectId, placeholderText, options) {
        const select = document.getElementById(selectId);
        if (!select) return;

        const selectedValue = String(select.value || "");
        const existingValues = Array.from(select.options)
            .map((option) => String(option.value || ""))
            .filter((value) => value !== "");

        const expectedValues = options.map((item) => String(item.value));
        const hasAllExpectedValues = expectedValues.every((value) => existingValues.includes(value));

        if (!hasAllExpectedValues || select.options.length <= 1) {
            select.innerHTML = "";

            const placeholder = document.createElement("option");
            placeholder.value = "";
            placeholder.textContent = placeholderText;
            select.appendChild(placeholder);

            options.forEach((item) => {
                const option = document.createElement("option");
                option.value = item.value;
                option.textContent = item.label;
                select.appendChild(option);
            });
        }

        if (selectedValue && Array.from(select.options).some((option) => option.value === selectedValue)) {
            select.value = selectedValue;
        }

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
            this.debugLog("Failed to hydrate employee category from API detail", {
                userId: normalizedUserId,
                error: error?.message || error,
            });
        } finally {
            this.categoryHydrationInFlight.delete(normalizedUserId);
        }
    }

    getSelectedCandidateName() {
        const employeeSelect = document.getElementById("id_user");
        return employeeSelect?.options[employeeSelect.selectedIndex]?.text?.trim() || "";
    }

    getEducationBonus(level) {
        const map = {
            "SMA/SMK": 2,
            D3: 4,
            S1: 6,
            S2: 8,
            S3: 10,
        };

        return map[level] ?? 0;
    }

    getExperienceBonus(years) {
        const value = Number(years || 0);

        if (value <= 0) return 0;
        if (value <= 1) return 2;
        if (value <= 3) return 4;
        if (value <= 5) return 6;
        if (value <= 8) return 8;
        return 10;
    }

    computeScore() {
        const criteriaValues = {};
        let weightedNormalized = 0;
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
                weighted_point: Number(((value / 5) * criteria.weight * 80).toFixed(2)),
            };

            weightedNormalized += (value / 5) * criteria.weight;
        });

        const educationLevel = document.getElementById("education_level")?.value || "";
        const yearsExperience = Number(document.getElementById("years_experience")?.value || 0);
        const employeeCategory = document.getElementById("employee_category")?.value || "";

        const educationBonus = this.getEducationBonus(educationLevel);
        const experienceBonus = this.getExperienceBonus(yearsExperience);

        const baseScore = Math.round(weightedNormalized * 80);
        const finalScore = Math.min(100, baseScore + educationBonus + experienceBonus);

        return {
            criteriaValues,
            baseScore,
            educationBonus,
            experienceBonus,
            finalScore,
            allCriteriaFilled,
            allCvInfoFilled: Boolean(educationLevel) && yearsExperience >= 0 && Boolean(employeeCategory),
            educationLevel,
            yearsExperience,
            employeeCategory,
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

        const canPreview = scoreData.allCriteriaFilled && scoreData.allCvInfoFilled;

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
            <div>Kategori Karyawan: <b>${this.getCategoryLabel(scoreData.employeeCategory)}</b></div>
            <div>Skor Kecocokan CV: <b>${scoreData.baseScore}</b></div>
            <div>Bonus Pendidikan: <b>+${scoreData.educationBonus}</b></div>
            <div>Bonus Pengalaman: <b>+${scoreData.experienceBonus}</b></div>
        `;
    }

    validateForm() {
        const requiredInputs = [
            "employee_category",
            "position_applied",
            "education_level",
            "years_experience",
            "relevant_skills",
            "education_history",
            "work_history",
        ];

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

        const yearsExperience = Number(document.getElementById("years_experience")?.value || 0);
        if (yearsExperience < 0 || yearsExperience > 40) {
            return "Lama pengalaman kerja harus di antara 0 sampai 40 tahun.";
        }

        for (const criteria of this.criteriaConfig) {
            const value = Number(document.getElementById(criteria.id)?.value || 0);
            if (!value) {
                return "Semua skor kecocokan CV wajib diisi.";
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
        const selectedUserId = employeeSelect?.value || "";
        const userId = selectedUserId;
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
            id_user: userId,
            employee_name: candidateName,
            is_custom_candidate: false,
            employee_category: scoreData.employeeCategory,
            employee_category_label: this.getCategoryLabel(scoreData.employeeCategory),
            score: scoreData.finalScore,
            score_breakdown: {
                base_score: scoreData.baseScore,
                education_bonus: scoreData.educationBonus,
                experience_bonus: scoreData.experienceBonus,
            },
            criteria: scoreData.criteriaValues,
            cv_profile: {
                position_applied: document.getElementById("position_applied")?.value.trim() || "",
                education_level: document.getElementById("education_level")?.value || "",
                years_experience: Number(document.getElementById("years_experience")?.value || 0),
                relevant_skills: document.getElementById("relevant_skills")?.value.trim() || "",
                education_history: document.getElementById("education_history")?.value.trim() || "",
                work_history: document.getElementById("work_history")?.value.trim() || "",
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
        window.location.href = "/director/data-master-payslip/confirmation";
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

    debugLog(label, payload = {}) {
        if (!this.DEBUG || typeof console === "undefined") return;
        console.log(`[MasterSalaryAssessment] ${label}`, payload);
    }
}

let masterSalaryAssessment;

const bootMasterSalaryAssessment = () => {
    if (window.__masterSalaryAssessmentBooted) {
        return;
    }

    window.__masterSalaryAssessmentBooted = true;
    masterSalaryAssessment = new MasterSalaryAssessment();
    window.masterSalaryAssessment = masterSalaryAssessment;
    masterSalaryAssessment.init();
};

if (document.readyState === "complete") {
    bootMasterSalaryAssessment();
} else {
    window.addEventListener("load", bootMasterSalaryAssessment);
}
