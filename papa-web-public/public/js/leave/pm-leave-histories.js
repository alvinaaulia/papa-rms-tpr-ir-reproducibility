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

    function normalizeStatus(status) {
        return String(status || "pending").toLowerCase();
    }

    function statusLabel(status) {
        const normalized = normalizeStatus(status);
        if (normalized === "approved") return "disetujui";
        if (normalized === "rejected") return "ditolak";
        return "menunggu";
    }

    function resolveDisplayStatus(item) {
        const fromApi = normalizeStatus(item?.display_status);
        if (fromApi === "approved" || fromApi === "rejected" || fromApi === "pending") {
            return fromApi;
        }

        const hrdStatus = normalizeStatus(item?.status_hrd);
        const directorStatus = normalizeStatus(item?.status_director);
        const stage = String(item?.current_approval_stage || "").toLowerCase();

        if (
            hrdStatus === "rejected" ||
            directorStatus === "rejected" ||
            stage === "rejected"
        ) {
            return "rejected";
        }

        if (directorStatus === "approved" || stage === "completed") {
            return "approved";
        }

        return "pending";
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

    function stageLabel(stage) {
        switch (String(stage || "").toLowerCase()) {
            case "pm":
                // Untuk pengajuan PM, tahap PM dilewati dan otomatis lanjut ke HRD.
                return "Menunggu HRD";
            case "hrd":
                return "Menunggu HRD";
            case "director":
                return "Menunggu Direktur";
            case "completed":
                return "Selesai";
            case "rejected":
                return "Ditolak";
            default:
                return "-";
        }
    }

    function buildDetailCell(item) {
        const period = `${formatDate(item.start_of_leave)} s/d ${formatDate(item.end_of_leave)}`;
        return `
            <div class="leave-detail-clean">
                <div class="leave-mainline">
                    <span class="leave-type-tag">${escapeHtml(item.leave_type || "-")}</span>
                    <span class="leave-period">${escapeHtml(period)}</span>
                </div>
                <div class="leave-meta-grid">
                    <div class="meta-item">
                        <span class="meta-label">Alasan</span>
                        <span class="meta-value">${escapeHtml(item.reason || "-")}</span>
                    </div>
                    <div class="meta-item">
                        <span class="meta-label">Catatan</span>
                        <span class="meta-value">${escapeHtml(item.notes || "-")}</span>
                    </div>
                    <div class="meta-item">
                        <span class="meta-label">Alamat Selama Cuti</span>
                        <span class="meta-value">${escapeHtml(item.leave_address || "-")}</span>
                    </div>
                    <div class="meta-item">
                        <span class="meta-label">No. Telepon</span>
                        <span class="meta-value">${escapeHtml(item.phone_number || "-")}</span>
                    </div>
                </div>
            </div>
        `;
    }

    function buildStatusCell(item) {
        const stage = stageLabel(item.current_approval_stage);
        return `
            <div class="approval-progress-clean">
                <div class="approval-row">
                    <span class="approval-role">HRD</span>
                    ${statusBadge(item.status_hrd)}
                </div>
                <div class="approval-row">
                    <span class="approval-role">Direktur</span>
                    ${statusBadge(item.status_director)}
                </div>
                <div class="current-stage-row">
                    <span class="stage-label">Tahap Saat Ini</span>
                    <span class="stage-value">${escapeHtml(stage)}</span>
                </div>
            </div>
        `;
    }

    function buildActionCell(item) {
        const detailUrl = `/pm/leave-details?id=${encodeURIComponent(item.id)}&from=history`;

        return `
            <div class="text-center">
                <div class="overtime-action d-flex flex-column leave-action-clean" style="gap:8px;">
                    <a href="${detailUrl}" class="btn btn-primary btn-sm">Rincian</a>
                </div>
            </div>
        `;
    }

    function renderRows(tableBody, items) {
        const emptyMessage = "Belum ada pengajuan cuti.";
        if (!Array.isArray(items) || items.length === 0) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center text-muted py-4">
                        ${escapeHtml(emptyMessage)}
                    </td>
                </tr>
            `;
            return;
        }

        tableBody.innerHTML = items
            .map((item, index) => {
                return `
                    <tr>
                        <td class="text-center align-middle">${index + 1}</td>
                        <td class="text-center align-middle">
                            <div class="employee-name-cell">${escapeHtml(item.employee_name || "-")}</div>
                        </td>
                        <td>${buildDetailCell(item)}</td>
                        <td class="align-middle">${buildStatusCell(item)}</td>
                        <td class="align-middle">${buildActionCell(item)}</td>
                    </tr>
                `;
            })
            .join("");
    }

    function renderRowsWithMessage(tableBody, items, emptyMessage) {
        if (!Array.isArray(items) || items.length === 0) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center text-muted py-4">
                        ${escapeHtml(emptyMessage)}
                    </td>
                </tr>
            `;
            return;
        }

        renderRows(tableBody, items);
    }

    function buildSearchableText(item) {
        const period = `${formatDate(item.start_of_leave)} ${formatDate(item.end_of_leave)}`;
        return [
            item.employee_name,
            item.leave_type,
            item.reason,
            item.notes,
            item.leave_address,
            item.phone_number,
            stageLabel(item.current_approval_stage),
            statusLabel(resolveDisplayStatus(item)),
            statusLabel(item.status_hrd),
            statusLabel(item.status_director),
            period,
        ]
            .map((value) => String(value || "").toLowerCase())
            .join(" ");
    }

    function initializeFilterSelect(selectElement) {
        if (
            !selectElement ||
            !window.jQuery ||
            typeof window.jQuery.fn.select2 !== "function"
        ) {
            return;
        }

        const $select = window.jQuery(selectElement);
        if (!$select.hasClass("select2-hidden-accessible")) {
            $select.select2({
                width: "100%",
                minimumResultsForSearch: Infinity,
            });
        }
    }

    function applyFilters(tableBody, items, controls) {
        const statusFilterValue = String(controls.statusFilter?.value || "")
            .trim()
            .toLowerCase();
        const searchValue = String(controls.searchInput?.value || "")
            .trim()
            .toLowerCase();

        const filteredItems = (Array.isArray(items) ? items : []).filter((item) => {
            const displayStatus = resolveDisplayStatus(item);

            if (statusFilterValue && displayStatus !== statusFilterValue) {
                return false;
            }

            if (searchValue && !buildSearchableText(item).includes(searchValue)) {
                return false;
            }

            return true;
        });

        const emptyMessage =
            (Array.isArray(items) ? items.length : 0) === 0
                ? "Belum ada pengajuan cuti."
                : "Data tidak ditemukan. Coba ubah filter atau kata kunci pencarian.";

        renderRowsWithMessage(tableBody, filteredItems, emptyMessage);
    }

    function showAlert(alertElement, type, message) {
        if (!alertElement) return;
        alertElement.innerHTML = `
            <div class="alert alert-${type}" role="alert">
                ${escapeHtml(message)}
            </div>
        `;
    }

    async function loadHistory(tableBody, alertElement, controls) {
        try {
            const response = await fetch("/api/pm/leaves", {
                method: "GET",
                credentials: "same-origin",
                headers: getHeaders(),
            });

            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                throw new Error(result.message || "Gagal memuat riwayat cuti.");
            }

            const items = Array.isArray(result.data) ? result.data : [];
            applyFilters(tableBody, items, controls);
            return items;
        } catch (error) {
            renderRows(tableBody, []);
            showAlert(alertElement, "danger", error.message || "Gagal memuat riwayat cuti.");
            return [];
        }
    }

    document.addEventListener("DOMContentLoaded", function () {
        const tableBody = document.getElementById("leaveHistoryPmTableBody");
        if (!tableBody) return;

        const controls = {
            searchInput: document.getElementById("leaveHistoryPmSearchInput"),
            statusFilter: document.getElementById("leaveStatusPmFilter"),
        };

        initializeFilterSelect(controls.statusFilter);

        let allItems = [];
        const runFilters = function () {
            applyFilters(tableBody, allItems, controls);
        };

        if (controls.searchInput) {
            controls.searchInput.addEventListener("input", runFilters);
        }
        if (controls.statusFilter) {
            controls.statusFilter.addEventListener("change", runFilters);
        }

        const alertElement = document.getElementById("leaveHistoryPmAlert");
        loadHistory(tableBody, alertElement, controls).then((items) => {
            allItems = items;
        });
    });
})();
