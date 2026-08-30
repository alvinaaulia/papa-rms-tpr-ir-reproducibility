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

    function apiFetch(url, options) {
        if (typeof window.fetchWithAuth === "function") {
            return window.fetchWithAuth(url, options);
        }

        return fetch(url, options);
    }

    function normalizeStatus(status) {
        const normalized = String(status || "pending").toLowerCase();
        return ["pending", "approved", "rejected"].includes(normalized) ? normalized : "pending";
    }

    function resolveStatus(item) {
        return normalizeStatus(
            item?.display_status || item?.final_status || item?.status_pm || item?.status || "pending"
        );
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

    function formatDuration(totalMinutes) {
        const minutes = Number(totalMinutes);
        if (!Number.isFinite(minutes) || minutes < 0) return "-";
        const hoursPart = Math.floor(minutes / 60);
        const minutePart = minutes % 60;
        if (hoursPart > 0 && minutePart > 0) {
            return `${hoursPart} jam ${minutePart} menit`;
        }
        if (hoursPart > 0) {
            return `${hoursPart} jam`;
        }
        return `${minutePart} menit`;
    }

    formatTimeOnly(value) {
        if (value == null || value === '') return '-';
        if (typeof value !== 'string') return String(value);
        const match = value.match(/T?(\d{1,2}):(\d{2})/);
        if (match) return `${match[1].padStart(2, '0')}:${match[2]}`;
        return value;
    }

    function buildSearchableText(item) {
        return [
            item.date,
            item.start_overtime,
            item.end_overtime,
            item.description,
            resolveStatus(item),
        ]
            .map((value) => String(value || "").toLowerCase())
            .join(" ");
    }

    function renderRows(tableBody, items, detailBaseUrl, emptyMessage) {
        if (!Array.isArray(items) || items.length === 0) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="7" class="text-center text-muted py-4">
                        ${escapeHtml(emptyMessage)}
                    </td>
                </tr>
            `;
            return;
        }

        tableBody.innerHTML = items
            .map((item, index) => {
                const detailUrl = `${detailBaseUrl}?id=${encodeURIComponent(item.id)}`;

                return `
                    <tr>
                        <td class="text-center align-middle">${index + 1}</td>
                        <td class="text-center align-middle">${escapeHtml(formatDate(item.date))}</td>
                        <td class="text-center align-middle">${escapeHtml(item.start_overtime || "-")} s/d ${escapeHtml(item.end_overtime || "-")}</td>
                        <td class="text-center align-middle">${escapeHtml(formatDuration(item.total_overtime))}</td>
                        <td class="align-middle"><div class="space-td">${escapeHtml(item.description || "-")}</div></td>
                        <td class="text-center align-middle">${statusBadge(resolveStatus(item))}</td>
                        <td class="text-center align-middle">
                            <a href="${detailUrl}" class="btn btn-primary btn-sm">Rincian</a>
                        </td>
                    </tr>
                `;
            })
            .join("");
    }

    function initializeFilterSelect(selectElement) {
        if (!selectElement || !window.jQuery || typeof window.jQuery.fn.select2 !== "function") {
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

    function applyFilters(tableBody, items, controls, detailBaseUrl) {
        const statusFilterValue = String(controls.statusFilter?.value || "").trim().toLowerCase();
        const searchValue = String(controls.searchInput?.value || "").trim().toLowerCase();

        const filteredItems = (Array.isArray(items) ? items : []).filter((item) => {
            if (statusFilterValue && resolveStatus(item) !== statusFilterValue) {
                return false;
            }

            if (searchValue && !buildSearchableText(item).includes(searchValue)) {
                return false;
            }

            return true;
        });

        const emptyMessage =
            (Array.isArray(items) ? items.length : 0) === 0
                ? "Belum ada pengajuan lembur."
                : "Data tidak ditemukan. Coba ubah filter atau kata kunci pencarian.";

        renderRows(tableBody, filteredItems, detailBaseUrl, emptyMessage);
    }

    async function loadHistory(tableBody, alertElement, controls, detailBaseUrl) {
        try {
            const response = await apiFetch("/api/pm/overtimes", {
                method: "GET",
                credentials: "same-origin",
                headers: {
                    Accept: "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                },
            });

            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                throw new Error(result.message || "Gagal memuat riwayat lembur.");
            }

            const items = Array.isArray(result.data) ? result.data : [];
            applyFilters(tableBody, items, controls, detailBaseUrl);
            return items;
        } catch (error) {
            renderRows(tableBody, [], detailBaseUrl, "Belum ada pengajuan lembur.");
            if (alertElement) {
                alertElement.innerHTML = `<div class="alert alert-danger" role="alert">${escapeHtml(error.message || "Gagal memuat riwayat lembur.")}</div>`;
            }
            return [];
        }
    }

    document.addEventListener("DOMContentLoaded", function () {
        const page = document.getElementById("overtimeHistoryPage");
        const tableBody = document.getElementById("overtimeHistoryTableBody");
        if (!page || !tableBody) return;

        const detailBaseUrl = page.dataset.detailBaseUrl || "/pm/overtime-details";
        const controls = {
            searchInput: document.getElementById("overtimeHistorySearchInput"),
            statusFilter: document.getElementById("overtimeStatusFilter"),
        };

        initializeFilterSelect(controls.statusFilter);

        let allItems = [];
        const runFilters = function () {
            applyFilters(tableBody, allItems, controls, detailBaseUrl);
        };

        if (controls.searchInput) {
            controls.searchInput.addEventListener("input", runFilters);
        }
        if (controls.statusFilter) {
            controls.statusFilter.addEventListener("change", runFilters);
        }

        const alertElement = document.getElementById("overtimeHistoryAlert");
        loadHistory(tableBody, alertElement, controls, detailBaseUrl).then(function (items) {
            allItems = items;
        });
    });
})();
