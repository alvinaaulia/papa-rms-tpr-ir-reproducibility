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

    function normalizeStatus(value) {
        const normalized = String(value || "pending").toLowerCase();
        return ["pending", "approved", "rejected"].includes(normalized) ? normalized : "pending";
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
        const normalized = String(stage || "").toLowerCase();
        if (normalized === "hrd") return "Menunggu HRD";
        if (normalized === "director") return "Menunggu Direktur";
        if (normalized === "completed") return "Selesai";
        if (normalized === "rejected") return "Ditolak";
        return "-";
    }

    function getFileNameFromUrl(url) {
        if (!url) return "";

        try {
            const cleanUrl = String(url).split("?")[0].split("#")[0];
            const segments = cleanUrl.split("/").filter(Boolean);
            return decodeURIComponent(segments.pop() || "");
        } catch (error) {
            return "";
        }
    }

    function getProofType(url) {
        const fileName = getFileNameFromUrl(url).toLowerCase();
        if (fileName.endsWith(".pdf")) {
            return "pdf";
        }

        return "image";
    }

    function renderProofButton(proofUrl) {
        if (!proofUrl) {
            return '<span class="text-muted">-</span>';
        }

        const fileName = getFileNameFromUrl(proofUrl) || "Bukti lembur";
        const label = getProofType(proofUrl) === "pdf" ? "Preview PDF" : "Preview Foto";

        return `
            <button type="button"
                class="btn btn-outline-primary btn-sm"
                data-overtime-proof-preview="1"
                data-proof-url="${escapeHtml(proofUrl)}"
                data-proof-name="${escapeHtml(fileName)}">
                ${escapeHtml(label)}
            </button>
        `;
    }

    function showAlert(element, type, message) {
        if (!element) return;
        element.innerHTML = `
            <div class="alert alert-${type}" role="alert">
                ${escapeHtml(message)}
            </div>
        `;
    }

    function clearAlert(element) {
        if (!element) return;
        element.innerHTML = "";
    }

    function setTextContent(element, value) {
        if (element) {
            element.textContent = String(value ?? "");
        }
    }

    function initializeSelect2(selectElement) {
        if (!selectElement || !window.jQuery || typeof window.jQuery.fn.select2 !== "function") {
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

    function updateCounters(counts) {
        setTextContent(document.getElementById("overtimePendingCount"), counts.pending);
        setTextContent(document.getElementById("pendingTabCount"), counts.pending);
    }

    function resolveActionUrl(template, id) {
        return String(template || "").replace(/\{id\}/g, encodeURIComponent(String(id)));
    }

    function buildSearchableText(item) {
        const timeRange = `${item.start_overtime || "-"} - ${item.end_overtime || "-"}`;
        return [
            item.employee_name,
            item.date,
            formatDate(item.date),
            item.start_overtime,
            item.end_overtime,
            timeRange,
            item.total_overtime,
            formatDuration(item.total_overtime),
            item.description,
            item.status_hrd,
            item.status_director,
            item.display_status,
            item.current_approval_stage,
        ]
            .map((value) => String(value || "").toLowerCase())
            .join(" ");
    }

    function buildDateCell(item) {
        return `<div class="text-center fw-semibold text-nowrap">${escapeHtml(formatDate(item.date))}</div>`;
    }

    function buildTimeCell(item) {
        const timeRange = `${item.start_overtime || "-"} - ${item.end_overtime || "-"}`;
        return `<div class="text-center fw-semibold text-nowrap">${escapeHtml(timeRange)}</div>`;
    }

    function buildDurationCell(item) {
        return `<div class="text-center fw-semibold text-nowrap">${escapeHtml(formatDuration(item.total_overtime))}</div>`;
    }

    function buildLatestStatusInfo(item) {
        const stage = String(item.current_approval_stage || "").toLowerCase();

        if (stage === "hrd") {
            return { label: "Menunggu HRD", className: "status-pending" };
        }

        if (stage === "director") {
            return { label: "Menunggu Direktur", className: "status-pending" };
        }

        if (stage === "completed") {
            return { label: "Disetujui", className: "status-approved" };
        }

        if (stage === "rejected") {
            return { label: "Ditolak", className: "status-rejected" };
        }

        const normalized = normalizeStatus(
            item.display_status
            || item.status_director
            || item.status_hrd
            || item.status
            || "pending"
        );
        if (normalized === "approved") {
            return { label: "Disetujui", className: "status-approved" };
        }
        if (normalized === "rejected") {
            return { label: "Ditolak", className: "status-rejected" };
        }

        return { label: "Menunggu", className: "status-pending" };
    }

    function buildStatusCell(item) {
        const latestStatus = buildLatestStatusInfo(item);

        return `
            <div class="text-center">
                <span class="status-pill ${latestStatus.className}">${escapeHtml(latestStatus.label)}</span>
            </div>
        `;
    }

    function buildActionCell(item, detailTemplate) {
        const detailUrl = resolveActionUrl(detailTemplate, item.id);

        return `
            <div class="text-center">
                <a href="${escapeHtml(detailUrl)}" class="btn btn-primary btn-sm">Rincian</a>
            </div>
        `;
    }

    function renderRows(tableBody, items, options) {
        const emptyMessage = options.emptyMessage || "Belum ada data.";
        const detailTemplate = options.detailTemplate || "";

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
            .map((item, index) => `
                <tr>
                    <td class="text-center align-middle">${index + 1}</td>
                    <td class="text-center align-middle">
                        <div class="employee-name-cell">${escapeHtml(item.employee_name || "-")}</div>
                    </td>
                    <td class="align-middle">${buildDateCell(item)}</td>
                    <td class="align-middle">${buildTimeCell(item)}</td>
                    <td class="align-middle">${buildDurationCell(item)}</td>
                    <td class="align-middle">${buildStatusCell(item)}</td>
                    <td class="align-middle">${buildActionCell(item, detailTemplate)}</td>
                </tr>
            `)
            .join("");
    }

    async function fetchList(listUrl, statusFilter, statusParameter) {
        const url = new URL(listUrl, window.location.origin);
        const normalizedStatus = String(statusFilter || "").trim().toLowerCase();
        if (normalizedStatus) {
            url.searchParams.set(statusParameter, normalizedStatus);
        }

        const response = await apiFetch(url.toString(), {
            method: "GET",
            credentials: "same-origin",
            headers: {
                Accept: "application/json",
                "X-Requested-With": "XMLHttpRequest",
            },
        });

        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(result.message || "Gagal memuat data approval lembur.");
        }

        return Array.isArray(result.data) ? result.data : [];
    }

    async function loadPending(listUrl, statusParameter) {
        try {
            const items = await fetchList(listUrl, "pending", statusParameter);
            return { items, error: null };
        } catch (error) {
            return {
                items: [],
                error: error.message || "Gagal memuat data approval lembur.",
            };
        }
    }

    async function loadHistory(listUrl, statusParameter) {
        try {
            const [approvedItems, rejectedItems] = await Promise.all([
                fetchList(listUrl, "approved", statusParameter),
                fetchList(listUrl, "rejected", statusParameter),
            ]);

            const items = [...approvedItems, ...rejectedItems].sort((left, right) => {
                const leftTime = Date.parse(left.created_at || left.date || 0) || 0;
                const rightTime = Date.parse(right.created_at || right.date || 0) || 0;
                return rightTime - leftTime;
            });

            return { items, error: null };
        } catch (error) {
            return {
                items: [],
                error: error.message || "Gagal memuat riwayat persetujuan lembur.",
            };
        }
    }

    function bindProofModalEvents() {
        document.addEventListener("click", function (event) {
            const target = event.target;
            if (!(target instanceof HTMLElement)) return;

            const previewButton = target.closest("[data-overtime-proof-preview]");
            if (previewButton) {
                openProofModal(
                    String(previewButton.dataset.proofUrl || "").trim(),
                    String(previewButton.dataset.proofName || "").trim()
                );
                return;
            }

            const closeButton = target.closest("[data-overtime-proof-close]");
            if (closeButton) {
                closeProofModal();
                return;
            }

            const modalEl = document.getElementById("overtimeProofModal");
            if (modalEl && target === modalEl) {
                closeProofModal();
            }
        });

        document.getElementById("overtimeProofModal")?.addEventListener("hidden.bs.modal", function () {
            const image = document.getElementById("overtimeProofModalImage");
            const frame = document.getElementById("overtimeProofModalFrame");
            const emptyState = document.getElementById("overtimeProofModalEmpty");
            const title = document.getElementById("overtimeProofModalTitle");
            const name = document.getElementById("overtimeProofModalName");
            const hint = document.getElementById("overtimeProofModalHint");
            const download = document.getElementById("overtimeProofModalDownload");

            if (image) {
                image.src = "";
                image.classList.add("d-none");
                image.onerror = null;
            }
            if (frame) {
                frame.src = "about:blank";
                frame.classList.add("d-none");
            }
            if (emptyState) {
                emptyState.textContent = "File tidak dapat dipreview.";
                emptyState.classList.add("d-none");
            }
            if (title) {
                title.textContent = "Preview Bukti Lembur";
            }
            if (name) {
                name.textContent = "-";
            }
            if (hint) {
                hint.textContent = "-";
            }
            if (download) {
                download.href = "#";
            }
        });
    }

    function closeProofModal() {
        const modalEl = document.getElementById("overtimeProofModal");
        const image = document.getElementById("overtimeProofModalImage");
        const frame = document.getElementById("overtimeProofModalFrame");
        const emptyState = document.getElementById("overtimeProofModalEmpty");

        if (image) {
            image.src = "";
            image.classList.add("d-none");
            image.onerror = null;
        }
        if (frame) {
            frame.src = "about:blank";
            frame.classList.add("d-none");
        }
        if (emptyState) {
            emptyState.textContent = "File tidak dapat dipreview.";
            emptyState.classList.add("d-none");
        }

        if (window.bootstrap?.Modal && modalEl) {
            const instance = window.bootstrap.Modal.getInstance?.(modalEl) || new window.bootstrap.Modal(modalEl);
            instance.hide();
        } else if (modalEl) {
            modalEl.classList.remove("show");
            modalEl.setAttribute("aria-hidden", "true");
            modalEl.style.display = "none";
        }

        if (document.body) {
            document.body.style.overflow = "";
        }
    }

    function openProofModal(proofUrl, proofName) {
        const modalEl = document.getElementById("overtimeProofModal");
        if (!modalEl || !proofUrl) {
            return;
        }

        const image = document.getElementById("overtimeProofModalImage");
        const frame = document.getElementById("overtimeProofModalFrame");
        const emptyState = document.getElementById("overtimeProofModalEmpty");
        const title = document.getElementById("overtimeProofModalTitle");
        const name = document.getElementById("overtimeProofModalName");
        const hint = document.getElementById("overtimeProofModalHint");
        const download = document.getElementById("overtimeProofModalDownload");
        const proofType = getProofType(proofUrl);
        const displayName = proofName || getFileNameFromUrl(proofUrl) || "Bukti lembur";

        if (title) {
            title.textContent = "Preview Bukti Lembur";
        }
        if (name) {
            name.textContent = displayName;
        }
        if (hint) {
            hint.textContent = proofType === "pdf"
                ? "Menampilkan file PDF yang diunggah."
                : "Menampilkan foto bukti lembur yang diunggah.";
        }
        if (download) {
            download.href = proofUrl;
        }

        if (image) {
            image.classList.add("d-none");
            image.onerror = null;
            image.src = "";
        }
        if (frame) {
            frame.classList.add("d-none");
            frame.src = "about:blank";
        }
        if (emptyState) {
            emptyState.classList.add("d-none");
        }

        if (proofType === "pdf") {
            if (frame) {
                frame.src = proofUrl;
                frame.classList.remove("d-none");
            }
        } else if (image) {
            image.onerror = function () {
                if (frame) {
                    frame.src = "about:blank";
                    frame.classList.add("d-none");
                }

                image.classList.add("d-none");
                if (emptyState) {
                    emptyState.textContent = "Preview gambar gagal dimuat. Gunakan tombol Buka File.";
                    emptyState.classList.remove("d-none");
                }
            };
            image.src = proofUrl;
            image.classList.remove("d-none");
        }

        if (window.bootstrap?.Modal) {
            const instance = window.bootstrap.Modal.getInstance?.(modalEl) || new window.bootstrap.Modal(modalEl);
            instance.show();
        } else {
            modalEl.classList.add("show");
            modalEl.setAttribute("aria-hidden", "false");
            modalEl.style.display = "block";
        }

        if (document.body) {
            document.body.style.overflow = "hidden";
        }
    }

    async function sendDecision(actionUrl, actionType) {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || "";
        const headers = {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-Requested-With": "XMLHttpRequest",
        };

        if (csrfToken) {
            headers["X-CSRF-TOKEN"] = csrfToken;
        }

        const response = await apiFetch(actionUrl, {
            method: "POST",
            credentials: "same-origin",
            headers,
            body: JSON.stringify({ action: actionType }),
        });

        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(result.message || "Gagal memproses approval lembur.");
        }

        return result.message || "Approval lembur berhasil diproses.";
    }

    document.addEventListener("DOMContentLoaded", function () {
        const page = document.getElementById("overtimeApprovalPage");
        const pendingTableBody = document.getElementById("overtimePendingTableBody");
        const historyTableBody = document.getElementById("overtimeHistoryTableBody");
        const alertElement = document.getElementById("overtimeApprovalAlert");
        const pendingActionFilter = document.getElementById("pendingActionFilter");
        const pendingSearchInput = document.getElementById("pendingSearchInput");

        if (!page || !pendingTableBody || !historyTableBody) {
            return;
        }

        const pendingUrl = page.dataset.pendingUrl;
        const historyUrl = page.dataset.historyUrl;
        const detailTemplate = page.dataset.detailTemplate;
        const approveTemplate = page.dataset.approveTemplate;
        const rejectTemplate = page.dataset.rejectTemplate;
        const role = String(page.dataset.role || "hrd").toLowerCase();
        const statusParameter = role === "director" ? "status_director" : "status_hrd";

        if (!pendingUrl || !historyUrl || !detailTemplate) {
            return;
        }

        initializeSelect2(pendingActionFilter);
        bindProofModalEvents();

        let pendingItems = [];
        let historyItems = [];

        const applyPendingFilters = function () {
            const filterValue = String(pendingActionFilter?.value || "").trim().toLowerCase();
            const searchValue = String(pendingSearchInput?.value || "").trim().toLowerCase();

            const filteredItems = pendingItems.filter((item) => {
                const actionState = item.can_take_action ? "actionable" : "waiting";
                if (filterValue && actionState !== filterValue) {
                    return false;
                }

                if (searchValue && !buildSearchableText(item).includes(searchValue)) {
                    return false;
                }

                return true;
            });

            const emptyMessage =
                pendingItems.length === 0
                    ? "Tidak ada pengajuan lembur yang menunggu persetujuan."
                    : "Data tidak ditemukan. Coba ubah filter atau kata kunci pencarian.";

            renderRows(pendingTableBody, filteredItems, {
                detailTemplate,
                emptyMessage,
            });
        };

        const renderHistory = function () {
            const emptyMessage =
                historyItems.length === 0
                    ? "Belum ada riwayat persetujuan lembur."
                    : "Data tidak ditemukan.";

            renderRows(historyTableBody, historyItems, {
                detailTemplate,
                emptyMessage,
            });
        };

        const reloadLists = async function () {
            const [pendingResult, historyResult] = await Promise.all([
                loadPending(pendingUrl, statusParameter),
                loadHistory(historyUrl, statusParameter),
            ]);

            pendingItems = pendingResult.items;
            historyItems = historyResult.items;

            applyPendingFilters();
            renderHistory();
            updateCounters({ pending: pendingItems.length });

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

        pendingTableBody.addEventListener("click", async function (event) {
            const target = event.target;
            if (!(target instanceof HTMLElement)) return;

            const button = target.closest("button[data-action][data-overtime-id]");
            if (!button) return;

            const action = String(button.dataset.action || "").toLowerCase();
            const overtimeId = String(button.dataset.overtimeId || "").trim();
            if (!action || !overtimeId) return;

            const actionUrl = resolveActionUrl(action === "approve" ? approveTemplate : rejectTemplate, overtimeId);
            const confirmMessage = action === "approve"
                ? "Setujui pengajuan lembur ini?"
                : "Tolak pengajuan lembur ini?";

            if (!window.confirm(confirmMessage)) {
                return;
            }

            try {
                button.disabled = true;
                const message = await sendDecision(actionUrl, action);
                showAlert(alertElement, "success", message);
                await reloadLists();
            } catch (error) {
                showAlert(alertElement, "danger", error.message || "Gagal memproses approval lembur.");
            } finally {
                button.disabled = false;
            }
        });

        switchApprovalPanel("pendingPanel");
        reloadLists();
    });
})();
