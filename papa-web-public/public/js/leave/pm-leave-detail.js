(function () {
    "use strict";

    function getHeaders() {
        const headers = {
            Accept: "application/json",
            "X-Requested-With": "XMLHttpRequest",
        };
        return headers;
    }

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

    function isApprovalComplete(item) {
        const statuses = [
            normalizeStatus(item?.status_hrd),
            normalizeStatus(item?.status_director),
        ];

        return statuses.every((status) => status === "approved");
    }

    function setPrintAvailability(canPrint) {
        const page = document.getElementById("leaveDetailPmPage");
        if (page) {
            page.dataset.leaveCanPrint = canPrint ? "1" : "0";
        }

        document.querySelectorAll(".btn-pdf-leave").forEach((button) => {
            button.disabled = !canPrint;
            button.classList.toggle("disabled", !canPrint);
            button.setAttribute("aria-disabled", canPrint ? "false" : "true");
            button.title = canPrint
                ? "Cetak formulir cuti"
                : "Formulir hanya bisa dicetak setelah approval HRD dan Direktur disetujui.";
        });
    }

    async function fetchDetail(leaveId) {
        const response = await fetch(`/api/leaves/${encodeURIComponent(leaveId)}`, {
            method: "GET",
            credentials: "same-origin",
            headers: getHeaders(),
        });

        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(result.message || "Gagal memuat detail cuti.");
        }

        return result.data || {};
    }

    function renderDetail(item) {
        const period = `${formatDate(item.start_of_leave)} s/d ${formatDate(item.end_of_leave)}`;
        const duration = Number(item.amount_of_leave) > 0
            ? `${Number(item.amount_of_leave)} hari`
            : "-";
        const canPrint = isApprovalComplete(item);

        setText("leavePmEmployeeName", item.employee_name);
        setText("leavePmEmployeePosition", item.employee_position);
        setText("leavePmEmployeeWorkUnit", item.employee_work_unit);
        setText("leavePmType", item.leave_type);
        setText("leavePmPeriod", period);
        setText("leavePmDuration", duration);
        setText("leavePmReason", item.reason);
        setText("leavePmNotes", item.notes);
        setText("leavePmAddress", item.leave_address);
        setText("leavePmPhone", item.phone_number);
        setText("leavePmCurrentStage", stageLabel(item.current_approval_stage));

        setHtml("leavePmDisplayStatus", statusBadge(item.display_status));
        setHtml("leavePmHrdStatus", statusBadge(item.status_hrd));
        setHtml("leavePmDirectorStatus", statusBadge(item.status_director));
        setPrintAvailability(canPrint);
    }

    document.addEventListener("DOMContentLoaded", async function () {
        const page = document.getElementById("leaveDetailPmPage");
        if (!page) return;

        const alertElement = document.getElementById("leaveDetailPmAlert");
        const leaveId = String(page.dataset.leaveId || "").trim();

        if (!leaveId) {
            showAlert(alertElement, "danger", "ID pengajuan cuti tidak ditemukan.");
            return;
        }

        setPrintAvailability(false);

        try {
            const data = await fetchDetail(leaveId);
            renderDetail(data);
        } catch (error) {
            showAlert(alertElement, "danger", error.message || "Gagal memuat detail cuti.");
            setPrintAvailability(false);
        }
    });
})();
