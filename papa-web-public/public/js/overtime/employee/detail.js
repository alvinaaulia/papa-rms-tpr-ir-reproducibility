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

    function setText(id, value) {
        const element = document.getElementById(id);
        if (!element) return;
        element.textContent = String(value ?? "-") || "-";
    }

    function setHtml(id, html) {
        const element = document.getElementById(id);
        if (!element) return;
        element.innerHTML = html;
    }

    function showAlert(element, type, message) {
        if (!element) return;
        element.innerHTML = `
            <div class="alert alert-${type}" role="alert">
                ${escapeHtml(message)}
            </div>
        `;
    }

    function setPrintAvailability(page, canPrint) {
        if (page) {
            page.dataset.overtimeCanPrint = canPrint ? "1" : "0";
        }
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

    function renderProofObject(proofUrl) {
        if (!proofUrl) {
            return '<div class="text-muted">Bukti lembur belum diunggah.</div>';
        }

        const fileName = getFileNameFromUrl(proofUrl) || "Bukti lembur";
        const proofType = getProofType(proofUrl);
        const typeBadge = proofType === "pdf"
            ? '<span class="badge bg-secondary">PDF</span>'
            : '<span class="badge bg-info text-dark">Gambar</span>';
        const description = proofType === "pdf"
            ? "File PDF bukti lembur. Klik preview untuk membuka dokumen."
            : "Foto bukti lembur yang diunggah saat pengajuan.";

        return `
            <div class="border rounded-3 bg-light p-3 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                <div class="d-flex align-items-start gap-3">
                    ${typeBadge}
                    <div>
                        <div class="fw-semibold text-break">${escapeHtml(fileName)}</div>
                        <div class="text-muted small">${escapeHtml(description)}</div>
                    </div>
                </div>
                <button type="button"
                    class="btn btn-outline-primary btn-sm"
                    data-overtime-proof-preview="1"
                    data-proof-url="${escapeHtml(proofUrl)}"
                    data-proof-name="${escapeHtml(fileName)}">
                    <i class="fas fa-eye me-1"></i> Preview Bukti
                </button>
            </div>
        `;
    }

    function closeProofModal() {
        const modal = document.getElementById("overtimeProofModal");
        const image = document.getElementById("overtimeProofModalImage");
        const frame = document.getElementById("overtimeProofModalFrame");

        if (image) {
            image.src = "";
        }

        if (frame) {
            frame.src = "about:blank";
        }

        if (modal) {
            modal.classList.remove("show");
            modal.setAttribute("aria-hidden", "true");
        }

        if (document.body) {
            document.body.style.overflow = "";
        }
    }

    function openProofModal(proofUrl, proofName) {
        const modal = document.getElementById("overtimeProofModal");
        if (!modal || !proofUrl) {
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

        modal.classList.add("show");
        modal.setAttribute("aria-hidden", "false");

        if (document.body) {
            document.body.style.overflow = "hidden";
        }
    }

    function bindProofModalEvents() {
        document.addEventListener("click", function (event) {
            const previewButton = event.target.closest("[data-overtime-proof-preview]");
            if (previewButton) {
                const proofUrl = String(previewButton.dataset.proofUrl || "").trim();
                if (proofUrl) {
                    openProofModal(proofUrl, previewButton.dataset.proofName || "");
                }
                return;
            }

            const closeButton = event.target.closest("[data-overtime-proof-close]");
            if (closeButton) {
                closeProofModal();
                return;
            }

            const modal = document.getElementById("overtimeProofModal");
            if (modal && event.target === modal) {
                closeProofModal();
            }
        });

        document.addEventListener("keydown", function (event) {
            if (event.key === "Escape") {
                closeProofModal();
            }
        });
    }

    function canPrint(item) {
        return normalizeStatus(item?.display_status || item?.status_director || item?.status_hrd || item?.status || "pending") === "approved";
    }

    function canTakeApprovalAction(item, role) {
        const normalizedRole = String(role || "").toLowerCase();
        const currentStage = String(item?.current_approval_stage || "").toLowerCase();
        return ["hrd", "director"].includes(normalizedRole) && currentStage === normalizedRole;
    }

    function setApprovalButtonsBusy(busy) {
        ["overtimeApprovalApproveBtn", "overtimeApprovalRejectBtn"].forEach((id) => {
            const button = document.getElementById(id);
            if (button) {
                button.disabled = busy;
            }
        });
    }

    function setApprovalActionVisibility(canAct) {
        const decisionGrid = document.getElementById("overtimeApprovalDecisionGrid");
        const staticNote = document.getElementById("overtimeApprovalDecisionStaticNote");

        if (decisionGrid) {
            decisionGrid.style.setProperty("display", canAct ? "flex" : "none", "important");
        }

        if (staticNote) {
            staticNote.style.setProperty("display", canAct ? "none" : "block", "important");
        }
    }

    function resolveActionUrl(template, id) {
        return String(template || "").replace(/\{id\}/g, encodeURIComponent(String(id)));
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

    async function fetchDetail(overtimeId) {
        const response = await apiFetch(`/api/overtimes/${encodeURIComponent(overtimeId)}`, {
            method: "GET",
            credentials: "same-origin",
            headers: {
                Accept: "application/json",
                "X-Requested-With": "XMLHttpRequest",
            },
        });

        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(result.message || "Gagal memuat detail lembur.");
        }

        return result.data || {};
    }

    function renderDetail(item, approvalContext = null) {
        const status = normalizeStatus(item?.display_status || item?.status_director || item?.status_hrd || item?.status || "pending");
        const proofUrl = item?.proof_url ? String(item.proof_url) : "";

        setText("overtimeEmployeeName", item.employee_name || "-");
        setText("overtimeDate", formatDate(item.date));
        setText("overtimeTimeRange", `${item.start_overtime || "-"} s/d ${item.end_overtime || "-"}`);
        setText("overtimeDuration", formatDuration(item.total_overtime));
        setText("overtimeDescription", item.description || "-");

        setHtml("overtimeDisplayStatus", statusBadge(status));
        setHtml("overtimeHrdStatus", statusBadge(item.status_hrd));
        setHtml("overtimeDirectorStatus", statusBadge(item.status_director));
        setText("overtimeCurrentStage", stageLabel(item.current_approval_stage));
        setHtml("overtimeProofObject", renderProofObject(proofUrl));

        setPrintAvailability(document.getElementById("overtimeDetailPage"), canPrint(item));

        if (approvalContext?.role) {
            const titleElement = document.getElementById("overtimeApprovalDecisionTitle");
            if (titleElement) {
                titleElement.textContent = `Keputusan ${approvalContext.label || approvalContext.role.toUpperCase()}`;
            }

            const canAct = canTakeApprovalAction(item, approvalContext.role) && !approvalContext.locked;
            setApprovalActionVisibility(canAct);
        }
    }

    document.addEventListener("DOMContentLoaded", async function () {
        const page = document.getElementById("overtimeDetailPage");
        if (!page) return;

        const alertElement = document.getElementById("overtimeDetailAlert");
        const overtimeId = String(page.dataset.overtimeId || "").trim();
        const approvalRole = String(page.dataset.approvalRole || "").toLowerCase();
        const approveTemplate = String(page.dataset.approveTemplate || "").trim();
        const rejectTemplate = String(page.dataset.rejectTemplate || "").trim();
        const approvalLabel = String(page.dataset.approvalLabel || "").trim();
        const approvalContext = approvalRole && approveTemplate && rejectTemplate
            ? {
                role: approvalRole,
                label: approvalLabel,
                approveTemplate,
                rejectTemplate,
                locked: false,
            }
            : null;
        const approveBtn = document.getElementById("overtimeApprovalApproveBtn");
        const rejectBtn = document.getElementById("overtimeApprovalRejectBtn");

        if (!overtimeId) {
            showAlert(alertElement, "danger", "ID pengajuan lembur tidak ditemukan.");
            return;
        }

        bindProofModalEvents();

        let currentDetail = null;
        const reloadDetail = async function () {
            const data = await fetchDetail(overtimeId);
            currentDetail = data;
            renderDetail(data, approvalContext);
            return data;
        };

        if (approvalContext) {
            const titleElement = document.getElementById("overtimeApprovalDecisionTitle");
            if (titleElement) {
                titleElement.textContent = `Keputusan ${approvalContext.label || approvalContext.role.toUpperCase()}`;
            }

            if (approveBtn) {
                approveBtn.addEventListener("click", async function () {
                    if (!currentDetail || !canTakeApprovalAction(currentDetail, approvalContext.role)) {
                        return;
                    }

                    if (!window.confirm("Setujui pengajuan lembur ini?")) {
                        return;
                    }

                    setApprovalButtonsBusy(true);
                    try {
                        const message = await sendDecision(resolveActionUrl(approvalContext.approveTemplate, overtimeId), "approve");
                        approvalContext.locked = true;
                        setApprovalActionVisibility(false);
                        showAlert(alertElement, "success", message);
                        await reloadDetail();
                    } catch (error) {
                        showAlert(alertElement, "danger", error.message || "Gagal memproses approval lembur.");
                    } finally {
                        setApprovalButtonsBusy(false);
                    }
                });
            }

            if (rejectBtn) {
                rejectBtn.addEventListener("click", async function () {
                    if (!currentDetail || !canTakeApprovalAction(currentDetail, approvalContext.role)) {
                        return;
                    }

                    if (!window.confirm("Tolak pengajuan lembur ini?")) {
                        return;
                    }

                    setApprovalButtonsBusy(true);
                    try {
                        const message = await sendDecision(resolveActionUrl(approvalContext.rejectTemplate, overtimeId), "reject");
                        approvalContext.locked = true;
                        setApprovalActionVisibility(false);
                        showAlert(alertElement, "success", message);
                        await reloadDetail();
                    } catch (error) {
                        showAlert(alertElement, "danger", error.message || "Gagal memproses approval lembur.");
                    } finally {
                        setApprovalButtonsBusy(false);
                    }
                });
            }
        }

        try {
            await reloadDetail();
        } catch (error) {
            showAlert(alertElement, "danger", error.message || "Gagal memuat detail lembur.");
        }
    });
})();
