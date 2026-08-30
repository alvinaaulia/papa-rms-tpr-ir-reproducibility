(function () {
    "use strict";

    function escapeHtml(value) {
        return String(value ?? "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function normalizeText(value) {
        const text = String(value ?? "").trim();
        return text !== "" ? text : "-";
    }

    function normalizeStatus(value) {
        return String(value || "pending").toLowerCase();
    }

    function formatDate(value) {
        if (!value) return "-";
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return "-";
        return date.toLocaleDateString("id-ID", {
            day: "2-digit",
            month: "short",
            year: "numeric",
        });
    }

    function stageLabel(stage) {
        const normalized = String(stage || "").toLowerCase();
        if (normalized === "pm") return "Menunggu HRD";
        if (normalized === "hrd") return "Menunggu HRD";
        if (normalized === "director") return "Menunggu Direktur";
        if (normalized === "completed") return "Selesai";
        if (normalized === "rejected") return "Ditolak";
        return "-";
    }

    function statusBadge(status) {
        const normalized = normalizeStatus(status);
        if (normalized === "approved") {
            return '<span class="status-pill status-approved">Disetujui</span>';
        }
        if (normalized === "rejected") {
            return '<span class="status-pill status-rejected">Ditolak</span>';
        }
        return '<span class="status-pill status-pending">Menunggu</span>';
    }

    function roleLabel(role) {
        const normalized = String(role || "").toLowerCase();
        if (normalized === "karyawan") return "Karyawan";
        if (normalized === "pm" || normalized === "project manager") return "Project Manager";
        if (normalized === "hrd") return "HRD";
        if (normalized === "direktur" || normalized === "director") return "Direktur";
        return "-";
    }

    function setText(id, value) {
        const el = document.getElementById(id);
        if (!el) return;
        el.textContent = normalizeText(value);
    }

    function setHtml(id, html) {
        const el = document.getElementById(id);
        if (!el) return;
        el.innerHTML = html;
    }

    function showAlert(element, type, message) {
        if (!element) return;
        element.innerHTML = `
            <div class="alert alert-${type}" role="alert">
                ${escapeHtml(message)}
            </div>
        `;
    }

    function canTakeAction(item) {
        return normalizeStatus(item?.status_hrd) === "pending"
            && normalizeStatus(item?.status_director) === "pending";
    }

    function setApprovalActionVisibility(canAct) {
        const decisionGrid = document.getElementById("leaveApprovalDecisionGrid");
        const staticNote = document.getElementById("leaveApprovalDecisionStaticNote");

        if (decisionGrid) {
            decisionGrid.style.display = canAct ? "grid" : "none";
        }

        if (staticNote) {
            staticNote.style.display = canAct ? "none" : "block";
        }

        if (!canAct) {
            clearReasonInputs();
        }
    }

    function setApprovalButtonsBusy(busy) {
        ["leaveApprovalApproveBtn", "leaveApprovalRejectBtn"].forEach((id) => {
            const button = document.getElementById(id);
            if (button) {
                button.disabled = busy;
            }
        });
    }

    function getReasonValue(action) {
        const fieldId = action === "approve"
            ? "leaveApprovalApproveReason"
            : "leaveApprovalRejectReason";
        const field = document.getElementById(fieldId);
        if (!field) return null;
        return field.value.trim();
    }

    function clearReasonValidation() {
        ["leaveApprovalApproveReason", "leaveApprovalRejectReason"].forEach((id) => {
            const field = document.getElementById(id);
            if (field) {
                field.classList.remove("is-invalid");
            }
        });
    }

    function clearReasonInputs() {
        ["leaveApprovalApproveReason", "leaveApprovalRejectReason"].forEach((id) => {
            const field = document.getElementById(id);
            if (field) {
                field.value = "";
                field.classList.remove("is-invalid");
            }
        });
    }

    function resolveActionUrl(template, id) {
        return String(template || "").replace("{id}", encodeURIComponent(String(id)));
    }

    async function sendDecision(actionUrl, actionType, reason) {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || "";
        const headers = {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-Requested-With": "XMLHttpRequest",
        };
        if (csrfToken) {
            headers["X-CSRF-TOKEN"] = csrfToken;
        }

        const response = await fetch(actionUrl, {
            method: "POST",
            credentials: "same-origin",
            headers,
            body: JSON.stringify({ action: actionType, reason }),
        });

        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(result.message || "Gagal memproses approval cuti.");
        }

        return result.message || "Approval cuti berhasil diproses.";
    }

    async function fetchDetail(leaveId) {
        const response = await fetch(`/api/leaves/${encodeURIComponent(leaveId)}`, {
            method: "GET",
            credentials: "same-origin",
            headers: {
                Accept: "application/json",
                "X-Requested-With": "XMLHttpRequest",
            },
        });

        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(result.message || "Gagal memuat detail cuti.");
        }

        return result.data || {};
    }

    function renderDetail(item) {
        currentLeaveDetail = item;
        const period = `${formatDate(item.start_of_leave)} s/d ${formatDate(item.end_of_leave)}`;
        const duration = Number(item.amount_of_leave) > 0
            ? `${Number(item.amount_of_leave)} hari`
            : "-";

        setText("leaveApprovalPmEmployeeName", item.employee_name);
        setText("leaveApprovalPmEmployeePosition", roleLabel(item.employee_role));
        setText("leaveApprovalPmEmployeeWorkUnit", item.employee_work_unit);
        setText("leaveApprovalPmType", item.leave_type);
        setText("leaveApprovalPmPeriod", period);
        setText("leaveApprovalPmDuration", duration);
        setText("leaveApprovalPmReason", item.reason);
        setText("leaveApprovalPmNotes", item.notes);
        setText("leaveApprovalPmAddress", item.leave_address);
        setText("leaveApprovalPmPhone", item.phone_number);
        setText("leaveApprovalPmCurrentStage", stageLabel(item.current_approval_stage));

        setHtml("leaveApprovalPmDisplayStatus", statusBadge(item.display_status));
        setHtml("leaveApprovalPmStatusHrd", statusBadge(item.status_hrd));
        setHtml("leaveApprovalPmStatusDirector", statusBadge(item.status_director));
        setApprovalActionVisibility(canTakeAction(item));
    }

    let currentLeaveDetail = null;

    document.addEventListener("DOMContentLoaded", async function () {
        const page = document.getElementById("leaveApprovalDetailPmPage");
        if (!page) return;

        const alertElement = document.getElementById("leaveApprovalDetailPmAlert");
        const leaveId = String(page.dataset.leaveId || "").trim();
        const approveTemplate = page.dataset.approveTemplate;
        const rejectTemplate = page.dataset.rejectTemplate;
        const approveForm = document.getElementById("leaveApprovalApproveForm");
        const rejectForm = document.getElementById("leaveApprovalRejectForm");

        if (!leaveId) {
            showAlert(alertElement, "danger", "ID pengajuan cuti tidak ditemukan.");
            return;
        }

        setApprovalActionVisibility(false);

        const reloadDetail = async function () {
            const data = await fetchDetail(leaveId);
            renderDetail(data);
            return data;
        };

        const handleDecision = async function (action) {
            if (!currentLeaveDetail || !canTakeAction(currentLeaveDetail)) {
                return;
            }

            const reasonFieldId = action === "approve"
                ? "leaveApprovalApproveReason"
                : "leaveApprovalRejectReason";
            const reasonField = document.getElementById(reasonFieldId);
            const reason = getReasonValue(action);

            if (!reasonField || !reason) {
                if (reasonField) {
                    reasonField.classList.add("is-invalid");
                    reasonField.focus();
                }
                return;
            }

            clearReasonValidation();
            setApprovalButtonsBusy(true);

            try {
                const actionUrl = action === "approve"
                    ? resolveActionUrl(approveTemplate, leaveId)
                    : resolveActionUrl(rejectTemplate, leaveId);
                const message = await sendDecision(actionUrl, action, reason);
                showAlert(alertElement, "success", message);
                await reloadDetail();
                clearReasonInputs();
            } catch (error) {
                showAlert(alertElement, "danger", error.message || "Gagal memproses approval cuti.");
            } finally {
                setApprovalButtonsBusy(false);
            }
        };

        ["leaveApprovalApproveReason", "leaveApprovalRejectReason"].forEach((id) => {
            const field = document.getElementById(id);
            if (field) {
                field.addEventListener("input", function () {
                    field.classList.remove("is-invalid");
                });
            }
        });

        if (approveForm) {
            approveForm.addEventListener("submit", function (event) {
                event.preventDefault();
                handleDecision("approve");
            });
        }

        if (rejectForm) {
            rejectForm.addEventListener("submit", function (event) {
                event.preventDefault();
                handleDecision("reject");
            });
        }

        try {
            await reloadDetail();
        } catch (error) {
            showAlert(alertElement, "danger", error.message || "Gagal memuat detail cuti.");
            setApprovalActionVisibility(false);
        }
    });
})();
