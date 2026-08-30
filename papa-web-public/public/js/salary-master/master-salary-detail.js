class MasterSalaryDetailManager {
    constructor() {
        this.API_BASE_URL = "/api/master-salary";
        this.GRADES_API_URL = "/api/salary-grades";
        this.salaryId = Number(document.getElementById("salaryDetailId")?.value || 0);
        this.currentData = null;
        this.gradeOptions = [];

        if (document.readyState === "loading") {
            document.addEventListener("DOMContentLoaded", () => this.init());
        } else {
            this.init();
        }
    }

    init() {
        this.bindEvents();
        this.initializeRupiahInput();
        this.loadGradeOptions();
        this.loadDetail();
    }

    bindEvents() {
        document.getElementById("openEditButton")?.addEventListener("click", () => {
            this.openEditModal();
        });

        document.getElementById("toggleStatusButton")?.addEventListener("click", () => {
            this.toggleStatus();
        });

        document.getElementById("openHistoryButton")?.addEventListener("click", () => {
            const historyCard = document.getElementById("salaryHistoryCard");
            if (historyCard) {
                historyCard.scrollIntoView({ behavior: "smooth", block: "start" });
            }
        });

        document.getElementById("refreshHistoryButton")?.addEventListener("click", () => {
            this.loadDetail();
        });

        document.getElementById("editSalaryForm")?.addEventListener("submit", (event) => {
            event.preventDefault();
            this.updateSalary();
        });

        document.getElementById("edit_employee_category")?.addEventListener("change", (event) => {
            this.populateTierDropdown(
                this.getSelectedGradeForCategory(event.target.value),
                event.target.value
            );
        });
    }

    initializeRupiahInput() {
        const input = document.getElementById("edit_salary_amount");
        if (!input) return;

        const formatInput = () => {
            const rawValue = this.cleanRupiahFormat(input.value);
            if (!rawValue || rawValue === "0") {
                input.value = "";
                return;
            }

            input.value = Number(rawValue).toLocaleString("id-ID");
        };

        input.addEventListener("focus", () => {
            input.value = this.cleanRupiahFormat(input.value);
        });

        input.addEventListener("blur", formatInput);
    }

    async loadGradeOptions() {
        try {
            const response = await fetch(`${this.GRADES_API_URL}?status=active`, {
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
        } catch (error) {
            console.error("Error loading grade options:", error);
            this.gradeOptions = [];
        }
    }

    async loadDetail() {
        if (!this.salaryId) {
            this.showLoading(false);
            this.showEmptyState(true);
            this.showError("ID master salary tidak valid");
            return;
        }

        this.showLoading(true);
        this.showEmptyState(false);
        this.hideError();

        try {
            const response = await fetch(`${this.API_BASE_URL}/${this.salaryId}?_t=${Date.now()}`, {
                headers: {
                    Accept: "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                },
                cache: "no-store",
            });

            const result = await response.json();

            if (!response.ok || !result.success || !result.data) {
                throw new Error(result.message || "Gagal memuat detail data master gaji");
            }

            this.currentData = result.data;
            this.renderDetail();
            this.renderHistory();

            document.getElementById("detailContent")?.style.setProperty("display", "block");
        } catch (error) {
            this.currentData = null;
            document.getElementById("detailContent")?.style.setProperty("display", "none");
            this.showEmptyState(true);
            this.showError(error.message || "Gagal memuat detail data master gaji");
        } finally {
            this.showLoading(false);
        }
    }

    renderDetail() {
        if (!this.currentData) return;

        const item = this.currentData;
        const category = item.employee_category || "karyawan_tetap";

        this.setText("detailEmployeeName", item.user?.name || "-");
        this.setText("detailMasterId", item.id_master_salary || "-");
        this.setText("detailCategory", this.getCategoryLabel(category));
        this.setText("detailTierGrade", item.tier_grade || "-");
        this.setText("detailSalaryAmount", this.formatRupiah(item.salary_amount));
        this.setText("detailPeriod", this.formatPeriodRange(item.period_start, item.period_end));
        this.setText(
            "detailEvaluationScore",
            item.evaluation_score !== null && item.evaluation_score !== undefined
                ? Number(item.evaluation_score).toLocaleString("id-ID")
                : "-"
        );
        this.renderAssessmentNotes(item.assessment_notes || "");
        this.setText("detailUpdatedAt", this.formatDateTime(item.updated_at));

        const statusWrap = document.getElementById("detailStatusBadgeWrap");
        if (statusWrap) {
            statusWrap.innerHTML = this.getStatusBadge(item.status);
        }

        this.updateActionButtons();
    }

    renderHistory() {
        const container = document.getElementById("historyTimeline");
        if (!container) return;

        if (!this.currentData) {
            container.innerHTML = '<div class="history-empty">Belum ada data riwayat.</div>';
            return;
        }

        const item = this.currentData;
        const entries = [];

        if (item.created_at) {
            entries.push({
                time: item.created_at,
                title: "Data master gaji dibuat",
                meta: `Status awal: ${item.status === "active" ? "Aktif" : "Non Aktif"}`,
            });
        }

        if (item.updated_at && item.updated_at !== item.created_at) {
            entries.push({
                time: item.updated_at,
                title: "Data master gaji diperbarui",
                meta: "Perubahan terakhir tersimpan pada sistem.",
            });
        }

        if (Array.isArray(item.salaries)) {
            item.salaries.forEach((salary) => {
                entries.push({
                    time: salary.salary_date || salary.created_at,
                    title: "Dipakai pada slip gaji",
                    meta: `Nominal slip: ${this.formatRupiah(salary.salary_amount)}`,
                });
            });
        }

        if (!entries.length) {
            container.innerHTML = '<div class="history-empty">Belum ada data riwayat.</div>';
            return;
        }

        entries.sort((a, b) => {
            const timeA = this.toTimestamp(a.time);
            const timeB = this.toTimestamp(b.time);
            return timeB - timeA;
        });

        container.innerHTML = entries
            .map((entry) => {
                return `
                    <div class="history-item">
                        <div class="history-item-title">${this.escapeHtml(entry.title)}</div>
                        <div class="history-item-meta">${this.formatDateTime(entry.time)} - ${this.escapeHtml(entry.meta)}</div>
                    </div>
                `;
            })
            .join("");
    }

    updateActionButtons() {
        const toggleButton = document.getElementById("toggleStatusButton");

        if (!toggleButton || !this.currentData) return;

        const isActive = this.currentData.status === "active";

        toggleButton.classList.remove("btn-outline-danger", "btn-outline-secondary");

        if (isActive) {
            toggleButton.classList.add("btn-outline-danger");
            toggleButton.innerHTML = '<i class="fas fa-power-off"></i> Nonaktifkan';
        } else {
            toggleButton.classList.add("btn-outline-secondary");
            toggleButton.innerHTML = '<i class="fas fa-bolt"></i> Aktifkan';
        }

        toggleButton.disabled = false;
    }

    openEditModal() {
        if (!this.currentData) return;

        const item = this.currentData;

        document.getElementById("edit_id").value = item.id_master_salary || "";
        document.getElementById("edit_user_id").value = item.id_user || "";
        document.getElementById("edit_user_name").value = item.user?.name || "";
        document.getElementById("edit_employee_category").value =
            item.employee_category || "karyawan_tetap";
        document.getElementById("edit_salary_amount").value = Number(
            this.normalizeSalaryAmount(item.salary_amount || 0)
        ).toLocaleString("id-ID");
        document.getElementById("edit_period_start").value = item.period_start || "";
        document.getElementById("edit_period_end").value = item.period_end || "";
        document.getElementById("edit_evaluation_score").value =
            item.evaluation_score ?? "";
        document.getElementById("edit_status").value = item.status || "active";
        document.getElementById("edit_assessment_notes").value = item.assessment_notes || "";

        this.populateTierDropdown(item.tier_grade || "", item.employee_category || "karyawan_tetap");
        this.resetFormErrors();
        this.showModal("editSalaryModal");
    }

    async updateSalary() {
        if (!this.currentData) return;

        this.resetFormErrors();

        const form = document.getElementById("editSalaryForm");
        const submitButton = document.getElementById("editSubmitButton");
        const formData = new FormData(form);

        const cleanSalary = this.normalizeSalaryAmount(formData.get("salary_amount"));
        formData.set("salary_amount", cleanSalary);

        try {
            submitButton.disabled = true;
            submitButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan...';

            const response = await fetch(`${this.API_BASE_URL}/${this.salaryId}`, {
                method: "POST",
                headers: {
                    Accept: "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                    "X-CSRF-TOKEN": this.getCsrfToken(),
                },
                body: formData,
            });

            const result = await response.json();

            if (!response.ok) {
                if (response.status === 422 && result.errors) {
                    this.displayFormErrors(result.errors);
                    throw new Error("Validasi gagal");
                }
                throw new Error(result.message || "Gagal menyimpan perubahan");
            }

            this.hideModal("editSalaryModal");
            this.showSuccess(result.message || "Data master gaji berhasil diperbarui");
            this.loadDetail();
        } catch (error) {
            if (!error.message.includes("Validasi gagal")) {
                this.showError(error.message || "Gagal menyimpan perubahan");
            }
        } finally {
            submitButton.disabled = false;
            submitButton.innerHTML = "Simpan Perubahan";
        }
    }

    async toggleStatus() {
        if (!this.currentData) return;

        const item = this.currentData;
        const nextStatus = item.status === "active" ? "inactive" : "active";
        const actionLabel = nextStatus === "active" ? "mengaktifkan" : "menonaktifkan";

        if (!window.confirm(`Yakin ingin ${actionLabel} data master gaji ini?`)) {
            return;
        }

        const payload = new FormData();
        payload.append("id_user", item.id_user || "");
        payload.append("employee_category", item.employee_category || "karyawan_tetap");
        payload.append("salary_amount", this.normalizeSalaryAmount(item.salary_amount || 0));
        payload.append("status", nextStatus);
        payload.append("tier_grade", item.tier_grade || "");
        payload.append(
            "evaluation_score",
            item.evaluation_score !== null && item.evaluation_score !== undefined
                ? item.evaluation_score
                : ""
        );
        payload.append("period_start", item.period_start || "");
        payload.append("period_end", item.period_end || "");
        payload.append("assessment_notes", item.assessment_notes || "");
        payload.append("_token", this.getCsrfToken());

        try {
            const button = document.getElementById("toggleStatusButton");
            if (button) {
                button.disabled = true;
                button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memproses...';
            }

            const response = await fetch(`${this.API_BASE_URL}/${this.salaryId}`, {
                method: "POST",
                headers: {
                    Accept: "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                    "X-CSRF-TOKEN": this.getCsrfToken(),
                },
                body: payload,
            });

            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || "Gagal mengubah status data master gaji");
            }

            this.showSuccess(result.message || "Status data master gaji berhasil diubah");
            this.loadDetail();
        } catch (error) {
            this.showError(error.message || "Gagal mengubah status data master gaji");
            this.updateActionButtons();
        }
    }

    getSelectedGradeForCategory(category) {
        const currentGrade = document.getElementById("edit_tier_grade")?.value || "";
        const matchedGrade = (this.gradeOptions || []).find((grade) => {
            return (
                grade.grade_code === currentGrade &&
                (grade.employment_category || "karyawan_tetap") === category
            );
        });

        return matchedGrade ? matchedGrade.grade_code : "";
    }

    populateTierDropdown(selected = "", category = null) {
        const select = document.getElementById("edit_tier_grade");
        if (!select) return;

        const activeCategory =
            category || document.getElementById("edit_employee_category")?.value || "karyawan_tetap";
        select.innerHTML = '<option value="">Pilih tier/grade</option>';

        (this.gradeOptions || [])
            .filter((grade) => (grade.employment_category || "karyawan_tetap") === activeCategory)
            .forEach((grade) => {
                const option = document.createElement("option");
                option.value = grade.grade_code;
                option.textContent = `${grade.grade_code} - ${grade.grade_name}`;
                if (selected && selected === grade.grade_code) {
                    option.selected = true;
                }
                select.appendChild(option);
            });

        if (selected && !Array.from(select.options).some((option) => option.value === selected)) {
            const fallback = document.createElement("option");
            fallback.value = selected;
            fallback.textContent = selected;
            fallback.selected = true;
            select.appendChild(fallback);
        }
    }

    displayFormErrors(errors) {
        Object.keys(errors).forEach((field) => {
            const errorElement = document.getElementById(`edit_${field}_error`);
            const inputElement = document.querySelector(`#editSalaryForm [name='${field}']`);

            if (errorElement) {
                errorElement.textContent = errors[field][0];
                errorElement.style.display = "block";
            }

            if (inputElement) {
                inputElement.classList.add("is-invalid");
            }
        });
    }

    resetFormErrors() {
        document
            .querySelectorAll("#editSalaryForm .invalid-feedback")
            .forEach((element) => {
                element.style.display = "none";
                element.textContent = "";
            });

        document
            .querySelectorAll("#editSalaryForm .is-invalid")
            .forEach((element) => element.classList.remove("is-invalid"));
    }

    showModal(modalId) {
        const modalElement = document.getElementById(modalId);
        if (!modalElement) return;

        modalElement.classList.add("show");
        modalElement.style.display = "block";
        modalElement.setAttribute("aria-hidden", "false");

        const backdrop = document.createElement("div");
        backdrop.className = "modal-backdrop fade show";
        backdrop.setAttribute("data-modal-backdrop", modalId);
        document.body.appendChild(backdrop);
        document.body.classList.add("modal-open");

        modalElement.querySelectorAll('[data-dismiss="modal"]').forEach((button) => {
            button.onclick = () => this.hideModal(modalId);
        });

        modalElement.onclick = (event) => {
            if (event.target === modalElement) {
                this.hideModal(modalId);
            }
        };
    }

    hideModal(modalId) {
        const modalElement = document.getElementById(modalId);
        if (!modalElement) return;

        modalElement.classList.remove("show");
        modalElement.style.display = "none";

        document
            .querySelectorAll(`.modal-backdrop[data-modal-backdrop='${modalId}']`)
            .forEach((backdrop) => backdrop.remove());

        if (!document.querySelector(".modal.show")) {
            document.body.classList.remove("modal-open");
            document.body.style.overflow = "";
            document.body.style.paddingRight = "";
        }
    }

    getCategoryLabel(category) {
        return category === "freelancer" ? "Freelancer" : "Karyawan Tetap";
    }

    getStatusBadge(status) {
        if (status === "active") {
            return '<span class="status-badge status-badge-active"><i class="fas fa-circle" style="font-size:8px;"></i> Aktif</span>';
        }

        return '<span class="status-badge status-badge-inactive"><i class="fas fa-circle" style="font-size:8px;"></i> Non Aktif</span>';
    }

    setText(id, value) {
        const element = document.getElementById(id);
        if (!element) return;
        element.textContent = value || "-";
    }

    renderAssessmentNotes(value) {
        const element = document.getElementById("detailAssessmentNotes");
        if (!element) return;

        const rows = this.buildAssessmentNoteRows(value);
        const isEmpty = rows.length === 0;

        element.classList.toggle("is-empty", isEmpty);

        if (isEmpty) {
            element.textContent = "-";
            return;
        }

        const detailRows = rows
            .filter((row) => /^detail\s*-/i.test(String(row.label || "")))
            .map((row) => {
                const criteria = String(row.label || "")
                    .replace(/^detail\s*-\s*/i, "")
                    .trim();
                const value = String(row.value || "").trim();
                const weightMatch = value.match(/\(bobot\s*([^)]+)\)/i);
                const weight = weightMatch ? weightMatch[1].trim() : "-";
                const score = value
                    .replace(/\(bobot\s*([^)]+)\)/i, "")
                    .trim()
                    .replace(/:$/, "");

                return {
                    criteria: criteria || "-",
                    score: score || "-",
                    weight: weight || "-",
                };
            });

        const generalRows = rows.filter((row) => !/^detail\s*-/i.test(String(row.label || "")));
        const scoreSummaryRow = generalRows.find((row) =>
            /^ringkasan\s+skor$/i.test(String(row.label || ""))
        );
        const scoreSummaryRows = this.buildScoreSummaryRows(scoreSummaryRow?.value || "");
        const nonSummaryGeneralRows = generalRows.filter(
            (row) => !/^ringkasan\s+skor$/i.test(String(row.label || ""))
        );

        const generalBodyRows = nonSummaryGeneralRows
            .map((row) => {
                return `
                    <tr>
                        <td>${this.escapeHtml(row.label)}</td>
                        <td>${this.escapeHtml(row.value || "-")}</td>
                    </tr>
                `;
            })
            .join("");

        const scoreSummaryBodyRows = scoreSummaryRows
            .map((row) => {
                return `
                    <tr>
                        <td>${this.escapeHtml(row.component)}</td>
                        <td>${this.escapeHtml(row.value)}</td>
                    </tr>
                `;
            })
            .join("");

        const detailBodyRows = detailRows
            .map((row) => {
                return `
                    <tr>
                        <td>${this.escapeHtml(row.criteria)}</td>
                        <td>${this.escapeHtml(row.score)}</td>
                        <td>${this.escapeHtml(row.weight)}</td>
                    </tr>
                `;
            })
            .join("");

        const scoreSummaryTableHtml = scoreSummaryRows.length
            ? `
                <div class="assessment-table-block">
                    <div class="assessment-table-title">Ringkasan Skor</div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered assessment-table assessment-table-two-col mb-0">
                            <thead>
                                <tr>
                                    <th>Komponen</th>
                                    <th>Nilai</th>
                                </tr>
                            </thead>
                            <tbody>${scoreSummaryBodyRows}</tbody>
                        </table>
                    </div>
                </div>
            `
            : "";

        const generalTableHtml = nonSummaryGeneralRows.length
            ? `
                <div class="assessment-table-block">
                    <div class="assessment-table-title">Profil Kandidat</div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered assessment-table assessment-table-two-col mb-0">
                            <thead>
                                <tr>
                                    <th>Komponen</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>${generalBodyRows}</tbody>
                        </table>
                    </div>
                </div>
            `
            : "";

        const detailTableHtml = detailRows.length
            ? `
                <div class="assessment-table-block">
                    <div class="assessment-table-title">Detail Kriteria Penilaian</div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered assessment-table assessment-table-detail mb-0">
                            <thead>
                                <tr>
                                    <th>Kriteria</th>
                                    <th>Skor</th>
                                    <th>Bobot</th>
                                </tr>
                            </thead>
                            <tbody>${detailBodyRows}</tbody>
                        </table>
                    </div>
                </div>
            `
            : "";

        element.innerHTML = `
            <div class="assessment-notes-wrap">
                ${scoreSummaryTableHtml}
                ${generalTableHtml}
                ${detailTableHtml}
            </div>
        `;
    }

    buildScoreSummaryRows(summaryText) {
        const text = String(summaryText || "").trim();
        if (!text) return [];

        const rows = [];
        const addRow = (component, value) => {
            const normalizedComponent = String(component || "").trim();
            const normalizedValue = String(value || "").trim();

            if (!normalizedComponent || !normalizedValue) {
                return;
            }

            rows.push({
                component: normalizedComponent,
                value: normalizedValue,
            });
        };

        const finalScoreMatch = text.match(
            /Skor\s*Akhir\s*([0-9]+(?:[.,][0-9]+)?)\s*\/\s*([0-9]+(?:[.,][0-9]+)?)/i
        );
        if (finalScoreMatch) {
            addRow("Skor Akhir", `${finalScoreMatch[1]}/${finalScoreMatch[2]}`);
        }

        const bracketMatch = text.match(/\(([^)]+)\)/);
        const breakdownText = bracketMatch ? bracketMatch[1] : "";

        breakdownText
            .split(",")
            .map((part) => part.trim())
            .filter(Boolean)
            .forEach((part, index) => {
                const colonIndex = part.indexOf(":");
                if (colonIndex > -1) {
                    const label = part.slice(0, colonIndex).trim();
                    const value = part.slice(colonIndex + 1).trim();
                    addRow(label || `Komponen ${index + 1}`, value || "-");
                    return;
                }

                const tailNumberMatch = part.match(/^(.*?)(-?\d+(?:[.,]\d+)?)$/);
                if (tailNumberMatch) {
                    const label = tailNumberMatch[1].trim();
                    const value = tailNumberMatch[2].trim();
                    addRow(label || `Komponen ${index + 1}`, value || "-");
                    return;
                }

                addRow(`Komponen ${index + 1}`, part);
            });

        if (rows.length > 0) {
            return rows;
        }

        return [
            {
                component: "Ringkasan Skor",
                value: text,
            },
        ];
    }

    buildAssessmentNoteRows(value) {
        if (value === null || value === undefined) {
            return [];
        }

        let text = String(value).replace(/\r\n/g, "\n").trim();
        if (!text) {
            return [];
        }

        const rows = [];
        const addRow = (label, rowValue) => {
            const normalizedLabel = String(label || "").trim();
            const normalizedValue = String(rowValue || "").trim();
            if (!normalizedLabel || !normalizedValue) return;
            rows.push({ label: normalizedLabel, value: normalizedValue });
        };
        const normalizeScoreCategoryRow = (items) => {
            const normalizedRows = [];

            items.forEach((item) => {
                const label = String(item?.label || "").trim();
                const rowValue = String(item?.value || "").trim();

                if (!label || !rowValue) {
                    return;
                }

                const mergedCategoryIndex = label.search(/kategori\s+karyawan/i);
                const hasMergedScoreAndCategory =
                    /skor\s+akhir/i.test(label) &&
                    mergedCategoryIndex > 0 &&
                    !/^ringkasan\s+skor$/i.test(label);

                if (!hasMergedScoreAndCategory) {
                    normalizedRows.push({ label, value: rowValue });
                    return;
                }

                const summaryText = label
                    .slice(0, mergedCategoryIndex)
                    .replace(/[.\s:]+$/, "")
                    .trim();
                const categoryValue = rowValue
                    .replace(/^kategori\s+karyawan\s*:\s*/i, "")
                    .trim();

                if (summaryText) {
                    normalizedRows.push({
                        label: "Ringkasan Skor",
                        value: summaryText,
                    });
                }

                if (categoryValue) {
                    normalizedRows.push({
                        label: "Kategori Karyawan",
                        value: categoryValue,
                    });
                }
            });

            return normalizedRows;
        };
        const parseLabelValue = (line, fallbackLabel = "Keterangan") => {
            const normalizedLine = String(line || "").trim().replace(/\.$/, "");
            const colonIndex = normalizedLine.indexOf(":");
            if (colonIndex === -1) {
                return {
                    label: fallbackLabel,
                    value: normalizedLine,
                };
            }

            const label = normalizedLine.slice(0, colonIndex).trim();
            const parsedValue = normalizedLine.slice(colonIndex + 1).trim();

            return {
                label: label || fallbackLabel,
                value: parsedValue,
            };
        };

        text = text.replace(/^\[Penilaian CV\]\s*/i, "").trim();

        const detailMarker = "Detail Kriteria:";
        const extraMarker = "Catatan Tambahan:";

        const detailIndex = text.indexOf(detailMarker);
        const extraIndex = text.indexOf(extraMarker);
        const profileLabels = [
            "Kategori Karyawan",
            "Posisi",
            "Pendidikan",
            "Pengalaman",
            "Skill Relevan",
            "Riwayat Pendidikan",
            "Riwayat Pekerjaan",
        ];
        const escapeRegex = (input) => String(input).replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
        const profileLabelPattern = profileLabels.map(escapeRegex).join("|");
        const firstProfileLabelRegex = new RegExp(`\\b(${profileLabelPattern})\\s*:`, "i");

        let basePart = text;
        let detailPart = "";
        let extraPart = "";

        if (detailIndex !== -1) {
            basePart = text.slice(0, detailIndex).trim();

            if (extraIndex !== -1 && extraIndex > detailIndex) {
                detailPart = text
                    .slice(detailIndex + detailMarker.length, extraIndex)
                    .trim();
                extraPart = text.slice(extraIndex + extraMarker.length).trim();
            } else {
                detailPart = text.slice(detailIndex + detailMarker.length).trim();
            }
        } else if (extraIndex !== -1) {
            basePart = text.slice(0, extraIndex).trim();
            extraPart = text.slice(extraIndex + extraMarker.length).trim();
        }

        basePart = basePart.replace(/\.$/, "").trim();
        if (basePart) {
            let summaryPart = "";
            let profilePart = basePart;

            const firstProfileLabelMatch = firstProfileLabelRegex.exec(basePart);
            if (firstProfileLabelMatch && firstProfileLabelMatch.index > 0) {
                summaryPart = basePart
                    .slice(0, firstProfileLabelMatch.index)
                    .replace(/[.\s]+$/, "")
                    .trim();
                profilePart = basePart.slice(firstProfileLabelMatch.index).trim();
            }

            if (summaryPart) {
                addRow("Ringkasan Skor", summaryPart);
            }

            // Normalisasi agar pasangan "Label: Nilai" selalu terpisah rapi per baris.
            profilePart = profilePart
                .replace(
                    new RegExp(`\\.\\s*(${profileLabelPattern})\\s*:`, "gi"),
                    " | $1:"
                )
                .replace(
                    new RegExp(`(?:\\r?\\n)+\\s*(${profileLabelPattern})\\s*:`, "gi"),
                    " | $1:"
                )
                .replace(/\s*\|\s*/g, " | ")
                .replace(/\|\s+\|/g, "|")
                .trim();

            const segments = profilePart
                .split("|")
                .map((segment) => segment.trim())
                .filter(Boolean);

            segments.forEach((segment, index) => {
                if (segment.includes(":")) {
                    const pair = parseLabelValue(segment);
                    addRow(pair.label, pair.value);
                    return;
                }

                addRow(summaryPart || index > 0 ? "Keterangan" : "Ringkasan Skor", segment);
            });
        }

        if (detailPart) {
            const criteriaItems = detailPart
                .split(";")
                .map((segment) => segment.trim())
                .filter(Boolean);

            criteriaItems.forEach((item, index) => {
                if (item.includes(":")) {
                    const pair = parseLabelValue(item, `Kriteria ${index + 1}`);
                    addRow(`Detail - ${pair.label}`, pair.value);
                    return;
                }

                addRow(`Detail - Kriteria ${index + 1}`, item);
            });
        }

        if (extraPart) {
            addRow("Catatan Tambahan", extraPart.replace(/\.$/, "").trim());
        }

        if (rows.length > 0) {
            return normalizeScoreCategoryRow(rows);
        }

        return normalizeScoreCategoryRow(
            String(value)
            .split(/\r?\n/)
            .map((line) => line.trim())
            .filter(Boolean)
            .map((line, index) => {
                const pair = parseLabelValue(line, `Baris ${index + 1}`);
                return {
                    label: pair.label,
                    value: pair.value,
                };
            })
        );
    }

    formatPeriodRange(start, end) {
        if (!start && !end) return "-";
        if (start && !end) return this.formatDate(start);
        if (!start && end) return this.formatDate(end);
        return `${this.formatDate(start)} s/d ${this.formatDate(end)}`;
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

    cleanRupiahFormat(value) {
        if (!value) return "0";
        const clean = value.toString().replace(/[^\d]/g, "");
        return clean || "0";
    }

    normalizeSalaryAmount(value) {
        if (value === null || value === undefined || value === "") {
            return "0";
        }

        if (typeof value === "number") {
            return String(Math.round(value));
        }

        const raw = String(value).trim();
        if (/^\d+(\.\d+)?$/.test(raw)) {
            return String(Math.round(Number(raw)));
        }

        return this.cleanRupiahFormat(raw);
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

    toTimestamp(value) {
        if (!value) return 0;
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return 0;
        return date.getTime();
    }

    escapeHtml(text) {
        if (text === null || text === undefined) return "-";
        const div = document.createElement("div");
        div.textContent = String(text);
        return div.innerHTML;
    }

    showLoading(show) {
        const loading = document.getElementById("loadingIndicator");
        if (!loading) return;
        loading.style.display = show ? "block" : "none";
    }

    showEmptyState(show) {
        const emptyState = document.getElementById("detailEmptyState");
        if (!emptyState) return;
        emptyState.style.display = show ? "block" : "none";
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
}

let masterSalaryDetailManager;

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => {
        masterSalaryDetailManager = new MasterSalaryDetailManager();
        window.masterSalaryDetailManager = masterSalaryDetailManager;
    });
} else {
    masterSalaryDetailManager = new MasterSalaryDetailManager();
    window.masterSalaryDetailManager = masterSalaryDetailManager;
}
