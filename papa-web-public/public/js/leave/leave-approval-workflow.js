(function () {
    "use strict";

    function getHeaders(includeJson = false) {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || "";
        const headers = {
            Accept: "application/json",
            "X-Requested-With": "XMLHttpRequest",
        };

        if (includeJson) headers["Content-Type"] = "application/json";
        if (csrfToken) headers["X-CSRF-TOKEN"] = csrfToken;

        return headers;
    }

    const ROLE_CONFIG = {
        pm: {
            stageLabels: {
                pm: "Menunggu HRD",
                hrd: "Menunggu HRD",
                director: "Menunggu Direktur",
                completed: "Selesai",
                rejected: "Ditolak",
            },
            approvalRows: [
                { label: "HRD", key: "status_hrd" },
                { label: "Direktur", key: "status_director" },
            ],
            pendingEmpty: "Tidak ada pengajuan cuti yang menunggu persetujuan.",
            historyEmpty: "Belum ada riwayat persetujuan cuti.",
        },
        hrd: {
            stageLabels: {
                pm: "Menunggu HRD",
                hrd: "Menunggu HRD",
                director: "Menunggu Direktur",
                completed: "Selesai",
                rejected: "Ditolak",
            },
            approvalRows: [
                { label: "HRD", key: "status_hrd" },
                { label: "Direktur", key: "status_director" },
            ],
            pendingEmpty: "Tidak ada pengajuan cuti yang menunggu persetujuan.",
            historyEmpty: "Belum ada riwayat persetujuan cuti.",
        },
        director: {
            stageLabels: {
                pm: "Menunggu HRD",
                hrd: "Menunggu HRD",
                director: "Menunggu Direktur",
                completed: "Selesai",
                rejected: "Ditolak",
            },
            approvalRows: [
                { label: "HRD", key: "status_hrd" },
                { label: "Direktur", key: "status_director" },
            ],
            pendingEmpty: "Tidak ada pengajuan cuti yang menunggu persetujuan.",
            historyEmpty: "Belum ada riwayat persetujuan cuti.",
        },
    };

    function getRoleConfig(role) {
        return ROLE_CONFIG[String(role || "pm").toLowerCase()] || ROLE_CONFIG.pm;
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

    function resolveTemplateUrl(template, id) {
        return String(template || "#").replace(/\{id\}/g, encodeURIComponent(String(id)));
    }

    function stageLabel(stage, role) {
        const config = getRoleConfig(role);
        return config.stageLabels[String(stage || "").toLowerCase()] || "-";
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

    function buildStatusCell(item, role) {
        const config = getRoleConfig(role);
        const stage = stageLabel(item.current_approval_stage, role);

        const approvalRows = config.approvalRows
            .map((row) => {
                return `
                    <div class="approval-row">
                        <span class="approval-role">${escapeHtml(row.label)}</span>
                        ${statusBadge(item[row.key])}
                    </div>
                `;
            })
            .join("");

        return `
            <div class="approval-progress-clean">
                ${approvalRows}
                <div class="current-stage-row">
                    <span class="stage-label">Tahap Saat Ini</span>
                    <span class="stage-value">${escapeHtml(stage)}</span>
                </div>
            </div>
        `;
    }

    function buildActionCell(item, detailTemplate) {
        const detailUrl = resolveTemplateUrl(detailTemplate, item.id);
        const detailButton = `<a href="${detailUrl}" class="btn btn-primary btn-sm">Rincian</a>`;

        return `
            <div class="text-center">
                <div class="d-flex flex-column leave-action-clean" style="gap:8px;">
                    ${detailButton}
                </div>
            </div>
        `;
    }

    function renderRows(tableBody, items, options) {
        const emptyMessage = options.emptyMessage || "Belum ada data.";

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
                        <td class="align-middle">${buildStatusCell(item, options.role)}</td>
                        <td class="align-middle">${buildActionCell(item, options.detailTemplate)}</td>
                    </tr>
                `;
            })
            .join("");
    }

    function buildSearchableText(item, role) {
        return [
            item.employee_name,
            item.leave_type,
            item.reason,
            item.notes,
            item.leave_address,
            item.phone_number,
            stageLabel(item.current_approval_stage, role),
            formatDate(item.start_of_leave),
            formatDate(item.end_of_leave),
        ]
            .map((value) => String(value || "").toLowerCase())
            .join(" ");
    }

    async function fetchList(listUrl) {
        const response = await fetch(listUrl, {
            method: "GET",
            credentials: "same-origin",
            headers: getHeaders(),
        });

        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(result.message || "Gagal memuat data approval cuti.");
        }

        return Array.isArray(result.data) ? result.data : [];
    }

    async function loadList(listUrl, tableBody, options) {
        try {
            const items = await fetchList(listUrl);
            renderRows(tableBody, items, options);
            return { items, error: null };
        } catch (error) {
            renderRows(tableBody, [], options);
            return {
                items: [],
                error: error.message || "Gagal memuat data approval cuti.",
            };
        }
    }

    function showAlert(alertElement, type, message) {
        if (!alertElement) return;
        alertElement.innerHTML = `
            <div class="alert alert-${type}" role="alert">
                ${escapeHtml(message)}
            </div>
        `;
    }

    function clearAlert(alertElement) {
        if (!alertElement) return;
        alertElement.innerHTML = "";
    }

    function setTextContent(element, value) {
        if (element) {
            element.textContent = String(value);
        }
    }

    function initializeSelect2(selectElement) {
        if (
            !selectElement ||
            !window.jQuery ||
            typeof window.jQuery.fn.select2 !== "function"
        ) {
            return;
        }

        const $select = window.jQuery(selectElement);
        if ($select.hasClass("select2-hidden-accessible")) {
            return;
        }

        $select.select2({
            width: "100%",
            minimumResultsForSearch: Infinity,
        });
    }

    function updateCounters(counts) {
        setTextContent(document.getElementById("leavePendingCount"), counts.pending);
        setTextContent(document.getElementById("leavePendingStat"), counts.pending);
        setTextContent(document.getElementById("leaveHistoryStat"), counts.history);
        setTextContent(document.getElementById("pendingTabCount"), counts.pending);
        setTextContent(document.getElementById("historyTabCount"), counts.history);
    }

    function switchApprovalPanel(panelId) {
        const tabs = document.querySelectorAll(".approval-tab");
        const panels = document.querySelectorAll(".tab-panel");

        tabs.forEach((tab) => {
            const isTarget = tab.getAttribute("data-panel-target") === panelId;
            tab.classList.toggle("active", isTarget);
            tab.setAttribute("aria-selected", isTarget ? "true" : "false");
        });

        panels.forEach((panel) => {
            panel.classList.toggle("active", panel.id === panelId);
        });
    }

    async function sendDecision(actionUrl, actionType) {
        const response = await fetch(actionUrl, {
            method: "POST",
            credentials: "same-origin",
            headers: getHeaders(true),
            body: JSON.stringify({ action: actionType }),
        });

        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(result.message || "Gagal memproses approval cuti.");
        }

        return result.message || "Approval cuti berhasil diproses.";
    }

    document.addEventListener("DOMContentLoaded", function () {
        const page = document.getElementById("leaveApprovalPage");
        if (!page) return;

        const role = String(page.dataset.role || "pm").toLowerCase();
        const config = getRoleConfig(role);
        const pendingUrl = page.dataset.pendingUrl;
        const historyUrl = page.dataset.historyUrl;
        const approveTemplate = page.dataset.approveTemplate;
        const rejectTemplate = page.dataset.rejectTemplate;
        const detailTemplate = page.dataset.detailTemplate;
        const pendingTableBody = document.getElementById("leavePendingTableBody");
        const historyTableBody = document.getElementById("leaveHistoryTableBody");
        const alertElement = document.getElementById("leaveApprovalAlert");
        const pendingActionFilter = document.getElementById("pendingActionFilter");
        const pendingSearchInput = document.getElementById("pendingSearchInput");
        let pendingItems = [];

        if (
            !pendingUrl ||
            !historyUrl ||
            !approveTemplate ||
            !rejectTemplate ||
            !detailTemplate ||
            !pendingTableBody ||
            !historyTableBody
        ) {
            return;
        }

        const pendingOptions = {
            role,
            mode: "pending",
            detailTemplate,
            emptyMessage: config.pendingEmpty,
        };
        const historyOptions = {
            role,
            mode: "history",
            detailTemplate,
            emptyMessage: config.historyEmpty,
        };

        initializeSelect2(pendingActionFilter);

        const applyPendingFilters = function () {
            const filterValue = String(pendingActionFilter?.value || "").trim().toLowerCase();
            const searchValue = String(pendingSearchInput?.value || "").trim().toLowerCase();

            const filteredItems = pendingItems.filter((item) => {
                const actionState = item.can_take_action ? "actionable" : "waiting";
                if (filterValue && actionState !== filterValue) {
                    return false;
                }

                if (searchValue && !buildSearchableText(item, role).includes(searchValue)) {
                    return false;
                }

                return true;
            });

            const emptyMessage =
                pendingItems.length === 0
                    ? config.pendingEmpty
                    : "Data tidak ditemukan. Coba ubah filter atau kata kunci pencarian.";

            renderRows(pendingTableBody, filteredItems, {
                ...pendingOptions,
                emptyMessage,
            });
        };

        const reloadLists = async function () {
            const [pendingResult, historyResult] = await Promise.all([
                loadList(pendingUrl, pendingTableBody, pendingOptions),
                loadList(historyUrl, historyTableBody, historyOptions),
            ]);

            pendingItems = pendingResult.items;
            applyPendingFilters();

            updateCounters({
                pending: pendingResult.items.length,
                history: historyResult.items.length,
            });

            const errors = [pendingResult.error, historyResult.error].filter(Boolean);
            if (errors.length > 0) {
                showAlert(alertElement, "danger", errors[0]);
            } else {
                clearAlert(alertElement);
            }
        };

        document.querySelectorAll(".approval-tab").forEach((tab) => {
            tab.addEventListener("click", function () {
                switchApprovalPanel(this.getAttribute("data-panel-target"));
            });
        });

        if (pendingActionFilter) {
            pendingActionFilter.addEventListener("change", applyPendingFilters);
        }

        if (pendingSearchInput) {
            pendingSearchInput.addEventListener("input", applyPendingFilters);
        }

        switchApprovalPanel("pendingPanel");
        reloadLists();
    });
})();
